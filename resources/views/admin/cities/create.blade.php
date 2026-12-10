@extends('layouts.admin')
@section('title', 'Add City')
@section('content')
<h2 class="mb-4">Add City</h2>
<form method="POST" action="{{ route('admin.cities.store', \App\Support\AdminNavigation::context()) }}" class="card border-0 shadow-sm">
    @csrf
    <div class="card-body row g-3">
        <div class="col-md-6">
            <label class="form-label">Name</label>
            <input type="text" name="name" class="form-control" value="{{ old('name') }}" required>
        </div>
        <div class="col-md-3">
            <label class="form-label">Sort order</label>
            <input type="number" name="sort_order" class="form-control" value="{{ old('sort_order', 0) }}">
        </div>
        <div class="col-md-3 d-flex align-items-end">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" checked>
                <label class="form-check-label" for="act">Active</label>
            </div>
        </div>
    </div>
    <div class="card-footer bg-white">
        <button class="btn btn-dark">Save</button>
        <a href="{{ \App\Support\AdminNavigation::back(route('admin.cities.index')) }}" class="btn btn-outline-secondary">Cancel</a>
    </div>
</form>
@endsection
