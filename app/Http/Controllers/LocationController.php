<?php

namespace App\Http\Controllers;

use App\Events\CourierLocationUpdated;
use App\Models\Delivery;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

class LocationController extends Controller
{
    /**
     * POST /courier/location/update
     * Courier sends their current GPS coordinates.
     * After persisting, broadcasts to private-order.{id} channel.
     */
    public function updateCourierLocation(Request $request)
    {
        $user = Auth::user();

        $key = 'courier-location:' . $user->id;
        if (RateLimiter::tooManyAttempts($key, 30)) {
            return response()->json(['error' => 'Too many requests'], 429);
        }
        RateLimiter::hit($key, 60);

        $validated = $request->validate([
            'latitude'    => 'required|numeric|between:-90,90',
            'longitude'   => 'required|numeric|between:-180,180',
            'delivery_id' => 'required|integer|exists:deliveries,id',
        ]);

        $delivery = Delivery::with('order')->findOrFail($validated['delivery_id']);

        if ($delivery->courier_id !== $user->id) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $delivery->update([
            'current_lat' => $validated['latitude'],
            'current_lng' => $validated['longitude'],
        ]);

        // Broadcast real-time update over WebSocket
        broadcast(new CourierLocationUpdated(
            order_id:   $delivery->order_id,
            courier_id: $user->id,
            latitude:   (float) $validated['latitude'],
            longitude:  (float) $validated['longitude'],
        ))->toOthers();

        return response()->json(['ok' => true]);
    }

    /**
     * GET /courier/location/{order_id}
     * Fallback polling for customers without WebSocket support.
     */
    public function getCourierLocation(Request $request, $orderId)
    {
        $order = Order::with('deliveries')->findOrFail($orderId);

        $delivery = $order->deliveries->where('status', '!=', 'selesai')->first()
            ?? $order->deliveries->sortByDesc('updated_at')->first();

        if (!$delivery) {
            return response()->json(['error' => 'No delivery found'], 404);
        }

        return response()->json([
            'delivery_id' => $delivery->id,
            'latitude'    => $delivery->current_lat,
            'longitude'   => $delivery->current_lng,
            'status'      => $delivery->status,
            'type'        => $delivery->type,
            'updated_at'  => $delivery->updated_at?->toIso8601String(),
        ]);
    }

    /**
     * GET /address/{id}
     */
    public function getAddress($id)
    {
        $address = Auth::user()->addresses()->findOrFail($id);

        return response()->json([
            'id'        => $address->id,
            'label'     => $address->label,
            'address'   => $address->address,
            'latitude'  => $address->latitude,
            'longitude' => $address->longitude,
        ]);
    }
}
