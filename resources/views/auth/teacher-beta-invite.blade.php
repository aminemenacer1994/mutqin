@extends('layouts.teacher-beta')

@section('content')
    <main class="beta-card">
        <p class="beta-brand">mutqin.</p>

        @if ($account)
            <p class="beta-kicker">{{ __('ui.teacher_beta_account_kicker') }}</p>
            <h1 class="left">{{ __('ui.teacher_beta_account_title') }}</h1>
            <p class="lede left">{{ __('ui.teacher_beta_account_lede') }}</p>
            <p class="notice">{{ __('ui.teacher_beta_disclaimer') }}</p>

            @if ($errors->any())
                <p class="error" role="alert">{{ $errors->first() }}</p>
            @endif

            <form method="post" action="{{ route('teacher-beta.invite.store', ['token' => $token]) }}">
                @csrf
                <label for="name">{{ __('ui.teacher_beta_account_name') }}</label>
                <input id="name" name="name" type="text" required maxlength="120" autocomplete="name" value="{{ old('name', $name) }}" placeholder="{{ __('ui.teacher_beta_account_name_placeholder') }}">

                <label for="email">{{ __('ui.teacher_beta_account_email') }}</label>
                <input id="email" type="email" value="{{ $email }}" readonly>

                <label for="password">{{ __('ui.teacher_beta_account_password') }}</label>
                <input id="password" name="password" type="password" required autocomplete="new-password" placeholder="{{ __('ui.teacher_beta_account_password_placeholder') }}">

                <label class="check" for="terms">
                    <input id="terms" name="terms" type="checkbox" value="1" required @checked(old('terms'))>
                    <span>{{ __('ui.teacher_beta_account_terms') }}</span>
                </label>

                <button class="btn" type="submit">{{ __('ui.teacher_beta_account_submit') }}</button>
            </form>
        @else
            <p><span class="beta-badge">{{ __('ui.teacher_beta_badge') }}</span></p>
            <div class="beta-icon" aria-hidden="true">✉</div>
            <h1>{{ __('ui.teacher_beta_invited_title') }}</h1>
            <p class="lede">{{ __('ui.teacher_beta_invited_lede') }}</p>
            <p class="notice">{{ __('ui.teacher_beta_disclaimer') }}</p>
            <ul class="points">
                <li>{{ __('ui.teacher_beta_invited_point_access') }}</li>
                <li>{{ __('ui.teacher_beta_invited_point_tools') }}</li>
                <li>{{ __('ui.teacher_beta_invited_point_shape') }}</li>
            </ul>
            <a class="btn" href="{{ route('teacher-beta.invite.show', ['token' => $token, 'account' => 1]) }}">{{ __('ui.teacher_beta_invited_accept') }}</a>
            <a class="quiet" href="{{ route('login') }}">{{ __('ui.teacher_beta_invited_signin') }}</a>
        @endif
    </main>
@endsection