@extends('layouts.admin')
@section('title', 'Add Sub-admin')
@section('content')
<h2 class="mb-4">Add Sub-admin</h2>
@include('admin.admins.validation-errors')
<form method="POST" action="{{ route('admin.admins.store', \App\Support\AdminNavigation::context()) }}" class="card border-0 shadow-sm">
    @csrf
    <div class="card-body row g-3">
        <div class="col-md-6"><label class="form-label">Name</label><input name="name" class="form-control" value="{{ old('name') }}" required></div>
        <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="{{ old('email') }}" required></div>
        <div class="col-md-6"><label class="form-label">Phone</label><input name="phone" class="form-control" value="{{ old('phone') }}"></div>
        <div class="col-md-3"><label class="form-label">Password</label><input type="password" name="password" class="form-control" required></div>
        <div class="col-md-3"><label class="form-label">Confirm</label><input type="password" name="password_confirmation" class="form-control" required></div>
        @include('admin.admins.permissions', ['selectedPermissions' => []])
    </div>
    <div class="card-footer bg-white">
        <button class="btn btn-dark">Save</button>
        <a href="{{ \App\Support\AdminNavigation::back(route('admin.admins.index')) }}" class="btn btn-outline-secondary">Cancel</a>
    </div>
</form>
@endsection
