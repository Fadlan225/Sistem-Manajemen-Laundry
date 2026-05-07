<?php

namespace App\Http\Controllers\Kurir;

use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\Notification;
use App\Models\OrderItem;

class KurirDashboardController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->input('tab', 'belum-selesai');
        $search = $request->input('search', '');
        $dateFilter = $request->input('date', '');

        $courierId = auth()->id();

        // Base query for tasks assigned to this courier
        $query = Delivery::with(['order.user', 'order.orderItems', 'order.service'])
            ->where('courier_id', $courierId);

        if ($dateFilter) {
            $query->whereDate('created_at', $dateFilter);
        }

        if ($search) {
            $isInvoiceSearch = stripos($search, 'INV-') !== false;

            $query->where(function ($q) use ($search, $isInvoiceSearch) {
                // Search by customer name
                $q->whereHas('order.user', fn($u) => $u->where('name', 'like', "%{$search}%"))
                  // Search by phone
                  ->orWhereHas('order.user', fn($u) => $u->where('phone', 'like', "%{$search}%"))
                  // Search by order ID
                  ->orWhereHas('order', fn($o) => $o->where('id', 'like', "%{$search}%"));

                if ($isInvoiceSearch) {
                    $parts = explode('-', $search);
                    $orderId = (int) end($parts);
                    if ($orderId > 0) {
                        $q->orWhereHas('order', fn($o) => $o->where('id', $orderId));
                    }
                }
            });
        }

        // Setup stats for tabs
        $stats = [
            'semua' => Delivery::where('courier_id', $courierId)->count(),
            'belum_selesai' => Delivery::where('courier_id', $courierId)->where('status', '!=', 'selesai')->count(),
            'sudah_dijemput' => Delivery::where('courier_id', $courierId)->where('status', 'selesai')->where('type', 'pickup')->count(),
            'sudah_diantar' => Delivery::where('courier_id', $courierId)->where('status', 'selesai')->where('type', 'delivery')->count(),
        ];
        
        $today = Carbon::today();
        $stats['hari_ini'] = Delivery::where('courier_id', $courierId)->whereDate('created_at', $today)->count();
        $stats['kemarin'] = Delivery::where('courier_id', $courierId)->whereDate('created_at', Carbon::yesterday())->count();
        $stats['selesai_hari_ini'] = Delivery::where('courier_id', $courierId)->where('status', 'selesai')->whereDate('updated_at', $today)->count();
        $stats['sisa'] = Delivery::where('courier_id', $courierId)->where('status', '!=', 'selesai')->whereDate('created_at', '<=', $today)->count();

        // Apply Tab Filter
        if ($tab === 'belum-selesai') {
            $query->where('status', '!=', 'selesai');
        } elseif ($tab === 'sudah-dijemput') {
            $query->where('type', 'pickup')->where('status', 'selesai');
        } elseif ($tab === 'sudah-diantar') {
            $query->where('type', 'delivery')->where('status', 'selesai');
        } // 'semua' shows all

        // Sort by created
        $query->orderBy('created_at', 'asc');

        $deliveries = $query->paginate(10)->withQueryString()->through(function ($d) {
            $isKg = $d->order->service && stripos($d->order->service->unit, 'kg') !== false;
            return [
                'id' => $d->id,
                'order_id' => str_pad($d->order_id, 5, '0', STR_PAD_LEFT),
                'invoice' => 'INV-' . $d->order->created_at->format('Ymd') . '-' . str_pad($d->order_id, 4, '0', STR_PAD_LEFT),
                'name' => $d->order->user->name ?? 'Pelanggan',
                'phone' => $d->order->user->phone ?? '-',
                'address' => $d->type === 'delivery' ? ($d->order->delivery_address ?? $d->order->pickup_address ?? '-') : ($d->order->pickup_address ?? '-'),
                'type' => $d->type,
                'status' => $d->status,
                'time' => $d->scheduled_at ? $d->scheduled_at->format('d M, H:i') : $d->created_at->format('d M, H:i'),
                'notes' => $d->notes ?? '',
                'service_name' => $d->order->service->name ?? '-',
                'isKg' => $isKg,
                'order_db_id' => $d->order_id,
                'lat' => (float) ($d->order->user?->addresses()->where('is_default', true)->first()?->latitude),
                'lng' => (float) ($d->order->user?->addresses()->where('is_default', true)->first()?->longitude),
            ];
        });

        return Inertia::render('dashboard/kurir/kurir', [
            'deliveries' => $deliveries,
            'stats' => $stats,
            'filters' => [
                'tab' => $tab,
                'search' => $search,
                'date' => $dateFilter,
            ]
        ]);
    }

    public function markAsCompleted(Request $request, Delivery $delivery)
    {
        // Pastikan task ini benar milik kurir login
        if ($delivery->courier_id !== auth()->id()) {
            abort(403);
        }

        $payload = ['status' => 'selesai'];

        $isKg = false;
        if ($delivery->order && $delivery->order->service) {
            $isKg = stripos($delivery->order->service->unit, 'kg') !== false;
        }

        // Jika ini pickup dan layanan kiloan, wajib ada kg
        if ($delivery->type === 'pickup' && $isKg) {
            $request->validate([
                'kg' => 'required|numeric|min:0.5',
                'notes' => 'nullable|string|max:1000',
                'proof_image' => 'nullable|image|max:2048'
            ]);

            if ($request->filled('notes')) {
                $payload['notes'] = $request->notes;
            }

            if ($request->hasFile('proof_image')) {
                $path = $request->file('proof_image')->store('deliveries', 'public');
                $payload['proof_image'] = $path;
            }

            if ($delivery->order) {
                // Calculate delivery fee by subtracting current items total from current total_price
                $currentServicePrice = (float) $delivery->order->orderItems->sum(fn($i) => $i->price * $i->qty);
                $deliveryFee = (float) $delivery->order->total_price - $currentServicePrice;
                
                $orderItem = OrderItem::updateOrCreate(
                    ['order_id' => $delivery->order_id],
                    [
                        'service_id' => $delivery->order->service_id,
                        'qty' => $request->kg,
                        'actual_weight' => $request->kg,
                        'price' => $delivery->order->service?->price ?? 0,
                        'item_name' => $delivery->order->service?->name ?? 'Laundry Item'
                    ]
                );

                if ($orderItem) {
                    // Recalculate price with extras and discount
                    $basePrice = $orderItem->price;
                    $discount = $orderItem->discount_amount ?? 0;
                    $extrasPrice = 0;
                    foreach ($orderItem->extras as $extra) {
                        $extrasPrice += $extra->price;
                    }
                    
                    $unitPrice = $basePrice + $extrasPrice - $discount;
                    $newTotal = $deliveryFee + ($request->kg * $unitPrice);
                    
                    $delivery->order->update([
                        'total_price' => $newTotal
                    ]);

                    // Clear snap_token to force regeneration with new price
                    $delivery->order->payments()->update(['snap_token' => null]);
                }
            }
        } else {
            // Untuk penjemputan tanpa 'kg' atau untuk delivery
            $request->validate([
                'notes' => 'nullable|string|max:1000',
                'proof_image' => 'nullable|image|max:2048'
            ]);

            if ($request->filled('notes')) {
                $payload['notes'] = $request->notes;
            }

            if ($request->hasFile('proof_image')) {
                $path = $request->file('proof_image')->store('deliveries', 'public');
                $payload['proof_image'] = $path;
            }
        }

        // Tandai selesai
        $delivery->update($payload);

        // Update status Order Parent
        if ($delivery->order) {
            if ($delivery->type === 'pickup') {
                if (in_array($delivery->order->status, ['dibuat', 'dijemput'])) {
                    $delivery->order->update([
                        'status' => 'diproses'
                    ]);
                }
            } else if ($delivery->type === 'delivery') {
                // Delivery is finished
                if (in_array($delivery->order->status, ['diproses', 'selesai', 'diantar'])) {
                    // Update ke order 'diterima' karena sudah sampai ke tangan pelanggan
                    $delivery->order->update([
                        'status' => 'diterima'
                    ]);

                    Notification::create([
                        'user_id'     => $delivery->order->user_id,
                        'type'        => 'delivery',
                        'title'       => 'Pesanan Telah Tiba',
                        'description' => "Pesanan #INV-" . $delivery->order->created_at->format('Ymd') . "-" . str_pad($delivery->order_id, 4, '0', STR_PAD_LEFT) . " telah berhasil diantarkan ke lokasi Anda.",
                        'metadata'    => ['order_id' => $delivery->order_id]
                    ]);
                }
            }

            // Pickup notification
            if ($delivery->type === 'pickup' && $delivery->order->status === 'diproses') {
                Notification::create([
                    'user_id'     => $delivery->order->user_id,
                    'type'        => 'order',
                    'title'       => 'Penjemputan Berhasil',
                    'description' => "Cucian Anda untuk pesanan #INV-" . $delivery->order->created_at->format('Ymd') . "-" . str_pad($delivery->order_id, 4, '0', STR_PAD_LEFT) . " telah dijemput kurir.",
                    'metadata'    => ['order_id' => $delivery->order_id]
                ]);
            }
        }

        return back()->with('success', 'Tugas berhasil diselesaikan.');
    }

    public function detail(Request $request, $id)
    {
        $order = Order::with(['service', 'orderItems', 'payments', 'deliveries', 'user'])
            ->findOrFail($id);

        $payment       = $order->payments->first();
        $paymentStatus = $payment && $payment->status === 'paid' ? 'PAID' : 'UNPAID';
        $methodLabel   = ['cash' => 'Tunai', 'transfer' => 'Transfer Bank', 'e-wallet' => 'E-Wallet / QRIS'];

        $isKg          = in_array(strtolower($order->service->unit ?? '/kg'), ['/kg', 'kg']);
        $qty           = $order->orderItems->sum('qty');
        $servicePrice  = (float) $order->orderItems->sum(fn($i) => $i->price * $i->qty);
        $fee           = (float) $order->total_price - $servicePrice;

        $hasPickup   = $order->deliveries->where('type', 'pickup')->isNotEmpty();
        $hasDelivery = $order->deliveries->where('type', 'delivery')->isNotEmpty();

        $isCalculated = $qty > 0;
        
        $estimatedRangeText = null;
        if ($isKg && !$isCalculated) {
            $firstItem = $order->orderItems->first();
            if ($firstItem && str_contains($firstItem->item_name, 'Estimasi Berat:')) {
                $part = explode('Estimasi Berat: ', $firstItem->item_name)[1] ?? '';
                $estimatedRangeText = trim(explode(' - ', $part)[0] ?? '');
            }
        }
        
        $statusMap = [
            'pending'  => 'Diterima',
            'diproses' => 'Dicuci',
            'selesai'  => 'Selesai',
            'diantar'  => 'Diantar',
        ];

        return Inertia::render('dashboard/kurir/detail', [
            'auth'  => ['user' => $request->user()],
            'order' => [
                'id'            => 'ORD-' . $order->id,
                'dbId'          => $order->id,
                'customerName'  => $order->user->name ?? 'Pelanggan anonim',
                'customerPhone' => $order->user->phone ?? '-',
                'service'       => $order->orderItems->first()?->item_name ?? $order->service->name ?? '-',
                'service_price' => (float) ($order->orderItems->first()?->price ?? $order->service->price ?? 0),
                'unit'          => $order->service->unit ?? '/kg',
                'isKg'          => $isKg,
                'items_qty'     => $qty,
                'price'         => $servicePrice,
                'fee'           => max($fee, 0),
                'total'         => (float) $order->total_price,
                'date'          => $order->created_at->translatedFormat('d M Y, H:i'),
                'status'        => $statusMap[$order->status] ?? 'Diterima',
                'dbStatus'      => $order->status,
                'hasPickup'     => $hasPickup,
                'hasDelivery'   => $hasDelivery,
                'isCalculated'  => $isCalculated,
                'paymentStatus' => $paymentStatus,
                'paymentMethodRaw' => $payment ? $payment->method : 'cash',
                'paymentMethod' => $methodLabel[$payment?->method ?? 'transfer'] ?? 'Transfer Bank',
                'invoice'       => 'INV-' . $order->created_at->format('Ymd') . '-' . str_pad($order->id, 4, '0', STR_PAD_LEFT),
                'pickup_address' => $order->pickup_address,
                'laundry_notes'  => $order->notes,
                'courier_notes'  => $order->deliveries->where('type', 'pickup')->first()?->notes,
                'pickup_timestamp' => $order->deliveries->where('type', 'pickup')->first()?->scheduled_at,
                'pickup_date_text' => $order->deliveries->where('type', 'pickup')->first()?->scheduled_at ? \Carbon\Carbon::parse($order->deliveries->where('type', 'pickup')->first()->scheduled_at)->translatedFormat('l, d F Y - H:i') : null,
                'estimated_weight' => $estimatedRangeText,
                // ── Map / Route fields ──────────────────────────────────────
                'active_delivery_id' => (function () use ($order) {
                    $d = $order->deliveries->where('status', '!=', 'selesai')->first()
                        ?? $order->deliveries->sortByDesc('updated_at')->first();
                    return $d?->id;
                })(),
                'courier_lat' => (function () use ($order) {
                    $d = $order->deliveries->where('status', '!=', 'selesai')->first()
                        ?? $order->deliveries->sortByDesc('updated_at')->first();
                    return $d?->current_lat ? (float) $d->current_lat : null;
                })(),
                'courier_lng' => (function () use ($order) {
                    $d = $order->deliveries->where('status', '!=', 'selesai')->first()
                        ?? $order->deliveries->sortByDesc('updated_at')->first();
                    return $d?->current_lng ? (float) $d->current_lng : null;
                })(),
                'customer_lat' => (function () use ($order) {
                    return $order->user?->addresses()
                        ->where('is_default', true)
                        ->first()?->latitude
                        ? (float) $order->user->addresses()->where('is_default', true)->first()->latitude
                        : null;
                })(),
                'customer_lng' => (function () use ($order) {
                    return $order->user?->addresses()
                        ->where('is_default', true)
                        ->first()?->longitude
                        ? (float) $order->user->addresses()->where('is_default', true)->first()->longitude
                        : null;
                })(),
            ],
        ]);
    }

    public function riwayat(Request $request)
    {
        $search = $request->input('search', '');
        $dateFilter = $request->input('date', '');
        $courierId = auth()->id();

        $query = Delivery::with(['order.user', 'order.orderItems', 'order.service'])
            ->where('courier_id', $courierId)
            ->where('status', 'selesai');

        if ($dateFilter) {
            $query->whereDate('updated_at', $dateFilter);
        }

        if ($search) {
            $isInvoiceSearch = stripos($search, 'INV-') !== false;
            $query->where(function ($q) use ($search, $isInvoiceSearch) {
                $q->whereHas('order.user', fn($u) => $u->where('name', 'like', "%{$search}%"))
                  ->orWhereHas('order.user', fn($u) => $u->where('phone', 'like', "%{$search}%"))
                  ->orWhereHas('order', fn($o) => $o->where('id', 'like', "%{$search}%"));
                if ($isInvoiceSearch) {
                    $parts = explode('-', $search);
                    $orderId = (int) end($parts);
                    if ($orderId > 0) {
                        $q->orWhereHas('order', fn($o) => $o->where('id', $orderId));
                    }
                }
            });
        }

        $query->orderBy('updated_at', 'desc');

        $deliveries = $query->paginate(15)->withQueryString()->through(function ($d) {
            return [
                'id' => $d->id,
                'invoice' => 'INV-' . $d->order->created_at->format('Ymd') . '-' . str_pad($d->order_id, 4, '0', STR_PAD_LEFT),
                'name' => $d->order->user->name ?? 'Pelanggan',
                'address' => $d->type === 'delivery' ? ($d->order->delivery_address ?? $d->order->pickup_address ?? '-') : ($d->order->pickup_address ?? '-'),
                'type' => $d->type,
                'completed_at' => $d->updated_at->translatedFormat('d M Y, H:i'),
                'service_name' => $d->order->service->name ?? '-',
                'order_db_id' => $d->order_id,
                'notes' => $d->notes ?? '-',
                'proof_image' => $d->proof_image ? asset('storage/' . $d->proof_image) : null,
            ];
        });

        $stats = [
            'total' => Delivery::where('courier_id', $courierId)->where('status', 'selesai')->count(),
            'pickup' => Delivery::where('courier_id', $courierId)->where('status', 'selesai')->where('type', 'pickup')->count(),
            'delivery' => Delivery::where('courier_id', $courierId)->where('status', 'selesai')->where('type', 'delivery')->count(),
        ];

        return Inertia::render('dashboard/kurir/riwayat', [
            'deliveries' => $deliveries,
            'stats' => $stats,
            'filters' => [
                'search' => $search,
                'date' => $dateFilter,
            ]
        ]);
    }
}
