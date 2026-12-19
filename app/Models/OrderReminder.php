<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * A message already sent for an order (see the order_reminders migration).
 * claim() reserves a send atomically through the unique index, so concurrent runs never double-send;
 * release() frees the slot again when the send failed, so the next run retries.
 */
class OrderReminder extends Model
{
    protected $fillable = ['order_id', 'appointment_id', 'parent_id', 'type', 'channel', 'sent_at'];

    protected $casts = ['sent_at' => 'datetime'];

    public static function alreadySent(int $orderId, string $type, string $channel, int $appointmentId = 0): bool
    {
        return static::where('order_id', $orderId)
            ->where('appointment_id', $appointmentId)
            ->where('type', $type)
            ->where('channel', $channel)
            ->exists();
    }

    /** True when this call reserved the send (nobody sent it before). */
    public static function claim(int $orderId, string $type, string $channel, int $shopId, int $appointmentId = 0): bool
    {
        $now = now();

        return DB::table('order_reminders')->insertOrIgnore([
            'order_id' => $orderId,
            'appointment_id' => $appointmentId,
            'parent_id' => $shopId,
            'type' => $type,
            'channel' => $channel,
            'sent_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]) > 0;
    }

    public static function release(int $orderId, string $type, string $channel, int $appointmentId = 0): void
    {
        static::where('order_id', $orderId)
            ->where('appointment_id', $appointmentId)
            ->where('type', $type)
            ->where('channel', $channel)
            ->delete();
    }
}
