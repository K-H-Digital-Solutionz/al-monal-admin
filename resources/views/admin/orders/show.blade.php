@extends('layouts.admin')

@section('title', 'Order #' . $order->id)

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <h1 class="mb-0">Order #{{ $order->id }}</h1>
    <div class="d-flex gap-2">
        @if(auth()->user()->hasPermission('orders.edit'))
        <a href="{{ \App\Support\AdminNavigation::link('admin.orders.edit', ['order' => $order]) }}" class="btn btn-dark btn-sm">
            <x-admin.icon name="pencil-square" /> Edit
        </a>
        <x-admin.delete-order :order="$order" />
        @endif
        <a href="{{ \App\Support\AdminNavigation::back(route('admin.orders.index')) }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>
</div>

@php $orderErrors = collect($errors->getMessages())->except(['deletion', 'current_password'])->flatten(); @endphp
@if($orderErrors->isNotEmpty())
<div class="alert alert-danger" role="alert">
    <ul class="mb-0">@foreach($orderErrors as $message)<li>{{ $message }}</li>@endforeach</ul>
</div>
@endif
@if($order->status === \App\Models\Order::STATUS_CANCELLED)
    <section class="alert alert-danger" aria-labelledby="cancellationHeading">
        <h2 class="h6 fs-6 mb-1" id="cancellationHeading"><x-admin.icon name="x-circle" /> Order cancelled</h2>
        <p class="mb-0">{{ $order->cancel_reason ?: 'No cancellation reason was recorded.' }}</p>
    </section>
@endif

@php
    $riderEdits = $order->statusHistories->filter(fn ($h) => str_contains($h->notes ?? '', 'RIDER EDITED'));
@endphp
@if($riderEdits->isNotEmpty())
<div class="alert alert-warning border-warning mb-4">
    <div class="d-flex align-items-start gap-2">
        <x-admin.icon name="exclamation-triangle-fill" class="fs-5" />
        <div>
            <strong>Rider edited order items</strong>
            <span class="badge bg-dark ms-1">{{ $riderEdits->count() }} change(s)</span>
            <div class="small mb-0 mt-1">No approval needed. See BEFORE / AFTER details in Status History below.</div>
        </div>
    </div>
</div>
@endif


