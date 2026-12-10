@extends('layouts.admin')
@section('title', 'Location log')
@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h2 class="mb-0">Location log — {{ $rider->user->name ?? ('Rider #'.$rider->id) }}</h2>
    <div class="d-flex gap-2">
        @if(auth()->user()->hasPermission('riders.activity'))
        <a href="{{ route('admin.riders.activityLogs', ['rider' => $rider] + \App\Support\AdminNavigation::context()) }}" class="btn btn-outline-dark btn-sm">Activity log</a>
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
                    <th>Lat</th>
                    <th>Lng</th>
                    <th>Source</th>
                    <th>Map</th>
                </tr>
            </thead>
            <tbody>
            @forelse($logs as $log)
                <tr>
                    <td class="small">{{ $log->logged_at?->format('d M Y, H:i:s') }}</td>
                    <td class="font-monospace small">{{ number_format((float)$log->lat, 8, '.', '') }}</td>
                    <td class="font-monospace small">{{ number_format((float)$log->lng, 8, '.', '') }}</td>
                    <td><span class="badge bg-secondary">{{ $log->source ?? '—' }}</span></td>
                    <td>
                        <a class="btn btn-sm btn-outline-primary" target="_blank"
                           href="https://www.google.com/maps?q={{ $log->lat }},{{ $log->lng }}">Open</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-4">No location logs yet</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($logs->hasPages())
        <div class="card-footer">{{ $logs->links() }}</div>
    @endif
</div>
@endsection
