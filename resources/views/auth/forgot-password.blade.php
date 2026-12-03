<x-guest-layout heading="Forgot Password" subheading="Enter your email to reset password">
    @if (session('status'))
        <div class="alert alert-success rounded-3 mb-3">{{ session('status') }}</div>
    @endif

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        <div class="mb-4">
            <label for="email" class="form-label">Email Address</label>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                <input id="email" type="email" name="email"
                       class="form-control @error('email') is-invalid @enderror"
                       value="{{ old('email') }}" required autofocus
                       placeholder="admin@delivery.com">
            </div>
            @error('email')
                <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-dark-custom">
            <i class="bi bi-send me-1"></i> Send Reset Link
        </button>
    </form>

    <x-slot:footer>
        <a href="{{ route('login') }}"><i class="bi bi-arrow-left"></i> Back to Login</a>
    </x-slot:footer>
</x-guest-layout>
