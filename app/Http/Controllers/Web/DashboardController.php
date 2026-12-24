<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Categories;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $todayStart = now()->startOfDay();
        $todayEnd = now()->addDay()->startOfDay();

        $todayOrders = Order::whereBetween('order_date', [$todayStart, $todayEnd]);

        $stats = [
            'products'     => Product::count(),
            'categories'   => Categories::count(),
            'today_orders' => (clone $todayOrders)->count(),
            'today_sales'  => (float) (clone $todayOrders)->sum('total_amount'),
        ];

        $statusCounts = Order::selectRaw('order_status, count(*) as total')
            ->groupBy('order_status')
            ->pluck('total', 'order_status');

        $recentOrders = Order::with(['customer', 'user'])
            ->withCount('orderItems')
            ->orderByDesc('order_id')
            ->limit(8)
            ->get();

        return view('dashboard', [
            'user'         => Auth::guard('web')->user(),
            'stats'        => $stats,
            'statusCounts' => $statusCounts,
            'recentOrders' => $recentOrders,
        ]);
    }
}
