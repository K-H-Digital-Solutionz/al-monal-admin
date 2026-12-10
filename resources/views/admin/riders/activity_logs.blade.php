@extends('layouts.admin')
@section('title', 'Activity log')
@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h2 class="mb-0">Activity log — {{ $rider->user->name ?? ('Rider #'.$rider->id) }}</h2>
    <div class="d-flex gap-2">
        @if(auth()->user()->hasPermission('riders.location'))
        <a href="{{ route('admin.riders.locationLogs', ['rider' => $rider] + \App\Support\AdminNavigation::context()) }}" class="btn btn-outline-dark btn-sm">Location log</a>
        @endif
        <a href="{{ \App\Support\AdminNavigation::back(route('admin.riders.index')) }}" class="btn btn-outline-secondary btn-sm">Back</a>
    </div>
</div>
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th>Time</th>
                    <th>Action</th>
                    <th>Title</th>
                    <th>Details</th>
                    <th>Order</th>
                </tr>
            </thead>
            <tbody>
            @forelse($logs as $log)
                <tr>
                    <td class="small">{{ $log->logged_at?->format('d M Y, H:i:s') }}</td>
                    <td><span class="badge bg-dark">{{ $log->action }}</span></td>
                    <td>{{ $log->title ?? '—' }}</td>
                    <td class="small text-muted">{{ $log->details ?? '—' }}</td>
                    <td>
                        @if($log->order_id)
                                @if(auth()->user()->hasPermission('orders.view'))
                                <a href="{{ \App\Support\AdminNavigation::link('admin.orders.show', ['order' => $log->order_id]) }}">#{{ $log->order_id }}</a>
                            @else
                                #{{ $log->order_id }}
                                @endif
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-4">No activity yet</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($logs->hasPages())
        <div class="card-footer">{{ $logs->links() }}</div>
    @endif
</div>
@endsection
