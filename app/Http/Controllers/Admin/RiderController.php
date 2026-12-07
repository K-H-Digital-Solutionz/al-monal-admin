<?php

namespace App\Http\Controllers\Admin;

use App\Models\RiderLocationLog;
use App\Models\RiderActivityLog;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Order;
use App\Models\Rider;
use App\Models\CashSettlement;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class RiderController extends Controller
{

    public function export()
    {
        $riders = Rider::with('user')->withCount([
            'orders',
            'orders as completed_orders_count' => fn ($q) => $q->where('status', Order::STATUS_COMPLETED),
            'orders as active_orders_count' => fn ($q) => $q->whereNotIn('status', [
                Order::STATUS_COMPLETED,
                Order::STATUS_CANCELLED,
            ]),
        ])->orderBy('id')->get();

        $filename = 'riders-' . now()->format('Y-m-d-His') . '.csv';
        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($riders) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Rider ID',
                'Name',
                'Email',
                'Phone',
                'Vehicle Type',
                'Vehicle Number',
                'Status',
                'Total Orders',
                'Completed Orders',
                'Active Orders',
                'Created At',
            ]);
            foreach ($riders as $rider) {
                fputcsv($out, [
                    $rider->id,
                    $rider->user->name ?? '',
                    $rider->user->email ?? '',
                    $rider->user->phone ?? '',
                    $rider->vehicle_type,
                    $rider->vehicle_number,
                    $rider->status,
                    $rider->orders_count,
                    $rider->completed_orders_count,
                    $rider->active_orders_count,
                    ($rider->created_at ? $rider->created_at->toDateTimeString() : ''),
                ]);
            }
            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function index()
    {
        $riders = Rider::with('user')->latest()->paginate(15);
        return view('admin.riders.index', compact('riders'));
    }

    public function create()
    {
        return view('admin.riders.create', ['cities' => City::orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'           => 'required|string|max:255',
            'email'          => 'required|email|unique:users,email',
            'phone'          => 'nullable|string|max:20',
            'password'       => 'required|string|min:6',
            'vehicle_type'   => 'nullable|string|max:50',
            'vehicle_number' => 'nullable|string|max:50',
            'status'         => 'required|in:active,inactive',
            'city_ids'       => 'sometimes|array',
            'city_ids.*'     => 'integer|distinct|exists:cities,id',
        ]);

        DB::transaction(function () use ($validated, $request) {
            $user = User::create([
                'name'     => $validated['name'],
                'email'    => $validated['email'],
                'phone'    => $validated['phone'] ?? null,
                'role'     => 'rider',
                'password' => Hash::make($validated['password']),
            ]);

            $rider = Rider::create([
                'user_id'        => $user->id,
                'vehicle_type'   => $validated['vehicle_type'] ?? null,
                'vehicle_number' => $validated['vehicle_number'] ?? null,
                'status'         => $validated['status'],
            ]);

            $rider->changeDutyStatus($validated['status'], $request->user()->id);
            $rider->cities()->sync($validated['city_ids'] ?? []);
        });

        return redirect()->route('admin.riders.index')
            ->with('success', 'Rider created successfully.');
    }

    public function edit(Rider $rider)
    {
        $rider->load('user', 'cities');
        $cities = City::orderBy('name')->get();
        return view('admin.riders.edit', compact('rider', 'cities'));
    }

    public function update(Request $request, Rider $rider)
    {
        $validated = $request->validate([
            'name'           => 'required|string|max:255',
            'email'          => 'required|email|unique:users,email,' . $rider->user_id,
            'phone'          => 'nullable|string|max:20',
            'password'       => 'nullable|string|min:6',
            'vehicle_type'   => 'nullable|string|max:50',
            'vehicle_number' => 'nullable|string|max:50',
            'status'         => 'required|in:active,inactive',
            'city_ids'       => 'sometimes|array',
            'city_ids.*'     => 'integer|distinct|exists:cities,id',
        ]);

        DB::transaction(function () use ($validated, $rider, $request) {
            $rider->user->update([
                'name'  => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
            ]);

            if (!empty($validated['password'])) {
                $rider->user->update([
                    'password' => Hash::make($validated['password']),
                ]);
            }

            $rider->update([
                'vehicle_type'   => $validated['vehicle_type'] ?? null,
                'vehicle_number' => $validated['vehicle_number'] ?? null,
            ]);
            $rider->changeDutyStatus($validated['status'], $request->user()->id);

            if ($request->boolean('service_cities_present') || isset($validated['city_ids'])) {
                $rider->cities()->sync($validated['city_ids'] ?? []);
            }
        });

        return redirect()->route('admin.riders.index')
            ->with('success', 'Rider updated successfully.');
    }

    public function toggleStatus(Rider $rider)
    {
        $newStatus = $rider->status === 'active' ? 'inactive' : 'active';
        $rider->changeDutyStatus($newStatus, request()->user()->id);

        return back()->with('success', "Rider status changed to {$newStatus}.");
    }

    /**
     * Rider delivery + COD cash history (day & month wise)
     */
    /**
     * Admin collects pending COD cash from rider → rider balance becomes 0
     */
    public function settleCash(Request $request, Rider $rider)
    {
        $rider->loadMissing('user');

        if (!\Illuminate\Support\Facades\Schema::hasTable('cash_settlements')) {
            return back()->with('error', 'cash_settlements table missing. Run: php artisan migrate');
        }

        // COD pending cash with rider
        $pendingCod = Order::where('assigned_rider_id', $rider->id)
            ->where('payment_type', Order::PAYMENT_COD)
            ->where(function ($q) {
                $q->where('cod_collected', true)->orWhere('status', Order::STATUS_COMPLETED);
            })
            ->where(function ($q) {
                $q->where('cod_settled', false)->orWhereNull('cod_settled');
            })
            ->with('items')
            ->get();

        // Clear/paid completed not yet closed in settlement cycle
        $pendingClear = Order::where('assigned_rider_id', $rider->id)
            ->where('payment_type', Order::PAYMENT_CLEAR)
            ->where('status', Order::STATUS_COMPLETED)
            ->where(function ($q) {
                $q->where('cod_settled', false)->orWhereNull('cod_settled');
            })
            ->with('items')
            ->get();

        if ($pendingCod->isEmpty() && $pendingClear->isEmpty()) {
            return back()->with('error', 'No pending COD/paid orders to settle for this rider.');
        }

        $codAmount = round((float) $pendingCod->sum(fn (Order $order) => $order->codDueAmount()), 2);
        $codOrders = $pendingCod->count();
        $codItems = (int) \App\Models\OrderItem::whereIn('order_id', $pendingCod->pluck('id'))->sum('quantity');
        if ($codItems === 0 && $pendingCod->isNotEmpty()) {
            $codItems = (int) $pendingCod->sum(fn ($o) => (int) ($o->items_quantity ?? 0));
        }
        $clearOrders = $pendingClear->count();
        $clearItems = (int) \App\Models\OrderItem::whereIn('order_id', $pendingClear->pluck('id'))->sum('quantity');
        if ($clearItems === 0 && $pendingClear->isNotEmpty()) {
            $clearItems = (int) $pendingClear->sum(fn ($o) => (int) ($o->items_quantity ?? 0));
        }
        $orderIds = $pendingCod->pluck('id')->values()->all();
        $clearIds = $pendingClear->pluck('id')->values()->all();
        $currency = optional($pendingCod->first() ?? $pendingClear->first())->currency ?? 'SAR';
        $riderName = optional($rider->user)->name ?? ('Rider #' . $rider->id);
        $adminId = auth()->id();

        try {
            DB::transaction(function () use (
                $pendingCod, $pendingClear, $rider, $codAmount, $codOrders, $codItems,
                $clearOrders, $clearItems, $orderIds, $clearIds, $currency, $riderName, $adminId
            ) {
                foreach ($pendingCod as $order) {
                    $order->update([
                        'cod_collected'    => true,
                        'cod_collected_at' => $order->cod_collected_at ?? now(),
                        'cod_settled'      => true,
                        'cod_settled_at'   => now(),
                        'cod_settled_by'   => $adminId,
                    ]);
                }
                foreach ($pendingClear as $order) {
                    $order->update([
                        'cod_settled'    => true,
                        'cod_settled_at' => now(),
                        'cod_settled_by' => $adminId,
                    ]);
                }

                CashSettlement::create([
                    'rider_id'            => $rider->id,
                    'collected_by'        => $adminId,
                    'amount'              => $codAmount,
                    'currency'            => $currency,
                    'orders_count'        => $codOrders + $clearOrders,
                    'items_count'         => $codItems + $clearItems,
                    'cod_orders_count'    => $codOrders,
                    'cod_items_count'     => $codItems,
                    'clear_orders_count'  => $clearOrders,
                    'clear_items_count'   => $clearItems,
                    'order_ids'           => $orderIds,
                    'clear_order_ids'     => $clearIds,
                    'notes'               => 'Collection from ' . $riderName .
                        " | COD: {$codOrders} orders / {$codItems} items ({$currency} {$codAmount})" .
                        " | Paid: {$clearOrders} orders / {$clearItems} items",
                ]);
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'Cash settlement failed: ' . $e->getMessage());
        }

        return back()->with(
            'success',
            "Settled {$riderName}: COD {$currency} " . number_format($codAmount, 2) .
            " ({$codOrders} orders, {$codItems} items) + Paid {$clearOrders} orders, {$clearItems} items. Rider pending is now 0."
        );
    }


    /**
     * All COD cash collections history (admin permanent record)
     */
    public function settlements(Request $request)
    {
        $query = CashSettlement::with(['rider.user', 'collector'])->latest();

        if ($request->filled('rider_id')) {
            $query->where('rider_id', $request->rider_id);
        }

        $settlements = $query->paginate(20);
        $riders = Rider::with('user')->orderBy('id')->get();

        $totals = [
            'amount' => (float) CashSettlement::when(
                $request->filled('rider_id'),
                fn ($q) => $q->where('rider_id', $request->rider_id)
            )->sum('amount'),
            'orders' => (int) CashSettlement::when(
                $request->filled('rider_id'),
                fn ($q) => $q->where('rider_id', $request->rider_id)
            )->sum('orders_count'),
            'items' => (int) CashSettlement::when(
                $request->filled('rider_id'),
                fn ($q) => $q->where('rider_id', $request->rider_id)
            )->sum('items_count'),
            'count' => (int) CashSettlement::when(
                $request->filled('rider_id'),
                fn ($q) => $q->where('rider_id', $request->rider_id)
            )->count(),
        ];

        return view('admin.riders.settlements', compact('settlements', 'riders', 'totals'));
    }

    public function history(Request $request, Rider $rider)
    {
        $rider->load('user');

        $paymentType = $request->get('payment_type');
        $dateFrom = $request->get('date_from');
        $dateTo = $request->get('date_to');
        $month = $request->get('month');

        $monthKey = function (string $expr): string {
            return \DB::connection()->getDriverName() === 'sqlite'
                ? "strftime('%Y-%m', {$expr})"
                : "DATE_FORMAT({$expr}, '%Y-%m')";
        };
        $cashDue = 'CASE WHEN (total - COALESCE(prepaid_amount, 0)) > 0 THEN (total - COALESCE(prepaid_amount, 0)) ELSE 0 END';

        $applyOrderFilters = function ($query, string $dateColumnExpr = "COALESCE(completed_at, updated_at)") use ($paymentType, $dateFrom, $dateTo, $month, $monthKey) {
            if (in_array($paymentType, ['cod', 'clear'], true)) {
                $query->where('payment_type', $paymentType);
            }
            if ($dateFrom) {
                $query->whereRaw("DATE({$dateColumnExpr}) >= ?", [$dateFrom]);
            }
            if ($dateTo) {
                $query->whereRaw("DATE({$dateColumnExpr}) <= ?", [$dateTo]);
            }
            if ($month && preg_match('/^\d{4}-\d{2}$/', $month)) {
                $query->whereRaw($monthKey($dateColumnExpr).' = ?', [$month]);
            }
            return $query;
        };

        $completedBase = Order::where('assigned_rider_id', $rider->id)
            ->where('status', Order::STATUS_COMPLETED);
        $applyOrderFilters($completedBase);

        $codPending = Order::where('assigned_rider_id', $rider->id)
            ->where('payment_type', Order::PAYMENT_COD)
            ->where(function ($q) {
                $q->where('cod_collected', true)->orWhere('status', Order::STATUS_COMPLETED);
            })
            ->where(function ($q) {
                $q->where('cod_settled', false)->orWhereNull('cod_settled');
            });
        $applyOrderFilters($codPending, "COALESCE(cod_collected_at, completed_at, updated_at)");

        $codAll = Order::where('assigned_rider_id', $rider->id)
            ->where('payment_type', Order::PAYMENT_COD)
            ->where('cod_collected', true);
        $applyOrderFilters($codAll, "COALESCE(cod_collected_at, completed_at, updated_at)");

        $summary = [
            'total_completed'    => (clone $completedBase)->count(),
            'total_cod_orders'   => (clone $codPending)->count(),
            'total_cash'         => (float) (clone $codPending)->get()->sum(fn ($o) => max(0, (float) $o->total - (float) ($o->prepaid_amount ?? 0))),
            'total_cash_settled' => (float) (clone $codAll)->where('cod_settled', true)->sum('total'),
            'total_clear'        => (clone $completedBase)->where('payment_type', Order::PAYMENT_CLEAR)->count(),
            'currency'           => 'SAR',
        ];

        $dayCompletedQ = Order::where('assigned_rider_id', $rider->id)->where('status', Order::STATUS_COMPLETED);
        $applyOrderFilters($dayCompletedQ);
        $dayCompleted = $dayCompletedQ->select(
                \DB::raw("DATE(COALESCE(completed_at, updated_at)) as day"),
                \DB::raw('COUNT(*) as completed_count'),
                \DB::raw("SUM(CASE WHEN payment_type = 'clear' THEN 1 ELSE 0 END) as clear_count"),
                \DB::raw("SUM(CASE WHEN payment_type = 'cod' THEN 1 ELSE 0 END) as cod_order_count"),
                \DB::raw('COALESCE(SUM(COALESCE(items_quantity, 0)), 0) as items_count'),
                \DB::raw('COALESCE(SUM(total), 0) as total_amount')
            )->groupBy('day')->orderByDesc('day')->get()->keyBy('day');

        $dayCashQ = Order::where('assigned_rider_id', $rider->id)
            ->where('payment_type', Order::PAYMENT_COD)
            ->where(function ($q) {
                $q->where('cod_collected', true)->orWhere('status', Order::STATUS_COMPLETED);
            })
            ->where(function ($q) {
                $q->where('cod_settled', false)->orWhereNull('cod_settled');
            });
        $applyOrderFilters($dayCashQ, "COALESCE(cod_collected_at, completed_at, updated_at)");
        $dayCash = $dayCashQ->select(
                \DB::raw("DATE(COALESCE(cod_collected_at, completed_at, updated_at)) as day"),
                \DB::raw('COUNT(*) as cash_orders'),
                \DB::raw("SUM({$cashDue}) as cash_amount")
            )->groupBy('day')->orderByDesc('day')->get()->keyBy('day');

        $allDays = $dayCompleted->keys()->merge($dayCash->keys())->unique()->sortDesc()->values();
        $byDay = $allDays->map(function ($day) use ($dayCompleted, $dayCash) {
            $c = $dayCompleted->get($day);
            $cash = $dayCash->get($day);
            return (object) [
                'day' => $day,
                'completed_count' => (int) ($c->completed_count ?? 0),
                'clear_count' => (int) ($c->clear_count ?? 0),
                'cod_order_count' => (int) ($c->cod_order_count ?? 0),
                'items_count' => (int) ($c->items_count ?? 0),
                'total_amount' => (float) ($c->total_amount ?? 0),
                'cash_orders' => (int) ($cash->cash_orders ?? 0),
                'cash_amount' => (float) ($cash->cash_amount ?? 0),
            ];
        });

        $monthCompleted = Order::where('assigned_rider_id', $rider->id)
            ->where('status', Order::STATUS_COMPLETED)
            ->select(
                \DB::raw($monthKey('COALESCE(completed_at, updated_at)').' as month'),
                \DB::raw('COUNT(*) as completed_count'),
                \DB::raw("SUM(CASE WHEN payment_type = 'clear' THEN 1 ELSE 0 END) as clear_count"),
                \DB::raw("SUM(CASE WHEN payment_type = 'cod' THEN 1 ELSE 0 END) as cod_order_count")
            )->groupBy('month')->orderByDesc('month')->get()->keyBy('month');

        $monthCash = Order::where('assigned_rider_id', $rider->id)
            ->where('payment_type', Order::PAYMENT_COD)
            ->where(function ($q) {
                $q->where('cod_collected', true)->orWhere('status', Order::STATUS_COMPLETED);
            })
            ->where(function ($q) {
                $q->where('cod_settled', false)->orWhereNull('cod_settled');
            })
            ->select(
                \DB::raw($monthKey('COALESCE(cod_collected_at, completed_at, updated_at)').' as month'),
                \DB::raw('COUNT(*) as cash_orders'),
                \DB::raw("SUM({$cashDue}) as cash_amount")
            )->groupBy('month')->orderByDesc('month')->get()->keyBy('month');

        $availableMonths = $monthCompleted->keys()->merge($monthCash->keys())->unique()->sortDesc()->values();
        $byMonth = $availableMonths->map(function ($m) use ($monthCompleted, $monthCash) {
            $c = $monthCompleted->get($m);
            $cash = $monthCash->get($m);
            return (object) [
                'month' => $m,
                'completed_count' => (int) ($c->completed_count ?? 0),
                'clear_count' => (int) ($c->clear_count ?? 0),
                'cod_order_count' => (int) ($c->cod_order_count ?? 0),
                'cash_orders' => (int) ($cash->cash_orders ?? 0),
                'cash_amount' => (float) ($cash->cash_amount ?? 0),
            ];
        });

        $recentQ = Order::where('assigned_rider_id', $rider->id)
            ->whereIn('status', [Order::STATUS_COMPLETED, Order::STATUS_CANCELLED])
            ->with('items');
        $applyOrderFilters($recentQ);
        $recentOrders = $recentQ->orderByDesc(\DB::raw('COALESCE(completed_at, updated_at)'))->paginate(50, ['*'], 'orders_page')->withQueryString();

        $settlements = CashSettlement::where('rider_id', $rider->id)->with('collector')->latest()->limit(50)->get();

        return view('admin.riders.history', compact(
            'rider', 'summary', 'byDay', 'byMonth', 'recentOrders', 'month',
            'availableMonths', 'settlements', 'paymentType', 'dateFrom', 'dateTo'
        ));
    }

    public function locationLogs(Rider $rider)
    {
        $logs = RiderLocationLog::where('rider_id', $rider->id)
            ->orderByDesc('logged_at')
            ->paginate(50);
        $rider->load('user');
        return view('admin.riders.location_logs', compact('rider', 'logs'));
    }

    public function activityLogs(Rider $rider)
    {
        $logs = RiderActivityLog::where('rider_id', $rider->id)
            ->orderByDesc('logged_at')
            ->paginate(50);
        $rider->load('user');
        return view('admin.riders.activity_logs', compact('rider', 'logs'));
    }
}
