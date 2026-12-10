<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminPaymentFilters;
use Illuminate\Support\Carbon;
use App\Support\AdminNavigation;
use App\Models\Order;
use App\Models\CashSettlement;
use App\Models\City;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Rider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Support\CityDetector;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $query = Order::with(['rider.user', 'creator', 'items', 'city'])->latest();

        $this->applyOrderFilters($query, $request);

        $q = trim((string) $request->input('q', ''));
        $customerStats = null;

        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('customer_name', 'like', '%' . $q . '%')
                    ->orWhere('customer_phone', 'like', '%' . $q . '%');
            });

            $base = Order::query()->where(function ($w) use ($q) {
                $w->where('customer_name', 'like', '%' . $q . '%')
                    ->orWhere('customer_phone', 'like', '%' . $q . '%');
            });

            $customerStats = [
                'query'     => $q,
                'total'     => (clone $base)->count(),
                'delivered' => (clone $base)->where('status', Order::STATUS_COMPLETED)->count(),
                'cancelled' => (clone $base)->where('status', Order::STATUS_CANCELLED)->count(),
                'pending'   => (clone $base)->whereNotIn('status', [
                    Order::STATUS_COMPLETED,
                    Order::STATUS_CANCELLED,
                ])->count(),
            ];
        }

        $orders = $query->paginate(15)->withQueryString();

        // City counts from selected city_id (dropdown)
        $ordersByCity = City::query()
            ->withCount(['orders as open_count' => fn ($q) => $q->whereNotIn('status', [Order::STATUS_COMPLETED, Order::STATUS_CANCELLED])])
            ->get()
            ->filter(fn ($c) => $c->open_count > 0)
            ->sortByDesc('open_count')
            ->map(fn ($c) => ['city' => $c->name, 'count' => $c->open_count])
            ->values();

        $completedByCity = City::query()
            ->withCount(['orders as completed_count' => fn ($q) => $q->where('status', Order::STATUS_COMPLETED)])
            ->get()
            ->filter(fn ($c) => $c->completed_count > 0)
            ->sortByDesc('completed_count')
            ->map(fn ($c) => ['city' => $c->name, 'count' => $c->completed_count])
            ->values();

        $cancelledByCity = City::query()
            ->withCount(['orders as cancelled_count' => fn ($q) => $q->where('status', Order::STATUS_CANCELLED)])
            ->get()
            ->filter(fn ($c) => $c->cancelled_count > 0)
            ->sortByDesc('cancelled_count')
            ->map(fn ($c) => ['city' => $c->name, 'count' => $c->cancelled_count])
            ->values();

        $cityTotals = [
            'open'      => Order::whereNotIn('status', [Order::STATUS_COMPLETED, Order::STATUS_CANCELLED])->count(),
            'completed' => Order::where('status', Order::STATUS_COMPLETED)->count(),
            'cancelled' => Order::where('status', Order::STATUS_CANCELLED)->count(),
        ];

        return view('admin.orders.index', compact(
            'orders',
            'customerStats',
            'q',
            'ordersByCity',
            'completedByCity',
            'cancelledByCity',
            'cityTotals'
        ));
    }


    public function onlinePayments(AdminPaymentFilters $request)
    {
        $filters = $request->filters();
        $search = trim($filters['q'] ?? '');
        $method = $filters['method'] ?? null;

        $query = Order::query()->whereNull('online_payment_removed_at')->where(function ($query) use ($method) {
            if ($method !== 'split') {
                $query->where('payment_type', Order::PAYMENT_CLEAR);
            }
            if ($method !== 'clear') {
                $query->orWhere(function ($split) {
                    $split->where('payment_type', Order::PAYMENT_COD)
                        ->where('prepaid_amount', '>', 0)
                        ->where(fn ($proof) => $proof->whereNotNull('payment_marked_online_at')
                            ->orWhereNotNull('payment_slip_path'));
                });
            }
        });

        $recordedAt = DB::raw('COALESCE(payment_marked_online_at, created_at)');
        $query->when($filters['date_from'], fn ($query, $from) => $query->where($recordedAt, '>=', Carbon::parse($from)->startOfDay()))
            ->when($filters['date_to'], fn ($query, $to) => $query->where($recordedAt, '<', Carbon::parse($to)->addDay()->startOfDay()))
            ->when($filters['city_id'], fn ($query, $id) => $query->where('city_id', $id))
            ->when($filters['rider_id'], fn ($query, $id) => $query->where('assigned_rider_id', $id));

        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                $query->where('customer_name', 'like', '%' . $search . '%')
                    ->orWhere('customer_phone', 'like', '%' . $search . '%');
                $id = ltrim($search, '#');
                if (ctype_digit($id)) {
                    $query->orWhere('orders.id', (int) $id);
                }
            });
        }

        // Older fully paid orders may not have a separate prepaid amount.
        $onlineAmount = "CASE WHEN payment_type = 'clear' THEN total ELSE prepaid_amount END";
        $totals = (clone $query)->select('currency')
            ->selectRaw("SUM({$onlineAmount}) AS amount")
            ->groupBy('currency')->orderBy('currency')->get();

        $payments = $query->with(['rider.user:id,name', 'city:id,name'])
            ->select('orders.*')->selectRaw("{$onlineAmount} AS online_amount")
            ->orderByRaw('COALESCE(payment_marked_online_at, created_at) DESC')
            ->orderByDesc('id')->paginate(20)->withQueryString();

        $cities = City::orderBy('name')->get();
        $riders = Rider::withTrashed()->with('user')->orderBy('id')->get();

        return view('admin.orders.online-payments', compact('payments', 'totals', 'search', 'method', 'filters', 'cities', 'riders'));
    }

    private function applyOrderFilters(Builder $query, Request $request): void
    {
        if ($request->input('status') === 'open') {
            $query->active();
        } elseif ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->input('payment_type') === 'split') {
            $query->where('payment_type', Order::PAYMENT_COD)->where('prepaid_amount', '>', 0);
        } elseif ($request->filled('payment_type') && in_array($request->payment_type, ['cod', 'clear'], true)) {
            $query->where('payment_type', $request->payment_type);
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }
    }

    public function export(Request $request)
    {
        $query = Order::with(['rider.user', 'items'])->latest();

        $this->applyOrderFilters($query, $request);
        $q = trim((string) $request->input('q', ''));
        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('customer_name', 'like', '%' . $q . '%')
                    ->orWhere('customer_phone', 'like', '%' . $q . '%');
            });
        }

        $orders = $query->get();
        $filename = 'orders-' . now()->format('Y-m-d-His') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($orders) {
            $out = fopen('php://output', 'w');
            // BOM for Excel
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'ID', 'Customer Name', 'Customer Phone', 'Notes',
                'Payment', 'Currency', 'Subtotal', 'Shipping', 'Total',
                'COD Collected', 'COD Settled',
                'Status', 'Rider',
                'Pickup Address', 'Pickup Lat', 'Pickup Lng',
                'Destination Address', 'Destination Lat', 'Destination Lng',
                'Items', 'Created At', 'Completed At',
            ]);
            foreach ($orders as $o) {
                $items = $o->items->map(function ($i) {
                    return $i->name . ' x' . $i->quantity . ' @' . $i->unit_price;
                })->implode(' | ');
                fputcsv($out, [
                    $o->id,
                    $o->customer_name,
                    $o->customer_phone,
                    $o->customer_notes,
                    $o->payment_type,
                    $o->currency,
                    $o->subtotal,
                    $o->shipping,
                    $o->total,
                    $o->cod_collected ? 'yes' : 'no',
                    $o->cod_settled ? 'yes' : 'no',
                    $o->status,
                    optional(optional($o->rider)->user)->name,
                    $o->pickup_address,
                    $o->pickup_lat,
                    $o->pickup_lng,
                    $o->destination_address,
                    $o->destination_lat,
                    $o->destination_lng,
                    $items,
                    ($o->created_at ? $o->created_at->toDateTimeString() : ''),
                    ($o->completed_at ? $o->completed_at->toDateTimeString() : ''),
                ]);
            }
            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }


    /**
     * Export unique customers (from orders) + order stats as CSV
     */
    public function exportCustomers(Request $request)
    {
        $q = trim((string) $request->input('q', ''));

        $base = Order::query();
        if ($q !== '') {
            $base->where(function ($w) use ($q) {
                $w->where('customer_name', 'like', '%' . $q . '%')
                    ->orWhere('customer_phone', 'like', '%' . $q . '%');
            });
        }

        // Group by phone (preferred) + name
        $rows = (clone $base)
            ->selectRaw("
                customer_name,
                customer_phone,
                COUNT(*) as total_orders,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled,
                SUM(CASE WHEN status NOT IN (?, ?) THEN 1 ELSE 0 END) as pending,
                SUM(total) as total_amount,
                MAX(currency) as currency,
                MIN(created_at) as first_order_at,
                MAX(created_at) as last_order_at
            ", [
                Order::STATUS_COMPLETED,
                Order::STATUS_CANCELLED,
                Order::STATUS_COMPLETED,
                Order::STATUS_CANCELLED,
            ])
            ->groupBy('customer_name', 'customer_phone')
            ->orderByDesc('total_orders')
            ->get();

        $filename = 'customers-' . now()->format('Y-m-d-His') . '.csv';
        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Customer Name',
                'Phone',
                'Total Orders',
                'Delivered',
                'Pending',
                'Cancelled',
                'Total Amount',
                'Currency',
                'First Order',
                'Last Order',
            ]);
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->customer_name,
                    $r->customer_phone,
                    $r->total_orders,
                    $r->delivered,
                    $r->pending,
                    $r->cancelled,
                    $r->total_amount,
                    $r->currency,
                    $r->first_order_at,
                    $r->last_order_at,
                ]);
            }
            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function create()
    {
        $cities = City::active()->get();
        $riders = Rider::with(['user:id,name', 'cities:id'])
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->get();

        return view('admin.orders.create', compact('cities', 'riders'));
    }

    public function store(Request $request)
    {
        abort_if($request->filled('rider_id') && !$request->user()->hasPermission('orders.assign'), 403);

        $validated = $request->validate([
            'customer_name'       => 'required|string|max:255',
            'customer_phone'      => 'required|string|max:20',
            'customer_notes'      => 'nullable|string',
            'payment_type'        => 'required|in:cod,clear,split',
            'online_amount'       => 'exclude_unless:payment_type,split|required|numeric|decimal:0,2|gt:0',
            'payment_slip'        => 'exclude_if:payment_type,cod|nullable|image|max:5120',
            'currency'            => 'nullable|string|max:8',
            'shipping'            => 'nullable|numeric|min:0',
            'items'               => 'required|array|min:1',
            'items.*.name'        => 'required|string|max:255',
            'items.*.unit_price'  => 'required|numeric|min:0',
            'items.*.quantity'    => 'required|integer|min:1',
            'pickup_address'      => 'required|string',
            'pickup_lat'          => 'nullable|numeric',
            'pickup_lng'          => 'nullable|numeric',
            'destination_address' => 'required|string',
            'destination_lat'     => 'nullable|numeric',
            'destination_lng'     => 'nullable|numeric',
            'city_id'             => 'required|exists:cities,id',
            'rider_id'            => ['nullable', Rule::exists('riders', 'id')->whereNull('deleted_at')],
        ]);


        $currency = $validated['currency'] ?? 'SAR';
        $shipping = (float) ($validated['shipping'] ?? 0);
        $subtotal = 0;
        $lines = [];

        foreach ($validated['items'] as $row) {
            $qty = (int) $row['quantity'];
            $price = (float) $row['unit_price'];
            $lineTotal = round($qty * $price, 2);
            $subtotal += $lineTotal;
            $lines[] = [
                'name'       => $row['name'],
                'unit_price' => $price,
                'quantity'   => $qty,
                'line_total' => $lineTotal,
            ];
        }
        $subtotal = round($subtotal, 2);
        $total = round($subtotal + $shipping, 2);

        $split = $validated['payment_type'] === 'split';
        $onlineAmount = $split ? (float) $validated['online_amount'] : 0.0;
        if ($split && $onlineAmount >= $total) {
            throw ValidationException::withMessages([
                'online_amount' => 'The amount paid by slip must be less than the order total for a split payment.',
            ]);
        }
        $paymentType = $split ? Order::PAYMENT_COD : $validated['payment_type'];
        $duplicate = null;
        $slipPath = null;

        try {
            $order = DB::transaction(function () use ($validated, $currency, $shipping, $subtotal, $total, $lines, $onlineAmount, $paymentType, &$duplicate, &$slipPath) {
                DB::table('order_creation_lock')->where('id', 1)->lockForUpdate()->first();

                $phone = $this->normalizedCustomerPhone($validated['customer_phone']);
                if ($phone !== '') {
                    $duplicate = Order::query()
                        ->active()
                        ->select('id', 'customer_phone')
                        ->orderBy('id')
                        ->cursor()
                        ->first(fn (Order $existing) => $this->normalizedCustomerPhone($existing->customer_phone) === $phone);

                    if ($duplicate) {
                        return null;
                    }
                }

                $rider = isset($validated['rider_id'])
                    ? Rider::with('user:id,name')->lockForUpdate()->findOrFail($validated['rider_id'])
                    : null;
                if ($rider && !$rider->servesCity((int) $validated['city_id'])) {
                    throw ValidationException::withMessages(['rider_id' => 'This rider is not approved for the destination city.']);
                }

                if (isset($validated['payment_slip'])) {
                    $slipPath = $validated['payment_slip']->store('payment_slips', 'public');
                    if (!$slipPath) {
                        throw ValidationException::withMessages(['payment_slip' => 'The payment slip could not be saved.']);
                    }
                }

                $order = Order::create([
                    'customer_name'       => $validated['customer_name'],
                    'customer_phone'      => $validated['customer_phone'],
                    'customer_notes'      => $validated['customer_notes'] ?? null,
                    'payment_type'        => $paymentType,
                    'prepaid_amount'      => $onlineAmount,
                    'payment_slip_path'   => $slipPath,
                    'payment_marked_online_at' => $onlineAmount > 0 ? now() : null,
                    'currency'            => $currency,
                    'subtotal'            => $subtotal,
                    'shipping'            => $shipping,
                    'total'               => $total,
                    'items_quantity'      => (int) collect($lines)->sum('quantity'),
                    'cod_collected'       => $paymentType === Order::PAYMENT_CLEAR,
                    'pickup_address'      => $validated['pickup_address'],
                    'pickup_lat'          => $validated['pickup_lat'] ?? null,
                    'pickup_lng'          => $validated['pickup_lng'] ?? null,
                    'destination_address' => $validated['destination_address'],
                    'destination_lat'     => $validated['destination_lat'] ?? null,
                    'destination_lng'     => $validated['destination_lng'] ?? null,
                    'city_id'             => $validated['city_id'],
                    'status'              => $rider ? Order::STATUS_RIDER_ASSIGNED : Order::STATUS_ORDER_CREATED,
                    'assigned_rider_id'   => $rider?->id,
                    'assigned_at'         => $rider ? now() : null,
                    'created_by'          => Auth::id(),
                ]);

                foreach ($lines as $line) {
                    $order->items()->create($line);
                }

                OrderStatusHistory::create([
                    'order_id'   => $order->id,
                    'status'     => $order->status,
                    'changed_by' => Auth::id(),
                    'notes'      => $rider
                        ? 'Order created and assigned by admin to ' . ($rider->user?->name ?? ('Rider #' . $rider->id))
                        : 'Order created — waiting for rider to accept',
                ]);

                return $order;
            });
        } catch (\Throwable $exception) {
            if ($slipPath) {
                Storage::disk('public')->delete($slipPath);
            }
            throw $exception;
        }

        if ($duplicate) {
            return redirect()->route('admin.orders.show', ['order' => $duplicate] + AdminNavigation::context())
                ->with('error', "Order #{$duplicate->id} is still open for this phone number.");
        }

        return redirect()->route('admin.orders.show', ['order' => $order] + AdminNavigation::context())
            ->with('success', 'Order #' . $order->id . ' created. Total: ' . $currency . ' ' . number_format($total, 2));
    }

    private function normalizedCustomerPhone(string $phone): string
    {
        return preg_replace('/\D/', '', $phone);
    }

    public function show(Order $order)
    {
        $order->load(['rider.user', 'creator', 'items', 'city', 'statusHistories.changedBy']);
        $riders = Rider::with('user')->servingCity($order->city_id)
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->get();

        return view('admin.orders.show', compact('order', 'riders'));
    }


    public function edit(Order $order)
    {
        $order->load('items');
        $cities = City::active()->get();
        return view('admin.orders.edit', compact('order', 'cities'));
    }

    public function update(Request $request, Order $order)
    {
        $validated = $request->validate([
            'customer_name'       => 'required|string|max:255',
            'customer_phone'      => 'required|string|max:20',
            'customer_notes'      => 'nullable|string',
            'payment_type'        => 'required|in:cod,clear',
            'currency'            => 'nullable|string|max:8',
            'shipping'            => 'nullable|numeric|min:0',
            'items'               => 'required|array|min:1',
            'items.*.name'        => 'required|string|max:255',
            'items.*.unit_price'  => 'required|numeric|min:0',
            'items.*.quantity'    => 'required|integer|min:1',
            'pickup_address'      => 'required|string',
            'pickup_lat'          => 'nullable|numeric',
            'pickup_lng'          => 'nullable|numeric',
            'destination_address' => 'required|string',
            'destination_lat'     => 'nullable|numeric',
            'destination_lng'     => 'nullable|numeric',
            'city_id'             => 'required|exists:cities,id',
            'status'              => ['nullable', Rule::in(Order::statuses()), Rule::notIn($order->status === Order::STATUS_CANCELLED ? [] : [Order::STATUS_CANCELLED])],
        ]);

        $currency = $validated['currency'] ?? 'SAR';
        $shipping = (float) ($validated['shipping'] ?? 0);
        $subtotal = 0;
        $lines = [];

        foreach ($validated['items'] as $row) {
            $qty = (int) $row['quantity'];
            $price = (float) $row['unit_price'];
            $lineTotal = round($qty * $price, 2);
            $subtotal += $lineTotal;
            $lines[] = [
                'name'       => $row['name'],
                'unit_price' => $price,
                'quantity'   => $qty,
                'line_total' => $lineTotal,
            ];
        }
        $subtotal = round($subtotal, 2);
        $total = round($subtotal + $shipping, 2);

        DB::transaction(function () use ($request, $order, $validated, $currency, $shipping, $subtotal, $total, $lines) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (!empty($validated['status']) && $validated['status'] !== $order->status) {
                abort_unless($request->user()->hasPermission('orders.status'), 403);
                abort_if($validated['status'] === Order::STATUS_CANCELLED, 403);
            }

            if ($order->payment_type === Order::PAYMENT_CLEAR && $validated['payment_type'] === Order::PAYMENT_COD) {
                abort_unless($request->user()->hasPermission('payments.delete'), 403);
            }

            if ((int) $order->city_id !== (int) $validated['city_id']
                && $order->rider && !$order->rider->servesCity((int) $validated['city_id'])) {
                throw ValidationException::withMessages(['city_id' => 'The assigned rider is not approved for this destination city.']);
            }

            if ((float) $order->prepaid_amount > 0 && $order->payment_type === Order::PAYMENT_COD
                && ($total < (float) $order->prepaid_amount
                    || ($validated['payment_type'] === Order::PAYMENT_COD && $total === (float) $order->prepaid_amount)
                    || ($order->cod_collected && $total !== (float) $order->total))) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'payment_type' => 'This edit would change the recorded split payment.',
                ]);
            }

            $data = [
                'customer_name'       => $validated['customer_name'],
                'customer_phone'      => $validated['customer_phone'],
                'customer_notes'      => $validated['customer_notes'] ?? null,
                'payment_type'        => $validated['payment_type'],
                'currency'            => $currency,
                'subtotal'            => $subtotal,
                'shipping'            => $shipping,
                'total'               => $total,
                'items_quantity'      => (int) collect($lines)->sum('quantity'),
                'pickup_address'      => $validated['pickup_address'],
                'pickup_lat'          => $validated['pickup_lat'] ?? null,
                'pickup_lng'          => $validated['pickup_lng'] ?? null,
                'destination_address' => $validated['destination_address'],
                'destination_lat'     => $validated['destination_lat'] ?? null,
                'destination_lng'     => $validated['destination_lng'] ?? null,
                'city_id'             => $validated['city_id'],
            ];

            if ($validated['payment_type'] === Order::PAYMENT_CLEAR) {
                $data['cod_collected'] = true;
                if ($order->payment_type !== Order::PAYMENT_CLEAR) {
                    $data['prepaid_amount'] = $total;
                    $data['payment_marked_online_at'] = now();
                    $data['online_payment_removed_at'] = null;
                    $data['cod_collected_at'] = now();
                    $data['cod_settled'] = false;
                    $data['cod_settled_at'] = null;
                    $data['cod_settled_by'] = null;
                }
            } elseif ($validated['payment_type'] === Order::PAYMENT_COD && $order->payment_type === Order::PAYMENT_CLEAR) {
                // switched clear → cod
                $data['cod_collected'] = false;
                $data['cod_collected_at'] = null;
                $data['prepaid_amount'] = 0;
                $data['payment_marked_online_at'] = null;
            }

            if (!empty($validated['status']) && $validated['status'] !== $order->status) {
                $old = $order->status;
                $data['status'] = $validated['status'];
                OrderStatusHistory::create([
                    'order_id'   => $order->id,
                    'status'     => $validated['status'],
                    'changed_by' => Auth::id(),
                    'notes'      => "Admin edited status from {$old} to {$validated['status']}",
                ]);
            }

            $order->update($data);

            $order->items()->delete();
            foreach ($lines as $line) {
                $order->items()->create($line);
            }

            OrderStatusHistory::create([
                'order_id'   => $order->id,
                'status'     => $order->status,
                'changed_by' => Auth::id(),
                'notes'      => 'Order details updated by admin',
            ]);
        });

        return redirect()->to(AdminNavigation::back(route('admin.orders.show', $order)))
            ->with('success', 'Order #' . $order->id . ' updated successfully.');
    }

    public function destroy(Request $request, Order $order)
    {
        $id = $order->id;
        $slip = DB::transaction(function () use ($id, $request) {
            $order = Order::whereKey($id)->lockForUpdate()->firstOrFail();
            $this->ensureOrderIsNotInSettlement($order);
            if ($order->deletionRequiresPassword()) {
                $request->validate(['current_password' => ['required', 'string', 'current_password:web']]);
            }
            $slip = $order->payment_slip_path;
            $order->delete();

            return $slip;
        });
        $this->deleteUnusedSlip($slip);

        return $request->expectsJson()
            ? response()->noContent()
            : redirect()->route('admin.orders.index')->with('success', "Order #{$id} deleted.");
    }

    public function destroyOnlinePayment(Request $request, Order $order)
    {
        $request->validate(['current_password' => ['required', 'string', 'current_password:web']]);

        $slip = DB::transaction(function () use ($order, $request) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless($order->hasRecordedOnlinePayment() && !$order->online_payment_removed_at, 404);

            $slip = $order->payment_slip_path;
            if ($order->canResetOnlinePaymentToCash()) {
                $this->ensureOrderIsNotInSettlement($order);
                $order->update([
                    'payment_type' => Order::PAYMENT_COD,
                    'prepaid_amount' => 0,
                    'payment_slip_path' => null,
                    'payment_marked_online_at' => null,
                    'cod_collected' => false,
                    'cod_collected_at' => null,
                    'cod_collected_by' => null,
                    'cod_settled' => false,
                    'cod_settled_at' => null,
                    'cod_settled_by' => null,
                ]);
                $notes = 'Admin removed the online payment and reset the order to cash due.';
            } else {
                // Retain the values a delivery or cash settlement already used.
                $order->update([
                    'online_payment_removed_at' => now(),
                    'payment_slip_path' => null,
                ]);
                $notes = 'Admin removed the online payment from the Online Payments register. The original order and cash totals were preserved.';
            }
            $order->statusHistories()->create([
                'status' => $order->status,
                'changed_by' => $request->user()->id,
                'notes' => $notes,
            ]);

            return $slip;
        });
        $this->deleteUnusedSlip($slip);

        return $request->expectsJson()
            ? response()->noContent()
            : back()->with('success', "Online payment removed from order #{$order->id}.");
    }

    private function ensureOrderIsNotInSettlement(Order $order): void
    {
        if (CashSettlement::containingOrder($order->id)->exists()) {
            throw ValidationException::withMessages([
                'deletion' => 'This order is part of a cash settlement. Delete that settlement first to reopen its balance.',
            ]);
        }
    }

    private function deleteUnusedSlip(?string $path): void
    {
        if ($path && !Order::where('payment_slip_path', $path)->exists()) {
            Storage::disk('public')->delete($path);
        }
    }

    public function assignRider(Request $request, Order $order)
    {
        $data = $request->validate([
            'rider_id' => ['required', Rule::exists('riders', 'id')->whereNull('deleted_at')],
        ]);

        $rider = Rider::with('user')->findOrFail($data['rider_id']);

        DB::transaction(function () use ($order, $rider) {
            Rider::whereKey($rider->id)->lockForUpdate()->firstOrFail();
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (in_array($order->status, [Order::STATUS_COMPLETED, Order::STATUS_CANCELLED], true)) {
                throw ValidationException::withMessages(['rider_id' => 'Cannot assign a completed or cancelled order.']);
            }
            if (!$rider->servesCity($order->city_id)) {
                throw ValidationException::withMessages(['rider_id' => 'This rider is not approved for the destination city.']);
            }

            $order->update([
                'assigned_rider_id' => $rider->id,
                'assigned_at' => now(),
                'status' => Order::STATUS_RIDER_ASSIGNED,
            ]);

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'status' => Order::STATUS_RIDER_ASSIGNED,
                'changed_by' => Auth::id(),
                'notes' => 'Assigned by admin to ' . ($rider->user?->name ?? ('Rider #' . $rider->id)),
            ]);
        });

        return back()->with('success', 'Order assigned to ' . (optional($rider->user)->name ?? 'rider') . '. Rider can still process it from the app.');
    }

    public function updateStatus(Request $request, Order $order)
    {
        $request->validate([
            'status' => 'required|in:' . implode(',', Order::statuses()),
        ]);

        $oldStatus = $order->status;
        $newStatus = $request->status;
        if ($newStatus === $oldStatus) {
            return back();
        }

        if ($newStatus === Order::STATUS_CANCELLED) {
            abort_unless($request->user()->hasPermission('orders.cancel'), 403);

            return $this->cancel($request, $order);
        }

        $order->status = $newStatus;

        if ($newStatus === Order::STATUS_PICKUP) {
            $order->picked_up_at = now();
        } elseif ($newStatus === Order::STATUS_DELIVERY || $newStatus === Order::STATUS_COMPLETED) {
            $order->delivered_at = now();
            if ($newStatus === Order::STATUS_COMPLETED) {
                $order->completed_at = now();
            }
        }

        $order->save();

        OrderStatusHistory::create([
            'order_id'   => $order->id,
            'status'     => $newStatus,
            'changed_by' => Auth::id(),
            'notes'      => "Status changed from {$oldStatus} to {$newStatus}",
        ]);

        return back()->with('success', 'Order status updated.');
    }

    /**
     * Resolve Google Maps / short link → lat, lng, address
     * POST /admin/orders/resolve-maps-link
     */


    /**
     * Day-wise order operational history
     */
    public function dailyHistory(Request $request)
    {
        $dateFrom = $request->get('date_from', now()->subDays(30)->toDateString());
        $dateTo = $request->get('date_to', now()->toDateString());
        $cityId = $request->get('city_id');

        $itemCounts = \DB::table('order_items')
            ->selectRaw('order_id, SUM(quantity) as quantity')
            ->groupBy('order_id');

        // Group by created day
        $byDay = Order::query()
            ->leftJoinSub($itemCounts, 'item_counts', 'item_counts.order_id', '=', 'orders.id')
            ->when($cityId, fn ($q) => $q->where('city_id', $cityId))
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->select(
                \DB::raw('DATE(created_at) as day'),
                \DB::raw('COUNT(*) as total_orders'),
                \DB::raw("SUM(CASE WHEN status = 'COMPLETED' THEN 1 ELSE 0 END) as completed"),
                \DB::raw("SUM(CASE WHEN status = 'CANCELLED' THEN 1 ELSE 0 END) as cancelled"),
                \DB::raw("SUM(CASE WHEN status NOT IN ('COMPLETED','CANCELLED') THEN 1 ELSE 0 END) as pending"),
                \DB::raw("SUM(CASE WHEN payment_type = 'cod' THEN 1 ELSE 0 END) as cod_orders"),
                \DB::raw("SUM(CASE WHEN payment_type = 'clear' THEN 1 ELSE 0 END) as paid_orders"),
                \DB::raw('COALESCE(SUM(total), 0) as total_amount'),
                \DB::raw("COALESCE(SUM(CASE WHEN payment_type = 'cod' THEN CASE WHEN (total - COALESCE(prepaid_amount,0)) > 0 THEN (total - COALESCE(prepaid_amount,0)) ELSE 0 END ELSE 0 END), 0) as cod_amount"),
                \DB::raw("COALESCE(SUM(CASE WHEN payment_type = 'clear' THEN total ELSE COALESCE(prepaid_amount, 0) END), 0) as paid_amount"),
                \DB::raw('COALESCE(SUM(item_counts.quantity), 0) as items_count')
            )
            ->groupBy('day')
            ->orderByDesc('day')
            ->get();

        $totals = [
            'total_orders' => (int) $byDay->sum('total_orders'),
            'completed' => (int) $byDay->sum('completed'),
            'pending' => (int) $byDay->sum('pending'),
            'cancelled' => (int) $byDay->sum('cancelled'),
            'items_count' => (int) $byDay->sum('items_count'),
            'cod_amount' => (float) $byDay->sum('cod_amount'),
            'paid_amount' => (float) $byDay->sum('paid_amount'),
            'total_amount' => (float) $byDay->sum('total_amount'),
        ];

        $cities = \App\Models\City::orderBy('name')->get();

        return view('admin.orders.daily_history', compact(
            'byDay', 'totals', 'dateFrom', 'dateTo', 'cityId', 'cities'
        ));
    }

    public function cancel(Request $request, Order $order)
    {
        $data = $request->validate([
            'reason_code' => ['required', Rule::in(array_keys(Order::CANCEL_REASONS))],
        ]);

        DB::transaction(function () use ($order, $data) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->status === Order::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['reason_code' => 'Order is already cancelled.']);
            }

            $reason = Order::CANCEL_REASONS[$data['reason_code']];
            $order->update([
                'status' => Order::STATUS_CANCELLED,
                'cancel_reason' => $reason,
            ]);

            OrderStatusHistory::create([
                'order_id'   => $order->id,
                'status'     => Order::STATUS_CANCELLED,
                'changed_by' => Auth::id(),
                'notes'      => 'Cancelled by admin: ' . $reason,
            ]);

            if ($order->assigned_rider_id) {
                \App\Models\RiderActivityLog::record(
                    (int) $order->assigned_rider_id,
                    'admin_cancel',
                    'Admin cancelled order #' . $order->id,
                    $reason,
                    $order->id,
                    Auth::id()
                );
            }
        });

        return back()->with('success', 'Order cancelled. It will no longer appear in rider available/active jobs.');
    }

    public function resolveMapsLink(Request $request)
    {
        $validated = $request->validate([
            'url' => 'required|string|max:2000',
        ]);

        $input = trim($validated['url']);
        if (!preg_match('#^https?://#i', $input)) {
            $input = 'https://' . $input;
        }

        // Only allow map short / google map hosts
        $host = strtolower((string) parse_url($input, PHP_URL_HOST));
        $allowed = ['maps.app.goo.gl', 'goo.gl', 'google.com', 'www.google.com', 'maps.google.com', 'maps.google.com.sa'];
        $hostOk = false;
        foreach ($allowed as $h) {
            if ($host === $h || substr($host, -strlen('.' . $h)) === ('.' . $h)) {
                $hostOk = true;
                break;
            }
        }
        if (!$hostOk && !str_contains($host, 'google.') && !str_contains($host, 'goo.gl')) {
            return response()->json([
                'success' => false,
                'message' => 'Only Google Maps links are supported (maps.app.goo.gl / google.com/maps).',
            ], 422);
        }

        $finalUrl = $input;
        $html = '';

        // 1) Follow redirects with cURL if available (most reliable on hosting)
        if (function_exists('curl_init')) {
            $ch = curl_init($input);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 12,
                CURLOPT_TIMEOUT        => 20,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                CURLOPT_HTTPHEADER     => ['Accept-Language: en-US,en;q=0.9'],
            ]);
            $body = curl_exec($ch);
            if ($body !== false) {
                $html = (string) $body;
                $eff = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
                if (is_string($eff) && $eff !== '') {
                    $finalUrl = $eff;
                }
            }
            curl_close($ch);
        }

        // 2) Laravel Http fallback
        if ($html === '') {
            try {
                $response = Http::withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                    'Accept-Language' => 'en-US,en;q=0.9',
                ])
                    ->timeout(20)
                    ->withOptions([
                        'allow_redirects' => [
                            'max'             => 12,
                            'track_redirects' => true,
                        ],
                    ])
                    ->get($input);

                $html = (string) $response->body();
                $redir = $response->header('X-Guzzle-Redirect-History');
                if (is_string($redir) && $redir !== '') {
                    $parts = array_filter(array_map('trim', explode(',', $redir)));
                    if ($parts) {
                        $finalUrl = end($parts);
                    }
                }
                // effective URI when available
                if (method_exists($response, 'effectiveUri') && $response->effectiveUri()) {
                    $finalUrl = (string) $response->effectiveUri();
                } elseif (isset($response->transferStats) && $response->transferStats) {
                    try {
                        $finalUrl = (string) $response->transferStats->getEffectiveUri();
                    } catch (\Throwable $e) {
                    }
                }
            } catch (\Throwable $e) {
                return response()->json([
                    'success' => false,
                    'message' => 'Server could not open map link. Check outbound HTTPS from hosting. ' . $e->getMessage(),
                ], 422);
            }
        }

        $lat = null;
        $lng = null;
        $address = null;

        $parse = function (string $src) use (&$lat, &$lng, &$address) {
            $src = str_replace(['\\u003d', '\\u0026'], ['=', '&'], $src);
            $src = urldecode($src);

            $candidates = []; // [lat, lng, priority] higher priority wins

            // Place pin !3dLAT!4dLNG — most accurate
            if (preg_match_all('/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/', $src, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $m) {
                    $candidates[] = [(float) $m[1], (float) $m[2], 100];
                }
            }
            // data=!3d
            if (preg_match_all('/3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/', $src, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $m) {
                    $candidates[] = [(float) $m[1], (float) $m[2], 95];
                }
            }
            // /maps/search/LAT,LNG
            if (preg_match_all('#/maps/search/(-?\d+\.\d+)\s*,\s*\+?(-?\d+\.\d+)#', $src, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $m) {
                    $candidates[] = [(float) $m[1], (float) $m[2], 80];
                }
            }
            // @lat,lng,zoom — viewport (less accurate) lower priority
            if (preg_match_all('/@(-?\d+\.\d+),(-?\d+\.\d+)/', $src, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $m) {
                    $candidates[] = [(float) $m[1], (float) $m[2], 40];
                }
            }
            // q=lat,lng
            if (preg_match_all('/[?&](?:q|query)=(-?\d+\.\d+)\s*,\s*\+?(-?\d+\.\d+)/', $src, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $m) {
                    $candidates[] = [(float) $m[1], (float) $m[2], 70];
                }
            }
            // ll= / center=
            if (preg_match_all('/[?&](?:ll|center)=(-?\d+\.\d+)(?:%2C|,)\+?(-?\d+\.\d+)/i', $src, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $m) {
                    $candidates[] = [(float) $m[1], (float) $m[2], 60];
                }
            }
            // JSON
            if (preg_match_all('/"lat(?:itude)?"\s*:\s*(-?\d+\.\d+).{0,80}"l(?:ng|on|ongitude)"\s*:\s*(-?\d+\.\d+)/s', $src, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $m) {
                    $candidates[] = [(float) $m[1], (float) $m[2], 75];
                }
            }
            // bare pair with 5+ decimals preferred
            if (preg_match_all('/(-?\d{1,2}\.\d{5,}),\s*\+?(-?\d{1,3}\.\d{5,})/', $src, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $m) {
                    $a = (float) $m[1]; $b = (float) $m[2];
                    if ($a >= -90 && $a <= 90 && $b >= -180 && $b <= 180) {
                        $candidates[] = [$a, $b, 50];
                    }
                }
            }

            if ($candidates) {
                usort($candidates, fn ($a, $b) => $b[2] <=> $a[2]);
                $best = $candidates[0];
                $lat = $best[0];
                $lng = $best[1];
            }

            if (!$address && preg_match('#/maps/place/([^/@]+)#', $src, $m)) {
                $address = urldecode(str_replace('+', ' ', $m[1]));
                $address = preg_replace('/\s+/', ' ', $address);
            }
        };


        // Prefer redirect URL (most accurate for short links like maps.app.goo.gl)
        $parse($finalUrl);
        $parse($input);
        // HTML body has many false coordinates — only use if still missing
        if (($lat === null || $lng === null) && $html !== '') {
            $parse($html);
        } elseif ($html !== '' && !$address) {
            if (preg_match('#/maps/place/([^/@]+)#', $html, $m)) {
                $address = urldecode(str_replace('+', ' ', $m[1]));
            }
            if (!$address && preg_match('/<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)/i', $html, $m)) {
                $address = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        if ($lat === null || $lng === null) {
            return response()->json([
                'success' => false,
                'message' => 'Could not read coordinates from this link. Open the place in Google Maps → Share → Copy link, then paste here.',
                'data' => ['final_url' => $finalUrl],
            ], 422);
        }

        if (!$address) {
            try {
                $geo = Http::withHeaders([
                    'User-Agent' => 'AlMonalDelivery/1.0 (order-maps)',
                    'Accept' => 'application/json',
                ])->timeout(10)->get('https://nominatim.openstreetmap.org/reverse', [
                    'format' => 'json',
                    'lat' => $lat,
                    'lon' => $lng,
                ]);
                if ($geo->ok() && !empty($geo->json('display_name'))) {
                    $address = $geo->json('display_name');
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        if (!$address) {
            $address = round($lat, 8) . ', ' . round($lng, 8);
        }

        return response()->json([
            'success' => true,
            'message' => 'Location resolved',
            'data' => [
                'lat'     => round($lat, 8),
                'lng'     => round($lng, 8),
                'address' => $address,
                'source'  => $finalUrl,
            ],
        ]);
    }




}

