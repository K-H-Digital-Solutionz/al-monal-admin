@extends('layouts.admin')
@section('title', 'Change Password')
@section('content')
<h2 class="mb-4">Change Password</h2>
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
<form method="POST" action="{{ route('admin.password.update') }}" class="card border-0 shadow-sm" style="max-width:480px">
    @csrf
    <div class="card-body">
        <div class="mb-3">
            <label class="form-label">Current password</label>
            <input type="password" name="current_password" class="form-control" required>
        </div>
        <div class="mb-3">
            <label class="form-label">New password</label>
            <input type="password" name="password" class="form-control" required>
        </div>
        <div class="mb-3">
            <label class="form-label">Confirm new password</label>
            <input type="password" name="password_confirmation" class="form-control" required>
        </div>
        <button class="btn btn-dark">Update password</button>
    </div>
</form>
@endsection