<div class="row g-4">
    <div class="col-lg-8">
        {{-- Customer & locations --}}
        <div class="card mb-3">
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6 mb-3 mb-md-0">
                        <div class="text-muted small mb-1">Customer</div>
                        <div class="fw-semibold fs-5">{{ $order->customer_name }}</div>
                        <div class="text-secondary">{{ $order->customer_phone }}</div>
                        @if($order->customer_notes)
                            <div class="text-muted small mt-1">{{ $order->customer_notes }}</div>
                        @endif
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small mb-1">Status</div>
                        @include('admin.partials.order-status', ['status' => $order->status])
                        <div class="small text-muted mt-2">Created by: {{ $order->creator->name ?? 'N/A' }}</div>
                        <div class="small text-muted">{{ $order->created_at->format('d M Y, h:i A') }}</div>
                        @if($order->rider)
                            <div class="small mt-1">Rider: <strong>{{ $order->rider->user->name ?? '—' }}</strong></div>
                        @else
                            <div class="small text-muted mt-1">Waiting for rider to accept</div>
                        @endif
                    </div>
                </div>
                <hr>
                <div class="row">
                    <div class="col-md-6 mb-3 mb-md-0">
                        <div class="text-success small fw-semibold mb-1"><x-admin.icon name="geo-alt" /> Pickup</div>
                        <div>{{ $order->pickup_address }}</div>
                        @if($order->pickup_lat)
                            <div class="small text-muted">{{ $order->pickup_lat }}, {{ $order->pickup_lng }}</div>
                        @endif
                    </div>
                    <div class="col-md-6">
                        <div class="text-danger small fw-semibold mb-1"><x-admin.icon name="geo-alt" /> Destination</div>
                        <div>{{ $order->destination_address }}</div>
                        @if($order->destination_lat)
                            <div class="small text-muted">{{ $order->destination_lat }}, {{ $order->destination_lng }}</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        {{-- Items --}}
        <div class="card mb-3">
            <div class="card-body">
                <h5 class="mb-3">Order Items</h5>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Item</th>
                                <th class="text-end">Price</th>
                                <th class="text-center">Qty</th>
                                <th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($order->items as $item)
                            <tr>
                                <td class="fw-medium">{{ $item->name }}</td>
                                <td class="text-end">{{ $order->currency }} {{ number_format($item->unit_price, 2) }}</td>
                                <td class="text-center">{{ $item->quantity }}</td>
                                <td class="text-end">{{ $order->currency }} {{ number_format($item->line_total, 2) }}</td>
                            </tr>
                            @empty
                            <tr><td colspan="4" class="text-muted">No items</td></tr>
                            @endforelse
                        </tbody>
                        @if($order->items->count())
                        <tfoot>
                            <tr>
                                <td colspan="3" class="text-end text-muted">Subtotal · {{ $order->items->sum('quantity') }} items</td>
                                <td class="text-end">{{ $order->currency }} {{ number_format($order->subtotal, 2) }}</td>
                            </tr>
                            <tr>
                                <td colspan="3" class="text-end text-muted">Shipping</td>
                                <td class="text-end">{{ $order->currency }} {{ number_format($order->shipping, 2) }}</td>
                            </tr>
                            <tr>
                                <td colspan="3" class="text-end fw-bold">Total</td>
                                <td class="text-end fw-bold text-dark">{{ $order->currency }} {{ number_format($order->total, 2) }}</td>
                            </tr>
                        </tfoot>
                        @endif
                    </table>
                </div>
            </div>
        </div>

        {{-- History --}}
        <div class="card mb-3">
            <div class="card-body">
                <h5 class="mb-3">Status History</h5>
                @forelse($order->statusHistories as $h)
                @php $isRiderEdit = str_contains($h->notes ?? '', 'RIDER EDITED'); @endphp
                <div class="d-flex gap-3 pb-3 mb-3 {{ !$loop->last ? 'border-bottom' : '' }} {{ $isRiderEdit ? 'p-3 rounded border border-warning bg-warning bg-opacity-10' : '' }}">
                    <div class="mt-1">
                        <span class="d-inline-block rounded-circle {{ $isRiderEdit ? 'bg-warning' : 'bg-dark' }}" style="width:8px;height:8px;"></span>
                    </div>
                    <div class="flex-grow-1">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="fw-semibold">{{ str_replace('_', ' ', $h->status) }}</span>
                            @if($isRiderEdit)
                                <span class="badge text-bg-warning">Rider edit</span>
                            @endif
                        </div>
                        @if($h->notes)
                            @if($isRiderEdit)
                                <pre class="small mb-1 mt-2 p-2 bg-white border rounded" style="white-space:pre-wrap;font-family:ui-monospace,monospace;">{{ $h->notes }}</pre>
                            @else
                                <div class="small text-secondary">{{ $h->notes }}</div>
                            @endif
                        @endif
                        <div class="small text-muted">{{ $h->created_at->format('d M Y, H:i') }}
                            @if($h->changedBy) · {{ $h->changedBy->name }} @endif
                        </div>
                    </div>
                </div>
                @empty
                <p class="text-muted mb-0">No history yet.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card mb-3">
            <div class="card-body">
                <h5 class="mb-3">Payment</h5>
                @if(($order->payment_type ?? 'cod') === 'clear')
                    <span class="badge bg-success fs-6 mb-2">Paid online</span>
                    <p class="text-muted small mb-0">Customer already paid. No collection needed.</p>
                @else
                    <span class="badge bg-warning text-dark fs-6 mb-2">{{ $order->prepaid_amount > 0 ? 'Split payment' : 'COD' }}</span>
                    @if($order->prepaid_amount > 0)
                        <p class="mb-2">Paid online: {{ $order->currency }} {{ number_format($order->prepaid_amount, 2) }}</p>
                    @endif
                    <p class="mb-2">Collect:
                        <strong class="fs-5">{{ $order->currency ?? 'SAR' }} {{ number_format($order->codDueAmount(), 2) }}</strong>
                    </p>
                    @if($order->cod_collected ?? false)
                        <span class="badge bg-success">Collected</span>
                        @if($order->cod_collected_at)
                            <div class="small text-muted mt-1">{{ $order->cod_collected_at->format('d M Y, H:i') }}</div>
                        @endif
                    @else
                        <span class="badge bg-danger">Not collected yet</span>
                    @endif
                @endif

                @if($order->online_payment_removed_at)
                    <div class="small text-muted mt-2">Online payment entry removed {{ $order->online_payment_removed_at->format('d M Y, H:i') }}.</div>
                @elseif(auth()->user()->hasPermission('payments.delete') && $order->hasRecordedOnlinePayment())
                    <div class="mt-3">
                        <x-admin.delete-online-payment :order="$order">Delete online payment</x-admin.delete-online-payment>
                    </div>
                @endif

                @if(!empty($order->payment_slip_path))
                    <hr>
                    <h6 class="mb-2">Payment proof</h6>
                    @if($order->payment_marked_online_at)
                        <div class="small text-muted mb-2">Uploaded: {{ $order->payment_marked_online_at->format('d M Y, H:i') }}</div>
                    @endif
                    <a href="{{ asset('storage/' . $order->payment_slip_path) }}" target="_blank" rel="noopener">
                        <img src="{{ asset('storage/' . $order->payment_slip_path) }}"
                             alt="Payment slip"
                             class="img-fluid rounded border"
                             style="max-height:320px;width:100%;object-fit:contain;background:#f8fafc;">
                    </a>
                    <div class="mt-2">
                        <a href="{{ asset('storage/' . $order->payment_slip_path) }}"
                           target="_blank" class="btn btn-sm btn-outline-dark">
                            <x-admin.icon name="box-arrow-up-right" /> Open full size
                        </a>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- Admin assign rider (optional — riders can still self-accept unassigned jobs) --}}
