<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppWebhookController extends Controller
{
    /** The shop's Twilio / WhatsApp credentials are for the owner and managers only. */
    private function canManageMessaging(): bool
    {
        $user = auth()->user();
        return $user && in_array($user->type, ['owner', 'manager'], true);
    }

    private function forbidden()
    {
        return response()->json(['success' => false, 'message' => 'Only the shop owner or a manager can manage messaging.'], 403);
    }

    public function getSettings()
    {
        if (!$this->canManageMessaging()) {
            return $this->forbidden();
        }
        $settings = settings();
        return response()->json([
            'success' => true,
            'settings' => [
                'whatsapp_enabled' => ($settings['whatsapp_enabled'] ?? '0') === '1',
                'whatsapp_provider' => $settings['whatsapp_provider'] ?? 'twilio', // twilio, wa_me, ultramsg
                'twilio_sid' => $settings['twilio_sid'] ?? '',
                'twilio_auth_token' => $settings['twilio_auth_token'] ?? '',
                'twilio_from_number' => $settings['twilio_from_number'] ?? '',
                'whatsapp_api_key' => $settings['whatsapp_api_key'] ?? '',
                'whatsapp_phone_number' => $settings['whatsapp_phone_number'] ?? '',
                'whatsapp_stage_template' => $settings['whatsapp_stage_template'] ?? 
                    "Hello {customer_name}! Your order #{order_id} ({garment_type}) has been updated to stage: *{stage_name}*. Track live status: {tracking_link}",
            ]
        ]);
    }

    public function updateSettings(Request $request)
    {
        if (!$this->canManageMessaging()) {
            return $this->forbidden();
        }
        $post = [
            'whatsapp_enabled' => $request->whatsapp_enabled ? '1' : '0',
            'whatsapp_provider' => $request->whatsapp_provider ?? 'twilio',
            'twilio_sid' => $request->twilio_sid ?? '',
            'twilio_auth_token' => $request->twilio_auth_token ?? '',
            'twilio_from_number' => $request->twilio_from_number ?? '',
            'whatsapp_api_key' => $request->whatsapp_api_key ?? '',
            'whatsapp_phone_number' => $request->whatsapp_phone_number ?? '',
            'whatsapp_stage_template' => $request->whatsapp_stage_template ?? '',
        ];

        foreach ($post as $key => $value) {
            Setting::updateOrCreate(
                ['name' => $key, 'parent_id' => parentId()],
                ['value' => $value]
            );
        }

        clearSettingsCache();

        return response()->json(['success' => true, 'message' => 'WhatsApp & SMS settings updated successfully']);
    }

    public static function dispatchStageNotification($orderId, $stageName)
    {
        try {
            $order = Order::with(['customers', 'clothTypes', 'productionStage'])->find($orderId);
            if (!$order || !$order->customers || empty($order->customers->phone_number)) {
                return false;
            }

            $settings = settings();
            $template = $settings['whatsapp_stage_template'] ?? 
                "Hello {customer_name}! Your order #{order_id} ({garment_type}) is now at stage: *{stage_name}*. Track live: {tracking_link}";

            // Public tracking only accepts the unguessable token (never the sequential order number).
            $trackingLink = !empty($order->tracking_token) ? route('order.public.track', $order->tracking_token) : '';

            $message = str_replace([
                '{customer_name}',
                '{order_id}',
                '{garment_type}',
                '{stage_name}',
                '{deadline}',
                '{tracking_link}'
            ], [
                $order->customers->name ?? 'Customer',
                $order->order_id,
                $order->clothTypes->title ?? 'Garment',
                $stageName,
                $order->deadline_date ?? '-',
                $trackingLink
            ], $template);

            return self::sendSmsOrWhatsapp($order->customers->phone_number, $message, $settings);
        } catch (\Exception $e) {
            Log::error("WhatsApp/SMS Notification Error: " . $e->getMessage());
            return false;
        }
    }

    public static function sendSmsOrWhatsapp($toPhone, $messageBody, $settings = null)
    {
        if (!$settings) {
            $settings = settings();
        }

        $provider = $settings['whatsapp_provider'] ?? 'twilio';
        $twilioSid = $settings['twilio_sid'] ?? env('TWILIO_SID', '');
        $twilioToken = $settings['twilio_auth_token'] ?? env('TWILIO_AUTH_TOKEN', '');
        $twilioFrom = $settings['twilio_from_number'] ?? env('TWILIO_FROM', '');

        $whatsappApiKey = $settings['whatsapp_api_key'] ?? env('META_WHATSAPP_TOKEN', '');
        $whatsappPhoneId = $settings['whatsapp_phone_number'] ?? env('META_WHATSAPP_PHONE_ID', '');

        // 1. Meta / WhatsApp Cloud API Integration
        if ($provider === 'meta' || ($provider === 'whatsapp' && !empty($whatsappApiKey) && !empty($whatsappPhoneId))) {
            try {
                $cleanPhone = preg_replace('/[^0-9]/', '', $toPhone);
                $url = "https://graph.facebook.com/v18.0/{$whatsappPhoneId}/messages";

                $response = Http::withToken($whatsappApiKey)->post($url, [
                    'messaging_product' => 'whatsapp',
                    'to' => $cleanPhone,
                    'type' => 'text',
                    'text' => [
                        'preview_url' => true,
                        'body' => $messageBody,
                    ],
                ]);

                Log::info("Meta WhatsApp Cloud API dispatch to {$toPhone}. Response: " . $response->body());
                return $response->successful();
            } catch (\Exception $e) {
                Log::error("Meta WhatsApp Cloud API Dispatch Error: " . $e->getMessage());
            }
        }

        // 2. Twilio SMS / WhatsApp API Dispatch
        if (($provider === 'twilio' || $provider === 'twilio_whatsapp') && !empty($twilioSid) && !empty($twilioToken)) {
            try {
                $fromNumber = $provider === 'twilio_whatsapp' ? 'whatsapp:' . $twilioFrom : $twilioFrom;
                $targetNumber = $provider === 'twilio_whatsapp' ? 'whatsapp:' . $toPhone : $toPhone;

                $response = Http::withBasicAuth($twilioSid, $twilioToken)
                    ->asForm()
                    ->post("https://api.twilio.com/2010-04-01/Accounts/{$twilioSid}/Messages.json", [
                        'From' => $fromNumber,
                        'To' => $targetNumber,
                        'Body' => $messageBody,
                    ]);

                Log::info("Twilio dispatch to {$targetNumber}. Status: " . $response->status());
                return $response->successful();
            } catch (\Exception $e) {
                Log::error("Twilio Dispatch Error: " . $e->getMessage());
            }
        }

        // 3. UltraMsg WhatsApp API Dispatch
        if ($provider === 'ultramsg' && !empty($settings['whatsapp_api_key'])) {
            try {
                $response = Http::post('https://api.ultramsg.com/' . ($settings['whatsapp_phone_number'] ?? '') . '/messages/chat', [
                    'token' => $settings['whatsapp_api_key'],
                    'to' => $toPhone,
                    'body' => $messageBody
                ]);
                Log::info("UltraMsg dispatch to {$toPhone}. Status: " . $response->status());
                return $response->successful();
            } catch (\Exception $e) {
                Log::error("UltraMsg Dispatch Error: " . $e->getMessage());
            }
        }

        // 4. Fallback: Log notification payload for dev/testing
        Log::info("WhatsApp/SMS [Simulated Provider={$provider}] to {$toPhone}: {$messageBody}");
        return true;
    }

    public function sendCustomNotification(Request $request)
    {
        if (!$this->canManageMessaging()) {
            return $this->forbidden();
        }
        $request->validate([
            'phone_number' => 'required|string',
            'message' => 'required|string',
        ]);

        $sent = self::sendSmsOrWhatsapp($request->phone_number, $request->message);

        return response()->json([
            'success' => true,
            'message' => $sent ? 'Notification sent successfully' : 'Notification queued/logged',
            'recipient' => $request->phone_number,
        ]);
    }

    /**
     * GET /webhooks/whatsapp — Meta's subscription handshake.
     * Echo hub.challenge only when hub.verify_token matches our configured token.
     */
    public function verifyWebhook(Request $request)
    {
        // PHP turns the "hub.mode" query key into "hub_mode" when parsing the query string.
        $mode = $request->query('hub_mode', $request->query('hub.mode'));
        $token = $request->query('hub_verify_token', $request->query('hub.verify_token'));
        $challenge = $request->query('hub_challenge', $request->query('hub.challenge'));

        $expected = (string) config('services.whatsapp.verify_token');

        if ($mode === 'subscribe' && $expected !== '' && is_string($token) && hash_equals($expected, $token)) {
            return response((string) $challenge, 200)->header('Content-Type', 'text/plain')->header('X-Content-Type-Options', 'nosniff');
        }

        return response('Forbidden', 403)->header('Content-Type', 'text/plain');
    }

    /**
     * POST /webhooks/whatsapp — message/status events from Meta, signed with the App Secret.
     */
    public function handleWebhook(Request $request)
    {
        $secret = (string) config('services.whatsapp.app_secret');

        if ($secret !== '') {
            $signature = (string) $request->header('X-Hub-Signature-256', '');
            $expected = 'sha256=' . hash_hmac('sha256', $request->getContent(), $secret);
            if ($signature === '' || !hash_equals($expected, $signature)) {
                Log::warning('WhatsApp webhook rejected: invalid signature.');
                return response()->json(['status' => 'error', 'message' => 'Invalid signature'], 403);
            }
        } elseif (!app()->environment(['local', 'testing'])) {
            // Unsigned webhooks are only tolerated on local/testing machines.
            Log::warning('WhatsApp webhook rejected: WHATSAPP_APP_SECRET is not configured.');
            return response()->json(['status' => 'error', 'message' => 'Webhook not configured'], 403);
        }

        // Log only identifiers/types, never message bodies or phone numbers.
        $events = [];
        foreach ((array) $request->input('entry', []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = (array) ($change['value'] ?? []);
                foreach ((array) ($value['messages'] ?? []) as $message) {
                    $events[] = ['kind' => 'message', 'id' => $message['id'] ?? null, 'type' => $message['type'] ?? null];
                }
                foreach ((array) ($value['statuses'] ?? []) as $status) {
                    $events[] = ['kind' => 'status', 'id' => $status['id'] ?? null, 'status' => $status['status'] ?? null];
                }
            }
        }
        Log::info('WhatsApp webhook received', ['object' => $request->input('object'), 'events' => array_slice($events, 0, 50)]);

        return response()->json(['status' => 'success', 'message' => 'Webhook received']);
    }
}
