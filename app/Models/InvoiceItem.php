<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InvoiceItem extends Model
{
    use HasFactory;
    protected $fillable=[
        'invoice_id',
        'cloth_type_id',
        'quantity',
        'amount',
        'tax',
        'note',
        'parent_id',
        'hsn_sac',
    ];

    protected static function booted()
    {
        // GST: snapshot HSN/SAC + rate on the line and refresh the invoice's CGST/SGST/IGST split.
        // Both are no-ops for shops without a GSTIN.
        static::saving(function (InvoiceItem $item) {
            if (empty($item->parent_id) && !empty($item->invoice_id)) {
                $item->parent_id = (int) Invoice::withoutGlobalScopes()->where('id', $item->invoice_id)->value('parent_id');
            }
            \App\Services\GstCalculator::fillItemSnapshot($item);
        });
        static::saved(function (InvoiceItem $item) {
            \App\Services\GstCalculator::applyToInvoice((int) $item->invoice_id);
        });
        static::deleted(function (InvoiceItem $item) {
            \App\Services\GstCalculator::applyToInvoice((int) $item->invoice_id);
        });
    }

    public function clothTypes()
    {
        return $this->hasOne('App\Models\ClothType', 'id', 'cloth_type_id');
    }
}
