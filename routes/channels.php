<?php

use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
| Authorize private channel: private-order.{orderId}
| The authenticated user must own the order OR be its assigned courier.
*/

Broadcast::channel('order.{orderId}', function ($user, $orderId) {
    $order = \App\Models\Order::with('deliveries')->find($orderId);

    if (!$order) return false;

    // Customer who owns the order
    if ($order->user_id === $user->id) return true;

    // Assigned courier on any delivery for this order
    return $order->deliveries->contains('courier_id', $user->id);
});
