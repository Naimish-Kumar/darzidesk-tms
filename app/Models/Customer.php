<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use HasFactory;
    protected $fillable=[
        'user_id',
        'customer_id',
        'city',
        'address',
        'notes',
        'body_shape',
        'posture_notes',
        'fitting_photo',
        'parent_id',
        'gstin',
        'state_code',
    ];


}
