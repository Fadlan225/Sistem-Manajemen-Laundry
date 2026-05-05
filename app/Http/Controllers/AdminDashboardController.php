<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Banner;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AdminDashboardController extends Controller
{
    public function index()
    {
        $today = Carbon::today();
        $thisMonth = Carbon::now()->startOfMonth();
        $lastMonth = Carbon::now()->subMonth()->startOfMonth();
        $lastMonthEnd = Carbon::now()->subMonth()->endOfMonth();

        // ── 1. Total Pesanan ─────────────────────────────
        $totalOrders = Order::count();
        $lastMonthOrders = Order::whereBetween('created_at', [$lastMonth, $lastMonthEnd])->count();
        $thisMonthOrders = Order::where('created_at', '>=', $thisMonth)->count();
        $orderTrend = $lastMonthOrders > 0
            ? round((($thisMonthOrders - $lastMonthOrders) / $lastMonthOrders) * 100)
            : null;

        // ── 2. Total Pengguna (role pelanggan) ──────────
        $totalUsers = User::where('role', 'pelanggan')->count();
        $lastMonthUsers = User::where('role', 'pelanggan')
            ->whereBetween('created_at', [$lastMonth, $lastMonthEnd])->count();
        $thisMonthUsers = User::where('role', 'pelanggan')
            ->where('created_at', '>=', $thisMonth)->count();
        $userTrend = $lastMonthUsers > 0
            ? round((($thisMonthUsers - $lastMonthUsers) / $lastMonthUsers) * 100)
            : null;

        // ── 3. Pesanan Hari Ini ──────────────────────────
        $todayOrders = Order::whereDate('created_at', $today)->count();

        // ── 4. Pendapatan Bulan Ini (payments paid) ──────
        $thisMonthRevenue = Payment::where('status', 'paid')
            ->where('paid_at', '>=', $thisMonth)
            ->sum('amount');
        $lastMonthRevenue = Payment::where('status', 'paid')
            ->whereBetween('paid_at', [$lastMonth, $lastMonthEnd])
            ->sum('amount');
        $revenueTrend = $lastMonthRevenue > 0
            ? round((($thisMonthRevenue - $lastMonthRevenue) / $lastMonthRevenue) * 100)
            : null;

        // ── 5. Pesanan Terbaru (5 terakhir) ─────────────
        $recentOrders = Order::with(['user', 'service'])
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn($o) => [
                'id'           => $o->id,
                'invoice'      => 'INV-' . str_pad($o->id, 4, '0', STR_PAD_LEFT),
                'customer'     => $o->user?->name ?? 'Pelanggan',
                'service'      => $o->service?->name ?? '-',
                'status'       => $o->status,
                'total_price'  => $o->total_price,
                'created_at'   => $o->created_at->format('d M Y, H:i'),
            ]);

        // ── 6. Analytics Datasets (4 Charts) ────────────────
        $last6Months = collect(range(5, 0))->reverse();

        // Chart 1: Order Trend
        $orderChart = $last6Months->map(function ($i) {
            $date = Carbon::now()->subMonths($i);
            return [
                'label' => $date->format('M'),
                'value' => Order::whereYear('created_at', $date->year)->whereMonth('created_at', $date->month)->count(),
            ];
        })->values();

        // Chart 2: Revenue Trend
        $revenueChart = $last6Months->map(function ($i) {
            $date = Carbon::now()->subMonths($i);
            return [
                'label' => $date->format('M'),
                'value' => (float) Payment::where('status', 'paid')
                    ->whereYear('paid_at', $date->year)
                    ->whereMonth('paid_at', $date->month)
                    ->sum('amount'),
            ];
        })->values();

        // Chart 3: Order Status Distribution
        $statusDistribution = [
            ['label' => 'Pending',  'value' => Order::where('status', 'pending')->count(),  'color' => '#f59e0b'],
            ['label' => 'Proses',   'value' => Order::where('status', 'diproses')->count(), 'color' => '#3b82f6'],
            ['label' => 'Selesai',  'value' => Order::where('status', 'selesai')->count(),  'color' => '#10b981'],
            ['label' => 'Diantar',  'value' => Order::where('status', 'diantar')->count(),  'color' => '#8b5cf6'],
            ['label' => 'Diterima', 'value' => Order::where('status', 'diterima')->count(), 'color' => '#6366f1'],
        ];

        // Chart 4: User Growth (New Customers)
        $userGrowthChart = $last6Months->map(function ($i) {
            $date = Carbon::now()->subMonths($i);
            return [
                'label' => $date->format('M'),
                'value' => User::where('role', 'pelanggan')
                    ->whereYear('created_at', $date->year)
                    ->whereMonth('created_at', $date->month)
                    ->count(),
            ];
        })->values();

        return Inertia::render('dashboard/admin/admin', [
            'stats' => [
                'totalOrders'  => $totalOrders,
                'orderTrend'   => $orderTrend,
                'totalUsers'   => $totalUsers,
                'userTrend'    => $userTrend,
                'todayOrders'  => $todayOrders,
                'revenue'      => $thisMonthRevenue,
                'revenueTrend' => $revenueTrend,
            ],
            'recentOrders' => $recentOrders,
            'charts' => [
                'orders' => $orderChart,
                'revenue' => $revenueChart,
                'status' => $statusDistribution,
                'users' => $userGrowthChart,
            ],
            'banners'      => Banner::orderBy('created_at', 'desc')->get()->map(fn($b) => [
                'id'        => $b->id,
                'image_url' => asset('storage/' . $b->image),
                'is_active' => $b->is_active,
                'created_at'=> $b->created_at->format('d M Y'),
            ]),
        ]);
    }
}
