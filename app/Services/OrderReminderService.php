<?php

namespace App\Services;

use App\Helper\WhatsAppService;
use App\Http\Controllers\Api\NotificationController;
use App\Models\Appointment;
use App\Models\Order;
use App\Models\OrderReminder;
use App\Models\User;
use App\Support\CommunicationSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Work behind the hourly `reminders:send` command. Per shop (settings in CommunicationSettings):
 *  - trial / fitting reminders to the customer, trial_reminder_hours before a scheduled trial or
 *    fitting appointment (orders have no trial date column: trials live in `appointments`);
 *  - delivery reminders to the customer, delivery_reminder_hours before the order deadline_date
 *    (taken as DELIVERY_HOUR o'clock on that day);
 *  - an overdue alert to the shop owner (in-app notification + FCM push) for orders past their
 *    deadline that are not delivered or cancelled.
 * Customer channels: push (in-app + FCM), WhatsApp (WhatsAppSender), SMS (the shop's Twilio settings).
 * Every send is reserved in order_reminders first, so each order/type/channel goes out once.
 */
class OrderReminderService
{
    public const DELIVERY_HOUR = 10;
    public const DEFAULT_TRIAL_HOUR = 10;

    private const CLOSED_STATUSES = ['delivered', 'cancelled'];
    private const TRIAL_TYPES = ['trial', 'in_store_fitting'];

    private array $counts = ['shops' => 0, 'trial' => 0, 'delivery' => 0, 'overdue' => 0, 'failed' => 0];

    public function __construct(private WhatsAppSender $whatsApp)
    {
    }

    public function run(?int $onlyShopId = null): array
    {
        $shops = User::where('type', 'owner');
        if ($onlyShopId) {
            $shops->where('id', $onlyShopId);
        }

        foreach ($shops->orderBy('id')->cursor() as $owner) {
            try {
                $this->runForShop($owner);
            } catch (\Throwable $e) {
                $this->counts['failed']++;
                Log::error('reminders:send failed for shop ' . $owner->id . ': ' . $e->getMessage());
            }
        }

        return $this->counts;
    }

    public function runForShop(User $owner): void
    {
        $shopId = (int) $owner->id;
        $settings = CommunicationSettings::get($shopId);
        if (!CommunicationSettings::isOn($settings['reminders_enabled'])) {
            return;
        }
        $this->counts['shops']++;

        $channels = $this->customerChannels($shopId, $settings);
        $shop = ShopDocuments::shop($shopId);

        if ($channels) {
            $this->trialReminders($shopId, $shop, $channels, CommunicationSettings::hours($shopId, 'trial_reminder_hours'));
            $this->deliveryReminders($shopId, $shop, $channels, CommunicationSettings::hours($shopId, 'delivery_reminder_hours'));
        }
        if (CommunicationSettings::isOn($settings['overdue_alert'])) {
            $this->overdueAlerts($owner, $shop);
        }
    }

    /** Customer channels that are switched on and usable for this shop. */
    public function customerChannels(int $shopId, ?array $settings = null): array
    {
        $settings = $settings ?? CommunicationSettings::get($shopId);
        $channels = [];
        if (CommunicationSettings::isOn($settings['reminder_channel_push'])) {
            $channels[] = 'push';
        }
        if (CommunicationSettings::isOn($settings['reminder_channel_whatsapp']) && $this->whatsApp->isConfigured()) {
            $channels[] = 'whatsapp';
        }
        if (CommunicationSettings::isOn($settings['reminder_channel_sms']) && self::smsConfigured($shopId)) {
            $channels[] = 'sms';
        }

        return $channels;
    }

    /** SMS goes through the shop's own Twilio SMS settings (twilio_sid / twilio_token / twilio_from_number). */
    public static function smsConfigured(int $shopId): bool
    {
        $s = settingsById($shopId);

        return !empty($s['twilio_sid']) && !empty($s['twilio_token']) && !empty($s['twilio_from_number']);
    }

    private function trialReminders(int $shopId, array $shop, array $channels, int $hours): void
    {
        $now = now();
        $until = $now->copy()->addHours($hours);

        $appointments = Appointment::where('parent_id', $shopId)
            ->whereIn('type', self::TRIAL_TYPES)
            ->where('status', 'scheduled')
            ->whereBetween('appointment_date', [$now->toDateString(), $until->toDateString()])
            ->get();

        foreach ($appointments as $appointment) {
            $at = self::appointmentAt($appointment);
            if (!$at || $at->lte($now) || $at->gt($until)) {
                continue;
            }
            $customer = User::find($appointment->customer_id);
            if (!$customer) {
                continue;
            }
            $order = $appointment->order_id
                ? Order::where('id', $appointment->order_id)->where('parent_id', $shopId)->first()
                : null;

            $text = WhatsAppService::getTrialReminderText($order, $at->toDateTimeString(), $shop, $customer->name ?? 'Valued Customer');
            $title = 'Trial / fitting reminder';
            $body = 'Your trial at ' . $shop['name'] . ' is on ' . $at->format($shop['date_format'] . ' g:i A') . '.';

            $this->sendToCustomer($shopId, $customer, (int) ($order->id ?? 0), (int) $appointment->id, 'trial', $channels, $title, $body, $text);
        }
    }

    private function deliveryReminders(int $shopId, array $shop, array $channels, int $hours): void
    {
        $now = now();
        $until = $now->copy()->addHours($hours);

        $orders = Order::with('customers')
            ->where('parent_id', $shopId)
            ->whereNotIn('status', array_merge(self::CLOSED_STATUSES, ['on_hold']))
            ->whereNotNull('deadline_date')
            ->whereBetween('deadline_date', [$now->toDateString(), $until->toDateString()])
            ->get();

        foreach ($orders as $order) {
            $at = Carbon::parse($order->deadline_date)->setTime(self::DELIVERY_HOUR, 0);
            if ($at->lte($now) || $at->gt($until) || !$order->customers) {
                continue;
            }
            $orderCode = ltrim($shop['order_prefix'] . $order->order_id, '#');
            $title = 'Order #' . $orderCode . ' due soon';
            $body = 'Your order is due for delivery on ' . $at->format($shop['date_format']) . '.';

            $this->sendToCustomer($shopId, $order->customers, (int) $order->id, 0, 'delivery', $channels, $title, $body,
                WhatsAppService::getDeliveryReminderText($order, $shop));
        }
    }

    private function overdueAlerts(User $owner, array $shop): void
    {
        $shopId = (int) $owner->id;
        $orders = Order::where('parent_id', $shopId)
            ->whereNotIn('status', self::CLOSED_STATUSES)
            ->whereNotNull('deadline_date')
            ->where('deadline_date', '<', now()->toDateString())
            ->orderBy('deadline_date')
            ->get();

        $new = [];
        foreach ($orders as $order) {
            if (OrderReminder::claim((int) $order->id, 'overdue', 'in_app', $shopId)) {
                $new[] = $order;
            }
        }
        if (!$new) {
            return;
        }

        $codes = array_map(function ($o) use ($shop) {
            return ltrim($shop['order_prefix'] . $o->order_id, '#');
        }, $new);

        if (count($new) === 1) {
            $title = 'Order #' . $codes[0] . ' is overdue';
            $message = 'Order #' . $codes[0] . ' was due on ' . date($shop['date_format'], strtotime((string) $new[0]->deadline_date))
                . ' and is not delivered yet.';
        } else {
            $title = count($new) . ' orders are overdue';
            $message = 'Past deadline and not delivered: #' . implode(', #', array_slice($codes, 0, 10))
                . (count($codes) > 10 ? ' and ' . (count($codes) - 10) . ' more' : '') . '.';
        }

        try {
            NotificationController::createNotification($shopId, 'order_overdue', $title, $message, $shopId);
            $this->counts['overdue'] += count($new);
        } catch (\Throwable $e) {
            $this->counts['failed']++;
            Log::error('Overdue alert failed for shop ' . $shopId . ': ' . $e->getMessage());
            foreach ($new as $order) {
                OrderReminder::release((int) $order->id, 'overdue', 'in_app');
            }
        }
    }

    private function sendToCustomer(int $shopId, User $customer, int $orderId, int $appointmentId, string $type,
        array $channels, string $title, string $body, string $text): void
    {
        foreach ($channels as $channel) {
            if (!OrderReminder::claim($orderId, $type, $channel, $shopId, $appointmentId)) {
                continue;
            }

            $sent = false;
            try {
                switch ($channel) {
                    case 'push':
                        NotificationController::createNotification($customer->id, 'order_reminder', $title, $body, $shopId);
                        $sent = true;
                        break;
                    case 'whatsapp':
                        $sent = $this->whatsApp->send((string) $customer->phone_number, $text);
                        break;
                    case 'sms':
                        $sent = $this->sendSms($shopId, (string) $customer->phone_number, $text);
                        break;
                }
            } catch (\Throwable $e) {
                Log::error("Reminder {$type}/{$channel} failed for order {$orderId}: " . $e->getMessage());
            }

            if ($sent) {
                $this->counts[$type]++;
            } else {
                $this->counts['failed']++;
                OrderReminder::release($orderId, $type, $channel, $appointmentId);
            }
        }
    }

    private function sendSms(int $shopId, string $phone, string $text): bool
    {
        $to = ShopDocuments::normalizePhone($phone);
        if (!$to || !self::smsConfigured($shopId)) {
            return false;
        }
        $s = settingsById($shopId);
        $response = Http::withBasicAuth($s['twilio_sid'], $s['twilio_token'])
            ->asForm()
            ->timeout(15)
            ->post('https://api.twilio.com/2010-04-01/Accounts/' . $s['twilio_sid'] . '/Messages.json', [
                'From' => $s['twilio_from_number'],
                'To' => '+' . $to,
                // Plain text for SMS (WhatsApp bold markers removed).
                'Body' => mb_substr(str_replace('*', '', $text), 0, 1600),
            ]);

        if (!$response->successful()) {
            Log::warning('Reminder SMS failed: ' . $response->status() . ' ' . $response->body());
        }

        return $response->successful();
    }

    /** Appointment date + time ("14:30", "2:30 PM"); DEFAULT_TRIAL_HOUR when no time was given. */
    public static function appointmentAt(Appointment $appointment): ?Carbon
    {
        try {
            $date = Carbon::parse($appointment->appointment_date)->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }
        $time = trim((string) $appointment->appointment_time);
        if ($time !== '' && ($parsed = strtotime('1970-01-01 ' . $time . ' UTC')) !== false) {
            $seconds = $parsed % 86400;

            return $date->addSeconds($seconds);
        }

        return $date->setTime(self::DEFAULT_TRIAL_HOUR, 0);
    }
}
