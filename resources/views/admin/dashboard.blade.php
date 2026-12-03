@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
@php
    $user = auth()->user();
    $canViewOrders = $user->hasPermission('orders.view') || $user->hasPermission('orders.manage');
    $canViewRiders = $user->hasPermission('riders.view') || $user->hasPermission('riders.manage');
    $statusTotal = max(1, $statusCounts->sum());
    $metrics = [
        ['inboxes', (int) ($statusCounts['ORDER_CREATED'] ?? 0), 'Awaiting rider', 'Open dispatch queue', $canViewOrders ? route('admin.orders.index', ['status' => 'ORDER_CREATED']) : null],
        ['box-seam', $stats['active_orders'], 'Open orders', 'All open statuses', $canViewOrders ? route('admin.orders.index', ['status' => 'open']) : null],
        ['check2-circle', $stats['completed_orders'], 'Completed orders', 'Created in the last 7 days', $canViewOrders ? route('admin.orders.index', ['status' => 'COMPLETED', 'date_from' => $stats['date_from']]) : null],
        ['people', $stats['active_riders'] . ' / ' . $stats['total_riders'], 'Active riders', 'Active out of all riders', $canViewRiders ? route('admin.riders.index') : null],
    ];
@endphp
<div class="admin-page-heading">
    <div>
        <h1>Dispatch overview</h1>
        <p class="text-muted mb-0">Last 7 days · {{ $stats['period_label'] }}</p>
    </div>
    <div class="admin-heading-actions">
        @if($canViewOrders)
            <a class="btn btn-outline-secondary" href="{{ route('admin.orders.dailyHistory') }}"><x-admin.icon name="calendar3" class="me-1" /> Order history</a>
        @endif
        @if($user->hasPermission('orders.manage'))
            <a class="btn btn-primary" href="{{ route('admin.orders.create') }}"><x-admin.icon name="plus-lg" class="me-1" /> New order</a>
        @endif
    </div>
</div>

<div class="row row-cols-2 row-cols-xl-4 g-3 mb-4">
    @foreach($metrics as [$icon, $value, $label, $period, $url])
        <div class="col">
            @if($url)<a href="{{ $url }}" class="admin-metric-link d-block h-100">@endif
                <div class="card admin-metric">
                    <span class="admin-metric-icon"><x-admin.icon :name="$icon" /></span>
                    <strong class="admin-metric-value">{{ $value }}</strong>
                    <span class="fw-semibold">{{ $label }}</span>
                    <small class="text-muted">{{ $period }}</small>
                </div>
            @if($url)</a>@endif
        </div>
    @endforeach
</div>

<div class="row g-3 mb-4">
    <div class="col-xl-7">
        <section class="card h-100" aria-labelledby="recentOrdersHeading">
            <div class="card-header d-flex align-items-center justify-content-between gap-2">
                <h2 class="h6 fs-6 mb-0" id="recentOrdersHeading">Recent orders</h2>
                @if($canViewOrders)<a href="{{ route('admin.orders.index') }}" class="small text-decoration-none">View all <span aria-hidden="true">→</span></a>@endif
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th scope="col">Order</th><th scope="col">Destination</th><th scope="col">Status</th><th scope="col" class="d-none d-sm-table-cell">Rider</th></tr></thead>
                    <tbody>
                    @forelse($recentOrders as $order)
                        <tr>
                            <td>
                                @if($canViewOrders)<a href="{{ route('admin.orders.show', $order) }}" class="fw-semibold">#{{ $order->id }}</a>
                                @else<strong>#{{ $order->id }}</strong>@endif
                                <div class="small">{{ $order->customer_name }}</div>
                                <div class="small text-muted d-sm-none">{{ $order->rider?->user?->name ?? 'Unassigned' }}</div>
                            </td>
                            <td>{{ $order->destination_city }}</td>
                            <td>@include('admin.partials.order-status', ['status' => $order->status])</td>
                            <td class="d-none d-sm-table-cell">{{ $order->rider?->user?->name ?? 'Unassigned' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="p-4 text-muted">No orders yet. New orders will appear here.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <div class="col-xl-5">
        <section class="card h-100" aria-labelledby="cityWorkloadHeading">
            <div class="card-header"><h2 class="h6 fs-6 mb-0" id="cityWorkloadHeading">Open orders by city</h2></div>
            <div class="card-body">
                @forelse($ordersByCity as $city)
                    <div class="d-flex align-items-center justify-content-between gap-3 py-2 border-bottom">
                        <span>{{ $city['city'] }}</span>
                        <strong class="text-nowrap">{{ $city['count'] }}</strong>
                    </div>
                @empty
                    <p class="text-muted mb-0">No open orders in the city queue.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>

<section class="card" aria-labelledby="statusHeading">
    <div class="card-header"><h2 class="h6 fs-6 mb-0" id="statusHeading">Order status breakdown</h2></div>
    <div class="card-body">
        <div class="row row-cols-2 row-cols-md-3 row-cols-xl-4 g-3">
            @foreach(\App\Models\Order::statuses() as $status)
                @php $count = (int) ($statusCounts[$status] ?? 0); @endphp
                <div class="col">
                    <div class="d-flex justify-content-between gap-2 mb-1 small">
                        @if($canViewOrders)
                            <a href="{{ route('admin.orders.index', ['status' => $status]) }}" class="text-decoration-none">{{ $status === 'ORDER_CREATED' ? 'Awaiting rider' : Str::headline(strtolower($status)) }}</a>
                        @else
                            <span>{{ $status === 'ORDER_CREATED' ? 'Awaiting rider' : Str::headline(strtolower($status)) }}</span>
                        @endif
                        <strong>{{ $count }}</strong>
                    </div>
                    <div class="admin-status-track" aria-hidden="true"><span style="width: {{ round($count / $statusTotal * 100) }}%"></span></div>
                </div>
            @endforeach
        </div>
    </div>
</section>
@endsection
