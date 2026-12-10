<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Rider;
use App\Reports\ReportData;
use App\Reports\ReportDownload;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $reports = array_filter(
            config('admin_reports'),
            fn ($key) => $request->user()->hasPermission('reports.'.$key),
            ARRAY_FILTER_USE_KEY,
        );
        return view('admin.reports', compact('reports'));
    }

    public function show(Request $request, string $report, ReportData $data)
    {
        $definition = config('admin_reports.'.$report);
        abort_unless(is_array($definition) && in_array($report, array_keys(config('admin_reports')), true), 404);
        abort_unless($request->user()->hasPermission('reports.'.$report), 403);

        $filters = $this->filters($request, $report);
        $cities = City::orderBy('name')->get(['id', 'name']);
        $riders = in_array($report, ['daily', 'customers'], true) ? [] : Rider::withTrashed()->with('user:id,name')->orderBy('id')->get();
        $rows = collect();
        foreach ($data->rows($report, $filters) as $row) {
            $rows->push($row);
            if ($rows->count() === 11) {
                break;
            }
        }
        $hasMore = $rows->count() > 10;
        $rows = $rows->take(10);

        return view('admin.reports-show', compact('report', 'definition', 'filters', 'cities', 'riders', 'rows', 'hasMore'));
    }

    public function download(Request $request, string $report, string $format, ReportData $data, ReportDownload $download)
    {
        $reports = config('admin_reports');
        abort_unless(isset($reports[$report]), 404);
        abort_unless($request->user()->hasPermission('reports.'.$report), 403);

        $filters = $this->filters($request, $report);
        $details = [
            'Period' => Carbon::parse($filters['date_from'])->format('d M Y').' – '.Carbon::parse($filters['date_to'])->format('d M Y'),
            'City' => $filters['city_id'] ? City::find($filters['city_id'])?->name ?? '—' : 'All cities',
        ];
        if (in_array($report, ['orders', 'riders'], true)) {
            $details['Rider'] = $filters['rider_id'] ? Rider::withTrashed()->with('user')->find($filters['rider_id'])?->user?->name ?? '—' : 'All riders';
        }
        if ($report === 'orders') {
            $details['Status'] = $filters['status'] ?? 'All statuses';
        }
        $filename = "al-monal-{$report}-{$filters['date_from']}-to-{$filters['date_to']}.{$format}";

        $rows = $data->rows($report, $filters);
        $totals = [];
        if ($report === 'daily') {
            $rows = iterator_to_array($rows);
            $totals = $data->dailyTotals($rows);
        }

        return $download->{$format}($filename, $reports[$report], $details, $rows, $totals);
    }

    private function filters(Request $request, string $report): array
    {
        $period = $request->validate(['period' => 'sometimes|required|in:day,week,month,custom'])['period']
            ?? ($request->filled('date_from') || $request->filled('date_to') ? 'custom' : 'week');
        $city = $request->validate(['city_id' => 'nullable|integer|exists:cities,id']);
        switch ($period) {
            case 'day':
                $from = $to = $request->validate(['day' => 'required|date_format:Y-m-d'])['day'];
                break;
            case 'month':
                $month = $request->validate(['month' => 'required|date_format:Y-m'])['month'];
                $start = Carbon::parse($month.'-01');
                $from = $start->toDateString();
                $to = $start->endOfMonth()->toDateString();
                break;
            case 'week':
                $to = today()->toDateString();
                $from = today()->subDays(6)->toDateString();
                break;
            default:
                if ($request->has('period')) {
                    $request->validate(['date_from' => 'required|date_format:Y-m-d', 'date_to' => 'required|date_format:Y-m-d|after_or_equal:date_from']);
                }
                break;
        }
        if (isset($from)) {
            $rider = in_array($report, ['orders', 'riders'], true)
                ? $request->validate(['rider_id' => 'nullable|integer|exists:riders,id'])
                : [];
            $status = $report === 'orders'
                ? $request->validate(['status' => 'nullable|in:'.implode(',', \App\Models\Order::statuses())])
                : [];
            return ['date_from' => $from, 'date_to' => $to, 'city_id' => $city['city_id'] ?? null,
                'rider_id' => $rider['rider_id'] ?? null, 'status' => $status['status'] ?? null];
        }
        $filters = $request->validate([
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d'.($request->filled('date_from') ? '|after_or_equal:date_from' : ''),
            'city_id' => 'nullable|integer|exists:cities,id',
            'rider_id' => in_array($report, ['daily', 'customers'], true) ? 'exclude' : 'nullable|integer|exists:riders,id',
        ]);

        if ($report === 'orders') {
            $filters += $request->validate(['status' => 'nullable|in:'.implode(',', \App\Models\Order::statuses())]);
        }
        $today = today();
        $filters['date_from'] ??= isset($filters['date_to'])
            ? Carbon::parse($filters['date_to'])->subDays(6)->toDateString()
            : $today->copy()->subDays(6)->toDateString();
        $filters['date_to'] ??= max($today->toDateString(), $filters['date_from']);

        return $filters + ['city_id' => null, 'rider_id' => null];
    }
}
