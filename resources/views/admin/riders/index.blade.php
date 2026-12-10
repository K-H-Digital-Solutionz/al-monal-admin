@extends('layouts.admin')

@section('title', 'Riders')

@section('content')
<div class="admin-page-heading">
    <div>
        <h1>Riders</h1>
        <p class="text-muted mb-0">Manage rider accounts, duty status, and service cities.</p>
    </div>
    <div class="admin-heading-actions">
            @if(auth()->user()->hasPermission('reports.riders'))
            <a href="{{ route('admin.riders.export') }}" class="btn btn-outline-secondary"><x-admin.icon name="download" class="me-1" /> Export riders</a>
            @endif
            @if(auth()->user()->hasPermission('riders.create'))
            <a href="{{ \App\Support\AdminNavigation::link('admin.riders.create') }}" class="btn btn-primary"><x-admin.icon name="plus-lg" class="me-1" /> Add rider</a>
            @endif
    </div>
</div>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 admin-rider-table">
                <thead class="table-light">
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">Rider</th>
                        <th scope="col">Contact</th>
                        <th scope="col">Vehicle</th>
                        <th scope="col">Status</th>
                        <th scope="col">Location</th>
                        <th scope="col">Duty</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($riders as $rider)
                        <tr>
                            <td>{{ $rider->id }}</td>
                            <td>
                                <strong>{{ $rider->user->name }}</strong><br>
                                <small class="text-muted">{{ $rider->user->email }}</small>
                            </td>
                            <td>{{ $rider->user->phone ?? '—' }}</td>
                            <td>
                                {{ $rider->vehicle_type ?? '—' }}
                                @if($rider->vehicle_number)
                                    <br><small class="text-muted">{{ $rider->vehicle_number }}</small>
                                @endif
                            </td>
                            <td>
                                @if($rider->status === 'active')
                                    <span class="admin-status admin-status--completed">Active</span>
                                @else
                                    <span class="admin-status">Inactive</span>
                                @endif
                            </td>
                            <td class="small">
                                    @if(auth()->user()->hasPermission('riders.location') && $rider->last_lat !== null && $rider->last_lng !== null)
                                    <a class="admin-inline-icon text-nowrap" href="https://www.google.com/maps?q={{ $rider->last_lat }},{{ $rider->last_lng }}"
                                       target="_blank" rel="noopener" aria-label="Open {{ $rider->user->name }}’s last location in Maps">
                                        <x-admin.icon name="geo-alt" /> Open map
                                    </a>
                                    <div class="text-muted">{{ optional($rider->location_updated_at)->diffForHumans() ?? '—' }}</div>
                                @else
                                    <span class="text-muted">No GPS yet</span>
                                    @endif
                            </td>
                            <td class="small">
                                @if($rider->status === 'active' && $rider->duty_started_at)
                                    <div>Started: <strong>{{ $rider->duty_started_at->format('d M, h:i A') }}</strong></div>
                                    <div class="text-muted">{{ $rider->duty_started_at->diffForHumans() }}</div>
                                @elseif($rider->status_changed_at)
                                    <div class="text-muted">Off duty since: {{ $rider->status_changed_at->format('d M, h:i A') }}</div>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td>
                                <details class="admin-row-actions">
                                    <summary class="btn btn-sm btn-outline-secondary admin-inline-icon"
                                             aria-label="Actions for {{ $rider->user->name }}">
                                        <x-admin.icon name="three-dots" /> Actions
                                    </summary>
                                    <div class="admin-row-links">
                                        @if(auth()->user()->hasPermission('riders.history'))
                                            <a class="admin-inline-icon" href="{{ \App\Support\AdminNavigation::link('admin.riders.history', ['rider' => $rider]) }}">
                                                <x-admin.icon name="clock-history" /> Rider history
                                            </a>
                                        @endif
                                        @if(auth()->user()->hasPermission('riders.location'))
                                            <a class="admin-inline-icon" href="{{ \App\Support\AdminNavigation::link('admin.riders.locationLogs', ['rider' => $rider]) }}">
                                                <x-admin.icon name="geo-alt" /> Location log
                                            </a>
                                        @endif
                                        @if(auth()->user()->hasPermission('riders.activity'))
                                            <a class="admin-inline-icon" href="{{ \App\Support\AdminNavigation::link('admin.riders.activityLogs', ['rider' => $rider]) }}">
                                                <x-admin.icon name="list-check" /> Activity log
                                            </a>
                                        @endif
                                        @if(auth()->user()->hasPermission('riders.edit'))
                                            <a class="admin-inline-icon" href="{{ \App\Support\AdminNavigation::link('admin.riders.edit', ['rider' => $rider]) }}">
                                                <x-admin.icon name="pencil-square" /> Edit rider
                                            </a>
                                            <form method="POST" action="{{ route('admin.riders.toggle', $rider) }}">
                                                @csrf
                                                <button type="submit" class="admin-inline-icon">
                                                    <x-admin.icon :name="$rider->isActive() ? 'person-dash' : 'person-check'" />
                                                    {{ $rider->isActive() ? 'Set inactive' : 'Set active' }}
                                                </button>
                                            </form>
                                        @endif
                                        @if(auth()->user()->hasPermission('riders.delete'))
                                            <x-admin.protected-delete :action="route('admin.riders.destroy', $rider)"
                                                :title="'Delete rider ' . $rider->user->name . '?'"
                                                description="This removes the rider from dispatch and signs them out. Their completed orders and collections stay in history.">
                                                Delete rider
                                            </x-admin.protected-delete>
                                        @endif
                                    </div>
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">No riders found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @if($riders->hasPages())
        <div class="card-footer">
            {{ $riders->links() }}
        </div>
    @endif
</div>
@endsection
