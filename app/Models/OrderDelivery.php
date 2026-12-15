<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderDelivery extends Model
{
    public const DELIVERED = 'ENTREGADO';
    public const REJECTED = 'RECHAZADO';
    public const NOT_DELIVERED = 'NO_ENTREGADO';

    protected $fillable = [
        'order_id', 'company_id', 'delivery_status', 'payment_status',
        'amount_received', 'observation', 'updated_by',
    ];

    protected $casts = ['amount_received' => 'decimal:2'];

    public function events()
    {
        return $this->hasMany(OrderDeliveryEvent::class)->latest('id');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
