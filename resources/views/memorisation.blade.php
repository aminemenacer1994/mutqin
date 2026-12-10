@extends('layouts.app')

@section('content')
    @php
        $memorisationUser = Auth::user();
        $memorisationAuth = [
            'demo_mode' => !empty($demoMode) && !Auth::check(),
            'check' => Auth::check(),
            'id' => Auth::id(),
            'email' => $memorisationUser?->email,
            'name' => $memorisationUser?->name,
            'is_student' => $memorisationUser?->isStudent() ?? false,
            'is_admin' => $memorisationUser?->showsAdminNavigation() ?? false,
            'session_voice_enabled' => \App\Support\SessionVoiceAccess::visible($memorisationUser),
            'session_voice_hints' => \App\Support\SessionVoiceAccess::visible($memorisationUser)
                ? app(\App\Services\AskMutqin\SessionVoiceInterpreter::class)->recognitionVocabulary(
                    str_starts_with((string) app()->getLocale(), 'ar') ? 'ar' : 'en'
                )
                : [],
            'admin_dashboard_url' => route('admin.dashboard'),
            'subscription_tier' => Auth::user()?->effectiveSubscriptionTier() ?? 'free',
            'subscription_status' => Auth::user()?->subscription_status ?? 'free',
            'has_paid_access' => Auth::user()?->hasPaidAccess() ?? false,
            'has_premium_access' => Auth::user()?->hasPremiumAccess() ?? false,
            'has_pro_access' => Auth::user()?->hasProAccess() ?? false,
            'pricing_url' => route('pricing'),
            'dashboard_url' => route('dashboard'),
            'show_recommendation_plan' => (bool) config('mutqin.show_recommendation_plan', false),
            'locale' => Auth::user()?->locale ?? 'en',
            'theme' => Auth::check()
                ? \App\Support\Theme::normalizePreference($memorisationUser?->theme)
                : null,
            'ai_session_settings' => Auth::check()
                ? app(\App\Services\Auth\AiSessionSettingsService::class)->snapshot($memorisationUser)
                : null,
            'created_at' => Auth::user()?->created_at?->toIso8601String(),
            'onboarding_completed_at' => $memorisationUser?->onboarding_completed_at?->toIso8601String(),
            'login_event_id' => session('mutqin_login_event_id'),
            'just_registered' => !empty($justRegistered),
            'just_logged_in' => !empty($justLoggedIn),
            'show_tester_guide' => \App\Support\DemoAccounts::routeEnabled() && Auth::check(),
            'app_url' => rtrim((string) config('app.url'), '/'),
            'csrf_token' => csrf_token(),
            'login_url' => route('login'),
            'google_login_url' => route('auth.google.redirect'),
            'register_url' => route('register'),
            'logout_url' => route('logout'),
            'forgot_password_url' => Route::has('password.request') ? route('password.request') : null,
            'login_error' => $errors->first('email') ?: $errors->first('password'),
            'google_error' => $errors->first('google'),
            'old_email' => old('email'),
            'old_remember' => old('remember') ? true : false,
        ];
    @endphp

    @php
        $quranEditions = [
            'translation' => config('quran.translation'),
            'transliteration' => config('quran.transliteration'),
        ];
    @endphp

    <memorisation
        :auth='@json($memorisationAuth)'
        :quran-editions='@json($quranEditions)'
    ></memorisation>

    @if (!empty($justRegistered))
        <div data-pwa-after-account>
            @include('partials.ios-pwa-install')
        </div>
    @endif
@endsection
