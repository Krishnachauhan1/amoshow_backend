@extends('studio.layout')

@section('title', 'Forgot password')

@section('content')
    <div class="studio-auth">
        <p class="studio-kicker">Creator studio</p>
        <h1 class="font-display studio-title">Reset password</h1>
        <p class="studio-copy">We will email a 6-digit code to your AMOSHWZ account.</p>

        @if (($step ?? 'email') === 'reset')
            <form method="POST" action="{{ route('studio.forgot.reset') }}" class="studio-card studio-form">
                @csrf
                <label>
                    Email
                    <input type="email" name="email" value="{{ old('email', session('password_reset_email')) }}" required autocomplete="email">
                </label>
                <label>
                    6-digit code
                    <input type="text" name="otp" value="{{ old('otp') }}" required inputmode="numeric" maxlength="6" autocomplete="one-time-code">
                </label>
                <label>
                    New password
                    <input type="password" name="password" required minlength="8" autocomplete="new-password">
                </label>
                <label>
                    Confirm password
                    <input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password">
                </label>
                <button type="submit" class="btn btn-brand btn-block">Update password</button>
            </form>
        @else
            <form method="POST" action="{{ route('studio.forgot.send') }}" class="studio-card studio-form">
                @csrf
                <label>
                    Email
                    <input type="email" name="email" value="{{ old('email') }}" required autocomplete="email">
                </label>
                <button type="submit" class="btn btn-brand btn-block">Send code</button>
            </form>
        @endif

        <p class="studio-copy" style="margin-top:16px;text-align:center;">
            <a href="{{ route('studio.login') }}">Back to log in</a>
        </p>
    </div>
@endsection
