<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderDeliveryEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'delivery_status', 'payment_status', 'amount_received', 'observation', 'user_id',
    ];

    protected $casts = ['amount_received' => 'decimal:2', 'created_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
