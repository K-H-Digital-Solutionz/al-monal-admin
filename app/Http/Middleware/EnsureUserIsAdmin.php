<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth()->user();
        if (!$user) {
            abort(403, 'Unauthorized. Admin access only.');
        }

        $isAdmin = $user->role === 'admin'
            || $user->isSuperAdmin()
            || in_array((string) ($user->getAttributes()['is_super_admin'] ?? ''), ['1', 'true'], true)
            || ($user->getAttributes()['is_super_admin'] ?? null) === 1
            || ($user->getAttributes()['is_super_admin'] ?? null) === true;

        if (!$isAdmin) {
            abort(403, 'Unauthorized. Admin access only.');
        }

        return $next($request);
    }
}
