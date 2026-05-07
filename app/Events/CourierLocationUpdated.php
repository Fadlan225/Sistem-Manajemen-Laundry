<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CourierLocationUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public int   $order_id,
        public int   $courier_id,
        public float $latitude,
        public float $longitude,
    ) {}

    /**
     * Broadcast on private-order.{order_id}
     * Customer subscribes: Echo.private(`order.${orderId}`)
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('order.' . $this->order_id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'CourierLocationUpdated';
    }

    public function broadcastWith(): array
    {
        return [
            'order_id'   => $this->order_id,
            'courier_id' => $this->courier_id,
            'latitude'   => $this->latitude,
            'longitude'  => $this->longitude,
        ];
    }
}
