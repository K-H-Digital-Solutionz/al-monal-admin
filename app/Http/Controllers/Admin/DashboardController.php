<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Order;
use App\Models\Rider;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function home(Request $request)
    {
        foreach (config('admin_access.sections') as $permission => $section) {
            if ($request->user()->hasPermission($permission)) {
                return redirect()->route($section['route']);
            }
        }

        return view('admin.no-access');
    }

    public function index(Request $request)
    {
        $from = Carbon::today()->subDays(6)->startOfDay();
        $to = Carbon::today()->endOfDay();

        $stats = [
            // Last 7 days
            'total_orders'     => Order::whereBetween('created_at', [$from, $to])->count(),
            // Active = ALL open orders (not limited to 7 days)
            'active_orders'    => Order::active()->count(),
            'awaiting_rider'   => Order::where('status', Order::STATUS_ORDER_CREATED)->count(),
            'cancelled_orders' => Order::where('status', Order::STATUS_CANCELLED)
                ->whereBetween('created_at', [$from, $to])->count(),
            'completed_orders' => Order::where('status', Order::STATUS_COMPLETED)
                ->whereBetween('created_at', [$from, $to])->count(),
            'total_riders'     => Rider::count(),
            'active_riders'    => Rider::active()->count(),
            'inactive_riders'  => Rider::where('status', 'inactive')->count(),
            'date_from'        => $from->toDateString(),
            'date_to'          => $to->toDateString(),
            'period_label'     => $from->format('d M') . ' – ' . $to->format('d M Y'),
        ];

        $recentOrders = $request->user()->hasPermission('orders.view')
            ? Order::with('rider.user')->latest()->take(10)->get()
            : collect();

        $statusCounts = Order::whereBetween('created_at', [$from, $to])
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        // Open orders by city (all time open, not only 7d)
        $ordersByCity = City::query()
            ->withCount(['orders as open_count' => function ($q) {
                $q->whereNotIn('status', [Order::STATUS_COMPLETED, Order::STATUS_CANCELLED]);
            }])
            ->get()
            ->filter(fn ($c) => $c->open_count > 0)
            ->sortByDesc('open_count')
            ->map(fn ($c) => ['city' => $c->name, 'count' => $c->open_count])
            ->values();

        return view('admin.dashboard', compact(
            'stats',
            'recentOrders',
            'statusCounts',
            'ordersByCity'
        ));
    }
}
