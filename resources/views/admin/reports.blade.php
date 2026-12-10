@extends('layouts.admin')

@section('title', 'Reports')

@section('content')
<div class="admin-page-heading">
    <div>
        <h1>Reports</h1>
        <p class="text-muted mb-0">Review sales and delivery activity. Download a PDF to share or an Excel workbook to analyze.</p>
    </div>
</div>

@if(empty($reports))
    <div class="card admin-empty">Ask your super admin to grant access to the reports you need.</div>
@else
    @if($errors->any())
        <div role="alert" class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    <div class="row g-3" aria-label="Available reports">
        @foreach($reports as $key => $report)
            <div class="{{ $key === 'daily' ? 'col-12' : 'col-md-6 col-xl-4' }}">
                <section class="card report-card h-100 {{ $key === 'daily' ? 'report-card-featured' : '' }}" aria-labelledby="report-{{ $key }}">
                    <div class="report-card-content">
                        <span class="admin-metric-icon"><x-admin.icon :name="$report['icon']" /></span>
                        <div>
                            <h2 id="report-{{ $key }}" class="report-card-title">{{ $report['title'] }}</h2>
                            <p class="mb-0 text-muted">{{ $report['description'] }}</p>
                            @if($key === 'daily')
                                <p class="mb-0 mt-2 small text-muted">Profit requires product costs and operating expenses. This report shows completed order value.</p>
                            @endif
                        </div>
                    </div>
                    <div class="report-downloads">
                        <a href="{{ route('admin.reports.show', $key) }}" class="btn btn-primary">
                            Open report <span aria-hidden="true">→</span>
                        </a>
                    </div>
                </section>
            </div>
        @endforeach
    </div>
@endif
@endsection
