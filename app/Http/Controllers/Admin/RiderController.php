<?php

namespace App\Http\Controllers\Admin;

use App\Models\RiderLocationLog;
use App\Models\RiderActivityLog;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminPaymentFilters;
use Illuminate\Support\Carbon;
use App\Support\AdminNavigation;
use App\Models\City;
use App\Models\Order;
use App\Models\Rider;
use App\Models\CashSettlement;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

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

        return redirect()->to(AdminNavigation::back(route('admin.riders.index')))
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

        return redirect()->to(AdminNavigation::back(route('admin.riders.index')))
            ->with('success', 'Rider updated successfully.');
    }

    public function destroy(Request $request, Rider $rider)
    {
        $request->validate(['current_password' => ['required', 'string', 'current_password:web']]);

        DB::transaction(function () use ($rider, $request) {
            $rider = Rider::whereKey($rider->id)->lockForUpdate()->firstOrFail();
            if ($rider->orders()->active()->exists()) {
                throw ValidationException::withMessages([
                    'deletion' => 'Reassign, complete, or cancel this rider’s open orders before deleting the rider.',
                ]);
            }

            $rider->changeDutyStatus('inactive', $request->user()->id);
            $rider->user->tokens()->delete();
            $rider->delete();
        });

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.riders.index')->with('success', 'Rider deleted. Order and collection history is still available.');
    }

    public function toggleStatus(Rider $rider)
    {
        $newStatus = $rider->status === 'active' ? 'inactive' : 'active';
        $rider->changeDutyStatus($newStatus, request()->user()->id);

        return back()->with('success', "Rider status changed to {$newStatus}.");
    }

    private function unsettledPaidOrders(Rider $rider)
    {
        return $rider->orders()
            ->where('payment_type', Order::PAYMENT_CLEAR)
            ->where('status', Order::STATUS_COMPLETED)
            ->where(fn ($query) => $query->where('cod_settled', false)->orWhereNull('cod_settled'));
    }

    /**
     * Record outstanding COD and completed online orders in a settlement.
     */
    public function settleCash(Request $request, Rider $rider)
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('cash_settlements')) {
            return back()->with('error', 'cash_settlements table missing. Run: php artisan migrate');
        }

        return DB::transaction(function () use ($rider) {
            $rider = Rider::withTrashed()->whereKey($rider->id)->lockForUpdate()->firstOrFail();
            $rider->load('user');

            // COD pending cash with rider
            $pendingCod = Order::where('assigned_rider_id', $rider->id)
                ->where('payment_type', Order::PAYMENT_COD)
                ->where(function ($q) {
                    $q->where('cod_collected', true)->orWhere('status', Order::STATUS_COMPLETED);
                })
                ->where(function ($q) {
                    $q->where('cod_settled', false)->orWhereNull('cod_settled');
                })
                ->lockForUpdate()
                ->get();

            // Clear/paid completed not yet closed in settlement cycle
            $pendingClear = $this->unsettledPaidOrders($rider)->lockForUpdate()->get();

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
        });
    }


    public function destroySettlement(Request $request, CashSettlement $settlement)
    {
        $request->validate(['current_password' => ['required', 'string', 'current_password:web']]);

        DB::transaction(function () use ($settlement, $request) {
            Rider::withTrashed()->whereKey($settlement->rider_id)->lockForUpdate()->firstOrFail();
            $settlement = CashSettlement::whereKey($settlement->id)->lockForUpdate()->firstOrFail();
            $orderIds = array_unique(array_merge($settlement->order_ids ?? [], $settlement->clear_order_ids ?? []));

            $orders = Order::whereIn('id', $orderIds)->where('assigned_rider_id', $settlement->rider_id)
                ->lockForUpdate()->get();
            foreach ($orders as $order) {
                if (CashSettlement::whereKeyNot($settlement->id)->containingOrder($order->id)->exists()) {
                    continue;
                }
                $order->update([
                    'cod_settled' => false,
                    'cod_settled_at' => null,
                    'cod_settled_by' => null,
                ]);
            }

            $settlement->delete();
            RiderActivityLog::record($settlement->rider_id, 'settlement_deleted',
                "Deleted settlement #{$settlement->id}", null, null, $request->user()->id);
        });

        return $request->expectsJson()
            ? response()->noContent()
            : back()->with('success', 'Collection deleted. Its orders are open for settlement again.');
    }

    public function settlements(AdminPaymentFilters $request)
    {
        $filters = $request->filters();
        $query = CashSettlement::query()
            ->when($filters['date_from'], fn ($query, $from) => $query->where('created_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($filters['date_to'], fn ($query, $to) => $query->where('created_at', '<', Carbon::parse($to)->addDay()->startOfDay()))
            ->when($filters['rider_id'], fn ($query, $id) => $query->where('rider_id', $id));

        if ($filters['city_id'] !== null) {
            // A settlement is a whole transaction and can include orders from several cities.
            $matchingIds = [];
            (clone $query)->select('id', 'order_ids', 'clear_order_ids')->chunkById(200, function ($settlements) use ($filters, &$matchingIds) {
                $orderIdsBySettlement = $settlements->mapWithKeys(fn (CashSettlement $settlement) => [
                    $settlement->id => array_map('intval', array_merge($settlement->order_ids ?? [], $settlement->clear_order_ids ?? [])),
                ]);
                $cityOrders = Order::where('city_id', $filters['city_id'])
                    ->whereIntegerInRaw('id', $orderIdsBySettlement->flatten()->unique()->all())
                    ->pluck('id')->flip();

                foreach ($orderIdsBySettlement as $settlementId => $orderIds) {
                    foreach ($orderIds as $orderId) {
                        if ($cityOrders->has($orderId)) {
                            $matchingIds[] = $settlementId;
                            break;
                        }
                    }
                }
            });
            $query->whereIntegerInRaw('id', $matchingIds);
        }

        $currencyTotals = (clone $query)->select('currency')
            ->selectRaw('SUM(amount) AS amount, SUM(orders_count) AS orders, SUM(items_count) AS items, COUNT(*) AS count')
            ->groupBy('currency')->orderBy('currency')->get();

        $totals = [
            'orders' => $currencyTotals->sum('orders'),
            'items' => $currencyTotals->sum('items'),
            'count' => $currencyTotals->sum('count'),
        ];

        $settlements = $query->with(['rider.user', 'collector'])->latest()->orderByDesc('id')->paginate(20)->withQueryString();
        $cities = City::orderBy('name')->get();
        $riders = Rider::withTrashed()->with('user')->orderBy('id')->get();

        return view('admin.riders.settlements', compact('settlements', 'cities', 'riders', 'totals', 'currencyTotals', 'filters'));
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
        $cashToCollect = (float) (clone $codPending)->sum(DB::raw($cashDue));
        $applyOrderFilters($codPending, "COALESCE(cod_collected_at, completed_at, updated_at)");

        $cashReceived = Order::where('assigned_rider_id', $rider->id)
            ->where('payment_type', Order::PAYMENT_COD)
            ->where('cod_collected', true);
        $filteredCashReceived = clone $cashReceived;
        $applyOrderFilters($filteredCashReceived, "COALESCE(cod_collected_at, completed_at, updated_at)");

        $summary = [
            'total_completed'    => (clone $completedBase)->count(),
            'total_cod_orders'   => (clone $codPending)->count(),
            'total_cash'         => (float) (clone $codPending)->get()->sum(fn ($o) => max(0, (float) $o->total - (float) ($o->prepaid_amount ?? 0))),
            'total_cash_settled' => (float) (clone $filteredCashReceived)->where('cod_settled', true)->sum(DB::raw($cashDue)),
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

        $dayCash = (clone $filteredCashReceived)->select(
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

        $monthCash = $cashReceived->select(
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

        $pendingPaidCount = $this->unsettledPaidOrders($rider)->count();
        $settlements = CashSettlement::where('rider_id', $rider->id)->with('collector')->latest()->limit(50)->get();

        return view('admin.riders.history', compact(
            'rider', 'summary', 'byDay', 'byMonth', 'recentOrders', 'month',
            'availableMonths', 'settlements', 'paymentType', 'dateFrom', 'dateTo', 'pendingPaidCount', 'cashToCollect'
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
