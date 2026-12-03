<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckAdminPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (!$user) {
            abort(403, 'Unauthorized.');
        }

        $role = (string) ($user->role ?? '');
        $rawSuper = $user->getAttributes()['is_super_admin'] ?? null;
        $isSuper = $user->isSuperAdmin()
            || $rawSuper === 1
            || $rawSuper === '1'
            || $rawSuper === true;

        if ($role !== 'admin' && !$isSuper) {
            abort(403, 'Unauthorized.');
        }

        if ($isSuper) {
            return $next($request);
        }

        if (empty($permissions)) {
            return $next($request);
        }

        foreach ($permissions as $perm) {
            foreach (explode(',', $perm) as $key) {
                $key = trim($key);
                if ($key !== '' && $user->hasPermission($key)) {
                    return $next($request);
                }
            }
        }

        abort(403, 'You do not have permission to access this section.');
    }
}
