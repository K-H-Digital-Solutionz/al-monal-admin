@extends('layouts.admin')

@section('title', 'Orders')

@section('content')
@php
    $canExportOrders = auth()->user()->hasPermission('reports.orders');
    $canExportCustomers = auth()->user()->hasPermission('reports.customers');
    $hasFilters = request()->anyFilled(['q', 'status', 'payment_type', 'date_from', 'date_to']);
@endphp
<div class="admin-page-heading">
    <div>
        <h1>Orders</h1>
        <p class="text-muted mb-0">Search orders, check payment, and assign riders.</p>
    </div>
    <div class="admin-heading-actions">
        @if($canExportOrders || $canExportCustomers)
            <div class="dropdown admin-searchable-menu">
                <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                    <x-admin.icon name="download" class="me-1" /> Export
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li class="admin-menu-search">
                        <input type="search" class="form-control form-control-sm" placeholder="Search export options…" aria-label="Search export options" autocomplete="off">
                    </li>
                    @if($canExportOrders)
                        <li><a class="dropdown-item" href="{{ route('admin.orders.export', request()->except('page')) }}">Export filtered orders</a></li>
                    @endif
                    @if($canExportCustomers)
                        <li><a class="dropdown-item" href="{{ route('admin.orders.exportCustomers', request()->only('q')) }}">Export customers</a></li>
                    @endif
                    <li class="admin-select-empty" role="status" hidden>No matching options</li>
                </ul>
            </div>
        @endif
        @if(auth()->user()->hasPermission('orders.create'))
            <a href="{{ \App\Support\AdminNavigation::link('admin.orders.create') }}" class="btn btn-primary"><x-admin.icon name="plus-lg" class="me-1" /> Create order</a>
        @endif
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" action="{{ route('admin.orders.index') }}">
            <div class="row g-3 align-items-end">
                <div class="col-12 col-lg-4">
                    <label for="orderSearch" class="form-label">Customer search</label>
                    <input id="orderSearch" type="search" name="q" class="form-control" value="{{ $q }}" placeholder="Name or phone number">
                </div>
                <div class="col-6 col-lg-3">
                    <label for="orderStatus" class="form-label">Status</label>
                    <select id="orderStatus" name="status" class="form-select">
                        <option value="">All statuses</option>
                        <option value="open" @selected(request('status') === 'open')>Open orders</option>
                        @foreach(\App\Models\Order::statuses() as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>{{ $status === 'ORDER_CREATED' ? 'Awaiting rider' : Str::headline(strtolower($status)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-lg-3">
                    <label for="orderPayment" class="form-label">Payment</label>
                    <select id="orderPayment" name="payment_type" class="form-select">
                        <option value="">All methods</option>
                        <option value="cod" @selected(request('payment_type') === 'cod')>COD</option>
                        <option value="clear" @selected(request('payment_type') === 'clear')>Paid online</option>
                        <option value="split" @selected(request('payment_type') === 'split')>Split payment</option>
                    </select>
                </div>
                <div class="col-12 col-lg-2">
                    <button type="submit" class="btn btn-primary w-100">Apply filters</button>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-3 align-items-start mt-3">
                <details class="flex-grow-1" @if(request()->filled('date_from') || request()->filled('date_to')) open @endif>
                    <summary class="small fw-semibold">Date range</summary>
                    <div class="row g-2 mt-1">
                        <div class="col-6 col-md-4">
                            <label for="orderFrom" class="form-label">From</label>
                            <input id="orderFrom" type="date" name="date_from" class="form-control" value="{{ request('date_from') }}">
                        </div>
                        <div class="col-6 col-md-4">
                            <label for="orderTo" class="form-label">To</label>
                            <input id="orderTo" type="date" name="date_to" class="form-control" value="{{ request('date_to') }}">
                        </div>
                    </div>
                </details>
                @if($hasFilters)<a href="{{ route('admin.orders.index') }}" class="small fw-semibold">Clear filters</a>@endif
            </div>
        </form>
    </div>
</div>

@if(!empty($customerStats))
<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Total orders</div>
                <div class="fs-3 fw-bold">{{ $customerStats['total'] }}</div>
                <div class="small text-muted">for “{{ $customerStats['query'] }}”</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Delivered</div>
                <div class="fs-3 fw-bold text-success">{{ $customerStats['delivered'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Pending</div>
                <div class="fs-3 fw-bold text-primary">{{ $customerStats['pending'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Cancelled</div>
                <div class="fs-3 fw-bold text-secondary">{{ $customerStats['cancelled'] }}</div>
            </div>
        </div>
    </div>
</div>
@endif


<details class="card admin-disclosure mb-3">
    <summary>City breakdown <span class="text-muted small fw-normal">· All orders</span></summary>
<div class="row g-3 px-3 pb-3">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="mb-0">Open by city</h6>
                    <span class="badge text-bg-primary">{{ $cityTotals['open'] ?? 0 }}</span>
                </div>
                @forelse(($ordersByCity ?? collect()) as $row)
                    <div class="d-flex justify-content-between small py-1 border-bottom">
                        <span>{{ $row['city'] }}</span>
                        <strong>{{ $row['count'] }}</strong>
                    </div>
                @empty
                    <div class="text-muted small">No open orders</div>
                @endforelse
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="mb-0">Completed by city</h6>
                    <span class="badge text-bg-success">{{ $cityTotals['completed'] ?? 0 }}</span>
                </div>
                @forelse(($completedByCity ?? collect()) as $row)
                    <div class="d-flex justify-content-between small py-1 border-bottom">
                        <span>{{ $row['city'] }}</span>
                        <strong>{{ $row['count'] }}</strong>
                    </div>
                @empty
                    <div class="text-muted small">None</div>
                @endforelse
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="mb-0">Cancelled by city</h6>
                    <span class="badge text-bg-secondary">{{ $cityTotals['cancelled'] ?? 0 }}</span>
                </div>
                @forelse(($cancelledByCity ?? collect()) as $row)
                    <div class="d-flex justify-content-between small py-1 border-bottom">
                        <span>{{ $row['city'] }}</span>
                        <strong>{{ $row['count'] }}</strong>
                    </div>
                @empty
                    <div class="text-muted small">None</div>
                @endforelse
            </div>
        </div>
    </div>
</div>

</details>

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>Order list</span>
        <span class="small fw-normal text-muted">{{ $orders->total() }} {{ Str::plural('order', $orders->total()) }}</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">Customer</th>
                        <th scope="col">City</th>
                        <th scope="col">Total</th>
                        <th scope="col">Payment</th>
                        <th scope="col">Rider</th>
                        <th scope="col">Status</th>
                        <th scope="col">Created</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($orders as $order)
                        <tr>
                            <td><a href="{{ \App\Support\AdminNavigation::link('admin.orders.show', ['order' => $order]) }}" class="fw-semibold">#{{ $order->id }}</a></td>
                            <td>
                                {{ $order->customer_name }}<br>
                                <small class="text-muted">{{ $order->customer_phone }}</small>
                            </td>
                            <td>
                                <span class="badge text-bg-light border">{{ $order->destination_city }}</span>
                            </td>
                            <td>
                                <strong>{{ $order->currency ?? 'SAR' }} {{ number_format($order->total ?? 0, 2) }}</strong>
                            </td>
                            <td>
                                @if($order->payment_type === 'clear')
                                    <span class="fw-semibold">Paid online</span>
                                @else
                                    <span class="fw-semibold">{{ $order->prepaid_amount > 0 ? 'Split payment' : 'COD' }}</span>
                                    <div class="small text-muted text-nowrap">
                                        {{ $order->cod_collected ? 'Cash collected' : $order->currency . ' ' . number_format($order->codDueAmount(), 2) . ' due' }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                @if($order->rider)
                                    {{ $order->rider->user->name }}
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>
                                @include('admin.partials.order-status', ['status' => $order->status])
                            </td>
                            <td>{{ $order->created_at->format('d M Y, H:i') }}</td>
                            <td>
                                <div class="d-flex flex-wrap gap-1">
                                    <a href="{{ \App\Support\AdminNavigation::link('admin.orders.show', ['order' => $order]) }}" class="btn btn-sm btn-outline-primary admin-inline-icon" aria-label="View order {{ $order->id }}"><x-admin.icon name="arrow-up-right" /> View</a>
                                        @if(auth()->user()->hasPermission('orders.cancel') && $order->status !== \App\Models\Order::STATUS_CANCELLED)
                                        <a href="{{ \App\Support\AdminNavigation::link('admin.orders.show', ['order' => $order]) }}#cancel-order" class="btn btn-sm btn-outline-secondary">Cancel order</a>
                                        @endif
                                    @if(auth()->user()->hasPermission('orders.delete'))
                                        <x-admin.delete-order :order="$order" />
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center py-5 text-muted">
                                {{ $hasFilters ? 'No orders match these filters.' : 'No orders yet.' }}
                                @if($hasFilters)<a href="{{ route('admin.orders.index') }}">Clear filters</a>@endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @if($orders->hasPages())
        <div class="card-footer">
            {{ $orders->withQueryString()->links() }}
        </div>
    @endif
</div>
@endsection
