<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Server-side WhatsApp sender used by auto-send and reminders.
 *
 * Driver (config services.whatsapp.driver / WHATSAPP_DRIVER):
 *  - none  (default) never sends, isConfigured() is false;
 *  - log   writes the message to the log (development / testing);
 *  - cloud WhatsApp Cloud API (Meta): services.whatsapp.token + services.whatsapp.phone_number_id;
 *  - twilio Twilio WhatsApp: services.twilio.sid + token + whatsapp_from.
 *
 * Cloud API note: free-form text/document messages are only delivered inside the 24h customer service
 * window (after the customer last wrote to the business number). Outside it Meta requires an approved
 * template message, which this sender does not build.
 */
class WhatsAppSender
{
    public function driver(): string
    {
        return strtolower((string) config('services.whatsapp.driver', 'none')) ?: 'none';
    }

    /** True when a real (or log) driver has everything it needs. */
    public function isConfigured(): bool
    {
        switch ($this->driver()) {
            case 'log':
                return true;
            case 'cloud':
                return filled(config('services.whatsapp.token')) && filled(config('services.whatsapp.phone_number_id'));
            case 'twilio':
                return filled(config('services.twilio.sid')) && filled(config('services.twilio.token'))
                    && filled(config('services.twilio.whatsapp_from'));
            default:
                return false;
        }
    }

    /**
     * Sends $text to $phone, attaching the PDF at $documentUrl when given.
     * Returns true on success; never throws (failures are logged).
     */
    public function send(string $phone, string $text, ?string $documentUrl = null, ?string $filename = null): bool
    {
        $to = ShopDocuments::normalizePhone($phone);
        if (!$to || !$this->isConfigured()) {
            return false;
        }

        try {
            switch ($this->driver()) {
                case 'log':
                    Log::info('WhatsApp [log driver] to ' . $to . ': ' . $text . ($documentUrl ? ' [document: ' . $documentUrl . ']' : ''));
                    return true;
                case 'cloud':
                    return $this->sendCloud($to, $text, $documentUrl, $filename);
                case 'twilio':
                    return $this->sendTwilio($to, $text, $documentUrl);
            }
        } catch (\Throwable $e) {
            Log::error('WhatsApp send failed (' . $this->driver() . '): ' . $e->getMessage());
        }

        return false;
    }

    private function sendCloud(string $to, string $text, ?string $documentUrl, ?string $filename): bool
    {
        $url = sprintf(
            'https://graph.facebook.com/%s/%s/messages',
            config('services.whatsapp.graph_version', 'v19.0'),
            config('services.whatsapp.phone_number_id')
        );
        $http = Http::withToken((string) config('services.whatsapp.token'))->timeout(15);

        // Document captions are limited to 1024 characters: longer texts go as a separate message first.
        $caption = $text;
        if ($documentUrl === null || mb_strlen($text) > 1000) {
            $response = $http->post($url, [
                'messaging_product' => 'whatsapp',
                'to' => $to,
                'type' => 'text',
                'text' => ['preview_url' => true, 'body' => mb_substr($text, 0, 4096)],
            ]);
            if (!$response->successful()) {
                Log::warning('WhatsApp Cloud text send failed: ' . $response->status() . ' ' . $response->body());
                return false;
            }
            if ($documentUrl === null) {
                return true;
            }
            $caption = null;
        }

        $document = ['link' => $documentUrl, 'filename' => $filename ?: 'document.pdf'];
        if ($caption !== null) {
            $document['caption'] = $caption;
        }

        $response = $http->post($url, [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'document',
            'document' => $document,
        ]);
        if (!$response->successful()) {
            Log::warning('WhatsApp Cloud document send failed: ' . $response->status() . ' ' . $response->body());
            return false;
        }

        return true;
    }

    private function sendTwilio(string $to, string $text, ?string $documentUrl): bool
    {
        $sid = (string) config('services.twilio.sid');
        $from = (string) config('services.twilio.whatsapp_from');
        $from = str_starts_with($from, 'whatsapp:') ? $from : 'whatsapp:' . (str_starts_with($from, '+') ? $from : '+' . ltrim($from, '+'));

        $payload = [
            'From' => $from,
            'To' => 'whatsapp:+' . $to,
            'Body' => mb_substr($text, 0, 1600),
        ];
        if ($documentUrl) {
            $payload['MediaUrl'] = $documentUrl;
        }

        $response = Http::withBasicAuth($sid, (string) config('services.twilio.token'))
            ->asForm()
            ->timeout(15)
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", $payload);

        if (!$response->successful()) {
            Log::warning('Twilio WhatsApp send failed: ' . $response->status() . ' ' . $response->body());
            return false;
        }

        return true;
    }
}
