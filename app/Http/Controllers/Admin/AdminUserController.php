<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminNavigation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminUserController extends Controller
{
    public function index()
    {
        $admins = User::where('role', 'admin')->orderByDesc('is_super_admin')->orderBy('name')->get();
        return view('admin.admins.index', compact('admins'));
    }

    public function create()
    {
        return view('admin.admins.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'password' => 'required|string|min:6|confirmed',
            'permissions' => 'nullable|array|list',
            'permissions.*' => ['string', 'distinct', Rule::in(array_keys(User::permissionList()))],
        ]);

        $this->validateActionPages($data['permissions'] ?? []);

        User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'role' => 'admin',
            'is_super_admin' => false,
            'permissions' => $data['permissions'] ?? [],
        ]);

        return redirect()->to(AdminNavigation::back(route('admin.admins.index')))->with('success', 'Sub-admin created.');
    }

    public function edit(User $admin)
    {
        if ($admin->role !== 'admin') {
            abort(404);
        }
        return view('admin.admins.edit', compact('admin'));
    }

    public function update(Request $request, User $admin)
    {
        if ($admin->role !== 'admin') {
            abort(404);
        }

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($admin->id)],
            'phone' => 'nullable|string|max:30',
            'password' => 'nullable|string|min:6|confirmed',
            'permissions' => 'nullable|array|list',
            'permissions.*' => ['string', 'distinct', Rule::in(array_keys(User::permissionList()))],
        ]);

        if (!$admin->isSuperAdmin()) {
            $this->validateActionPages($data['permissions'] ?? []);
        }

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

        return redirect()->to(AdminNavigation::back(route('admin.admins.index')))->with('success', 'Admin updated.');
    }

    public function destroy(Request $request, User $admin)
    {
        abort_unless($admin->role === 'admin', 404);

        if ($admin->isSuperAdmin()) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Super admin cannot be deleted.'], 422)
                : back()->with('error', 'Super admin cannot be deleted.');
        }
        $admin->delete();
        return $request->expectsJson()
            ? response()->noContent()
            : back()->with('success', 'Sub-admin access revoked.');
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

    private function validateActionPages(array $permissions): void
    {
        $errors = [];
        foreach (config('admin_access.sections') as $page => $section) {
            if (!in_array($page, $permissions, true) && array_intersect($permissions, array_keys($section['actions'] ?? []))) {
                $errors[] = "Select {$section['label']} in the sidebar to grant actions on that page.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['permissions' => $errors]);
        }
    }

}
