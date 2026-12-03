@extends('layouts.app')

@section('content')
    <main id="mainContent" class="shell auth-shell auth-shell--beta-invite" tabindex="-1">
        <div class="auth-card">
            <p class="auth-beta-badge">{{ __('ui.teacher_beta_badge') }}</p>
            <h1>{{ __('ui.teacher_beta_invite_title') }}</h1>
            <p class="auth-lede">{{ __('ui.teacher_beta_invite_lede', ['email' => $email]) }}</p>

            <form method="post" action="{{ route('teacher-beta.invite.store', ['token' => $token]) }}" class="auth-form">
                @csrf
                <label class="auth-field" for="password">{{ __('ui.password') }}</label>
                <input id="password" name="password" type="password" required autocomplete="new-password">

                <label class="auth-field" for="password_confirmation">{{ __('ui.confirm_password') }}</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">

                <button type="submit" class="btn btn-primary">{{ __('ui.teacher_beta_invite_submit') }}</button>
            </form>
        </div>
    </main>
@endsection