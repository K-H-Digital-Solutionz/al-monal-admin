@extends('layouts.admin')

@section('title', 'Edit Rider')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h2 class="mb-0">Edit Rider</h2>
    <div class="d-flex gap-2 align-items-center">
        @if(auth()->user()->hasPermission('riders.delete'))
        <x-admin.protected-delete :action="route('admin.riders.destroy', $rider)"
            :title="'Delete rider ' . $rider->user->name . '?'"
            description="This removes the rider from dispatch and signs them out. Their completed orders and collections stay in history.">
            Delete rider
        </x-admin.protected-delete>
        @endif
        @if(auth()->user()->hasPermission('riders.history'))
            <a href="{{ \App\Support\AdminNavigation::link('admin.riders.history', ['rider' => $rider]) }}" class="btn btn-outline-primary">Rider history</a>
        @endif
        <a href="{{ \App\Support\AdminNavigation::back(route('admin.riders.index')) }}" class="btn btn-outline-secondary">Back</a>
    </div>
</div>


<div class="card mb-3 border-0 shadow-sm">
    <div class="card-body">
        <h5 class="mb-3"><x-admin.icon name="geo-alt" /> Live location & duty</h5>
        <div class="row g-3">
            <div class="col-md-6">
                <div class="text-muted small">Last GPS</div>
                    @if(auth()->user()->hasPermission('riders.location') && $rider->last_lat && $rider->last_lng)
                    <a class="fw-semibold" href="https://www.google.com/maps?q={{ $rider->last_lat }},{{ $rider->last_lng }}" target="_blank" rel="noopener">
                        {{ number_format((float)$rider->last_lat, 6) }}, {{ number_format((float)$rider->last_lng, 6) }}
                    </a>
                    <div class="small text-muted">Updated: {{ optional($rider->location_updated_at)->format('d M Y, h:i:s A') ?? '—' }}
                        ({{ optional($rider->location_updated_at)->diffForHumans() }})
                    </div>
                @else
                    <span class="text-muted">No location received from app yet</span>
                    @endif
            </div>
            <div class="col-md-6">
                <div class="text-muted small">Duty / status times</div>
                <div>Status: <span class="badge {{ $rider->status === 'active' ? 'bg-success' : 'bg-secondary' }}">{{ $rider->status }}</span></div>
                <div class="small">Duty started: <strong>{{ optional($rider->duty_started_at)->format('d M Y, h:i A') ?? '—' }}</strong></div>
                <div class="small">{{ $rider->isActive() ? 'On duty since' : 'Off duty since' }}: {{ optional($rider->status_changed_at)->format('d M Y, h:i A') ?? '—' }}</div>
                <div class="small">Last active: {{ optional($rider->last_active_at)->format('d M Y, h:i A') ?? '—' }}</div>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <form method="POST" action="{{ route('admin.riders.update', ['rider' => $rider] + \App\Support\AdminNavigation::context()) }}">
            @csrf
            @method('PUT')

            <h5 class="mb-3">Account Details</h5>
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label class="form-label">Full Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control @error('name') is-invalid @enderror"
                           value="{{ old('name', $rider->user->name) }}" required>
                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">Email <span class="text-danger">*</span></label>
                    <input type="email" name="email" class="form-control @error('email') is-invalid @enderror"
                           value="{{ old('email', $rider->user->email) }}" required>
                    @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">Phone</label>
                    <input type="text" name="phone" class="form-control" value="{{ old('phone', $rider->user->phone) }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label">New Password (leave blank to keep current)</label>
                    <input type="password" name="password" class="form-control @error('password') is-invalid @enderror">
                    @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>

            <h5 class="mb-3">Vehicle & Status</h5>
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-label">Vehicle Type</label>
                    <select name="vehicle_type" class="form-select">
                        <option value="">Select</option>
                        <option value="bike" {{ old('vehicle_type', $rider->vehicle_type) == 'bike' ? 'selected' : '' }}>Bike</option>
                        <option value="car" {{ old('vehicle_type', $rider->vehicle_type) == 'car' ? 'selected' : '' }}>Car</option>
                        <option value="van" {{ old('vehicle_type', $rider->vehicle_type) == 'van' ? 'selected' : '' }}>Van</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Vehicle Number</label>
                    <input type="text" name="vehicle_number" class="form-control"
                           value="{{ old('vehicle_number', $rider->vehicle_number) }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Status <span class="text-danger">*</span></label>
                    <select name="status" class="form-select" required>
                        <option value="active" {{ old('status', $rider->status) == 'active' ? 'selected' : '' }}>Active</option>
                        <option value="inactive" {{ old('status', $rider->status) == 'inactive' ? 'selected' : '' }}>Inactive</option>
                    </select>
                </div>
            </div>

            @include('admin.riders.service-cities')

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">
                    <x-admin.icon name="check-lg" /> Update Rider
                </button>
                <a href="{{ \App\Support\AdminNavigation::back(route('admin.riders.index')) }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
</div>
@endsection
