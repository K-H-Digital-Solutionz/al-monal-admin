@extends('layouts.admin')
@section('title', 'Edit Admin')
@section('content')
<h2 class="mb-4">Edit Admin</h2>
@include('admin.admins.validation-errors')
<form method="POST" action="{{ route('admin.admins.update', ['admin' => $admin] + \App\Support\AdminNavigation::context()) }}" class="card border-0 shadow-sm">
    @csrf @method('PUT')
    <div class="card-body row g-3">
        <div class="col-md-6"><label class="form-label">Name</label><input name="name" class="form-control" value="{{ old('name', $admin->name) }}" required></div>
        <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="{{ old('email', $admin->email) }}" required></div>
        <div class="col-md-6"><label class="form-label">Phone</label><input name="phone" class="form-control" value="{{ old('phone', $admin->phone) }}"></div>
        <div class="col-md-3"><label class="form-label">New password</label><input type="password" name="password" class="form-control" placeholder="Leave blank to keep"></div>
        <div class="col-md-3"><label class="form-label">Confirm</label><input type="password" name="password_confirmation" class="form-control"></div>
        @if(!$admin->isSuperAdmin())
        @include('admin.admins.permissions', ['selectedPermissions' => session()->hasOldInput() ? [] : $admin->permissionKeys()])
        @endif
    </div>
    <div class="card-footer bg-white">
        <button class="btn btn-dark">Update</button>
        <a href="{{ \App\Support\AdminNavigation::back(route('admin.admins.index')) }}" class="btn btn-outline-secondary">Back</a>
    </div>
</form>
@endsection
