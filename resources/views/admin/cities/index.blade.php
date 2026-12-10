@extends('layouts.admin')
@section('title', 'Cities')
@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h2 class="mb-0">Cities</h2>
        @if(auth()->user()->hasPermission('cities.create'))
    <a href="{{ \App\Support\AdminNavigation::link('admin.cities.create') }}" class="btn btn-primary btn-sm"><x-admin.icon name="plus-lg" /> Add City</a>
        @endif
</div>
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Name</th>
                    <th>Sort</th>
                    <th>Status</th>
                    <th>Orders</th>
                    <th scope="col" class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($cities as $city)
                <tr>
                    <td>{{ $city->id }}</td>
                    <td class="fw-semibold">{{ $city->name }}</td>
                    <td>{{ $city->sort_order }}</td>
                    <td>
                        @if($city->is_active)
                            <span class="badge bg-success">Active</span>
                        @else
                            <span class="badge bg-secondary">Inactive</span>
                        @endif
                    </td>
                    <td>{{ $city->orders()->count() }}</td>
                    <td class="text-end">
                        @if(auth()->user()->hasPermission('cities.edit'))
                        <form method="POST" action="{{ route('admin.cities.toggle', $city) }}" class="d-inline">@csrf
                            <button class="btn btn-sm btn-outline-secondary admin-inline-icon">
                                <x-admin.icon :name="$city->is_active ? 'pause-circle' : 'check-circle'" />
                                {{ $city->is_active ? 'Deactivate' : 'Activate' }}
                            </button>
                        </form>
                        @endif
                        @if(auth()->user()->hasPermission('cities.edit'))
                        <a href="{{ \App\Support\AdminNavigation::link('admin.cities.edit', ['city' => $city]) }}" class="btn btn-sm btn-outline-secondary admin-inline-icon"><x-admin.icon name="pencil-square" /> Edit</a>
                        @endif
                        @if(auth()->user()->hasPermission('cities.delete'))
                        <form method="POST" action="{{ route('admin.cities.destroy', $city) }}" class="d-inline" onsubmit="return confirm('Delete city?')">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger admin-inline-icon"><x-admin.icon name="trash" /> Delete</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-muted py-4">No cities</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($cities->hasPages())<div class="card-footer">{{ $cities->links() }}</div>@endif
</div>
@endsection