@if(auth()->user()->hasPermission('orders.assign') && !in_array($order->status, [\App\Models\Order::STATUS_COMPLETED, \App\Models\Order::STATUS_CANCELLED], true))
<div class="card mb-3 border-0 shadow-sm">
    <div class="card-body">
        <h5 class="mb-3"><x-admin.icon name="person-check" /> Assign rider</h5>
        @if($order->rider)
            <p class="mb-2">Current: <strong>{{ $order->rider->user->name ?? 'Rider #'.$order->rider->id }}</strong>
                <span class="badge {{ ($order->rider->status ?? '') === 'active' ? 'bg-success' : 'bg-secondary' }}">{{ $order->rider->status ?? '' }}</span>
            </p>
            @if(auth()->user()->hasPermission('riders.location') && $order->rider->last_lat && $order->rider->last_lng)
                <div class="small mb-2">
                    <x-admin.icon name="geo-alt" /> Live location:
                    <a href="https://www.google.com/maps?q={{ $order->rider->last_lat }},{{ $order->rider->last_lng }}" target="_blank" rel="noopener">
                        {{ number_format((float)$order->rider->last_lat, 6) }}, {{ number_format((float)$order->rider->last_lng, 6) }}
                    </a>
                    @if($order->rider->location_updated_at)
                        <span class="text-muted">· updated {{ $order->rider->location_updated_at->diffForHumans() }}</span>
                    @endif
                </div>
            @endif
            @if($order->rider->duty_started_at || $order->rider->status_changed_at)
                <div class="small text-muted mb-2">
                    @if($order->rider->duty_started_at)
                        Duty started: <strong>{{ $order->rider->duty_started_at->format('d M Y, h:i A') }}</strong>
                    @endif
                    @if($order->rider->status_changed_at)
                        · Status changed: {{ $order->rider->status_changed_at->format('d M Y, h:i A') }}
                    @endif
                </div>
            @endif
        @else
            <p class="text-muted small">Not assigned — waiting for rider accept, or assign manually below.</p>
        @endif
        <form method="POST" action="{{ route('admin.orders.assign', $order) }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-8">
                <label class="form-label">Rider approved for destination city</label>
                <select name="rider_id" class="form-select" required>
                    <option value="">Select rider…</option>
                    @foreach(($riders ?? []) as $r)
                        <option value="{{ $r->id }}" @selected($order->assigned_rider_id == $r->id)>
                            {{ $r->user->name ?? ('Rider #'.$r->id) }}
                            [{{ strtoupper($r->status ?? '—') }}]
                            @if($r->vehicle_number) — {{ $r->vehicle_number }} @endif
                            @if(auth()->user()->hasPermission('riders.location') && $r->last_lat)
                                · GPS {{ number_format((float)$r->last_lat, 5) }},{{ number_format((float)$r->last_lng, 5) }}
                                @if($r->location_updated_at) ({{ $r->location_updated_at->diffForHumans() }}) @endif
                            @endif
                        </option>
                    @endforeach
                </select>
                @if($riders->isEmpty())<div class="form-text">No riders are approved for this destination city.</div>@endif
            </div>
            <div class="col-md-4">
                <button class="btn btn-dark w-100">Assign</button>
            </div>
        </form>
    </div>
