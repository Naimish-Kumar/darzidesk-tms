<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Appointment extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'order_id',
        'appointment_date',
        'appointment_time',
        'type',
        'status',
        'notes',
        'parent_id',
        'tailor_id',
        'service_type',
    ];

    /** customer_id holds users.id (see 2026_12_18_100100 migration). */
    public function customer()
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function tailor()
    {
        return $this->belongsTo(User::class, 'tailor_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}
