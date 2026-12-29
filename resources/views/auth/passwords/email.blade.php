@extends('layouts.app')

@php
    $resetSent = session('status');
    $resetEmail = session('reset_email', old('email'));
@endphp

@section('content')
<div class="auth-page">
    <div class="auth-panel auth-panel--reset">
        <a class="auth-brand" href="{{ route('home') }}" aria-label="{{ __('ui.mutqin_home') }}">
            <img src="/images/logo_main.png" alt="" class="auth-brand-img" width="44" height="46" decoding="async">
            <span>Mutqin</span>
        </a>

        <header class="auth-greeting">
            <p class="auth-greeting__kicker" lang="{{ app()->getLocale() }}" dir="auto">{{ __('ui.reset_kicker') }}</p>
            <h1 class="auth-heading auth-heading--solo">{{ $resetSent ? __('ui.reset_inbox_title') : __('ui.reset_title') }}</h1>
            <p class="auth-lede">{{ $resetSent ? __('ui.reset_inbox_lede') : __('ui.reset_subtitle') }}</p>
        </header>

        @if ($resetSent)
            <div class="auth-inbox" role="status">
                @if (filled($resetEmail))
                    <p class="auth-inbox__email">{{ __('ui.reset_sent_to', ['email' => $resetEmail]) }}</p>
                @else
                    <p class="auth-inbox__status">{{ $resetSent }}</p>
                @endif
                <p class="auth-inbox__hint">{{ __('ui.verify_spam') }}</p>
            </div>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="auth-form">
            @csrf

            <div class="auth-field">
                <label for="email" class="form-label">{{ __('ui.email_address') }}</label>
                <input id="email" type="email" class="form-control @error('email') is-invalid @enderror" name="email" value="{{ old('email', $resetEmail) }}" placeholder="{{ __('ui.placeholder_email') }}" required autocomplete="email" @unless($resetSent) autofocus @endunless @if($errors->has('email')) aria-invalid="true" aria-describedby="resetEmailError" @endif>
                @error('email')
                    <span id="resetEmailError" class="invalid-feedback d-block" role="alert">{{ $message }}</span>
                @enderror
            </div>

            <button type="submit" class="btn auth-submit">{{ $resetSent ? __('ui.reset_resend_link') : __('ui.send_reset_link') }}</button>
        </form>

        <div class="auth-actions">
            @if (! \App\Support\TeacherBeta::enforced() && \App\Support\GoogleOAuthConfig::isConfigured())
                <p class="auth-footer auth-footer--meta">{{ __('ui.reset_oauth_hint') }} <a href="{{ route('auth.google.redirect') }}">{{ __('ui.continue_google') }}</a></p>
            @endif

            <p class="auth-footer">
                <a class="auth-back" href="{{ route('login') }}">{{ __('ui.reset_back_to_sign_in') }}</a>
            </p>
        </div>
    </div>
</div>
@endsection
