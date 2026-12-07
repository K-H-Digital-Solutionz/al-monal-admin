<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AdminUserController extends Controller
{
    public function index()
    {
        $this->authorizeManage();
        $admins = User::where('role', 'admin')->orderByDesc('is_super_admin')->orderBy('name')->get();
        return view('admin.admins.index', compact('admins'));
    }

    public function create()
    {
        $this->authorizeManage();
        $permissions = User::permissionList();
        return view('admin.admins.create', compact('permissions'));
    }

    public function store(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'password' => 'required|string|min:6|confirmed',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string',
        ]);

        User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'role' => 'admin',
            'is_super_admin' => false,
            'permissions' => $data['permissions'] ?? [],
        ]);

        return redirect()->route('admin.admins.index')->with('success', 'Sub-admin created.');
    }

    public function edit(User $admin)
    {
        $this->authorizeManage();
        if ($admin->role !== 'admin') {
            abort(404);
        }
        $permissions = User::permissionList();
        return view('admin.admins.edit', compact('admin', 'permissions'));
    }

    public function update(Request $request, User $admin)
    {
        $this->authorizeManage();
        if ($admin->role !== 'admin') {
            abort(404);
        }
        if ($admin->isSuperAdmin() && !auth()->user()->isSuperAdmin()) {
            return back()->with('error', 'Cannot edit super admin.');
        }

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($admin->id)],
            'phone' => 'nullable|string|max:30',
            'password' => 'nullable|string|min:6|confirmed',
            'permissions' => 'nullable|array',
            'permissions.*' => 'string',
        ]);

        $admin->name = $data['name'];
        $admin->email = $data['email'];
        $admin->phone = $data['phone'] ?? null;
        if (!$admin->isSuperAdmin()) {
            $admin->permissions = $data['permissions'] ?? [];
        }
        if (!empty($data['password'])) {
            $admin->password = $data['password'];
        }
        $admin->save();

        return redirect()->route('admin.admins.index')->with('success', 'Admin updated.');
    }

    public function destroy(Request $request, User $admin)
    {
        $this->authorizeManage();
        abort_unless($admin->role === 'admin', 404);

        if ($admin->isSuperAdmin()) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Super admin cannot be deleted.'], 422)
                : back()->with('error', 'Super admin cannot be deleted.');
        }
        if ($admin->id === auth()->id()) {
            return $request->expectsJson()
                ? response()->json(['message' => 'You cannot delete yourself.'], 422)
                : back()->with('error', 'You cannot delete yourself.');
        }
        $admin->delete();
        return $request->expectsJson()
            ? response()->noContent()
            : back()->with('success', 'Admin deleted.');
    }

    public function passwordForm()
    {
        return view('admin.admins.password');
    }

    public function passwordUpdate(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required',
            'password' => 'required|string|min:6|confirmed',
        ]);
        $user = auth()->user();
        if (!Hash::check($data['current_password'], $user->password)) {
            return back()->with('error', 'Current password is incorrect.');
        }
        $user->password = $data['password'];
        $user->save();
        return back()->with('success', 'Password changed successfully.');
    }

    protected function authorizeManage(): void
    {
        if (!auth()->user()->hasPermission('admins.manage') && !auth()->user()->isSuperAdmin()) {
            abort(403, 'No permission to manage admins.');
        }
    }
}
