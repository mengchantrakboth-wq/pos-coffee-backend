@extends('layouts.app')

@section('title', 'Dashboard · POS System')
@section('header', 'Dashboard')

@section('content')
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-500">Products</p>
            <p class="mt-2 text-3xl font-semibold text-slate-900">{{ number_format($stats['products']) }}</p>
            <p class="mt-1 text-xs text-slate-500">Total catalog items</p>
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-500">Categories</p>
            <p class="mt-2 text-3xl font-semibold text-slate-900">{{ number_format($stats['categories']) }}</p>
            <p class="mt-1 text-xs text-slate-500">Product categories</p>
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-500">Today's Orders</p>
            <p class="mt-2 text-3xl font-semibold text-slate-900">{{ number_format($stats['today_orders']) }}</p>
            <p class="mt-1 text-xs text-slate-500">Created since midnight</p>
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-medium uppercase tracking-wider text-slate-500">Today's Sales</p>
            <p class="mt-2 text-3xl font-semibold text-slate-900">${{ number_format($stats['today_sales'], 2) }}</p>
            <p class="mt-1 text-xs text-slate-500">Sum of order totals (unpaid included)</p>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <div class="xl:col-span-2 rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                <h2 class="text-sm font-semibold text-slate-900">Recent Orders</h2>
                <span class="text-xs text-slate-500">Latest 8</span>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-xs uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3 text-left font-medium">#</th>
                            <th class="px-5 py-3 text-left font-medium">Customer</th>
                            <th class="px-5 py-3 text-left font-medium">Cashier</th>
                            <th class="px-5 py-3 text-left font-medium">Type</th>
                            <th class="px-5 py-3 text-left font-medium">Status</th>
                            <th class="px-5 py-3 text-right font-medium">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($recentOrders as $order)
                            @php
                                $statusClasses = [
                                    'pending' => 'bg-amber-100 text-amber-800',
                                    'preparing' => 'bg-sky-100 text-sky-800',
                                    'ready' => 'bg-indigo-100 text-indigo-800',
                                    'completed' => 'bg-emerald-100 text-emerald-800',
                                    'cancelled' => 'bg-rose-100 text-rose-800',
                                ][$order->order_status] ?? 'bg-slate-100 text-slate-700';
                            @endphp
                            <tr>
                                <td class="px-5 py-3 font-medium text-slate-900">#{{ $order->order_id }}</td>
                                <td class="px-5 py-3 text-slate-700">{{ $order->customer?->name ?? 'Walk-in' }}</td>
                                <td class="px-5 py-3 text-slate-700">{{ $order->user?->full_name ?? '—' }}</td>
                                <td class="px-5 py-3 text-slate-700">{{ $order->order_type }}</td>
                                <td class="px-5 py-3">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium {{ $statusClasses }}">
                                        {{ $order->order_status }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-right font-medium text-slate-900">
                                    ${{ number_format((float) $order->total_amount, 2) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-10 text-center text-slate-500">
                                    No orders yet.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="rounded-xl bg-white shadow-sm border border-slate-200">
            <div class="px-5 py-4 border-b border-slate-200">
                <h2 class="text-sm font-semibold text-slate-900">Orders by Status</h2>
            </div>
            <div class="p-5 space-y-3 text-sm">
                @forelse ($statusCounts as $status => $count)
                    <div class="flex items-center justify-between">
                        <span class="capitalize text-slate-600">{{ $status }}</span>
                        <span class="font-semibold text-slate-900">{{ $count }}</span>
                    </div>
                @empty
                    <p class="text-slate-500">No order data yet.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
