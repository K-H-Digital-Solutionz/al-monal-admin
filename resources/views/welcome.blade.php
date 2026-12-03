<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'Al-Monal') }} — Delivery & Rider Management</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root { --dark: #0f172a; }
        * { font-family: 'Inter', system-ui, sans-serif; }
        body { margin: 0; overflow-x: hidden; }

        .hero {
            min-height: 100vh;
            background: #0f172a;
            color: white;
            position: relative;
            display: flex;
            align-items: center;
        }
        .hero::before {
            content: '';
            position: absolute;
            inset: 0;
            background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.03'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
        }
        .hero-content { position: relative; z-index: 1; }

        .navbar-custom { background: transparent; padding: 1.25rem 0; }
        .navbar-custom .navbar-brand {
            font-weight: 700;
            font-size: 1.35rem;
            color: white !important;
        }

        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: rgba(255,255,255,0.08);
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: 50px;
            padding: 0.4rem 1rem;
            font-size: 0.875rem;
            margin-bottom: 1.5rem;
        }
        .hero h1 {
            font-weight: 800;
            font-size: clamp(2.2rem, 5vw, 3.5rem);
            line-height: 1.15;
            margin-bottom: 1.25rem;
        }
        .hero p.lead {
            font-size: 1.15rem;
            opacity: 0.85;
            max-width: 520px;
            margin-bottom: 2rem;
        }
        .btn-hero {
            border-radius: 0.75rem;
            padding: 0.85rem 1.75rem;
            font-weight: 600;
            font-size: 1rem;
        }
        .btn-hero-primary {
            background: white;
            color: #0f172a;
            border: none;
        }
        .btn-hero-primary:hover {
            background: #e2e8f0;
            color: #0f172a;
        }
        .btn-hero-outline {
            background: transparent;
            color: white;
            border: 2px solid rgba(255,255,255,0.25);
        }
        .btn-hero-outline:hover {
            background: rgba(255,255,255,0.08);
            border-color: white;
            color: white;
        }

        .features { padding: 5rem 0; background: #f8fafc; }
        .feature-card {
            background: white;
            border-radius: 1rem;
            padding: 2rem;
            height: 100%;
            border: 1px solid #e2e8f0;
            transition: all 0.25s ease;
        }
        .feature-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 24px -8px rgba(15,23,42,0.12);
            border-color: transparent;
        }
        .feature-icon {
            width: 52px;
            height: 52px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin-bottom: 1.25rem;
            background: #0f172a;
            color: white;
        }

        .cta {
            background: #0f172a;
            color: white;
            padding: 4rem 0;
            text-align: center;
        }

        footer {
            background: #0f172a;
            color: #94a3b8;
            padding: 2rem 0;
            font-size: 0.9rem;
            border-top: 1px solid rgba(255,255,255,0.06);
        }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-custom position-absolute w-100" style="z-index: 10;">
    <div class="container">
        <a class="navbar-brand" href="/">
            <i class="bi bi-truck me-2"></i>AL-MONAL
        </a>
        <div class="d-flex align-items-center gap-2">
            @auth
                @if(auth()->user()->role === 'admin')
                    <a href="{{ route('admin.dashboard') }}" class="btn btn-sm btn-light rounded-pill px-3">Dashboard</a>
                @else
                    <a href="{{ url('/dashboard') }}" class="btn btn-sm btn-light rounded-pill px-3">Dashboard</a>
                @endif
            @else
                <a href="{{ route('login') }}" class="btn btn-sm btn-outline-light rounded-pill px-3">Sign In</a>
                @if (Route::has('register'))
                    <a href="{{ route('register') }}" class="btn btn-sm btn-light rounded-pill px-3">Register</a>
                @endif
            @endauth
        </div>
    </div>
</nav>

<section class="hero">
    <div class="container hero-content">
        <div class="row align-items-center">
            <div class="col-lg-7">
                <div class="hero-badge">
                    <i class="bi bi-lightning-charge-fill text-warning"></i>
                    Fast • Reliable • Simple
                </div>
                <h1>Delivery & Rider<br>Management System</h1>
                <p class="lead">
                    Create orders, assign riders manually, track delivery status -
                    all from one clean admin dashboard. Built for speed and simplicity.
                </p>
                <div class="d-flex flex-wrap gap-3">
                    @auth
                        @if(auth()->user()->role === 'admin')
                            <a href="{{ route('admin.dashboard') }}" class="btn btn-hero btn-hero-primary">
                                <i class="bi bi-speedometer2 me-1"></i> Go to Dashboard
                            </a>
                        @else
                            <a href="{{ url('/dashboard') }}" class="btn btn-hero btn-hero-primary">
                                <i class="bi bi-speedometer2 me-1"></i> Go to Dashboard
                            </a>
                        @endif
                    @else
                        <a href="{{ route('login') }}" class="btn btn-hero btn-hero-primary">
                            <i class="bi bi-box-arrow-in-right me-1"></i> Admin Login
                        </a>
                    @endauth
                    <a href="#features" class="btn btn-hero btn-hero-outline">Learn More</a>
                </div>
            </div>
            <div class="col-lg-5 d-none d-lg-block text-center">
                <div style="font-size: 12rem; opacity: 0.12; line-height: 1;">
                    <i class="bi bi-truck"></i>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="features" id="features">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="fw-bold mb-2" style="color:#0f172a;">Everything you need</h2>
            <p class="text-muted">Simple tools for order & rider management</p>
        </div>
        <div class="row g-4">
            <div class="col-md-6 col-lg-3">
                <div class="feature-card">
                    <div class="feature-icon"><i class="bi bi-box-seam"></i></div>
                    <h5 class="fw-semibold" style="color:#0f172a;">Order Management</h5>
                    <p class="text-muted small mb-0">Create orders with customer details, pickup & destination locations in seconds.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="feature-card">
                    <div class="feature-icon"><i class="bi bi-people"></i></div>
                    <h5 class="fw-semibold" style="color:#0f172a;">Rider Control</h5>
                    <p class="text-muted small mb-0">Add riders, toggle active/inactive status, and assign orders manually.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="feature-card">
                    <div class="feature-icon"><i class="bi bi-arrow-repeat"></i></div>
                    <h5 class="fw-semibold" style="color:#0f172a;">Status Workflow</h5>
                    <p class="text-muted small mb-0">Track every order from Created → Assigned → Pickup → In Transit → Completed.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="feature-card">
                    <div class="feature-icon"><i class="bi bi-phone"></i></div>
                    <h5 class="fw-semibold" style="color:#0f172a;">Rider Mobile App</h5>
                    <p class="text-muted small mb-0">Riders receive jobs, confirm pickup, mark in-transit and complete deliveries.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="cta">
    <div class="container">
        <h2 class="fw-bold mb-3">Ready to manage deliveries?</h2>
        <p class="mb-4 opacity-75">Login to the admin panel and start creating orders.</p>
        @auth
            @if(auth()->user()->role === 'admin')
                <a href="{{ route('admin.dashboard') }}" class="btn btn-hero btn-hero-primary">Open Dashboard</a>
            @endif
        @else
            <a href="{{ route('login') }}" class="btn btn-hero btn-hero-primary">
                <i class="bi bi-box-arrow-in-right me-1"></i> Sign In Now
            </a>
        @endauth
    </div>
</section>

<footer>
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span><i class="bi bi-truck me-1"></i> AL-MONAL - Delivery & Rider Management</span>
        <span>All Rights Reserved Design & Development By <a href="https://khdigitalexperts.com/">KH Digital Experts</a>.</span>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
