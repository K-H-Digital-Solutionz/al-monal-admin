<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

class AdminNavigation
{
    private const RETURN_PAGES = [
        'admin.dashboard', 'admin.orders.index', 'admin.orders.dailyHistory',
        'admin.orders.show', 'admin.payments.online', 'admin.riders.index',
        'admin.riders.edit', 'admin.riders.history', 'admin.riders.locationLogs',
        'admin.riders.activityLogs', 'admin.riders.settlements', 'admin.cities.index',
        'admin.admins.index',
    ];

    public static function link(string $name, array $parameters = []): string
    {
        $candidate = request()->query('back');

        if (is_string($candidate) && parse_url($candidate, PHP_URL_PATH) === route($name, $parameters, false)) {
            $back = self::previous();
            if ($back !== null) {
                return $back;
            }
        }

        return route($name, $parameters + ['back' => request()->getRequestUri()]);
    }

    public static function back(string $fallback): string
    {
        return self::previous() ?? $fallback;
    }

    public static function context(): array
    {
        $back = self::previous();

        return $back === null ? [] : ['back' => $back];
    }

    private static function previous(): ?string
    {
        $back = request()->query('back');

        if (!is_string($back) || !str_starts_with($back, '/admin/') || str_contains($back, '\\') || preg_match('/[\x00-\x20\x7f]/', $back)) {
            return null;
        }

        $user = request()->user();
        if (!$user?->isAdmin()) {
            return null;
        }

        $target = Request::create($back, 'GET');
        if ($target->getPathInfo() === request()->getPathInfo()) {
            return null;
        }

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if ($route->matches($target)) {
                if (!in_array($route->getName(), self::RETURN_PAGES, true)) {
                    return null;
                }

                foreach ($route->gatherMiddleware() as $middleware) {
                    if (str_starts_with($middleware, 'permission:')) {
                        $permissions = explode(',', substr($middleware, strlen('permission:')));
                        if (!array_filter($permissions, $user->hasPermission(...))) {
                            return null;
                        }
                    }
                }

                return $back;
            }
        }

        return null;
    }
}
