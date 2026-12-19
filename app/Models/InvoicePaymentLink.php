<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A hosted payment link (Razorpay Payment Link) created for an invoice's amount due. */
class InvoicePaymentLink extends Model
{
    protected $fillable = [
        'invoice_id',
        'parent_id',
        'provider',
        'provider_link_id',
        'reference_id',
        'short_url',
        'amount',
        'currency',
        'status',
        'provider_payment_id',
        'amount_paid',
        'paid_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class, 'invoice_id')->withoutGlobalScopes();
    }
}
