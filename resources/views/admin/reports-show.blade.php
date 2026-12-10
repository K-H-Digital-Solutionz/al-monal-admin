@extends('layouts.admin')

@section('title', $definition['title'])

@section('content')
<div class="admin-page-heading">
    <div>
        <a href="{{ route('admin.reports') }}" class="small fw-semibold">← All reports</a>
        <h1 class="mt-2">{{ $definition['title'] }}</h1>
        <p class="text-muted mb-0">{{ $definition['description'] }}</p>
    </div>
</div>
@if($errors->any())
    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
@endif
<form method="GET" action="{{ route('admin.reports.show', $report) }}" class="card mb-4">
    <div class="card-body">
        <h2 class="h5 mb-3">Choose report filters</h2>
        <div class="row g-3">
            @include('admin.partials.sales-period')
            @include('admin.partials.city-filter')
            @if(in_array($report, ['orders', 'riders'], true))
                @include('admin.partials.rider-filter')
            @endif
            @if($report === 'orders')
                <div class="col-sm-6 col-xl-3">
                    <label for="report-status" class="form-label">Order status</label>
                    <select id="report-status" name="status" class="form-select">
                        <option value="">All statuses</option>
                        @foreach(\App\Models\Order::statuses() as $status)
                            <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ str($status)->lower()->replace('_', ' ')->title() }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>
        <div class="d-flex flex-wrap gap-2 mt-3">
            <button class="btn btn-primary" type="submit">Generate report</button>
            <a class="btn btn-outline-secondary" href="{{ route('admin.reports.show', $report) }}">Reset to last 7 days</a>
        </div>
    </div>
</form>
<section class="card mb-4" aria-labelledby="preview-heading">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h2 id="preview-heading" class="h5 mb-1">Report preview</h2>
            <p class="small text-muted mb-0">{{ \Illuminate\Support\Carbon::parse($filters['date_from'])->format('d M Y') }} – {{ \Illuminate\Support\Carbon::parse($filters['date_to'])->format('d M Y') }} · Up to 10 rows</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="{{ route('admin.reports.download', ['report' => $report, 'format' => 'pdf'] + $filters) }}"><x-admin.icon name="file-earmark-pdf" /> Download PDF</a>
            <a class="btn btn-outline-primary" href="{{ route('admin.reports.download', ['report' => $report, 'format' => 'xlsx'] + $filters) }}"><x-admin.icon name="file-earmark-spreadsheet" /> Download Excel</a>
        </div>
    </div>
    <div class="card-body pb-2"><p class="small text-muted mb-0">{{ $definition['basis'] }}</p></div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr>@foreach($definition['columns'] as $index => $column)<th scope="col" @class(['text-end' => in_array($index, $definition['numeric'], true)])>{{ $column }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>@foreach($row as $index => $value)<td @class(['text-end' => in_array($index, $definition['numeric'], true)])>{{ in_array($index, $definition['money'], true) ? number_format($value, 2) : $value }}</td>@endforeach</tr>
                @empty
                    <tr><td colspan="{{ count($definition['columns']) }}" class="text-muted text-center py-4">No records match the selected filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($hasMore)<div class="card-footer small text-muted">Downloads include all matching rows.</div>@endif
</section>
@endsection