</div>
@endif


@if(auth()->user()->hasPermission('orders.status'))
<div class="card mb-3 border-0 shadow-sm">
    <div class="card-body">
        <form method="POST" action="{{ route('admin.orders.status', $order) }}" class="d-flex flex-wrap align-items-end gap-2">
            @csrf
            <div>
                <label for="order-status" class="form-label">Order status</label>
                <select name="status" id="order-status" class="form-select">
                    @foreach(\App\Models\Order::statuses() as $status)
                        @continue($status === \App\Models\Order::STATUS_CANCELLED && $order->status !== $status)
                        <option value="{{ $status }}" @selected($order->status === $status)>{{ str_replace('_', ' ', $status) }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn btn-outline-primary">Update status</button>
        </form>
    </div>
</div>
@endif

@if($order->status !== \App\Models\Order::STATUS_CANCELLED && auth()->user()->hasPermission('orders.cancel'))
<div id="cancel-order" class="card mb-3 border-danger border-opacity-25">
    <div class="card-body">
        <h5 class="text-danger mb-3"><x-admin.icon name="x-circle" /> Cancel order</h5>
        <p class="small text-muted">Admin can cancel anytime. Rider will not see it in Available / My Jobs. If assigned, it appears under Done with this reason.</p>
        <form method="POST" action="{{ route('admin.orders.cancel', $order) }}" class="row g-2" onsubmit="return confirm('Cancel this order?');">
            @csrf
            <div class="col-md-9">
                <label for="cancelReason" class="visually-hidden">Cancellation reason</label>
                <select id="cancelReason" name="reason_code" class="form-select" required>
                    <option value="">Select cancellation reason</option>
                    @foreach(\App\Models\Order::CANCEL_REASONS as $code => $label)
                        <option value="{{ $code }}" @selected(old('reason_code') === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <button class="btn btn-outline-danger w-100">Cancel order</button>
            </div>
        </form>
        @if($order->cancel_reason)
            <div class="small text-muted mt-2">Previous reason: {{ $order->cancel_reason }}</div>
        @endif
    </div>
</div>
@endif

@endsection
