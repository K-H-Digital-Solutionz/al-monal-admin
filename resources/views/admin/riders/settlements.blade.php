@extends('layouts.admin')

@section('title', 'COD Collection History')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h2 class="mb-0">COD Collection History</h2>
        <div class="text-muted small">Cash collected from riders for the selected dates and filters.</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
            @if(auth()->user()->hasPermission('payments.view'))
            <a href="{{ route('admin.payments.online', \Illuminate\Support\Arr::only($filters, ['date_from', 'date_to', 'city_id', 'rider_id'])) }}" class="btn btn-outline-primary btn-sm">Online Payments</a>
            @endif
            @if(auth()->user()->hasPermission('riders.view'))
            <a href="{{ route('admin.riders.index') }}" class="btn btn-outline-secondary btn-sm">Riders</a>
            @endif
    </div>
</div>

{{-- Summary --}}
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Total collected</div>
                <div class="fs-4 fw-bold text-success">
                    @forelse($currencyTotals as $total)
                        <div>{{ $total->currency ?? 'SAR' }} {{ number_format($total->amount, 2) }}</div>
                    @empty
                        <div>SAR 0.00</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Collections</div>
                <div class="fs-4 fw-bold">{{ $totals['count'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Orders settled</div>
                <div class="fs-4 fw-bold">{{ $totals['orders'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Items settled</div>
                <div class="fs-4 fw-bold">{{ $totals['items'] }}</div>
            </div>
        </div>
    </div>
</div>

@if($errors->any())
    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
@endif
<form method="GET" action="{{ route('admin.riders.settlements') }}" class="card mb-4">
    <div class="card-body">
        <div class="row g-3">
            @include('admin.partials.payment-filters')
        </div>
        <div class="d-flex flex-wrap gap-2 mt-3">
            <button type="submit" class="btn btn-primary">Apply filters</button>
            <a href="{{ route('admin.riders.settlements') }}" class="btn btn-outline-secondary">Reset to last 7 days</a>
            @if($selectedRider = $riders->firstWhere('id', $filters['rider_id']))
                <a href="{{ \App\Support\AdminNavigation::link('admin.riders.history', ['rider' => $selectedRider]) }}" class="btn btn-outline-primary">Open rider settlement</a>
            @endif
        </div>
        @if($filters['city_id'])
            <p class="small text-muted mb-0 mt-3">Showing whole settlements that include an order from this city. Amounts include all orders in those settlements.</p>
        @endif
    </div>
</form>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Date</th>
                    <th>Rider</th>
                    <th>Amount</th>
                    <th>Orders</th>
                    <th>COD / Paid breakdown</th>
                    <th>Items</th>
                    <th>Order IDs</th>
                    <th>Collected by</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($settlements as $s)
                    <tr>
                        <td>{{ $s->id }}</td>
                        <td>{{ $s->created_at->format('d M Y, H:i') }}</td>
                        <td>
                            <a href="{{ \App\Support\AdminNavigation::link('admin.riders.history', ['rider' => $s->rider_id]) }}">
                                {{ $s->rider->user->name ?? '—' }}
                            </a>
                        </td>
                        <td class="fw-bold text-success">
                            {{ $s->currency }} {{ number_format($s->amount, 2) }}
                        </td>
                        <td>{{ $s->orders_count }}</td>
                        <td class="small">
                            <div><strong>COD:</strong> {{ $s->cod_orders_count ?? $s->orders_count }} ord / {{ $s->cod_items_count ?? $s->items_count }} items</div>
                            <div><strong>Online paid in this settlement:</strong> {{ $s->clear_orders_count ?? 0 }} ord / {{ $s->clear_items_count ?? 0 }} items</div>
                            <div class="text-muted">{{ $s->currency }} {{ number_format($s->amount, 2) }} collected</div>
                        </td>
                        <td>{{ $s->items_count }}</td>
                        <td>
                            <span class="small text-muted">
                                @foreach(array_merge($s->order_ids ?? [], $s->clear_order_ids ?? []) as $oid)
                                        @if(auth()->user()->hasPermission('orders.view'))
                                        <a href="{{ \App\Support\AdminNavigation::link('admin.orders.show', ['order' => $oid]) }}">#{{ $oid }}</a>
                                    @else
                                        #{{ $oid }}
                                        @endif
                                    @if(!$loop->last), @endif
                                @endforeach
                            </span>
                        </td>
                        <td>{{ $s->collector->name ?? '—' }}</td>
                        <td>
                            @if(auth()->user()->hasPermission('cod.delete'))
                            <x-admin.protected-delete :action="route('admin.riders.settlements.destroy', $s)"
                                :title="'Delete collection #' . $s->id . '?'"
                                description="This removes the collection from totals and reopens its orders for settlement.">
                                Delete
                            </x-admin.protected-delete>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="text-center text-muted py-5">No cash collections match your filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($settlements->hasPages())
        <div class="card-footer">{{ $settlements->links() }}</div>
    @endif
</div>
@endsection
