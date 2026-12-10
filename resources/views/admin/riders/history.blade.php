@extends('layouts.admin')

@section('title', 'Rider History — ' . $rider->user->name)

@section('content')
@if(session('success'))
<div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="alert alert-danger">{{ session('error') }}</div>
@endif

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
        <h2 class="mb-0">{{ $rider->user->name }}</h2>
        <div class="text-muted small">{{ $rider->user->email }} · {{ $rider->user->phone ?? '—' }}</div>
    </div>
    <div class="d-flex gap-2">
        @if(!$rider->trashed() && auth()->user()->hasPermission('riders.edit'))
            <a href="{{ \App\Support\AdminNavigation::link('admin.riders.edit', ['rider' => $rider]) }}" class="btn btn-outline-primary btn-sm">Edit</a>
        @endif
        <a href="{{ \App\Support\AdminNavigation::back(route(auth()->user()->hasPermission('riders.history') ? 'admin.riders.index' : 'admin.riders.settlements')) }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>
</div>

@if(auth()->user()->hasPermission('riders.history'))
{{-- Month filter --}}
<form method="GET" class="card mb-4">
    <div class="card-body d-flex flex-wrap gap-2 align-items-end">
        <div>
            <label class="form-label mb-1">Filter by month</label>
            <select name="month" class="form-select form-select-sm" style="min-width:160px">
                <option value="">All time</option>
                @foreach($availableMonths as $m)
                    <option value="{{ $m }}" @selected($month === $m)>{{ \Carbon\Carbon::createFromFormat('Y-m', $m)->format('M Y') }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-dark btn-sm">Apply</button>
        @if($month)
            <a href="{{ route('admin.riders.history', ['rider' => $rider] + \App\Support\AdminNavigation::context()) }}" class="btn btn-outline-secondary btn-sm">Clear</a>
        @endif
    </div>
</form>

{{-- Summary cards --}}
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body">
                <div class="text-muted small">Completed deliveries</div>
                <div class="fs-3 fw-bold">{{ $summary['total_completed'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body">
                <div class="text-muted small">Pending COD with rider</div>
                <div class="fs-3 fw-bold text-success">{{ $summary['currency'] }} {{ number_format($summary['total_cash'], 2) }}</div>
                <div class="small text-muted">{{ $summary['total_cod_orders'] }} pending · Settled: {{ $summary['currency'] }} {{ number_format($summary['total_cash_settled'] ?? 0, 2) }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body">
                <div class="text-muted small">Clear (paid) orders</div>
                <div class="fs-3 fw-bold">{{ $summary['total_clear'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body">
                <div class="text-muted small">Status</div>
                @if($rider->status === 'active')
                    <span class="badge bg-success fs-6">Active</span>
                @else
                    <span class="badge bg-secondary fs-6">Inactive</span>
                @endif
                <div class="small text-muted mt-1">{{ $rider->vehicle_type ?? '—' }} {{ $rider->vehicle_number }}</div>
            </div>
        </div>
    </div>
</div>



<form method="GET" action="{{ route('admin.riders.history', $rider) }}" class="card border-0 shadow-sm mb-3">
    @if($returnUrl = \App\Support\AdminNavigation::context()['back'] ?? null)
        <input type="hidden" name="back" value="{{ $returnUrl }}">
    @endif
    <div class="card-body row g-2 align-items-end">
        <div class="col-md-2">
            <label class="form-label">Payment</label>
            <select name="payment_type" class="form-select">
                <option value="">All</option>
                <option value="cod" {{ ($paymentType ?? '')=='cod'?'selected':'' }}>COD</option>
                <option value="clear" {{ ($paymentType ?? '')=='clear'?'selected':'' }}>Paid / Clear</option>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label">From</label>
            <input type="date" name="date_from" class="form-control" value="{{ $dateFrom ?? '' }}">
        </div>
        <div class="col-md-2">
            <label class="form-label">To</label>
            <input type="date" name="date_to" class="form-control" value="{{ $dateTo ?? '' }}">
        </div>
        <div class="col-md-2">
            <label class="form-label">Month</label>
            <select name="month" class="form-select">
                <option value="">All months</option>
                @foreach(($availableMonths ?? []) as $m)
                    <option value="{{ $m }}" @selected(($month ?? '') == $m)>{{ $m }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-2">
            <button class="btn btn-dark w-100">Filter</button>
        </div>
        <div class="col-md-2">
            <a href="{{ route('admin.riders.history', ['rider' => $rider] + \App\Support\AdminNavigation::context()) }}" class="btn btn-outline-secondary w-100">Reset</a>
        </div>
    </div>
</form>


<div class="card border-0 shadow-sm mb-3">
    <div class="card-body row g-3">
        <div class="col-md-4">
            <div class="text-muted small">Status</div>
            <span class="badge {{ $rider->status === 'active' ? 'bg-success' : 'bg-secondary' }}">{{ $rider->trashed() ? 'Deleted' : $rider->status }}</span>
        </div>
        <div class="col-md-4">
            <div class="text-muted small">Duty started</div>
            <strong>{{ optional($rider->duty_started_at)->format('d M Y, h:i A') ?? '—' }}</strong>
            @if($rider->status_changed_at && !$rider->isActive())
                <div class="small text-muted">Off duty since {{ $rider->status_changed_at->format('d M Y, h:i A') }}</div>
            @endif
        </div>
        <div class="col-md-4">
            <div class="text-muted small">Live location</div>
                @if(auth()->user()->hasPermission('riders.location') && $rider->last_lat && $rider->last_lng)
                <a href="https://www.google.com/maps?q={{ $rider->last_lat }},{{ $rider->last_lng }}" target="_blank">
                    {{ number_format((float)$rider->last_lat, 5) }}, {{ number_format((float)$rider->last_lng, 5) }}
                </a>
                <div class="small text-muted">{{ optional($rider->location_updated_at)->diffForHumans() }}</div>
            @else
                <span class="text-muted">No GPS</span>
                @endif
        </div>
    </div>
</div>
@endif
@if(($cashToCollect > 0 || $pendingPaidCount > 0) && auth()->user()->hasPermission('cod.view'))
<div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        @if($cashToCollect > 0)
            <strong>Cash to collect:</strong>
            {{ $summary['currency'] }} {{ number_format($cashToCollect, 2) }}
        @endif
        @if($pendingPaidCount > 0)
            <div><strong>Online paid orders to close:</strong> {{ $pendingPaidCount }}</div>
        @endif
    </div>
    @if(auth()->user()->hasPermission('cod.collect'))
    <form method="POST" action="{{ route('admin.riders.settle', $rider) }}"
          onsubmit="return confirm('Settle all pending orders shown above for this rider?');">
        @csrf
        <button type="submit" class="btn btn-dark btn-sm">
            <x-admin.icon name="cash-stack" /> {{ $cashToCollect > 0 ? 'Collect cash and settle orders' : 'Close online paid orders' }}
        </button>
    </form>
    @endif
</div>
@endif

@if(auth()->user()->hasPermission('riders.history'))
<div class="row g-4">
    {{-- Month wise --}}
    <div class="col-lg-6">
        <div class="card">
            <div class="card-body">
                <h5 class="mb-3">Month-wise</h5>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Month</th>
                                <th class="text-center">Delivered</th>
                                <th class="text-center">COD cash orders</th>
                                <th class="text-end">Cash received</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($byMonth as $row)
                            <tr>
                                <td class="fw-medium">
                                    <a href="{{ route('admin.riders.history', ['rider' => $rider, 'month' => $row->month] + \App\Support\AdminNavigation::context()) }}">
                                        {{ \Carbon\Carbon::createFromFormat('Y-m', $row->month)->format('M Y') }}
                                    </a>
                                </td>
                                <td class="text-center">{{ $row->completed_count }}</td>
                                <td class="text-center">{{ $row->cash_orders }}</td>
                                <td class="text-end text-success fw-semibold">{{ number_format($row->cash_amount, 2) }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="4" class="text-muted text-center py-4">No data yet</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- Day wise --}}
    <div class="col-lg-6">
        <div class="card">
            <div class="card-body">
                <h5 class="mb-3">Day-wise @if($month)<span class="text-muted fw-normal small">({{ $month }})</span>@endif</h5>
                <div class="table-responsive" style="max-height:420px;overflow:auto">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th>Date</th>
                                <th class="text-center">Delivered</th>
                                <th class="text-center">COD cash orders</th>
                                <th class="text-end">Cash received</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($byDay as $row)
                            <tr>
                                <td class="fw-medium">{{ \Carbon\Carbon::parse($row->day)->format('d M Y') }}</td>
                                <td class="text-center">{{ $row->completed_count }}</td>
                                <td class="text-center">{{ $row->cash_orders }}</td>
                                <td class="text-end text-success">{{ number_format($row->cash_amount, 2) }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="4" class="text-muted text-center py-4">No data yet</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>


<div class="card mt-4">
    <div class="card-body">
        <h5 class="mb-3">Completed and cancelled orders</h5>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Customer</th>
                        <th>Payment</th>
                        <th class="text-end">Amount</th>
                        <th>COD</th>
                        <th>Status</th>
                        <th>Closed at</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentOrders as $order)
                    <tr>
                        <td><strong>#{{ $order->id }}</strong></td>
                        <td>
                            {{ $order->customer_name }}
                            <div class="small text-muted">{{ $order->customer_phone }}</div>
                        </td>
                        <td>
                            @if(($order->payment_type ?? 'cod') === 'clear')
                                <span class="badge bg-success">Clear</span>
                            @else
                                <span class="badge bg-warning text-dark">{{ $order->prepaid_amount > 0 ? 'Split' : 'COD' }}</span>
                                @if($order->prepaid_amount > 0)
                                    <div class="small text-muted">Online {{ $order->currency }} {{ number_format($order->prepaid_amount, 2) }}</div>
                                    <div class="small text-muted">Cash {{ $order->currency }} {{ number_format($order->codDueAmount(), 2) }}</div>
                                @endif
                            @endif
                        </td>
                        <td class="text-end">{{ $order->currency ?? 'SAR' }} {{ number_format($order->total ?? 0, 2) }}</td>
                        <td>
                            @if(($order->payment_type ?? '') === 'cod')
                                @if($order->cod_collected)
                                    <span class="badge bg-success">Collected</span>
                                @else
                                    <span class="badge bg-danger">Pending</span>
                                @endif
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            @include('admin.partials.order-status', ['status' => $order->status])
                            @if($order->cancel_reason)<div class="small text-muted">{{ $order->cancel_reason }}</div>@endif
                        </td>
                        <td class="small text-muted">{{ optional($order->completed_at ?? $order->updated_at)->format('d M Y H:i') }}</td>
                        <td>
                                @if(auth()->user()->hasPermission('orders.view'))
                                <a href="{{ \App\Support\AdminNavigation::link('admin.orders.show', ['order' => $order]) }}" class="btn btn-sm btn-outline-secondary">View</a>
                                @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="text-center text-muted py-4">No completed or cancelled orders</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $recentOrders->links() }}</div>
    </div>
</div>


@endif

@if(auth()->user()->hasPermission('cod.view'))
{{-- Permanent COD collection history for this rider --}}
<div class="card border-0 shadow-sm mt-4">
    <div class="card-body">
        @php $canDeleteCollection = auth()->user()->hasPermission('cod.delete'); @endphp
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0">COD collections from this rider</h5>
                @if(auth()->user()->hasPermission('cod.view'))
                <a href="{{ route('admin.riders.settlements', ['rider_id' => $rider->id]) }}" class="btn btn-sm btn-outline-dark">All collections</a>
                @endif
        </div>
        @if(isset($settlements) && $settlements->count())
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Amount</th>
                            <th>Orders</th>
                            <th>Items</th>
                            <th>Order IDs</th>
                            <th>By</th>
                            @if($canDeleteCollection)<th>Actions</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($settlements as $s)
                        <tr>
                            <td>{{ $s->created_at->format('d M Y, H:i') }}</td>
                            <td class="fw-semibold text-success">{{ $s->currency }} {{ number_format($s->amount, 2) }}</td>
                            <td>{{ $s->orders_count }}</td>
                            <td>{{ $s->items_count }}</td>
                            <td class="small">
                                @foreach(array_merge($s->order_ids ?? [], $s->clear_order_ids ?? []) as $oid)
                                        @if(auth()->user()->hasPermission('orders.view'))
                                        <a href="{{ \App\Support\AdminNavigation::link('admin.orders.show', ['order' => $oid]) }}">#{{ $oid }}</a>
                                    @else
                                        #{{ $oid }}
                                        @endif
                                    @if(!$loop->last), @endif
                                @endforeach
                            </td>
                            <td>{{ $s->collector->name ?? '—' }}</td>
                            @if($canDeleteCollection)
                                <td>
                                    <x-admin.protected-delete :action="route('admin.riders.settlements.destroy', $s)"
                                        :title="'Delete collection #' . $s->id . '?'"
                                        description="This removes the collection from totals and reopens its orders for settlement.">
                                        Delete
                                    </x-admin.protected-delete>
                                </td>
                            @endif
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="text-muted mb-0">No collections recorded yet for this rider.</p>
        @endif
    </div>
</div>

@endif

@endsection
