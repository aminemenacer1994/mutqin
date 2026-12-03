@extends('layouts.app')

@section('content')
<div class="auth-page">
    <div class="auth-panel">
        <header class="auth-greeting">
            @if (\App\Support\TeacherBeta::enforced())
                <p class="auth-beta-badge" style="margin: 0 0 1.35rem;">{{ __('ui.teacher_beta_badge') }}</p>
            @endif
            <p class="auth-greeting__arabic" lang="ar" dir="rtl" @if (\App\Support\TeacherBeta::enforced()) style="margin-top: 0.35rem;" @endif>{{ __('ui.auth_login_arabic') }}</p>
            <h1 class="auth-heading">{{ __('ui.auth_login_heading') }}</h1>
            <p class="auth-lede">{{ \App\Support\TeacherBeta::enforced() ? __('ui.teacher_beta_login_subtitle') : __('ui.auth_login_subtitle') }}</p>
            @if (\App\Support\TeacherBeta::enforced())
                <p class="auth-beta-notice" role="note">{{ __('ui.teacher_beta_login_notice') }}</p>
            @endif
        </header>

        @unless (\App\Support\TeacherBeta::enforced())
            @include('partials.ios-pwa-install')
        @endunless

        @if (session('status'))
            <div class="alert alert-success auth-alert" role="alert">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger auth-alert" role="alert">{{ session('error') }}</div>
        @endif
        @error('google')
            <div class="alert alert-danger auth-alert" role="alert">{{ $message }}</div>
        @enderror

        @if (! empty($googleLoginAvailable) && ! \App\Support\TeacherBeta::enforced())
            <a href="{{ route('auth.google.redirect') }}" class="auth-google" aria-label="{{ __('ui.continue_google') }}">
                <span class="auth-google-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false">
                        <path fill="#4285f4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                        <path fill="#34a853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.24 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                        <path fill="#fbbc05" d="M5.84 14.1c-.22-.66-.35-1.36-.35-2.1s.13-1.44.35-2.1V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l3.66-2.84z"/>
                        <path fill="#ea4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06L5.84 9.9C6.71 7.31 9.14 5.38 12 5.38z"/>
                    </svg>
                </span>
                <span>{{ __('ui.continue_google') }}</span>
            </a>

            <div class="auth-divider"><span>{{ __('ui.auth_or') }}</span></div>
        @endif

        @include('partials.demo-login-card')

        <form method="POST" action="{{ route('login') }}" class="auth-form">
            @csrf

            <div class="auth-field">
                <label for="email" class="form-label">{{ __('ui.email_address') }}</label>
                <input id="email" type="email" class="form-control @error('email') is-invalid @enderror" name="email" value="{{ old('email') }}" placeholder="{{ __('ui.placeholder_email') }}" required autocomplete="email" autofocus @if($errors->has('email')) aria-invalid="true" aria-describedby="loginEmailError" @endif>
                @error('email')
                    <span id="loginEmailError" class="invalid-feedback" role="alert">{{ $message }}</span>
                @enderror
            </div>

            <div class="auth-field">
                <label for="password" class="form-label">{{ __('ui.password') }}</label>
                <div class="auth-password-wrap">
                    <input id="password" type="password" class="form-control @error('password') is-invalid @enderror" name="password" placeholder="{{ __('ui.placeholder_password') }}" required autocomplete="current-password" @if($errors->has('password')) aria-invalid="true" aria-describedby="loginPasswordError" @endif>
                    <button type="button" class="auth-password-toggle" data-password-toggle="password" aria-label="{{ __('ui.show_password') }}">
                        <i class="bi bi-eye" aria-hidden="true"></i>
                    </button>
                </div>
                @error('password')
                    <span id="loginPasswordError" class="invalid-feedback" role="alert">{{ $message }}</span>
                @enderror
            </div>

            <div class="auth-row">
                <label class="auth-check" for="remember">
                    <input class="form-check-input" type="checkbox" name="remember" id="remember" {{ old('remember') ? 'checked' : '' }}>
                    <span>{{ __('ui.remember_me') }}</span>
                </label>
                @if (Route::has('password.request'))
                    <a class="auth-link" href="{{ route('password.request') }}">{{ __('ui.forgot_password') }}</a>
                @endif
            </div>

            <button type="submit" class="btn auth-submit">{{ __('ui.login') }}</button>
        </form>

        @if (Route::has('register') && ! \App\Support\TeacherBeta::enforced())
            <p class="auth-footer">
                {{ __('ui.auth_new_to_mutqin') }}
                <a class="auth-footer__register" href="{{ route('register', \App\Support\BillingIntent::routeParams(), false) }}" data-public-register="1">{{ __('ui.create_account') }}</a>
            </p>
        @endif
    </div>
</div>
@endsection
