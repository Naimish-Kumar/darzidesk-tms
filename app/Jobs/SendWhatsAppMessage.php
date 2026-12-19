<?php

namespace App\Jobs;

use App\Models\OrderReminder;
use App\Services\WhatsAppSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Sends one WhatsApp message (optionally with a PDF link) through App\Services\WhatsAppSender.
 * Never throws: with the sync queue it runs inside the web request, which must not fail because of it.
 * When $orderId/$reminderType are set, the send was reserved in order_reminders beforehand and is
 * released again on failure so a later event or run can retry.
 */
class SendWhatsAppMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 1;

    public function __construct(
        public int $shopId,
        public string $phone,
        public string $text,
        public ?string $documentUrl = null,
        public ?string $filename = null,
        public int $orderId = 0,
        public ?string $reminderType = null,
        public int $appointmentId = 0
    ) {
    }

    public function handle(WhatsAppSender $sender): void
    {
        $sent = false;
        try {
            $sent = $sender->send($this->phone, $this->text, $this->documentUrl, $this->filename);
        } catch (\Throwable $e) {
            Log::error('WhatsApp auto-send job failed: ' . $e->getMessage());
        }

        if (!$sent) {
            Log::warning('WhatsApp auto-send not delivered', [
                'shop_id' => $this->shopId,
                'order_id' => $this->orderId,
                'type' => $this->reminderType,
            ]);
            if ($this->orderId > 0 && $this->reminderType) {
                try {
                    OrderReminder::release($this->orderId, $this->reminderType, 'whatsapp', $this->appointmentId);
                } catch (\Throwable $e) {
                    Log::error('Could not release WhatsApp reminder slot: ' . $e->getMessage());
                }
            }
        }
    }
}
