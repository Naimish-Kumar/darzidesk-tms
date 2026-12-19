<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Per-shop collection settings: UPI id/payee name and the shop's own Razorpay keys.
 * Secrets are encrypted at rest (Crypt via the "encrypted" cast) and hidden from serialization.
 */
class ShopPaymentSetting extends Model
{
    protected $table = 'shop_payment_settings';

    protected $fillable = [
        'parent_id',
        'upi_id',
        'upi_payee_name',
        'razorpay_key_id',
        'razorpay_key_secret',
        'razorpay_webhook_secret',
    ];

    protected $casts = [
        'razorpay_key_secret' => 'encrypted',
        'razorpay_webhook_secret' => 'encrypted',
    ];

    protected $hidden = [
        'razorpay_key_secret',
        'razorpay_webhook_secret',
    ];

    /** Settings row of a shop (unsaved, empty instance when the shop has none yet). */
    public static function forShop(int $shopId): self
    {
        return static::where('parent_id', $shopId)->first() ?? new static(['parent_id' => $shopId]);
    }

    public function hasUpi(): bool
    {
        return !empty($this->upi_id);
    }

    public function hasRazorpay(): bool
    {
        return !empty($this->razorpay_key_id) && !empty($this->razorpay_key_secret);
    }

    /** "rzp_live_abcd…" style masking: first 4 and last 4 characters only. */
    public static function mask(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $len = strlen($value);
        if ($len <= 8) {
            return str_repeat('•', $len);
        }

        return substr($value, 0, 4) . str_repeat('•', max(4, $len - 8)) . substr($value, -4);
    }
}
