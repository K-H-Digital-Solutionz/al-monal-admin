<?php

namespace App\Reports;

use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

class ReportData
{
    public function rows(string $report, array $filters): iterable
    {
        $query = Order::query()
            ->when($filters['city_id'], fn ($query, $city) => $query->where('city_id', $city))
            ->when($filters['rider_id'], fn ($query, $rider) => $query->where('assigned_rider_id', $rider));

        if ($report === 'orders' && !empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        $date = match ($report) {
            'daily' => DB::raw('COALESCE(completed_at, created_at)'),
            'riders' => DB::raw('COALESCE(completed_at, updated_at, created_at)'),
            default => 'created_at',
        };
        $query->where($date, '>=', $filters['date_from'])
            ->where($date, '<', Carbon::parse($filters['date_to'])->addDay()->toDateString());

        return match ($report) {
            'daily' => $this->daily($query),
            'orders' => $this->orders($query),
            'customers' => $this->customers($query),
            'riders' => $this->riders($query),
        };
    }

    public function dailyTotals(iterable $rows): array
    {
        $totals = [];
        foreach ($rows as [, $currency, $delivered, $value, $online, $cod]) {
            $totals[$currency] ??= [$currency, 0, 0.0, 0.0, 0.0];
            $totals[$currency][1] += $delivered;
            $totals[$currency][2] += $value;
            $totals[$currency][3] += $online;
            $totals[$currency][4] += $cod;
        }

        ksort($totals);

        return array_values($totals);
    }

    private function daily(Builder $query): LazyCollection
    {
        return $query->where('status', Order::STATUS_COMPLETED)
            ->selectRaw("DATE(COALESCE(completed_at, created_at)) AS day, COALESCE(currency, 'SAR') AS currency")
            ->selectRaw('COUNT(*) AS delivered, SUM(total) AS gross')
            ->selectRaw("SUM(CASE WHEN payment_type = ? THEN total ELSE COALESCE(prepaid_amount, 0) END) AS online", [Order::PAYMENT_CLEAR])
            ->groupByRaw("DATE(COALESCE(completed_at, created_at)), COALESCE(currency, 'SAR')")
            ->orderByDesc('day')->orderBy('currency')->cursor()
            ->map(fn ($row) => [
                $row->day, $row->currency, (int) $row->delivered, (float) $row->gross,
                (float) $row->online, round($row->gross - $row->online, 2),
            ]);
    }

    private function orders(Builder $query): LazyCollection
    {
        return $query->with(['rider.user:id,name', 'city:id,name'])->lazyByIdDesc()
            ->map(fn (Order $order) => [
                $order->id, $order->created_at->format('Y-m-d H:i'), $order->customer_name,
                $order->customer_phone, $order->city?->name ?? '—', $order->rider?->user?->name ?? 'Unassigned',
                str($order->status)->lower()->replace('_', ' ')->title()->toString(),
                $order->payment_type === Order::PAYMENT_CLEAR ? 'Online' : ((float) $order->prepaid_amount > 0 ? 'Split' : 'COD'),
                $order->currency ?? 'SAR', (float) $order->total,
            ]);
    }

    private function customers(Builder $query): iterable
    {
        $customers = [];
        foreach ($query->select('id', 'customer_name', 'customer_phone', 'currency', 'status', 'total', 'created_at')->withSum('items', 'quantity')->lazyByIdDesc() as $order) {
            $phone = preg_replace('/\D/', '', $order->customer_phone);
            $currency = $order->currency ?? 'SAR';
            $key = ($phone !== '' ? $phone : 'order-'.$order->id).'|'.$currency;
            $row = $customers[$key] ?? [$order->customer_name, $order->customer_phone, $currency, 0, 0, 0, 0, 0.0, '', 0];
            $row[3]++;
            match ($order->status) {
                Order::STATUS_COMPLETED => $row[4]++,
                Order::STATUS_CANCELLED => $row[6]++,
                default => $row[5]++,
            };
            if ($order->isCompleted()) {
                $row[7] += (float) $order->total;
                $row[9] += (int) $order->items_sum_quantity;
            }
            if ($row[8] < $order->created_at->toDateTimeString()) {
                $row[0] = $order->customer_name;
                $row[1] = $order->customer_phone;
                $row[8] = $order->created_at->toDateTimeString();
            }
            $customers[$key] = $row;
        }

        uasort($customers, fn ($left, $right) => strcmp($left[2], $right[2]) ?: $right[7] <=> $left[7] ?: $right[3] <=> $left[3] ?: strcmp($left[0], $right[0]));

        yield from $customers;
    }

    private function riders(Builder $query): LazyCollection
    {
        return $query->whereNotNull('assigned_rider_id')
            ->select('assigned_rider_id')
            ->selectRaw('COUNT(*) AS assigned')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS delivered', [Order::STATUS_COMPLETED])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS cancelled', [Order::STATUS_CANCELLED])
            ->with('rider.user:id,name')
            ->groupBy('assigned_rider_id')->orderByDesc('delivered')->orderBy('assigned_rider_id')->lazy()
            ->map(fn ($row) => [
                (int) $row->assigned_rider_id, $row->rider?->user?->name ?? '—',
                $row->rider?->trashed() ? 'Removed' : ucfirst($row->rider?->status ?? 'unknown'),
                (int) $row->assigned, (int) $row->delivered,
                (int) ($row->assigned - $row->delivered - $row->cancelled), (int) $row->cancelled,
            ]);
    }
}
