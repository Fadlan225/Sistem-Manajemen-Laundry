<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = [
        'user_id',
        'service_id',
        'status',
        'total_price',
        'pickup_address',
        'delivery_address',
        'notes',
        'operator_id',
        'customer_name',
        'customer_phone',
        'cancel_reason',
        // map fields
        'branch_id',
        'distance_metres',
        'ongkir',
        'pickup_lat',
        'pickup_lng',
    ];

    protected $casts = [
        'distance_metres' => 'float',
        'ongkir'          => 'integer',
        'pickup_lat'      => 'float',
        'pickup_lng'      => 'float',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function deliveries()
    {
        return $this->hasMany(Delivery::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function review()
    {
        return $this->hasOne(Review::class);
    }

    public function operator()
    {
        return $this->belongsTo(User::class, 'operator_id');
    }
}
