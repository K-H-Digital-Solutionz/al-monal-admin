<?php

namespace App\Http\Controllers\Api;

use App\Models\RiderActivityLog;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    /**
     * Available jobs (unassigned) — sorted by distance if rider has location
     * GET /api/orders/available
     * Query: ?lat=&lng=  (optional; else uses rider.last_lat/lng)
     */
    public function available(Request $request)
    {
        $rider = $request->user()->rider;
        if (!$rider) {
            return response()->json(['success' => false, 'message' => 'Rider profile not found.'], 404);
        }

        $lat = $request->filled('lat') ? (float) $request->lat : ($rider->last_lat !== null ? (float) $rider->last_lat : null);
        $lng = $request->filled('lng') ? (float) $request->lng : ($rider->last_lng !== null ? (float) $rider->last_lng : null);

        if ($request->filled('lat') && $request->filled('lng')) {
            $rider->update(['last_lat' => $lat, 'last_lng' => $lng]);
        }

        $cityIds = $rider->cities()->pluck('cities.id')->all();
        $orders = Order::where('status', Order::STATUS_ORDER_CREATED)
            ->whereIn('city_id', $cityIds)
            ->whereNull('assigned_rider_id')
            ->withSum('items', 'quantity')
            ->latest()
            ->get();

        $data = $orders->map(function ($order) use ($lat, $lng) {
            $formatted = $this->formatOrder($order);
            $toDest = $this->distanceKm($lat, $lng, $order->destination_lat, $order->destination_lng);
            $toPick = $this->distanceKm($lat, $lng, $order->pickup_lat, $order->pickup_lng);
            $formatted['city_priority'] = true;
            $formatted['distance_km'] = $toDest;
            $formatted['distance_to_destination_km'] = $toDest;
            $formatted['distance_to_pickup_km'] = $toPick;
            $formatted['distance_type'] = 'straight';
            return $formatted;
        });

        $data = $data->sortBy(fn ($order) => $order['distance_km'] ?? INF)->values();

        return response()->json([
            'success' => true,
            'rider_location' => ($lat !== null && $lng !== null) ? ['lat' => $lat, 'lng' => $lng] : null,
            'data' => $data,
        ]);
    }

    /**
     * Rider accepts / claims an available order
     * POST /api/orders/{id}/accept
     */
    public function accept(Request $request, $id)
    {
        $rider = $request->user()->rider;
        if (!$rider) {
            return response()->json(['success' => false, 'message' => 'Rider profile not found.'], 404);
        }

        if (!$rider->isActive()) {
            return response()->json(['success' => false, 'message' => 'You must be Active to accept jobs.'], 403);
        }

        try {
            $order = DB::transaction(function () use ($id, $rider, $request) {
                $order = Order::where('id', $id)->lockForUpdate()->first();

                if (!$order) {
                    abort(404, 'Order not found.');
                }

                if ($order->status !== Order::STATUS_ORDER_CREATED || $order->assigned_rider_id) {
                    abort(409, 'This order is no longer available.');
                }

                if (!$rider->servesCity($order->city_id)) {
                    abort(422, 'You are not approved to serve this destination city.');
                }

                $order->update([
                    'assigned_rider_id' => $rider->id,
                    'status'            => Order::STATUS_RIDER_ASSIGNED,
                    'assigned_at'       => now(),
                ]);

                OrderStatusHistory::create([
                    'order_id'   => $order->id,
                    'status'     => Order::STATUS_RIDER_ASSIGNED,
                    'changed_by' => $request->user()->id,
                    'notes'      => 'Order accepted by rider: ' . $request->user()->name,
                ]);

                return $order->fresh(['creator:id,name']);
            });
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], $e->getStatusCode());
        }

        return response()->json([
            'success' => true,
            'message' => 'Job accepted successfully.',
            'data' => $this->formatOrderDetail($order->load(['statusHistories' => fn ($q) => $q->latest()->with('changedBy:id,name')])),
        ]);
    }

    // note: accept activity logged below if present

    /**
     * My jobs (assigned to this rider)
     * GET /api/orders?status=active|completed|all
     */
    public function index(Request $request)
    {
        $rider = $request->user()->rider;
        if (!$rider) {
            return response()->json(['success' => false, 'message' => 'Rider profile not found.'], 404);
        }

        $query = Order::where('assigned_rider_id', $rider->id)
            ->withSum('items', 'quantity')
            ->latest();

        $filter = $request->get('status', 'active');

        if ($filter === 'active') {
            // My jobs: in progress only (not completed / cancelled)
            $query->whereNotIn('status', [Order::STATUS_COMPLETED, Order::STATUS_CANCELLED]);
        } elseif ($filter === 'completed' || $filter === 'done') {
            // Done tab: completed + cancelled (with reason)
            $query->whereIn('status', [Order::STATUS_COMPLETED, Order::STATUS_CANCELLED])
                ->orderByDesc(DB::raw('COALESCE(completed_at, updated_at)'));
        }

        $orders = $query->get()->map(fn ($order) => $this->formatOrder($order));

        return response()->json([
            'success' => true,
            'data' => $orders,
        ]);
    }

    /**
     * Completed jobs grouped by date
     * GET /api/orders/completed-by-date
     */
    public function completedByDate(Request $request)
    {
        $rider = $request->user()->rider;
        if (!$rider) {
            return response()->json(['success' => false, 'message' => 'Rider profile not found.'], 404);
        }

        $statuses = $request->boolean('include_cancelled')
            ? [Order::STATUS_COMPLETED, Order::STATUS_CANCELLED]
            : [Order::STATUS_COMPLETED];

        $orders = Order::where('assigned_rider_id', $rider->id)
            ->whereIn('status', $statuses)
            ->orderByDesc(DB::raw('COALESCE(completed_at, updated_at)'))
            ->withSum('items', 'quantity')
            ->get();

        $grouped = $orders->groupBy(function ($order) {
            return optional($order->completed_at ?? $order->updated_at)->timezone(config('app.timezone'))->format('Y-m-d');
        });

        $data = $grouped->map(function ($items, $date) {
            return [
                'date'  => $date,
                'count' => $items->count(),
                'orders' => $items->map(fn ($o) => $this->formatOrder($o))->values(),
            ];
        })->values();

        $total = $orders->where('status', Order::STATUS_COMPLETED)->count();

        return response()->json([
            'success' => true,
            'total_completed' => $total,
            'total_done' => $orders->count(),
            'data' => $data,
        ]);
    }

    public function show(Request $request, $id)
    {
        $rider = $request->user()->rider;

        $order = Order::where('id', $id)
            ->where(function ($q) use ($rider) {
                $q->where('assigned_rider_id', $rider->id)
                    ->orWhere(function ($q2) use ($rider) {
                        $q2->whereIn('city_id', $rider->cities()->select('cities.id'))
                            ->where('status', Order::STATUS_ORDER_CREATED)
                            ->whereNull('assigned_rider_id');
                    });
            })
            ->with(['creator:id,name', 'items', 'statusHistories' => function ($q) {
                $q->latest()->with('changedBy:id,name');
            }])
            ->first();

        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found.',
            ], 404);
        }

        $data = $this->formatOrderDetail($order);
        // Prefer live query coords, else saved rider location
        $lat = $request->filled('lat') ? (float) $request->lat : ($rider->last_lat !== null ? (float) $rider->last_lat : null);
        $lng = $request->filled('lng') ? (float) $request->lng : ($rider->last_lng !== null ? (float) $rider->last_lng : null);
        if ($request->filled('lat') && $request->filled('lng')) {
            $rider->update(['last_lat' => $lat, 'last_lng' => $lng]);
        }
        $toDest = $this->distanceKm($lat, $lng, $order->destination_lat, $order->destination_lng);
        $toPick = $this->distanceKm($lat, $lng, $order->pickup_lat, $order->pickup_lng);
        $data['distance_km'] = $toDest;
        $data['distance_to_destination_km'] = $toDest;
        $data['distance_to_pickup_km'] = $toPick;
        $data['distance_type'] = 'straight';
        $data['rider_location'] = ($lat !== null && $lng !== null) ? ['lat' => $lat, 'lng' => $lng] : null;
        $data['cancel_reasons'] = Order::CANCEL_REASONS;
        $data['can_accept'] = $order->status === Order::STATUS_ORDER_CREATED && !$order->assigned_rider_id;

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function confirmPickup(Request $request, $id)
    {
        return $this->updateOrderStatus(
            $request, $id, Order::STATUS_PICKUP,
            [Order::STATUS_RIDER_ASSIGNED], 'picked_up_at', 'Pickup confirmed'
        );
    }

    public function markInTransit(Request $request, $id)
    {
        return $this->updateOrderStatus(
            $request, $id, Order::STATUS_IN_TRANSIT,
            [Order::STATUS_PICKUP], null, 'Order is in transit'
        );
    }

    public function confirmDelivery(Request $request, $id)
    {
        return $this->updateOrderStatus(
            $request, $id, Order::STATUS_DELIVERY,
            [Order::STATUS_IN_TRANSIT], 'delivered_at', 'Delivery confirmed at destination'
        );
    }

    public function complete(Request $request, $id)
    {
        return $this->updateOrderStatus(
            $request, $id, Order::STATUS_COMPLETED,
            [Order::STATUS_DELIVERY], 'completed_at', 'Order completed successfully'
        );
    }

    private function updateOrderStatus(
        Request $request,
        $id,
        string $newStatus,
        array $allowedFrom,
        ?string $timestampField,
        string $notes
    ) {
        $rider = $request->user()->rider;

        $order = Order::where('id', $id)
            ->where('assigned_rider_id', $rider->id)
            ->first();

        if (!$order) {
            return response()->json(['success' => false, 'message' => 'Order not found or not assigned to you.'], 404);
        }

        // Expand allowed from for simplified flow (skip pickup / in-transit)
        if ($newStatus === Order::STATUS_DELIVERY) {
            $allowedFrom = array_values(array_unique(array_merge($allowedFrom, [
                Order::STATUS_RIDER_ASSIGNED,
                Order::STATUS_PICKUP,
                Order::STATUS_IN_TRANSIT,
            ])));
        }

        if (!in_array($order->status, $allowedFrom, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid status transition from ' . $order->status . ' to ' . $newStatus,
            ], 422);
        }

        // Confirm delivery only after COD collected or online/clear payment
        if ($newStatus === Order::STATUS_DELIVERY) {
            $paid = ($order->payment_type === Order::PAYMENT_CLEAR) || (bool) $order->cod_collected;
            if (!$paid) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please collect COD or mark online payment before confirming delivery.',
                ], 422);
            }
        }

        $oldStatus = $order->status;
        $order->status = $newStatus;

        if ($timestampField) {
            $order->{$timestampField} = now();
        }
        if ($newStatus === Order::STATUS_COMPLETED && !$order->delivered_at) {
            $order->delivered_at = now();
        }
        // COD order completed → cash is with rider until admin settles
        if ($newStatus === Order::STATUS_COMPLETED
            && $order->payment_type === Order::PAYMENT_COD
            && !$order->cod_collected
            && !$order->cod_settled
        ) {
            $order->cod_collected = true;
            $order->cod_collected_at = now();
            $order->cod_collected_by = $request->user()->id;
        }
        $order->save();

        OrderStatusHistory::create([
            'order_id'   => $order->id,
            'status'     => $newStatus,
            'changed_by' => $request->user()->id,
            'notes'      => $notes,
        ]);

        return response()->json([
            'success' => true,
            'message' => $notes,
            'data' => [
                'order_id'   => $order->id,
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'updated_at' => $order->updated_at->toIso8601String(),
            ],
        ]);
    }


    /**
     * Rider marks COD amount collected
     * POST /api/orders/{id}/collect-cod
     */
    public function collectCod(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $rider = $request->user()->rider;
            $order = Order::where('id', $id)
                ->where('assigned_rider_id', $rider->id)
                ->lockForUpdate()
                ->first();

            if (!$order) {
                return response()->json(['success' => false, 'message' => 'Order not found or not assigned to you.'], 404);
            }

            if ($order->payment_type !== Order::PAYMENT_COD || $order->status === Order::STATUS_CANCELLED) {
                return response()->json(['success' => false, 'message' => 'This order is not COD.'], 422);
            }

            if ($order->cod_collected) {
                return response()->json(['success' => false, 'message' => 'COD already collected.'], 422);
            }

            $due = $order->codDueAmount();
            if ($due <= 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'No COD amount due on this order.',
                ], 422);
            }

            $order->load('items');
            $qty = (int) $order->items->sum('quantity');
            $order->update([
                'cod_collected'    => true,
                'cod_collected_at' => now(),
                'cod_collected_by' => $request->user()->id,
                'items_quantity'   => $qty > 0 ? $qty : (int) ($order->items_quantity ?? 0),
            ]);

            OrderStatusHistory::create([
                'order_id'   => $order->id,
                'status'     => $order->status,
                'changed_by' => $request->user()->id,
                'notes'      => 'COD collected: ' . $order->currency . ' ' . number_format($due, 2) .
                    ' (order total ' . number_format((float) $order->total, 2) .
                    ', prepaid ' . number_format((float) ($order->prepaid_amount ?? 0), 2) . ', items ' . ($qty ?? $order->items_quantity ?? 0) . ')',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'COD amount collected: ' . $order->currency . ' ' . number_format($due, 2),
                'data' => [
                    'order_id' => $order->id,
                    'cod_collected' => true,
                    'cod_due' => $due,
                    'total' => (float) $order->total,
                    'prepaid_amount' => (float) ($order->prepaid_amount ?? 0),
                    'currency' => $order->currency,
                ],
            ]);
        });
    }


    /**
     * Rider own history: completed + COD cash day/month
     * GET /api/rider/history
     */

    /**
     * Rider cancels assigned order (before completed)
     * POST /api/orders/{id}/cancel
     */

    /**
     * Rider edits order details
     * PUT/POST /api/orders/{id}/update
     */
    public function riderUpdate(Request $request, $id)
    {
        $rider = $request->user()->rider;
        $order = Order::where('id', $id)->where('assigned_rider_id', $rider->id)->with('items')->first();

        if (!$order) {
            return response()->json(['success' => false, 'message' => 'Order not found.'], 404);
        }

        // After accept, before Confirm Delivery / Completed
        $editable = [
            Order::STATUS_RIDER_ASSIGNED,
            Order::STATUS_PICKUP,
            Order::STATUS_IN_TRANSIT,
        ];
        if (!in_array($order->status, $editable, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Edit only allowed after Accept and before Confirm Delivery.',
            ], 422);
        }

        $validated = $request->validate([
            'shipping'             => 'nullable|numeric|min:0',
            'items'                => 'required|array|min:1',
            'items.*.name'         => 'required|string|max:255',
            'items.*.unit_price'   => 'required|numeric|min:0',
            'items.*.quantity'     => 'required|integer|min:1',
            'extra_payment_method' => 'nullable|in:cod,online',
        ]);

        $currency = $order->currency ?? 'SAR';
        $shipping = (float) ($validated['shipping'] ?? $order->shipping ?? 0);

        $beforeLines = $order->items->map(fn ($i) => sprintf(
            '%s | %s %.2f x %d = %.2f',
            $i->name, $currency, (float) $i->unit_price, (int) $i->quantity, (float) $i->line_total
        ))->implode("\n");
        $beforeTotal = sprintf(
            'Subtotal %s %.2f | Shipping %s %.2f | Total %s %.2f',
            $currency, (float) $order->subtotal, $currency, (float) $order->shipping, $currency, (float) $order->total
        );

        $subtotal = 0.0;
        $lines = [];
        foreach ($validated['items'] as $row) {
            $qty = (int) $row['quantity'];
            $price = (float) $row['unit_price'];
            $lineTotal = round($qty * $price, 2);
            $subtotal += $lineTotal;
            $lines[] = [
                'name' => $row['name'],
                'unit_price' => $price,
                'quantity' => $qty,
                'line_total' => $lineTotal,
            ];
        }
        $subtotal = round($subtotal, 2);
        $total = round($subtotal + $shipping, 2);

        $afterLines = collect($lines)->map(fn ($i) => sprintf(
            '%s | %s %.2f x %d = %.2f',
            $i['name'], $currency, $i['unit_price'], $i['quantity'], $i['line_total']
        ))->implode("\n");
        $afterTotal = sprintf(
            'Subtotal %s %.2f | Shipping %s %.2f | Total %s %.2f',
            $currency, $subtotal, $currency, $shipping, $currency, $total
        );

        $oldTotal = (float) $order->total;
        $alreadyPaid = ($order->payment_type === Order::PAYMENT_CLEAR) || (bool) $order->cod_collected;
        $extra = round($total - $oldTotal, 2);
        $extraMethod = $validated['extra_payment_method'] ?? null;

        if ($extra > 0 && $alreadyPaid) {
            if (!in_array($extraMethod, ['cod', 'online'], true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Total increased by ' . $currency . ' ' . number_format($extra, 2) .
                        '. Collect COD or upload payment slip before you can confirm delivery.',
                    'data' => [
                        'requires_extra_payment' => true,
                        'extra_amount' => $extra,
                        'currency' => $currency,
                        'old_total' => $oldTotal,
                        'new_total' => $total,
                    ],
                ], 422);
            }
            if ($extraMethod === 'online' && !$request->hasFile('slip')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Slip screenshot required for extra online payment.',
                    'data' => ['requires_extra_payment' => true, 'extra_amount' => $extra],
                ], 422);
            }
            if ($extraMethod === 'online') {
                $request->validate(['slip' => 'required|image|max:5120']);
            }
        }

        DB::transaction(function () use (
            $order, $lines, $subtotal, $shipping, $total, $oldTotal, $beforeLines, $beforeTotal,
            $afterLines, $afterTotal, $request, $extra, $alreadyPaid, $extraMethod, $currency
        ) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($lockedOrder->updated_at->ne($order->updated_at)
                || $lockedOrder->payment_type !== $order->payment_type
                || $lockedOrder->prepaid_amount !== $order->prepaid_amount
                || $lockedOrder->cod_collected !== $order->cod_collected) {
                throw ValidationException::withMessages(['items' => 'The order changed. Refresh it before saving items.']);
            }
            if ((float) $lockedOrder->prepaid_amount > 0 && $lockedOrder->payment_type === Order::PAYMENT_COD
                && ($total <= (float) $lockedOrder->prepaid_amount
                    || ($lockedOrder->cod_collected && $total !== $oldTotal))) {
                throw ValidationException::withMessages(['items' => 'This edit would change the recorded split payment.']);
            }

            $order->items()->delete();
            foreach ($lines as $line) {
                $order->items()->create($line);
            }

            $update = [
                'subtotal' => $subtotal,
                'shipping' => $shipping,
                'total' => $total,
                'items_quantity' => (int) collect($lines)->sum('quantity'),
            ];
            $extraNote = '';

            if ($extra > 0 && $alreadyPaid) {
                if ($extraMethod === 'cod') {
                    $update['payment_type'] = Order::PAYMENT_COD;
                    // Entire old total already paid (clear or previous COD collect)
                    if (\Illuminate\Support\Facades\Schema::hasColumn('orders', 'prepaid_amount')) {
                        $update['prepaid_amount'] = round($oldTotal, 2);
                    }
                    $update['cod_collected'] = false;
                    $update['cod_collected_at'] = null;
                    $update['cod_settled'] = false;
                    $prepaid = round($oldTotal, 2);
                    $codDue = round($total - $prepaid, 2);
                    $extraNote = "\nEXTRA +" . $currency . ' ' . number_format($extra, 2) .
                        ' → pending COD collect (due ' . $currency . ' ' . number_format($codDue, 2) .
                        ', prepaid ' . $currency . ' ' . number_format($prepaid, 2) . ')';
                } else {
                    $path = $request->file('slip')->store('payment_slips', 'public');
                    $update['payment_type'] = Order::PAYMENT_CLEAR;
                    $update['cod_collected'] = true;
                    $update['cod_collected_at'] = now();
                    if (!$path) {
                        throw ValidationException::withMessages(['slip' => 'The payment slip could not be saved.']);
                    }
                    $update['prepaid_amount'] = $total;
                    $update['cod_settled'] = false;
                    $update['cod_settled_at'] = null;
                    $update['cod_settled_by'] = null;
                    $update['payment_slip_path'] = $path;
                    $update['payment_marked_online_at'] = now();
                    $extraNote = "\nEXTRA +" . $currency . ' ' . number_format($extra, 2) . ' → online + slip';
                }
            } elseif ($extra > 0) {
                $extraNote = "\nTotal increased by " . $currency . ' ' . number_format($extra, 2);
            }

            $order->update($update);

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'status' => $order->status,
                'changed_by' => $request->user()->id,
                'notes' => "RIDER EDITED ITEMS\n--- BEFORE ---\n{$beforeLines}\n{$beforeTotal}\n--- AFTER ---\n{$afterLines}\n{$afterTotal}" . $extraNote,
            ]);
        });

        $order->refresh()->load([
            'creator:id,name',
            'items',
            'statusHistories' => fn ($q) => $q->latest()->with('changedBy:id,name'),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Items updated.',
            'data' => $this->formatOrderDetail($order),
        ]);
    }

    public function cancel(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $rider = $request->user()->rider;
            $order = Order::where('id', $id)->where('assigned_rider_id', $rider->id)->lockForUpdate()->first();

            if (!$order) {
                return response()->json(['success' => false, 'message' => 'Order not found.'], 404);
            }

            $cancellable = [
                Order::STATUS_RIDER_ASSIGNED,
                Order::STATUS_PICKUP,
                Order::STATUS_IN_TRANSIT,
            ];
            if (!in_array($order->status, $cancellable, true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cancel only allowed after Accept and before Confirm Delivery.',
                ], 422);
            }

            $data = $request->validate([
                'reason_code' => ['required', Rule::in(array_keys(Order::CANCEL_REASONS))],
                'notes' => 'nullable|string|max:440',
            ]);
            $code = $data['reason_code'];
            $notes = $data['notes'] ?? '';
            $reason = Order::CANCEL_REASONS[$code] . ($notes !== '' ? ': ' . $notes : '');

            $order->update([
                'status' => Order::STATUS_CANCELLED,
                'cancel_reason' => $reason,
            ]);

            OrderStatusHistory::create([
                'order_id'   => $order->id,
                'status'     => Order::STATUS_CANCELLED,
                'changed_by' => $request->user()->id,
                'notes'      => 'Cancelled by rider: ' . $reason,
            ]);

            RiderActivityLog::record(
                $rider->id,
                'order_cancel',
                'Cancelled order #' . $order->id,
                $reason,
                $order->id,
                $request->user()->id
            );

            return response()->json([
                'success' => true,
                'message' => 'Order cancelled.',
                'data' => [
                    'order_id' => $order->id,
                    'status' => Order::STATUS_CANCELLED,
                    'cancel_reason' => $reason,
                ],
            ]);
        });
    }

    /**
     * Change COD → online/clear + optional slip image
     * POST /api/orders/{id}/mark-online  (multipart: slip)
     */
    public function markOnline(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $data = $request->validate([
                'online_amount' => 'nullable|numeric|gt:0|decimal:0,2',
                'slip' => 'required_without:online_amount|image|max:5120',
            ]);

            $order = Order::whereKey($id)
                ->where('assigned_rider_id', $request->user()->rider->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($order->payment_type !== Order::PAYMENT_COD || $order->cod_collected
                || in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_COMPLETED], true)) {
                throw ValidationException::withMessages(['online_amount' => 'This order is no longer open for payment changes.']);
            }

            $total = round((float) $order->total, 2);
            $amount = (float) ($data['online_amount'] ?? $total);
            if ($amount <= 0 || $amount > $total || $amount < (float) $order->prepaid_amount) {
                throw ValidationException::withMessages(['online_amount' => 'Enter an amount between the existing online amount and the order total.']);
            }

            $fullyPaid = $amount === $total;
            $path = $order->payment_slip_path;
            if ($request->hasFile('slip')) {
                $path = $request->file('slip')->store('payment_slips', 'public');
                if (!$path) {
                    throw ValidationException::withMessages(['slip' => 'The payment slip could not be saved.']);
                }
            }
            $order->update([
                'payment_type' => $fullyPaid ? Order::PAYMENT_CLEAR : Order::PAYMENT_COD,
                'prepaid_amount' => $amount,
                'cod_collected' => $fullyPaid,
                'cod_collected_at' => $fullyPaid ? now() : null,
                'cod_settled' => false,
                'cod_settled_at' => null,
                'cod_settled_by' => null,
                'payment_slip_path' => $path,
                'payment_marked_online_at' => now(),
            ]);

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'status' => $order->status,
                'changed_by' => $request->user()->id,
                'notes' => sprintf('Online payment recorded: %s %.2f. Cash due: %.2f.', $order->currency, $amount, $order->codDueAmount()),
            ]);

            return response()->json([
                'success' => true,
                'message' => $fullyPaid ? 'Online payment recorded.' : 'Split payment recorded.',
                'data' => [
                    'order_id' => $order->id,
                    'payment_type' => $order->payment_type,
                    'prepaid_amount' => $amount,
                    'cod_due' => $order->codDueAmount(),
                    'payment_slip_url' => $path ? asset('storage/' . $path) : null,
                ],
            ]);
        });
    }

    
    public function myHistory(Request $request)
    {
        $rider = $request->user()->rider;
        if (!$rider) {
            return response()->json(['success' => false, 'message' => 'Rider not found'], 404);
        }

        // PENDING only (after admin COD collect these go to 0)
        $pendingCod = Order::where('assigned_rider_id', $rider->id)
            ->where('payment_type', Order::PAYMENT_COD)
            ->where(function ($q) {
                $q->where('cod_collected', true)->orWhere('status', Order::STATUS_COMPLETED);
            })
            ->where(function ($q) {
                $q->where('cod_settled', false)->orWhereNull('cod_settled');
            });

        $pendingCompleted = Order::where('assigned_rider_id', $rider->id)
            ->where('status', Order::STATUS_COMPLETED)
            ->where(function ($q) {
                // not yet included in a cash settlement cycle for COD;
                // clear/paid completed after last settlement still show until...
                // User asked: after collect, delivered/clear/cod all 0 in summary
                $q->where(function ($q2) {
                    $q2->where('payment_type', Order::PAYMENT_COD)
                        ->where(function ($q3) {
                            $q3->where('cod_settled', false)->orWhereNull('cod_settled');
                        });
                })->orWhere(function ($q2) {
                    $q2->where('payment_type', Order::PAYMENT_CLEAR)
                        ->where(function ($q3) {
                            $q3->where('cod_settled', false)->orWhereNull('cod_settled');
                        });
                });
            });

        $pendingItems = (int) Order::where('assigned_rider_id', $rider->id)
            ->where('status', Order::STATUS_COMPLETED)
            ->where(function ($q) {
                $q->where('cod_settled', false)->orWhereNull('cod_settled');
            })
            ->with('items')
            ->get()
            ->sum(fn ($o) => $o->items->sum('quantity'));

        $summary = [
            'total_completed'  => (clone $pendingCompleted)->count(),
            'total_cod_orders' => (clone $pendingCod)->count(),
            'total_cash'       => (float) (clone $pendingCod)->get()->sum(fn ($o) => max(0, (float) $o->total - (float) ($o->prepaid_amount ?? 0))),
            'total_clear'      => (clone $pendingCompleted)->where('payment_type', Order::PAYMENT_CLEAR)->count(),
            'total_items'      => $pendingItems,
            'currency'         => 'SAR',
        ];

        // History: all completed (always visible) with item counts
        $byMonth = Order::where('assigned_rider_id', $rider->id)
            ->where('status', Order::STATUS_COMPLETED)
            ->with('items')
            ->get()
            ->groupBy(fn ($o) => optional($o->completed_at ?? $o->updated_at)->format('Y-m'))
            ->map(function ($orders, $month) {
                $items = (int) $orders->sum(fn ($o) => $o->items->sum('quantity'));
                $codOrders = $orders->where('payment_type', Order::PAYMENT_COD);
                $clearOrders = $orders->where('payment_type', Order::PAYMENT_CLEAR);
                return [
                    'month' => $month,
                    'completed_count' => $orders->count(),
                    'items_count' => $items,
                    'cod_orders' => $codOrders->count(),
                    'cod_items' => (int) $codOrders->sum(fn ($o) => $o->items->sum('quantity')),
                    'clear_orders' => $clearOrders->count(),
                    'clear_items' => (int) $clearOrders->sum(fn ($o) => $o->items->sum('quantity')),
                    'cash_orders' => $codOrders->where('cod_collected', true)->count(),
                    'cash_amount' => (float) $codOrders->where('cod_collected', true)->sum(fn (Order $order) => $order->codDueAmount()),
                ];
            })
            ->sortKeysDesc()
            ->values();

        $byDay = Order::where('assigned_rider_id', $rider->id)
            ->where('status', Order::STATUS_COMPLETED)
            ->with('items')
            ->get()
            ->groupBy(fn ($o) => optional($o->completed_at ?? $o->updated_at)->format('Y-m-d'))
            ->map(function ($orders, $day) {
                $items = (int) $orders->sum(fn ($o) => $o->items->sum('quantity'));
                $codOrders = $orders->where('payment_type', Order::PAYMENT_COD);
                $clearOrders = $orders->where('payment_type', Order::PAYMENT_CLEAR);
                return [
                    'day' => $day,
                    'completed_count' => $orders->count(),
                    'items_count' => $items,
                    'cod_orders' => $codOrders->count(),
                    'cod_items' => (int) $codOrders->sum(fn ($o) => $o->items->sum('quantity')),
                    'clear_orders' => $clearOrders->count(),
                    'clear_items' => (int) $clearOrders->sum(fn ($o) => $o->items->sum('quantity')),
                    'cash_orders' => $codOrders->where('cod_collected', true)->count(),
                    'cash_amount' => (float) $codOrders->where('cod_collected', true)->sum(fn (Order $order) => $order->codDueAmount()),
                ];
            })
            ->sortKeysDesc()
            ->values();

        $settlements = \App\Models\CashSettlement::where('rider_id', $rider->id)
            ->latest()
            ->limit(30)
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'amount' => (float) $s->amount,
                'currency' => $s->currency,
                'orders_count' => (int) $s->orders_count,
                'items_count' => (int) $s->items_count,
                'cod_orders_count' => (int) ($s->cod_orders_count ?? $s->orders_count),
                'cod_items_count' => (int) ($s->cod_items_count ?? $s->items_count),
                'clear_orders_count' => (int) ($s->clear_orders_count ?? 0),
                'clear_items_count' => (int) ($s->clear_items_count ?? 0),
                'notes' => $s->notes,
                'created_at' => optional($s->created_at)->toIso8601String(),
            ]);

        return response()->json([
            'success' => true,
            'data' => [
                'summary' => $summary,
                'by_month' => $byMonth,
                'by_day' => $byDay,
                'settlements' => $settlements,
            ],
        ]);
    }


    /** Straight-line distance in kilometers. */
    private function distanceKm($lat1, $lng1, $lat2, $lng2): ?float
    {
        if ($lat1 === null || $lng1 === null || $lat2 === null || $lng2 === null) {
            return null;
        }
        $lat1 = (float) $lat1;
        $lng1 = (float) $lng1;
        $lat2 = (float) $lat2;
        $lng2 = (float) $lng2;

        // Invalid absolute ranges
        if (abs($lat1) > 90 || abs($lat2) > 90 || abs($lng1) > 180 || abs($lng2) > 180) {
            return null;
        }
        // 0,0 is almost always bad GPS / unset
        if ((abs($lat1) < 0.0001 && abs($lng1) < 0.0001) || (abs($lat2) < 0.0001 && abs($lng2) < 0.0001)) {
            return null;
        }

        $earth = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return round($earth * $c, 1);
    }

    private function formatOrder(Order $order): array
    {
        return [
            'id'                  => $order->id,
            'customer_name'       => $order->customer_name,
            'customer_phone'      => $order->customer_phone,
            'pickup_address'      => $order->pickup_address,
            'pickup_lat'          => $order->pickup_lat,
            'pickup_lng'          => $order->pickup_lng,
            'destination_address' => $order->destination_address,
            'destination_lat'     => $order->destination_lat,
            'destination_lng'     => $order->destination_lng,
            'status'              => $order->status,
            'cancel_reason'       => $order->cancel_reason,
            'status_label'        => str_replace('_', ' ', $order->status),
            'payment_type'        => $order->payment_type ?? 'cod',
            'payment_label'       => ($order->payment_type ?? 'cod') === 'clear' ? 'Clear (Paid)' : 'COD',
            'currency'            => $order->currency ?? 'SAR',
            'subtotal'            => (float) ($order->subtotal ?? 0),
            'shipping'            => (float) ($order->shipping ?? 0),
            'total'               => (float) ($order->total ?? 0),
            'cod_collected'       => (bool) ($order->cod_collected ?? false),
            'cod_settled'         => (bool) ($order->cod_settled ?? false),
            'prepaid_amount'      => (float) ($order->prepaid_amount ?? 0),
            'cod_due'             => $order->codDueAmount(),
            'payment_slip_url'    => $order->payment_slip_path ? asset('storage/' . $order->payment_slip_path) : null,
            'items_count'         => (int) ($order->items_sum_quantity ?? 0),
            'assigned_at'         => ($order->assigned_at ? $order->assigned_at->toIso8601String() : null),
            'completed_at'        => ($order->completed_at ? $order->completed_at->toIso8601String() : null),
            'created_at'          => $order->created_at->toIso8601String(),
        ];
    }

    private function formatOrderDetail(Order $order): array
    {
        return [
            'id'                  => $order->id,
            'customer_name'       => $order->customer_name,
            'customer_phone'      => $order->customer_phone,
            'customer_notes'      => $order->customer_notes,
            'pickup_address'      => $order->pickup_address,
            'pickup_lat'          => $order->pickup_lat,
            'pickup_lng'          => $order->pickup_lng,
            'destination_address' => $order->destination_address,
            'destination_lat'     => $order->destination_lat,
            'destination_lng'     => $order->destination_lng,
            'status'              => $order->status,
            'status_label'        => str_replace('_', ' ', $order->status),
            'cancel_reason'       => $order->cancel_reason,
            'assigned_at'         => ($order->assigned_at ? $order->assigned_at->toIso8601String() : null),
            'picked_up_at'        => ($order->picked_up_at ? $order->picked_up_at->toIso8601String() : null),
            'delivered_at'        => ($order->delivered_at ? $order->delivered_at->toIso8601String() : null),
            'completed_at'        => ($order->completed_at ? $order->completed_at->toIso8601String() : null),
            'created_at'          => $order->created_at->toIso8601String(),
            'created_by'          => optional($order->creator)->name,
            'payment_type'        => $order->payment_type ?? 'cod',
            'payment_label'       => ($order->payment_type ?? 'cod') === 'clear' ? 'Clear (Paid)' : 'COD',
            'currency'            => $order->currency ?? 'SAR',
            'subtotal'            => (float) ($order->subtotal ?? 0),
            'shipping'            => (float) ($order->shipping ?? 0),
            'total'               => (float) ($order->total ?? 0),
            'cod_collected'       => (bool) ($order->cod_collected ?? false),
            'cod_settled'         => (bool) ($order->cod_settled ?? false),
            'prepaid_amount'      => (float) ($order->prepaid_amount ?? 0),
            'cod_due'             => $order->codDueAmount(),
            'payment_slip_url'    => $order->payment_slip_path ? asset('storage/' . $order->payment_slip_path) : null,
            'items'               => ($order->relationLoaded('items') ? $order->items : $order->items()->get())->map(fn ($i) => [
                'id'         => $i->id,
                'name'       => $i->name,
                'unit_price' => (float) $i->unit_price,
                'quantity'   => (int) $i->quantity,
                'line_total' => (float) $i->line_total,
            ])->values(),
            'status_history'      => ($order->statusHistories ?? collect())->map(fn ($h) => [
                'status'     => $h->status,
                'notes'      => $h->notes,
                'changed_by' => optional($h->changedBy)->name,
                'created_at' => $h->created_at->toIso8601String(),
            ]),
            'next_action'         => $this->getNextAction($order->status, $order),
            'payment_done'        => $this->isPaymentDone($order),
        ];
    }

    private function getNextAction(?string $status, $order = null): ?array
    {
        // Simplified flow: Accept → (pay) → Confirm Delivery → Complete
        // No separate Pickup / In-Transit steps for rider app
        return match ($status) {
            Order::STATUS_ORDER_CREATED => [
                'action' => 'accept',
                'label'  => 'Accept Order',
                'endpoint' => 'POST /api/orders/{id}/accept',
            ],
            Order::STATUS_RIDER_ASSIGNED,
            Order::STATUS_PICKUP,
            Order::STATUS_IN_TRANSIT => [
                'action' => 'delivery',
                'label'  => 'Confirm Delivery',
                'endpoint' => 'POST /api/orders/{id}/delivery',
            ],
            Order::STATUS_DELIVERY => [
                'action' => 'complete',
                'label'  => 'Complete Order',
                'endpoint' => 'POST /api/orders/{id}/complete',
            ],
            Order::STATUS_CANCELLED => null,
            default => null,
        };
    }

    private function isPaymentDone($order): bool
    {
        if (!$order) {
            return false;
        }
        if ($order->payment_type === Order::PAYMENT_CLEAR) {
            return true;
        }
        return (bool) $order->cod_collected;
    }
}

