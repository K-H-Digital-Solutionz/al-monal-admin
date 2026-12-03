@extends('layouts.admin')
@section('title', 'Edit Admin')
@section('content')
<h2 class="mb-4">Edit Admin</h2>
@if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
<form method="POST" action="{{ route('admin.admins.update', $admin) }}" class="card border-0 shadow-sm">
    @csrf @method('PUT')
    <div class="card-body row g-3">
        <div class="col-md-6"><label class="form-label">Name</label><input name="name" class="form-control" value="{{ old('name', $admin->name) }}" required></div>
        <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="{{ old('email', $admin->email) }}" required></div>
        <div class="col-md-6"><label class="form-label">Phone</label><input name="phone" class="form-control" value="{{ old('phone', $admin->phone) }}"></div>
        <div class="col-md-3"><label class="form-label">New password</label><input type="password" name="password" class="form-control" placeholder="Leave blank to keep"></div>
        <div class="col-md-3"><label class="form-label">Confirm</label><input type="password" name="password_confirmation" class="form-control"></div>
        @if(!$admin->isSuperAdmin())
        <div class="col-12"><label class="form-label">Permissions</label>
            <div class="row">
                @foreach($permissions as $key => $label)
                <div class="col-md-4">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $key }}" id="p{{ $loop->index }}"
                            @checked(in_array($key, old('permissions', $admin->permissions ?? []), true))>
                        <label class="form-check-label" for="p{{ $loop->index }}">{{ $label }}</label>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
        @endif
    </div>
    <div class="card-footer bg-white">
        <button class="btn btn-dark">Update</button>
        <a href="{{ route('admin.admins.index') }}" class="btn btn-outline-secondary">Back</a>
    </div>
</form>
@endsection
