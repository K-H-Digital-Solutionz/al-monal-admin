@props(['heading' => 'Welcome Back', 'subheading' => 'Sign in to continue', 'footer' => null])

@php
    $heading = $heading;
    $subheading = $subheading;
    $footer = $footer;
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'DeliveryPro') }}</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        :root { --dark: #0f172a; }
        * { font-family: 'Inter', system-ui, sans-serif; }
        body {
            min-height: 100vh;
            background: #0f172a;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            margin: 0;
        }
        .auth-card {
            background: #fff;
            border-radius: 1.25rem;
            box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5);
            overflow: hidden;
            max-width: 440px;
            width: 100%;
        }
        .auth-header {
            background: #0f172a;
            color: #fff;
            padding: 2rem 2rem 1.5rem;
            text-align: center;
        }
        .auth-header .logo {
            width: 56px;
            height: 56px;
            background: rgba(255,255,255,0.1);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            font-size: 1.75rem;
        }
        .auth-body { padding: 2rem; }
        .form-control {
            border-radius: 0.75rem;
            padding: 0.75rem 1rem;
            border: 1.5px solid #e2e8f0;
            font-size: 0.95rem;
        }
        .form-control:focus {
            border-color: #0f172a;
            box-shadow: 0 0 0 3px rgba(15,23,42,0.12);
        }
        .btn-dark-custom {
            border-radius: 0.75rem;
            padding: 0.75rem 1.5rem;
            font-weight: 600;
            background: #0f172a;
            border: none;
            color: #fff;
            width: 100%;
        }
        .btn-dark-custom:hover { background: #1e293b; color: #fff; }
        .form-label { font-weight: 500; color: #334155; font-size: 0.9rem; }
        .auth-footer {
            text-align: center;
            padding: 0 2rem 1.5rem;
            color: #64748b;
            font-size: 0.9rem;
        }
        .auth-footer a { color: #0f172a; text-decoration: none; font-weight: 600; }
        .auth-footer a:hover { text-decoration: underline; }
        .input-group-text {
            border-radius: 0.75rem 0 0 0.75rem;
            background: #f8fafc;
            border: 1.5px solid #e2e8f0;
            border-right: none;
            color: #64748b;
        }
        .input-group .form-control {
            border-radius: 0 0.75rem 0.75rem 0;
            border-left: none;
        }
        .form-check-input:checked {
            background-color: #0f172a;
            border-color: #0f172a;
        }
        a.text-link { color: #0f172a; text-decoration: none; font-weight: 500; font-size: 0.875rem; }
        a.text-link:hover { text-decoration: underline; }
    </style>
</head>
<body>
    <div class="auth-card">
        <div class="auth-header">
            <div class="logo"><i class="bi bi-truck"></i></div>
            <h4 class="mb-1 fw-bold">{{ $heading }}</h4>
            <p class="mb-0 opacity-75 small">{{ $subheading }}</p>
        </div>
        <div class="auth-body">
            {{ $slot }}
        </div>
        @if($footer)
            <div class="auth-footer">{!! $footer !!}</div>
        @endif
    </div>
</body>
</html>
