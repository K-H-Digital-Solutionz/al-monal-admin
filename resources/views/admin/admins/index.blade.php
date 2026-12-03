@extends('layouts.admin')
@section('title', 'Admins')
@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h2 class="mb-0">Admins</h2>
    <a href="{{ route('admin.admins.create') }}" class="btn btn-primary btn-sm"><x-admin.icon name="plus-lg" /> Add sub-admin</a>
</div>
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead class="table-light">
                <tr><th>Name</th><th>Email</th><th>Role</th><th>Permissions</th><th scope="col" class="text-end">Actions</th></tr>
            </thead>
            <tbody>
            @foreach($admins as $a)
                <tr>
                    <td class="fw-semibold">{{ $a->name }}</td>
                    <td>{{ $a->email }}</td>
                    <td>
                        @if($a->isSuperAdmin())
                            <span class="badge bg-dark">Super Admin</span>
                        @else
                            <span class="badge bg-secondary">Sub Admin</span>
                        @endif
                    </td>
                    <td class="small">
                        @if($a->isSuperAdmin()) All
                        @else
                            {{ implode(', ', $a->permissions ?? []) ?: '—' }}
                        @endif
                    </td>
                    <td class="text-end">
                        <a href="{{ route('admin.admins.edit', $a) }}" class="btn btn-sm btn-outline-secondary admin-inline-icon"><x-admin.icon name="pencil-square" /> Edit</a>
                        @if(!$a->isSuperAdmin())
                        <form method="POST" action="{{ route('admin.admins.destroy', $a) }}" class="d-inline" onsubmit="return confirm('Delete this admin?')">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger admin-inline-icon"><x-admin.icon name="trash" /> Delete</button>
                        </form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
