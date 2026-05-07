<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use Inertia\Inertia;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Delivery;
use App\Models\Service;
use App\Models\Review;
use Midtrans\Config as MidtransConfig;
use Midtrans\Snap;
use App\Models\Notification;

class CustomerDashboardController extends Controller
{

    public function aktivitas(Request $request)
    {
        $user = $request->user();
        $dateFilter = $request->query('date', 'semua');

        $query = $user->orders()->with(['service', 'orderItems', 'payments', 'review'])->where('status', '!=', 'cart')->latest();

        // Apply date filter
        if ($dateFilter === 'hari_ini') {
            $query->whereDate('created_at', today());
        } elseif ($dateFilter === 'minggu_ini') {
            $query->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]);
        } elseif ($dateFilter === 'bulan_ini') {
            $query->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year);
        }

        $orders = $query->get()->map(function ($order) {
            $qty = $order->orderItems->sum('qty');
            $isCalculated = $qty > 0;
            $paymentStatus = $order->payments->first()?->status ?? 'UNPAID';

            $invoice = 'INV-' . $order->created_at->format('Ymd') . '-' . str_pad($order->id, 4, '0', STR_PAD_LEFT);
            $dbStatus = $order->status;

            // Tentukan type (aktif, riwayat, dibatalkan, atau diterima)
            $type = 'aktif';
            if ($dbStatus === 'diterima') {
                $type = 'diterima';
            } elseif (in_array($dbStatus, ['selesai'])) {
                $type = 'riwayat';
            } elseif ($dbStatus === 'dibatalkan') {
                $type = 'dibatalkan';
            }

            // Penentuan UI Badge Status
            if ($dbStatus === 'selesai') {
                $badgeText = 'Selesai';
                $badgeColor = 'green';
            } elseif ($dbStatus === 'antri') {
                $badgeText = 'Antrean';
                $badgeColor = 'yellow';
            } elseif ($dbStatus === 'dibatalkan') {
                $badgeText = 'Dibatalkan';
                $badgeColor = 'red';
            } elseif ($dbStatus === 'diantar') {
                $badgeText = 'Sedang Diantar';
                $badgeColor = 'blue';
            } elseif ($dbStatus === 'diterima') {
                $badgeText = 'Telah Diterima';
                $badgeColor = 'green';
            } elseif ($dbStatus === 'dijemput') {
                $badgeText = 'Penjemputan';
                $badgeColor = 'blue';
            } elseif ($dbStatus === 'diproses') {
                $badgeText = 'Diproses';
                $badgeColor = 'blue';
            } elseif ($dbStatus === 'dibuat') {
                $badgeText = 'Baru';
                $badgeColor = 'blue';
            } else {
                $badgeText = ucfirst($dbStatus);
                $badgeColor = 'blue';
            }

            return [
                'dbId' => $order->id,
                'invoice' => '#' . $invoice,
                'service' => $order->service->name ?? '-',
                'service_image' => $order->service && $order->service->image ? asset('storage/' . $order->service->image) : null,
                'date' => $order->created_at->translatedFormat('l, d F Y, H:i'),
                'shortDate' => $order->created_at->translatedFormat('l, d F Y'),
                'dbStatus' => $dbStatus,
                'isCalculated' => $isCalculated,
                'paymentStatus' => $paymentStatus,
                'type' => $type,
                'badgeText' => $badgeText,
                'badgeColor' => $badgeColor,
                'is_reviewed' => $order->review !== null,
            ];
        });

        return Inertia::render('dashboard/pelanggan/aktivitas', [
            'auth' => ['user' => $user],
            'orders' => $orders,
        ]);
    }

    public function daftarLayanan(Request $request)
    {
        $services = Service::with(['serviceCategory'])->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->get()
            ->map(function ($s) {
                return [
                    'id' => $s->id,
                    'name' => $s->name,
                    'description' => $s->description,
                    'price' => (float) $s->price,
                    'unit' => $s->unit ?? '/kg',
                    'category' => $s->serviceCategory->name ?? '-',
                    'is_discount_today' => $s->is_discount_today,
                    'discounted_price' => $s->discounted_price,
                    'discount_percentage' => $s->discount_percentage,
                    'image_url' => $s->image ? asset('storage/' . $s->image) : null,
                    'rating' => $s->reviews_avg_rating ? round($s->reviews_avg_rating, 1) : null,
                    'reviews_count' => $s->reviews_count,
                    'orders_count' => $s->orders_count ?? 0, // Fallback if no order count in DB, but normally orders_count is available if queried
                ];
            });

        // Get categories to be used in UI filter
        $categories = $services->pluck('category')->unique()->filter()->values()->toArray();

        return Inertia::render('dashboard/pelanggan/daftar-layanan', [
            'auth' => [
                'user' => $request->user(),
            ],
            'services' => $services,
            'categories' => $categories,
        ]);
    }

    public function pembayaran(Request $request)
    {
        return Inertia::render('dashboard/pelanggan/pembayaran', [
            'auth' => [
                'user' => $request->user(),
            ],
        ]);
    }

    public function detailAktivitas(Request $request, $id)
    {
        $order = Order::with([
            'service',
            'orderItems.service',
            'orderItems.extras',
            'payments',
            'review',
            'deliveries.courier',
            'user', // add user to get lat/lng if available
        ])
            ->findOrFail($id);

        $statusMap = [
            'dibuat' => 'Menunggu',
            'menunggu' => 'Menunggu', // Fallback for old orders in db
            'dijemput' => 'Dijemput',
            'diproses' => 'Diproses',
            'selesai' => 'Selesai',
            'diantar' => 'Diantar',
            'diterima' => 'Diterima',
            'dibatalkan' => 'Dibatalkan',
        ];

        $payment = $order->payments->first();
        $paymentStatus = $payment && $payment->status === 'paid' ? 'PAID' : 'UNPAID';
        $methodLabel = ['cash' => 'Tunai', 'transfer' => 'Transfer Bank', 'e-wallet' => 'E-Wallet / QRIS'];

        $firstItem = $order->orderItems->first();
        $isKg = in_array(strtolower($order->service->unit ?? '/kg'), ['/kg', 'kg']);
        $qty = (float) ($firstItem?->actual_weight ?? $firstItem?->qty ?? 0);

        // If actual_weight is set → order has been weighed (is calculated)
        $isCalculated = $firstItem && ($firstItem->actual_weight !== null && $firstItem->actual_weight > 0)
            || (!$isKg && $qty > 0);

        // Base service price from order item (already the original price)
        $unitPrice = (float) ($firstItem?->price ?? $order->service->price ?? 0);
        $servicePrice = $isCalculated ? $unitPrice * $qty : 0;

        $hasPickup = $order->deliveries->where('type', 'pickup')->isNotEmpty();
        $hasDelivery = $order->deliveries->where('type', 'delivery')->isNotEmpty();

        // Calculate explicit fee based on delivery records
        $fee = 0;
        if ($hasPickup && $hasDelivery) {
            $fee = 10000;
        } elseif ($hasPickup || $hasDelivery) {
            $fee = 5000;
        }

        // Estimated weight — from enum column, with Indonesian label
        $weightLabels = [
            'kurang_dari_3' => 'Kurang dari 3 kg',
            '3_sampai_5' => '3 sampai 5 kg',
            '5_sampai_10' => '5 sampai 10 kg',
            'lebih_dari_10' => 'Lebih dari 10 kg',
        ];
        $estimatedWeightLabel = $firstItem?->estimated_weight_option
            ? ($weightLabels[$firstItem->estimated_weight_option] ?? null)
            : null;

        // Extras
        $extras = $firstItem?->extras?->map(fn($e) => [
            'type' => $e->type,
            'label' => $e->label,
            'price' => (float) $e->price,
        ])->values()->toArray() ?? [];

        return Inertia::render('dashboard/pelanggan/partials/detail-order', [
            'auth' => ['user' => $request->user()],
            'canLogin' => Route::has('login'),
            'canRegister' => Route::has('register'),
            'order' => [
                'id' => 'ORD-' . $order->id,
                'dbId' => $order->id,
                'service' => $order->service->name ?? $firstItem?->item_name ?? '-',
                'service_price' => $unitPrice,
                'unit' => $order->service->unit ?? '/kg',
                'isKg' => $isKg,
                'items_qty' => $qty,
                'price' => $servicePrice,
                'fee' => max($fee, 0),
                'total' => (float) $order->total_price,
                'date' => $order->created_at->translatedFormat('d M Y, H:i'),
                'status' => $statusMap[$order->status] ?? 'Diterima',
                'dbStatus' => $order->status,
                'hasPickup' => $hasPickup,
                'hasDelivery' => $hasDelivery,
                'isCalculated' => $isCalculated,
                'paymentStatus' => $paymentStatus,
                'paymentMethodRaw' => $payment ? $payment->method : 'cash',
                'paymentMethod' => $methodLabel[$payment?->method ?? 'transfer'] ?? 'Transfer Bank',
                'invoice' => 'INV-' . $order->created_at->format('Ymd') . '-' . str_pad($order->id, 4, '0', STR_PAD_LEFT),
                'pickup_address' => $order->pickup_address,
                'laundry_notes' => $order->notes,
                'courier_notes' => $order->deliveries->where('type', 'pickup')->first()?->notes,
                'pickup_timestamp' => $order->deliveries->where('type', 'pickup')->first()?->scheduled_at,
                'pickup_date_text' => $order->deliveries->where('type', 'pickup')->first()?->scheduled_at
                    ? \Carbon\Carbon::parse($order->deliveries->where('type', 'pickup')->first()->scheduled_at)->translatedFormat('l, d F Y - H:i')
                    : null,
                // Structured weight info
                'estimated_weight' => $estimatedWeightLabel,
                'estimated_weight_option' => $firstItem?->estimated_weight_option,
                'actual_weight' => $firstItem?->actual_weight ? (float) $firstItem->actual_weight : null,
                // Discount info
                'use_discount' => (bool) $firstItem?->use_discount,
                'discount_amount' => (float) ($firstItem?->discount_amount ?? 0),
                // Extras
                'extras' => $extras,
                'cancel_reason' => $order->cancel_reason,
                'review' => $order->review ? [
                    'rating'  => (int) $order->review->rating,
                    'comment' => $order->review->comment,
                    'date'    => $order->review->created_at->translatedFormat('d M Y, H:i'),
                ] : null,
                'delivery_type_label' => ($hasPickup && $hasDelivery) ? 'Antar Jemput' : ($hasPickup ? 'Jemput Saja' : ($hasDelivery ? 'Antar Saja' : 'Tanpa Pengantaran')),
                'pickup_courier' => (function () use ($order) {
                    $d = $order->deliveries->where('type', 'pickup')->first();
                    if (!$d) return null;
                    $c = $d->courier;
                    if (!$c && !$d->external_courier_name) return null;
                    return [
                        'name'   => $c ? $c->name : $d->external_courier_name,
                        'phone'  => $c ? $c->phone : $d->external_courier_phone,
                        'status' => $d->status,
                    ];
                })(),
                'delivery_courier' => (function () use ($order) {
                    $d = $order->deliveries->where('type', 'delivery')->first();
                    if (!$d) return null;
                    $c = $d->courier;
                    if (!$c && !$d->external_courier_name) return null;
                    return [
                        'name'   => $c ? $c->name : $d->external_courier_name,
                        'phone'  => $c ? $c->phone : $d->external_courier_phone,
                        'status' => $d->status,
                    ];
                })(),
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

    public function ulasanAktivitas(Request $request, $id)
    {
        $order = \App\Models\Order::with('service')
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);

        // Only selesai or diterima orders can be reviewed
        if (!in_array($order->status, ['selesai', 'diterima'])) {
            return redirect()->route('pelanggan.aktivitas.detail', $id)
                ->with('error', 'Pesanan belum selesai atau belum diterima.');
        }

        // Check if already reviewed
        $alreadyReviewed = Review::where('order_id', $id)->exists();

        $invoice = 'INV-' . $order->created_at->format('Ymd') . '-' . str_pad($order->id, 4, '0', STR_PAD_LEFT);

        return Inertia::render('dashboard/pelanggan/partials/ulasan', [
            'auth' => [
                'user' => $request->user(),
            ],
            'alreadyReviewed' => $alreadyReviewed,
            'order' => [
                'dbId' => $order->id,
                'service_id' => $order->service_id,
                'invoice' => '#' . $invoice,
                'service' => $order->service->name ?? '-',
                'date' => $order->created_at->translatedFormat('l, d F Y')
            ]
        ]);
    }

    public function simpanUlasan(Request $request, $id)
    {
        $request->validate([
            'rating' => 'required|integer|between:1,5',
            'comment' => 'nullable|string|max:1000',
        ]);

        $order = Order::with('service')
            ->where('user_id', $request->user()->id)
            ->whereIn('status', ['selesai', 'diterima'])
            ->findOrFail($id);

        // Prevent duplicate reviews
        if (Review::where('order_id', $order->id)->exists()) {
            return redirect()->route('pelanggan.aktivitas')
                ->with('error', 'Anda sudah memberikan ulasan untuk pesanan ini.');
        }

        Review::create([
            'user_id' => $request->user()->id,
            'order_id' => $order->id,
            'service_id' => $order->service_id,
            'rating' => $request->rating,
            'comment' => $request->comment,
        ]);

        return redirect()->route('pelanggan.aktivitas')
            ->with('success', 'Terima kasih! Ulasan Anda telah dikirim.');
    }

    public function batalkanPesanan(Request $request, $id)
    {
        $order = \App\Models\Order::where('user_id', $request->user()->id)
            ->where('status', 'dibuat')
            ->findOrFail($id);

        $qty = $order->orderItems()->sum('qty');
        if ($qty > 0) {
            return redirect()->back()->with('error', 'Pesanan sudah diproses dan tidak dapat dibatalkan.');
        }

        $order->update([
            'status' => 'dibatalkan',
            'cancel_reason' => $request->input('reason', 'Dibatalkan oleh pelanggan')
        ]);

        Notification::create([
            'user_id' => $order->user_id,
            'type' => 'cancel',
            'title' => 'Pesanan Dibatalkan',
            'description' => "Pesanan #INV-" . $order->created_at->format('Ymd') . "-" . str_pad($order->id, 4, '0', STR_PAD_LEFT) . " telah berhasil dibatalkan.",
            'metadata' => ['order_id' => $order->id]
        ]);

        return redirect()->route('pelanggan.aktivitas')->with('success', 'Pesanan berhasil dibatalkan.');
    }

    public function lacakPesanan(Request $request)
    {
        return Inertia::render('dashboard/pelanggan/lacak-pesanan', [
            'auth' => ['user' => $request->user()],
            'canLogin' => Route::has('login'),
            'canRegister' => Route::has('register'),
        ]);
    }

    public function cariPesanan(Request $request)
    {
        $request->validate([
            'invoice' => 'required|string',
        ]);

        $invoiceStr = trim($request->invoice);
        // Format of Invoice is INV-YYYYMMDD-0004
        $parts = explode('-', $invoiceStr);
        $orderId = null;

        if (count($parts) >= 3) {
            $orderId = (int) end($parts);
        } else {
            // fallback: parse all digits
            $orderId = (int) preg_replace('/[^0-9]/', '', $invoiceStr);
        }

        if (!$orderId) {
            return redirect()->back()->with('error', 'Format invoice tidak valid.');
        }

        $order = \App\Models\Order::where('id', $orderId)->first();

        if (!$order) {
            return redirect()->back()->with('error', 'Pesanan tidak ditemukan.');
        }

        return redirect()->route('pelanggan.aktivitas.detail', $order->id);
    }

    public function buatPesanan(Request $request, Service $service = null)
    {
        // Support reorder: pre-fill from a previous order
        $prefill = null;
        if ($request->query('reorder')) {
            $prevOrder = Order::with(['service', 'deliveries'])
                ->where('user_id', $request->user()->id)
                ->find($request->query('reorder'));
            if ($prevOrder) {
                $hasPickup = $prevOrder->deliveries->where('type', 'pickup')->isNotEmpty();
                $hasDelivery = $prevOrder->deliveries->where('type', 'delivery')->isNotEmpty();
                $deliveryType = 'jemput';
                if ($hasPickup && $hasDelivery)
                    $deliveryType = 'antar_jemput';
                elseif ($hasDelivery)
                    $deliveryType = 'antar';
                $prefill = [
                    'service_id' => $prevOrder->service_id,
                    'delivery_type' => $deliveryType,
                    'pickup_address' => $prevOrder->pickup_address,
                    'payment_preference' => $prevOrder->payments->first()?->method ?? 'cash',
                    'extra_services' => $prevOrder->orderItems->first()?->extras->pluck('type')->toArray() ?? [],
                    'item_qty' => $prevOrder->orderItems->first()?->qty ?? 1,
                    'estimated_weight' => $prevOrder->orderItems->first()?->estimated_weight_option 
                        ? array_search($prevOrder->orderItems->first()->estimated_weight_option, [
                            '<3' => 'kurang_dari_3',
                            '3-5' => '3_sampai_5',
                            '5-10' => '5_sampai_10',
                            '>10' => 'lebih_dari_10',
                        ]) 
                        : '',
                ];
                // Set the service context to the previous order's service
                $service = $prevOrder->service;
            }
        }

        // Jika tidak ada service yang dipilih, ambil yang pertama
        if (!$service || !$service->exists) {
            $service = Service::first();
        }

        // Jika masih kosong (tidak ada data service di DB)
        if (!$service) {
            return redirect()->route('dashboard')->with('error', 'Layanan tidak tersedia.');
        }

        $services = Service::all()->map(fn($s) => [
            'id' => $s->id,
            'name' => $s->name,
            'price' => (float) $s->price,
            'unit' => $s->unit ?? '/kg',
            'is_discount_today' => $s->is_discount_today,
            'discounted_price' => $s->discounted_price,
            'discount_percentage' => $s->discount_percentage,
            'image_url' => $s->image ? asset('storage/' . $s->image) : null,
        ]);

        $addresses = $request->user()->addresses()->get();

        return Inertia::render('dashboard/pelanggan/buat-pesanan', [
            'auth' => ['user' => $request->user()],
            'services' => $services,
            'service' => [
                'id' => $service->id,
                'name' => $service->name,
                'description' => $service->description,
                'price' => (float) $service->price,
                'unit' => $service->unit ?? '/kg',
                'is_discount_today' => $service->is_discount_today,
                'discounted_price' => $service->discounted_price,
                'discount_percentage' => $service->discount_percentage,
                'image_url' => $service->image ? asset('storage/' . $service->image) : null,
            ],
            'prefill' => $prefill,
            'addresses' => $addresses,
        ]);
    }

    public function simpanPesanan(Request $request)
    {
        $validated = $request->validate([
            'service_id'       => 'required|exists:services,id',
            'delivery_type'    => 'required|in:antar_jemput,jemput,antar',
            'pickup_address'   => 'required|string|max:500',
            'pickup_lat'       => 'nullable|numeric|between:-90,90',
            'pickup_lng'       => 'nullable|numeric|between:-180,180',
            'branch_id'        => 'nullable|exists:branches,id',
            'distance_metres'  => 'nullable|numeric|min:0',
            'ongkir'           => 'nullable|integer|min:0',
            'pickup_date'      => 'required|date',
            'pickup_time'      => 'required|date_format:H:i',
            'laundry_notes'    => 'nullable|string|max:500',
            'courier_notes'    => 'nullable|string|max:500',
            'payment_preference' => 'required|in:cash,transfer',
            'estimated_weight' => 'nullable|string',
            'item_qty'         => 'nullable|numeric|min:1',
            'extra_services'   => 'nullable|array',
            'extra_services.*' => 'string|in:express,treatment,own_perfume',
        ]);

        $user = $request->user();
        $service = Service::findOrFail($validated['service_id']);

        // Courier will update KG and total price, initially only delivery fee
        $deliveryFee = match ($validated['delivery_type']) {
            'antar_jemput' => 10000,
            default => 5000,
        };

        // Add ongkir if provided (distance-based shipping cost)
        $ongkir = (int) ($validated['ongkir'] ?? 0);
        $totalPrice = $deliveryFee + $ongkir;

        $isKg = in_array(strtolower($service->unit), ['/kg', 'kg']);
        $fixedQty = 0;

        $baseServicePrice = (float) $service->price;
        $discountAmountPerUnit = 0;

        $useDiscount = $request->input('use_discount', false);
        if ($useDiscount && $service->is_discount_today) {
            $discountAmountPerUnit = $baseServicePrice - (float) $service->discounted_price;
        }

        $extraPricing = 0;
        $extraList = [];

        if (!empty($validated['extra_services'])) {
            if (in_array('express', $validated['extra_services'])) {
                $extraPrice = $baseServicePrice * 0.5;
                $extraPricing += $extraPrice;
                $extraList[] = ['type' => 'express', 'label' => 'Express (24 Jam)', 'price' => $extraPrice];
            }
            if (in_array('treatment', $validated['extra_services'])) {
                $extraPrice = $isKg ? 2000 : 5000;
                $extraPricing += $extraPrice;
                $extraList[] = ['type' => 'treatment', 'label' => 'Treatment Khusus', 'price' => $extraPrice];
            }
            if (in_array('own_perfume', $validated['extra_services'])) {
                $extraList[] = ['type' => 'own_perfume', 'label' => 'Pewangi Sendiri', 'price' => 0];
            }
        }

        $combinedUnitPrice = $baseServicePrice + $extraPricing - $discountAmountPerUnit;

        if (!$isKg && !empty($validated['item_qty'])) {
            $fixedQty = $validated['item_qty'];
            $totalPrice += ($fixedQty * $combinedUnitPrice);
        }

        $finalAddress = $validated['pickup_address'];

        // 1. Create Order
        $order = Order::create([
            'user_id'          => $user->id,
            'service_id'       => $service->id,
            'status'           => 'dibuat',
            'total_price'      => $totalPrice,
            'pickup_address'   => $finalAddress,
            'delivery_address' => $user->address ?? $finalAddress,
            'notes'            => $validated['laundry_notes'] ?? null,
            // ── Map / branch fields ──────────────────────────────
            'branch_id'        => $validated['branch_id']       ?? null,
            'distance_metres'  => $validated['distance_metres'] ?? null,
            'ongkir'           => $ongkir,
            'pickup_lat'       => $validated['pickup_lat']       ?? null,
            'pickup_lng'       => $validated['pickup_lng']       ?? null,
        ]);

        // 2. Create Order Item & Extras
        $weightMap = [
            '<3' => 'kurang_dari_3',
            '3-5' => '3_sampai_5',
            '5-10' => '5_sampai_10',
            '>10' => 'lebih_dari_10',
        ];
        $estimatedOption = isset($validated['estimated_weight']) ? ($weightMap[$validated['estimated_weight']] ?? null) : null;

        $orderItem = OrderItem::create([
            'order_id' => $order->id,
            'service_id' => $service->id,
            'item_name' => $service->name, // Clean name
            'qty' => $fixedQty,
            'estimated_weight_option' => $estimatedOption,
            'price' => $baseServicePrice, // Always store the original base price
            'use_discount' => $useDiscount,
            'discount_amount' => $discountAmountPerUnit,
        ]);

        foreach ($extraList as $ext) {
            $orderItem->extras()->create($ext);
        }

        // 3. Create Payment (pending, method and amount placeholder)
        Payment::create([
            'order_id' => $order->id,
            'amount' => 0,
            'method' => $validated['payment_preference'],
            'status' => 'pending',
        ]);

        $scheduledAt = \Carbon\Carbon::parse($validated['pickup_date'] . ' ' . $validated['pickup_time']);

        // 4. Create Delivery records based on type
        if (in_array($validated['delivery_type'], ['antar_jemput', 'jemput'])) {
            Delivery::create([
                'order_id' => $order->id,
                'courier_id' => null,
                'status' => 'dijemput',
                'type' => 'pickup',
                'scheduled_at' => $scheduledAt,
                'notes' => $validated['courier_notes'] ?? null,
            ]);
        }
        if (in_array($validated['delivery_type'], ['antar_jemput', 'antar'])) {
            Delivery::create([
                'order_id' => $order->id,
                'courier_id' => null,
                'status' => 'diantar',
                'type' => 'delivery',
            ]);
        }

        // 5. Create Notification
        Notification::create([
            'user_id' => $user->id,
            'type' => 'order',
            'title' => 'Pesanan Berhasil Dibuat',
            'description' => "Pesanan #INV-" . $order->created_at->format('Ymd') . "-" . str_pad($order->id, 4, '0', STR_PAD_LEFT) . " telah berhasil dibuat.",
            'metadata' => ['order_id' => $order->id]
        ]);

        return redirect()->route('pelanggan.aktivitas.detail', $order->id)
            ->with('success', 'Pesanan berhasil dibuat! Kurir kami akan segera menjemput & mengonfirmasi biaya.');
    }

    public function getMidtransToken(Request $request, $id)
    {
        $order = Order::with(['payments', 'service'])
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);

        $payment = $order->payments()->where('status', 'pending')->first();

        if (!$payment) {
            return response()->json(['error' => 'Tidak ada tagihan yang menunggu.'], 404);
        }

        // If snap_token already exists and order still pending, reuse it
        if ($payment->snap_token) {
            return response()->json([
                'snap_token' => $payment->snap_token,
                'client_key' => config('services.midtrans.client_key'),
            ]);
        }

        // Setup Midtrans config
        MidtransConfig::$serverKey = config('services.midtrans.server_key');
        MidtransConfig::$isProduction = config('services.midtrans.is_production');
        MidtransConfig::$isSanitized = true;
        MidtransConfig::$is3ds = true;

        $user = $request->user();
        $midtransOrderId = 'ORD-' . $order->id . '-' . time();

        // Sandbox: set expiry to 30 seconds for faster simulation testing
        $expiryTime = now()->addSeconds(30);

        $params = [
            'transaction_details' => [
                'order_id' => $midtransOrderId,
                'gross_amount' => (int) $order->total_price,
            ],
            'customer_details' => [
                'first_name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone ?? '',
            ],
            'item_details' => [
                [
                    'id' => $order->service_id,
                    'price' => (int) $order->total_price,
                    'quantity' => 1,
                    'name' => substr($order->service->name ?? 'Layanan Laundry', 0, 50),
                ],
            ],
            'expiry' => [
                'start_time' => now()->format('Y-m-d H:i:s O'),
                'unit' => 'minutes',
                'duration' => 1440, // 24 hours
            ],
        ];

        $snapToken = Snap::getSnapToken($params);

        // Save snap token and midtrans order id to payment
        $payment->update([
            'snap_token' => $snapToken,
            'midtrans_order_id' => $midtransOrderId,
            'amount' => (float) $order->total_price,
        ]);

        return response()->json([
            'snap_token' => $snapToken,
            'client_key' => config('services.midtrans.client_key'),
        ]);
    }

    public function midtransCallback(Request $request, $id)
    {
        // After Snap onSuccess callback from frontend, mark payment as paid
        $order = Order::with('payments')
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);

        $payment = $order->payments()->where('status', 'pending')->first();

        if (!$payment) {
            return response()->json(['message' => 'Payment already processed.']);
        }

        $payment->update([
            'status' => 'paid',
            'amount' => (float) $order->total_price,
            'paid_at' => now(),
        ]);

        Notification::create([
            'user_id' => $order->user_id,
            'type' => 'payment',
            'title' => 'Pembayaran Berhasil',
            'description' => "Pembayaran sebesar Rp" . number_format($order->total_price, 0, ',', '.') . " untuk pesanan #" . $order->id . " telah berhasil.",
            'metadata' => ['order_id' => $order->id]
        ]);

        return response()->json(['message' => 'Payment confirmed successfully.']);
    }

    public function checkMidtransStatus(Request $request, $id)
    {
        $order = Order::with('payments')
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);

        $payment = $order->payments()->where('status', 'pending')->first();

        if (!$payment || !$payment->midtrans_order_id) {
            return response()->json(['message' => 'No menunggu midtrans payment found.'], 404);
        }

        // Setup Midtrans config
        MidtransConfig::$serverKey = config('services.midtrans.server_key');
        MidtransConfig::$isProduction = config('services.midtrans.is_production');

        try {
            $status = \Midtrans\Transaction::status($payment->midtrans_order_id);

            // Log status for debugging if needed
            // \Log::info('Midtrans Status for ' . $payment->midtrans_order_id . ': ' . $status->transaction_status);

            if ($status->transaction_status == 'settlement' || $status->transaction_status == 'capture') {
                $payment->update([
                    'status' => 'paid',
                    'method' => $status->payment_type,
                    'amount' => (float) $status->gross_amount,
                    'paid_at' => now(),
                ]);

                Notification::create([
                    'user_id' => $order->user_id,
                    'type' => 'payment',
                    'title' => 'Pembayaran Berhasil',
                    'description' => "Pembayaran sebesar Rp" . number_format($status->gross_amount, 0, ',', '.') . " untuk pesanan #" . $order->id . " telah berhasil diverifikasi.",
                    'metadata' => ['order_id' => $order->id]
                ]);

                return response()->json(['status' => 'paid', 'message' => 'Pembayaran berhasil diverifikasi.']);
            }

            if ($status->transaction_status == 'pending') {
                return response()->json(['status' => 'pending', 'message' => 'Pembayaran masih pending. Silakan selesaikan pembayaran di aplikasi bank/e-wallet Anda.']);
            }

            if ($status->transaction_status == 'expire') {
                $payment->update(['status' => 'expired']);
                return response()->json(['status' => 'expired', 'message' => 'Batas waktu pembayaran telah habis. Silakan buat ulang pembayaran.']);
            }

            return response()->json(['status' => $status->transaction_status, 'message' => 'Status pembayaran: ' . $status->transaction_status]);
        } catch (\Exception $e) {
            $errorMessage = $e->getMessage();

            if (str_contains($errorMessage, '404') && str_contains($errorMessage, "Transaction doesn't exist")) {
                return response()->json([
                    'status' => 'pending',
                    'message' => 'Pembayaran belum terdeteksi. Silakan klik "Bayar Sekarang" untuk menyelesaikan pembayaran.'
                ], 200);
            }

            \Log::error('Midtrans Status Error: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            return response()->json([
                'status' => 'error',
                'message' => 'Terjadi kesalahan sistem: ' . $e->getMessage()
            ], 200);
        }
    }

    public function konfirmasiBayar(Request $request, $id)
    {
        $order = Order::with('payments')
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);

        $payment = $order->payments()->where('status', 'pending')->first();

        if (!$payment) {
            return back()->with('error', 'Tidak ada tagihan yang menunggu untuk pesanan ini.');
        }

        $newMethod = $request->input('method', $payment->method);
        if (in_array(strtolower($newMethod), ['cash', 'cod'])) {
            return back()->with('error', 'Pembayaran tunai harus dikonfirmasi oleh Kurir atau Operator saat penyerahan uang.');
        }

        // Mark payment as paid immediately (no admin confirmation needed)
        $payment->update([
            'method' => $newMethod,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        Notification::create([
            'user_id' => $order->user_id,
            'type' => 'payment',
            'title' => 'Pembayaran Berhasil',
            'description' => "Pembayaran sebesar Rp" . number_format($order->total_price, 0, ',', '.') . " untuk pesanan #" . $order->id . " telah berhasil.",
            'metadata' => ['order_id' => $order->id]
        ]);

        return redirect()->route('pelanggan.aktivitas.detail', $id)
            ->with('success', 'Pembayaran berhasil dikonfirmasi! Pesanan Anda sedang kami proses.');
    }
}
