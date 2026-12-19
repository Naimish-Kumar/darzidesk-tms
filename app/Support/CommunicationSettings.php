<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Per-shop settings for WhatsApp auto-send and order reminders (rows in the key/value settings table).
 */
class CommunicationSettings
{
    /** Keys and their defaults. On/off values are stored as "on"/"off" like the other shop settings. */
    public const DEFAULTS = [
        // Automatic WhatsApp messages to the customer (needs WHATSAPP_DRIVER configured on the server).
        'whatsapp_auto_send' => 'off',
        'whatsapp_auto_order_confirmed' => 'on',
        'whatsapp_auto_order_ready' => 'on',
        'whatsapp_auto_payment_received' => 'on',
        // Scheduled reminders (reminders:send, hourly).
        'reminders_enabled' => 'on',
        'trial_reminder_hours' => '24',
        'delivery_reminder_hours' => '24',
        'overdue_alert' => 'on',
        'reminder_channel_push' => 'on',
        'reminder_channel_whatsapp' => 'off',
        'reminder_channel_sms' => 'off',
    ];

    public const BOOLEAN_KEYS = [
        'whatsapp_auto_send', 'whatsapp_auto_order_confirmed', 'whatsapp_auto_order_ready',
        'whatsapp_auto_payment_received', 'reminders_enabled', 'overdue_alert',
        'reminder_channel_push', 'reminder_channel_whatsapp', 'reminder_channel_sms',
    ];

    public const HOUR_KEYS = ['trial_reminder_hours', 'delivery_reminder_hours'];

    /** Raw values for a shop, defaults filled in. */
    public static function get(int $shopId): array
    {
        $settings = settingsById($shopId);
        $values = [];
        foreach (self::DEFAULTS as $key => $default) {
            $value = $settings[$key] ?? null;
            $values[$key] = ($value === null || $value === '') ? $default : (string) $value;
        }

        return $values;
    }

    public static function enabled(int $shopId, string $key): bool
    {
        return self::isOn(self::get($shopId)[$key] ?? 'off');
    }

    public static function hours(int $shopId, string $key): int
    {
        $value = (int) (self::get($shopId)[$key] ?? self::DEFAULTS[$key] ?? 24);

        return max(1, min(168, $value));
    }

    public static function isOn($value): bool
    {
        return in_array(strtolower(trim((string) $value)), ['on', '1', 'true', 'yes'], true);
    }

    /** JSON shape for the app: booleans as booleans, hours as integers. */
    public static function forApi(int $shopId): array
    {
        $values = self::get($shopId);
        $out = [];
        foreach ($values as $key => $value) {
            if (in_array($key, self::BOOLEAN_KEYS, true)) {
                $out[$key] = self::isOn($value);
            } elseif (in_array($key, self::HOUR_KEYS, true)) {
                $out[$key] = (int) $value;
            } else {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /** Saves the given keys (unknown keys are ignored). */
    public static function save(int $shopId, array $input): void
    {
        foreach ($input as $key => $value) {
            if (!array_key_exists($key, self::DEFAULTS)) {
                continue;
            }
            if (in_array($key, self::BOOLEAN_KEYS, true)) {
                $value = (is_bool($value) ? $value : self::isOn($value)) ? 'on' : 'off';
            } else {
                $value = (string) max(1, min(168, (int) $value));
            }
            Setting::updateOrCreate(['name' => $key, 'parent_id' => $shopId], ['value' => $value]);
        }

        clearSettingsCache($shopId);
    }
}
