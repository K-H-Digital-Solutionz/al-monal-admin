@extends('layouts.admin')
@section('title', 'Edit City')
@section('content')
<h2 class="mb-4">Edit City</h2>
<form method="POST" action="{{ route('admin.cities.update', ['city' => $city] + \App\Support\AdminNavigation::context()) }}" class="card border-0 shadow-sm">
    @csrf @method('PUT')
    <div class="card-body row g-3">
        <div class="col-md-6">
            <label class="form-label">Name</label>
            <input type="text" name="name" class="form-control" value="{{ old('name', $city->name) }}" required>
        </div>
        <div class="col-md-3">
            <label class="form-label">Sort order</label>
            <input type="number" name="sort_order" class="form-control" value="{{ old('sort_order', $city->sort_order) }}">
        </div>
        <div class="col-md-3 d-flex align-items-end">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="act" @checked(old('is_active', $city->is_active))>
                <label class="form-check-label" for="act">Active</label>
            </div>
        </div>
    </div>
    <div class="card-footer bg-white">
        <button class="btn btn-dark">Update</button>
        <a href="{{ \App\Support\AdminNavigation::back(route('admin.cities.index')) }}" class="btn btn-outline-secondary">Cancel</a>
    </div>
</form>
@endsection
