@extends('layouts.admin')

@section('title', 'Online Payments')

@section('content')
<div class="admin-page-heading">
    <div>
        <h1>Online Payments</h1>
        <p class="text-muted mb-0">Review full online payments, the online portion of split payments, and attached slips.</p>
    </div>
    @if(auth()->user()->hasPermission('cod.view'))
        <a href="{{ route('admin.riders.settlements', \Illuminate\Support\Arr::only($filters, ['date_from', 'date_to', 'city_id', 'rider_id'])) }}" class="btn btn-outline-primary">COD Collections</a>
    @endif
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-4">
        <div class="card admin-metric">
            <span class="admin-metric-icon"><x-admin.icon name="receipt" /></span>
            <strong class="admin-metric-value">{{ $payments->total() }}</strong>
            <span>Orders with online payment</span>
        </div>
    </div>
    <div class="col-sm-6 col-lg-4">
        <div class="card admin-metric">
            <span class="admin-metric-icon"><x-admin.icon name="credit-card" /></span>
            <div class="mt-2 fw-bold fs-5">
                @forelse($totals as $total)
                    <div>{{ $total->currency ?? 'SAR' }} {{ number_format($total->amount, 2) }}</div>
                @empty
                    <span>—</span>
                @endforelse
            </div>
            <span>Recorded online <small class="text-muted">(filtered total, including cancelled orders)</small></span>
        </div>
    </div>
</div>

@if($errors->any())
    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
@endif
<form method="GET" action="{{ route('admin.payments.online') }}" class="card mb-4">
    <div class="card-body">
        <div class="row g-3 align-items-end">
            @include('admin.partials.payment-filters')
            <div class="col-12 col-md-5">
                <label for="paymentSearch" class="form-label">Search payments</label>
                <input id="paymentSearch" name="q" type="search" class="form-control" value="{{ is_string(old('q')) ? old('q') : $search }}"
                       placeholder="Order number, customer name, or phone" maxlength="100">
            </div>
            <div class="col-12 col-md-4">
                <label for="onlineMethod" class="form-label">Payment method</label>
                <select id="onlineMethod" name="method" class="form-select">
                    <option value="">All online payments</option>
                    <option value="clear" @selected(old('method', $method) === 'clear')>Paid online in full</option>
                    <option value="split" @selected(old('method', $method) === 'split')>Split payment</option>
                </select>
            </div>
            <div class="col-12 col-md-3 d-flex flex-wrap gap-2">
                <button class="btn btn-primary" type="submit">Apply filters</button>
                <a href="{{ route('admin.payments.online') }}" class="btn btn-outline-secondary">Reset to last 7 days</a>
            </div>
        </div>
    </div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead>
                <tr>
                    <th scope="col">Recorded</th>
                    <th scope="col">Order / Customer</th>
                    <th scope="col">City</th>
                    <th scope="col">Rider</th>
                    <th scope="col">Method</th>
                    <th scope="col" class="text-end">Online amount</th>
                    <th scope="col">Cash portion</th>
                    <th scope="col">Order status</th>
                    <th scope="col">Payment slip</th>
                    @if(auth()->user()->hasPermission('payments.delete'))
                        <th scope="col">Actions</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse($payments as $order)
                    @php
                        $split = $order->payment_type === \App\Models\Order::PAYMENT_COD;
                        $currency = $order->currency ?? 'SAR';
                    @endphp
                    <tr>
                        <td class="text-nowrap">{{ ($order->payment_marked_online_at ?? $order->created_at)->format('d M Y, H:i') }}</td>
                        <td>
                            @if(auth()->user()->hasPermission('orders.view'))
                                <a href="{{ \App\Support\AdminNavigation::link('admin.orders.show', ['order' => $order]) }}" class="fw-semibold">#{{ $order->id }}</a>
                            @else
                                <strong>#{{ $order->id }}</strong>
                            @endif
                            <div>{{ $order->customer_name }}</div>
                        </td>
                        <td>{{ $order->city?->name ?? '—' }}</td>
                        <td>{{ $order->rider?->user?->name ?? 'Unassigned' }}</td>
                        <td>{{ $split ? 'Split payment' : 'Paid online' }}</td>
                        <td class="text-end text-nowrap fw-semibold">{{ $currency }} {{ number_format($order->online_amount, 2) }}</td>
                        <td class="text-nowrap">
                            @if($split)
                                {{ $currency }} {{ number_format($order->codDueAmount(), 2) }}
                                @if($order->cod_collected)
                                    <div class="small text-muted">Collected</div>
                                @elseif($order->status !== \App\Models\Order::STATUS_CANCELLED)
                                    <div class="small text-muted">Pending</div>
                                @endif
                            @else
                                —
                            @endif
                        </td>
                        <td>@include('admin.partials.order-status', ['status' => $order->status])</td>
                        <td>
                            @if($order->payment_slip_path)
                                <a class="btn btn-sm btn-outline-primary text-nowrap" href="{{ asset('storage/' . $order->payment_slip_path) }}"
                                   target="_blank" rel="noopener" aria-label="View payment slip for order {{ $order->id }}">View slip</a>
                            @else
                                <span class="text-muted text-nowrap">No slip</span>
                            @endif
                        </td>
                        @if(auth()->user()->hasPermission('payments.delete'))
                            <td>
                                <x-admin.delete-online-payment :order="$order">Delete</x-admin.delete-online-payment>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ auth()->user()->hasPermission('payments.delete') ? 10 : 9 }}" class="text-center text-muted py-4">No online payments match your filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($payments->hasPages())
        <div class="card-footer">{{ $payments->links() }}</div>
    @endif
</div>
@endsection
