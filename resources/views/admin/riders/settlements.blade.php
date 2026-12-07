@extends('layouts.admin')

@section('title', 'COD Collection History')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h2 class="mb-0">COD Collection History</h2>
        <div class="text-muted small">Permanent record of cash collected from riders</div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        @if(auth()->user()->hasPermission('orders.view') || auth()->user()->hasPermission('orders.manage'))
            <a href="{{ route('admin.payments.online') }}" class="btn btn-outline-primary btn-sm">Online Payments</a>
        @endif
        <a href="{{ route('admin.riders.index') }}" class="btn btn-outline-secondary btn-sm">Riders</a>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

{{-- Summary --}}
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Total collected</div>
                <div class="fs-4 fw-bold text-success">SAR {{ number_format($totals['amount'], 2) }}</div>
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
                <div class="text-muted small">Items sold</div>
                <div class="fs-4 fw-bold">{{ $totals['items'] }}</div>
            </div>
        </div>
    </div>
</div>

{{-- Filter --}}
<form method="GET" class="card mb-4">
    <div class="card-body d-flex flex-wrap gap-2 align-items-end">
        <div>
            <label class="form-label mb-1">Rider</label>
            <select name="rider_id" class="form-select form-select-sm" style="min-width:220px">
                <option value="">All riders</option>
                @foreach($riders as $r)
                    <option value="{{ $r->id }}" @selected(request('rider_id') == $r->id)>
                        {{ $r->user->name ?? 'Rider #'.$r->id }}
                    </option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-dark btn-sm">Filter</button>
        <a href="{{ route('admin.riders.settlements') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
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
                            <a href="{{ route('admin.riders.history', $s->rider_id) }}">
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
                                    <a href="{{ route('admin.orders.show', $oid) }}">#{{ $oid }}</a>@if(!$loop->last), @endif
                                @endforeach
                            </span>
                        </td>
                        <td>{{ $s->collector->name ?? '—' }}</td>
                        <td>
                            <x-admin.protected-delete :action="route('admin.riders.settlements.destroy', $s)"
                                :title="'Delete collection #' . $s->id . '?'"
                                description="This removes the collection from totals and reopens its orders for settlement.">
                                Delete
                            </x-admin.protected-delete>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="text-center text-muted py-5">No cash collections yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($settlements->hasPages())
        <div class="card-footer">{{ $settlements->withQueryString()->links() }}</div>
    @endif
</div>
@endsection
