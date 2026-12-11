@extends('layouts.guest')

@section('title', 'Verify your email')

@section('content')
    <div class="card card-body shadow-sm text-center">
        <i class="bi bi-envelope-check text-brand display-4" aria-hidden="true"></i>
        <h1 class="h4 fw-bold mt-2">Check your email</h1>
        <p>
            We sent a 6-digit code to <strong>{{ auth()->user()->email }}</strong>.
            Enter it below to activate your LifeLine account.
        </p>

        <form method="POST" action="{{ route('verification.code') }}" class="mb-3" data-submit-once>
            @csrf
            <label for="code" class="form-label fw-semibold">Verification code</label>
            <input type="text" id="code" name="code" required autofocus
                   inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]*" maxlength="7"
                   placeholder="000000" @error('code') aria-describedby="code-error" @enderror
                   class="form-control form-control-lg text-center fw-bold @error('code') is-invalid @enderror"
                   style="letter-spacing: .5em; font-size: 1.75rem;">
            @error('code')<div id="code-error" class="invalid-feedback">{{ $message }}</div>@enderror
            <button type="submit" class="btn btn-primary w-100 mt-2">Verify</button>
        </form>

        <p class="small text-secondary">
            Not in your inbox? Check the <strong>Spam</strong> or <strong>Promotions</strong> folder. The email comes
            from LifeLine through Brevo (brevosend.com). The email also has a link you can click instead.
        </p>

        <form method="POST" action="{{ route('verification.send') }}" class="mb-3" data-submit-once>
            @csrf
            <button type="submit" class="btn btn-outline-primary w-100">Send a new code</button>
        </form>

        <details class="text-start mb-2" @if ($errors->has('email')) open @endif>
            <summary class="small fw-semibold">Wrong email address? Change it</summary>
            <form method="POST" action="{{ route('verification.address') }}" class="mt-2" data-submit-once>
                @csrf
                @method('PUT')
                <label for="email" class="form-label small">Correct email address</label>
                <input type="email" id="email" name="email" value="{{ old('email') }}" required maxlength="255"
                       autocomplete="email" class="form-control @error('email') is-invalid @enderror">
                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <button type="submit" class="btn btn-outline-primary w-100 mt-2">Save and send the link there</button>
            </form>
        </details>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="btn btn-link">Log out</button>
        </form>
    </div>
@endsection
