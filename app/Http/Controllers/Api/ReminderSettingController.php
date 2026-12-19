<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WhatsAppSender;
use App\Support\CommunicationSettings;
use Illuminate\Http\Request;

/**
 * GET/POST /api/settings/reminders: per-shop reminder and WhatsApp auto-send settings (owner/manager).
 */
class ReminderSettingController extends Controller
{
    public function show()
    {
        return response()->json($this->payload());
    }

    public function update(Request $request)
    {
        $rules = [];
        foreach (CommunicationSettings::BOOLEAN_KEYS as $key) {
            $rules[$key] = 'sometimes|in:on,off,1,0,true,false,yes,no';
        }
        foreach (CommunicationSettings::HOUR_KEYS as $key) {
            $rules[$key] = 'sometimes|integer|min:1|max:168';
        }

        // Booleans from JSON arrive as true/false: turn them into strings the rules accept.
        $input = [];
        foreach ($request->only(array_keys(CommunicationSettings::DEFAULTS)) as $key => $value) {
            $input[$key] = is_bool($value) ? ($value ? 'true' : 'false') : $value;
        }
        validator($input, $rules)->validate();

        CommunicationSettings::save((int) parentId(), $input);

        return response()->json(['message' => 'Reminder settings updated successfully'] + $this->payload());
    }

    private function payload(): array
    {
        $sender = app(WhatsAppSender::class);

        return [
            'success' => true,
            'data' => CommunicationSettings::forApi((int) parentId()),
            'channels' => [
                'push' => true,
                'whatsapp' => $sender->isConfigured(),
                // SMS uses the shop's own Twilio SMS settings (twilio_sid / twilio_token / twilio_from_number).
                'sms' => \App\Services\OrderReminderService::smsConfigured((int) parentId()),
            ],
            'whatsapp_driver' => $sender->driver(),
        ];
    }
}
