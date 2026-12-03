@extends('layouts.admin')
@section('title', 'Add Sub-admin')
@section('content')
<h2 class="mb-4">Add Sub-admin</h2>
<form method="POST" action="{{ route('admin.admins.store') }}" class="card border-0 shadow-sm">
    @csrf
    <div class="card-body row g-3">
        <div class="col-md-6"><label class="form-label">Name</label><input name="name" class="form-control" value="{{ old('name') }}" required></div>
        <div class="col-md-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="{{ old('email') }}" required></div>
        <div class="col-md-6"><label class="form-label">Phone</label><input name="phone" class="form-control" value="{{ old('phone') }}"></div>
        <div class="col-md-3"><label class="form-label">Password</label><input type="password" name="password" class="form-control" required></div>
        <div class="col-md-3"><label class="form-label">Confirm</label><input type="password" name="password_confirmation" class="form-control" required></div>
        <div class="col-12"><label class="form-label">Permissions</label>
            <div class="row">
                @foreach($permissions as $key => $label)
                <div class="col-md-4">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $key }}" id="p{{ $loop->index }}">
                        <label class="form-check-label" for="p{{ $loop->index }}">{{ $label }}</label>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
    </div>
    <div class="card-footer bg-white">
        <button class="btn btn-dark">Save</button>
        <a href="{{ route('admin.admins.index') }}" class="btn btn-outline-secondary">Cancel</a>
    </div>
</form>
@endsection
