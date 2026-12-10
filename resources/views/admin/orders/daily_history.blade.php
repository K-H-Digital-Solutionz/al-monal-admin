@extends('layouts.admin')

@section('title', 'Order History (Day-wise)')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h2 class="mb-0">Order History — Day wise</h2>
        @if(auth()->user()->hasPermission('orders.view'))
    <a href="{{ route('admin.orders.index') }}" class="btn btn-outline-secondary btn-sm">Orders list</a>
        @endif
</div>

<form method="GET" class="card border-0 shadow-sm mb-3">
    <div class="card-body row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label">From</label>
            <input type="date" name="date_from" class="form-control" value="{{ $dateFrom }}">
        </div>
        <div class="col-md-3">
            <label class="form-label">To</label>
            <input type="date" name="date_to" class="form-control" value="{{ $dateTo }}">
        </div>
        <div class="col-md-3">
            <label class="form-label">City</label>
            <select name="city_id" class="form-select">
                <option value="">All cities</option>
                @foreach($cities as $c)
                    <option value="{{ $c->id }}" @selected(($cityId ?? '') == $c->id)>{{ $c->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <button class="btn btn-dark w-100">Filter</button>
        </div>
    </div>
</form>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Total orders</div>
                <div class="fs-4 fw-bold">{{ $totals['total_orders'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Completed</div>
                <div class="fs-4 fw-bold text-success">{{ $totals['completed'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Pending</div>
                <div class="fs-4 fw-bold text-warning">{{ $totals['pending'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Items</div>
                <div class="fs-4 fw-bold">{{ $totals['items_count'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">COD collection value</div>
                <div class="fs-5 fw-bold">SAR {{ number_format($totals['cod_amount'], 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Paid / Clear value</div>
                <div class="fs-5 fw-bold">SAR {{ number_format($totals['paid_amount'], 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small">Total order value</div>
                <div class="fs-5 fw-bold">SAR {{ number_format($totals['total_amount'], 2) }}</div>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Date</th>
                    <th class="text-center">Total</th>
                    <th class="text-center">Completed</th>
                    <th class="text-center">Pending</th>
                    <th class="text-center">Cancelled</th>
                    <th class="text-center">Items</th>
                    <th class="text-center">COD ord</th>
                    <th class="text-center">Paid ord</th>
                    <th class="text-end">COD amount</th>
                    <th class="text-end">Paid amount</th>
                    <th class="text-end">Total amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse($byDay as $row)
                    <tr>
                        <td class="fw-semibold">{{ \Carbon\Carbon::parse($row->day)->format('d M Y (D)') }}</td>
                        <td class="text-center">{{ $row->total_orders }}</td>
                        <td class="text-center text-success">{{ $row->completed }}</td>
                        <td class="text-center text-warning">{{ $row->pending }}</td>
                        <td class="text-center text-muted">{{ $row->cancelled }}</td>
                        <td class="text-center">{{ $row->items_count }}</td>
                        <td class="text-center">{{ $row->cod_orders }}</td>
                        <td class="text-center">{{ $row->paid_orders }}</td>
                        <td class="text-end">SAR {{ number_format((float)$row->cod_amount, 2) }}</td>
                        <td class="text-end">SAR {{ number_format((float)$row->paid_amount, 2) }}</td>
                        <td class="text-end fw-semibold">SAR {{ number_format((float)$row->total_amount, 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="11" class="text-center text-muted py-5">No orders in this date range</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
