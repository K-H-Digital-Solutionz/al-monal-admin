<x-guest-layout heading="Verify Email" subheading="Thanks for signing up! Please verify your email.">
    @if (session('status') == 'verification-link-sent')
        <div class="alert alert-success rounded-3 mb-3">
            A new verification link has been sent to your email address.
        </div>
    @endif

    <p class="text-muted small mb-4">
        Before continuing, could you verify your email address by clicking on the link we just emailed to you?
        If you didn't receive the email, we will gladly send you another.
    </p>

    <div class="d-flex flex-column gap-2">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <button type="submit" class="btn btn-dark-custom">
                <i class="bi bi-envelope me-1"></i> Resend Verification Email
            </button>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="btn btn-outline-secondary w-100 rounded-3">
                Log Out
            </button>
        </form>
    </div>
</x-guest-layout>
