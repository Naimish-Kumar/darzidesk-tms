<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use App\Traits\ParentIdTrait;

class Order extends Model
{
    protected static function booted()
    {
        // Keep the shop global scope + parent_id defaulting from ParentIdTrait.
        static::bootedParentId();

        static::creating(function (Order $order) {
            if (empty($order->tracking_token)) {
                $order->tracking_token = (string) \Illuminate\Support\Str::uuid();
            }
        });
    }

    /** Returns the public tracking token, creating and saving one for legacy orders that lack it. */
    public function ensureTrackingToken(): string
    {
        if (empty($this->tracking_token)) {
            $this->tracking_token = (string) \Illuminate\Support\Str::uuid();
            $this->saveQuietly();
        }

        return $this->tracking_token;
    }

    use HasFactory;
    use ParentIdTrait {
        booted as protected bootedParentId;
    }
    use \App\Traits\HasMedia;

    protected $fillable = [
        'order_id',
        'tracking_token',
        'customer_id',
        'order_date',
        'deadline_date',
        'quantity',
        'febric',
        'febric_color',
        'gender',
        'responsible',
        'cloth_type',
        'status',
        'notes',
        'measurement',
        'production_stage_id',
        'parent_id',
    ];
    
    protected $casts = [
        'measurement' => 'array',
    ];


    public static $status = [
        'pending' => 'Pending',
        'in_progress' => 'In Progress',
        'completed' => 'Complete',
        'ready_for_delivery' => 'Ready for Delivery',
        'delivered' => 'Delivered',
        'on_hold' => 'On Hold',
        'cancelled' => 'Cancelled',
    ];

    public function customers()
    {
        return $this->hasOne('App\Models\User', 'id', 'customer_id');
    }

    /** Singular alias used by the API, kanban and reports. */
    public function customer()
    {
        return $this->customers();
    }

    public function users()
    {
        return $this->hasOne('App\Models\User', 'id', 'responsible');
    }

    /** Singular alias used by the API, kanban and reports. */
    public function clothType()
    {
        return $this->clothTypes();
    }
    public function clothTypes()
    {
        return $this->hasOne('App\Models\ClothType', 'id', 'cloth_type');
    }

    public function invoices()
    {
        return $this->hasOne(Invoice::class, 'id', 'invoice');
    }

    /**
     * The linked invoice regardless of the current user's shop scope (customer portal orders can
     * belong to other shops). Eager-load as `billingInvoice.items` for list amounts without N+1.
     */
    public function billingInvoice()
    {
        return $this->hasOne(Invoice::class, 'id', 'invoice')->withoutGlobalScopes();
    }

    public function productionStage()
    {
        return $this->belongsTo(ProductionStage::class, 'production_stage_id');
    }

    public function assignments()
    {
        return $this->hasMany(ProductionAssignment::class, 'order_id');
    }

    public function materialUsages()
    {
        return $this->hasMany(OrderMaterialUsage::class, 'order_id');
    }

}
