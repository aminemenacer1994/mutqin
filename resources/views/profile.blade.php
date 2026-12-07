@extends('layouts.app')

@section('content')
    <style>
        .profile-achievements-teaser {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.55rem 0.75rem;
            margin-top: 0.9rem;
            padding: 0.75rem 0.9rem;
            border-radius: 1rem;
            border: 1px solid color-mix(in srgb, var(--border, #d8d2c8) 80%, transparent);
            background: color-mix(in srgb, var(--surface, var(--bg, #fff)) 94%, transparent);
            text-decoration: none;
            color: inherit;
        }
        .profile-achievements-teaser__copy {
            flex: 1 1 10rem;
            min-width: 0;
        }
        .profile-achievements-teaser__copy strong {
            display: block;
            font-size: 0.95rem;
        }
        .profile-achievements-teaser__copy span {
            display: block;
            margin-top: 0.15rem;
            font-size: 0.82rem;
            color: var(--muted);
        }
        .profile-achievements-teaser__icons {
            display: flex;
            align-items: center;
            gap: 0.3rem;
        }
        .profile-inline-badge--icon {
            width: 1.85rem;
            height: 1.85rem;
            padding: 0;
            display: inline-grid;
            place-items: center;
            border-radius: 999px;
        }
        .profile-achievements-teaser__link {
            margin-inline-start: auto;
            pointer-events: none;
        }
        .profile-weekly-goal {
            margin-top: 1.1rem;
            display: grid;
            gap: 0.35rem;
            max-width: 18rem;
        }
        .profile-field-hint {
            margin: 0;
            font-size: 0.84rem;
            color: var(--muted);
        }
        .profile-subscription-subhead {
            margin: 1rem 0 0.35rem;
            font-size: 0.95rem;
            font-weight: 700;
        }
        .mutqin-profile-avatar {
            display: inline-grid;
            place-items: center;
            overflow: hidden;
            border-radius: 999px;
            flex: 0 0 auto;
            background: #eae7e1;
            color: #5c4a3a;
            font-weight: 600;
        }
        .mutqin-profile-avatar--sm { width: 32px; height: 32px; font-size: 12px; }
        .mutqin-profile-avatar--md { width: 36px; height: 36px; font-size: 14px; }
        .mutqin-profile-avatar--lg { width: 56px; height: 56px; font-size: 18px; }
        .mutqin-profile-avatar__img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .mutqin-profile-avatar__initials {
            width: 100%;
            height: 100%;
            display: grid;
            place-items: center;
            background: #8d6543;
            color: #fff;
        }
        .profile-hero-identity .profile-avatar {
            border-radius: 999px;
            background: #eae7e1;
        }
        .profile-hero-identity .profile-avatar--initials {
            background: #8d6543;
            color: #fff;
        }
        .profile-hero-identity img.profile-avatar {
            object-fit: contain;
        }
        .profile-hero-identity img.profile-avatar[data-avatar-kind="upload"] {
            object-fit: cover;
        }
        .profile-card--avatar {
            scroll-margin-top: 6rem;
            padding: 1.05rem 1.15rem !important;
            border: 1px solid color-mix(in srgb, var(--border, #d8d2c8) 82%, transparent) !important;
            border-radius: 1rem !important;
            background: color-mix(in srgb, var(--surface, #fffaf3) 97%, #fff) !important;
        }
        .profile-hero-photo-link {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            margin-top: 0.35rem;
            font-size: 0.86rem;
            font-weight: 600;
            text-decoration: none;
            color: var(--accent, #2f6662);
        }
        .profile-hero-photo-link:hover { text-decoration: underline; }
        body.mutqin-avatar-crop-open { overflow: hidden; }
    </style>
    @php
        $isAdmin = $isAdmin ?? $user->isAdmin();
        $verificationRequired = $verificationRequired ?? false;
        $pendingEmail = $user->pending_email;
        $emailVerified = $user->email_verified_at !== null;
        $canLinkGoogle = $emailVerified && ! $user->connectedWithGoogle();
        $nameParts = preg_split('/\s+/', trim((string) $user->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = collect($nameParts)
            ->filter(fn ($part) => (bool) preg_match('/\p{L}/u', $part))
            ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->take(2)
            ->implode('');
        if ($initials === '') {
            $initials = mb_strtoupper(mb_substr((string) $user->email, 0, 1));
        }
        $avatarPayload = \App\Support\ProfileAvatar::payload($user);
        $avatarUrl = $avatarPayload['avatar_url'] ?? null;
        $avatarKind = $avatarPayload['kind'] ?? 'initials';
        $profilePhotoSettingsUrl = \App\Support\ProfileAvatar::photoSettingsUrl($user);
        $themeMode = collect($themeModes)->firstWhere('id', $currentTheme) ?? collect($themeModes)->first();
        $localeCode = strtolower((string) ($user->locale ?: app()->getLocale()));
        $memorisedAyahCount = (int) ($memorisedAyahCount ?? 0);
    @endphp

    <section class="container-fluid shell profile-page" v-pre>
        <div class="profile-stage">
            <div class="profile-hero-card">
                <div class="profile-hero-copy">
                    <span class="profile-kicker">{{ $isAdmin ? __('profile.kicker_admin') : __('profile.kicker') }}</span>
                    <div class="profile-hero-identity">
                        @if ($avatarUrl)
                            <img
                                class="profile-avatar"
                                src="{{ $avatarUrl }}"
                                alt=""
                                width="44"
                                height="44"
                                data-profile-avatar-img
                                data-avatar-kind="{{ $avatarKind }}"
                            >
                            <span class="profile-avatar profile-avatar--initials" aria-hidden="true" data-profile-avatar-fallback hidden>{{ $initials }}</span>
                        @else
                            <span class="profile-avatar profile-avatar--initials" aria-hidden="true">{{ $initials }}</span>
                        @endif
                        <div>
                            <h1 class="profile-hero-name">{{ $user->name }}</h1>
                            <p class="profile-hero-email">{{ $user->email }}</p>
                            <a class="profile-hero-photo-link" href="{{ $isAdmin ? '#profile-photo' : $profilePhotoSettingsUrl }}">
                                <i class="bi bi-camera" aria-hidden="true"></i>{{ __('profile.avatar_edit_link') }}
                            </a>
                        </div>
                    </div>
                    <p>{{ $isAdmin ? __('profile.hero_desc_admin') : __('profile.hero_desc') }}</p>
                    <div class="profile-hero-prefs">
                        <span class="profile-inline-badge">{{ __('profile.appearance') }}: {{ __('profile.'.$themeMode['label_key']) }}</span>
                        <span class="profile-inline-badge">{{ __('profile.language') }}: {{ strtoupper($localeCode) }}</span>
                        @if (! $isAdmin && $memorisedAyahCount > 0)
                            <span class="profile-inline-badge">{{ __('profile.progress_memorised', ['count' => $memorisedAyahCount]) }}</span>
                        @endif
                        @if (! $isAdmin && ($achievementUnlockedCount ?? 0) > 0)
                            <span class="profile-inline-badge">{{ __('profile.achievements_count', ['count' => $achievementUnlockedCount]) }}</span>
                        @endif
                    </div>
                    @if (! $isAdmin)
                        <a class="profile-achievements-teaser" href="{{ route('dashboard') }}#achievements">
                            <div class="profile-achievements-teaser__copy">
                                <strong>{{ __('profile.achievements_title') }}</strong>
                                <span>
                                    @if (($achievementUnlockedCount ?? 0) > 0)
                                        {{ __('profile.achievements_count', ['count' => $achievementUnlockedCount]) }}
                                    @else
                                        {{ __('profile.achievements_empty') }}
                                    @endif
                                </span>
                            </div>
                            <div class="profile-achievements-teaser__icons" aria-hidden="true">
                                @php
                                    $achievementIcons = [
                                        'first_steps' => 'bi-journal-bookmark-fill',
                                        'consistent' => 'bi-fire',
                                        'reviser' => 'bi-arrow-repeat',
                                        'dedicated' => 'bi-calendar-check',
                                        'focused' => 'bi-bullseye',
                                        'growing' => 'bi-graph-up-arrow',
                                        'checker' => 'bi-mic-fill',
                                        'memoriser' => 'bi-stars',
                                        'explorer' => 'bi-compass',
                                        'steadfast' => 'bi-shield-check',
                                    ];
                                @endphp
                                @forelse (($recentAchievements ?? collect()) as $badge)
                                    <span class="profile-inline-badge profile-inline-badge--icon">
                                        <i class="bi {{ $achievementIcons[$badge->achievement_id] ?? 'bi-award' }}"></i>
                                    </span>
                                @empty
                                    <span class="profile-inline-badge profile-inline-badge--icon">
                                        <i class="bi bi-award"></i>
                                    </span>
                                @endforelse
                            </div>
                            <span class="profile-achievements-teaser__link billing-secondary-btn profile-mini-btn">
                                {{ __('profile.achievements_view') }}
                            </span>
                        </a>
                    @endif
                </div>

            </div>

            @if (session('billing_status'))
                <div class="billing-alert billing-alert-success" role="status">{{ session('billing_status') }}</div>
            @endif

            @if (session('billing_error'))
                <div class="billing-alert billing-alert-error" role="alert">{{ session('billing_error') }}</div>
            @endif

            @if (session('resent'))
                <div class="billing-alert billing-alert-success" role="status">{{ __('ui.verify_resent') }}</div>
            @endif

            <div
                class="profile-toast"
                data-profile-toast
                role="status"
                aria-live="polite"
                hidden
                @if (session('profile_status')) data-flash-profile="{{ session('profile_status') }}" @endif
                @if (session('password_status')) data-flash-password="{{ session('password_status') }}" @endif
            ></div>

            <div class="profile-layout">
                <section class="profile-account" aria-label="{{ __('profile.account_settings') }}">
                    <div class="profile-grid">
                        @if ($isAdmin)
                            <article class="profile-card profile-pane profile-card--avatar" id="profile-photo">
                                <profile-avatar-settings display-name="{{ $user->name }}"></profile-avatar-settings>
                            </article>
                        @endif
                        <article class="profile-card profile-pane" id="subscription">
                            <div class="profile-card-head profile-card-head--inline">
                                <div>
                                    <h2>{{ __('profile.subscription') }}</h2>
                                    <p>{{ __('profile.subscription_desc') }}</p>
                                </div>
                            </div>
                            <div class="profile-subscription-grid">
                                <div class="profile-subscription-item">
                                    <span>{{ __('profile.current_plan') }}</span>
                                    <strong>{{ $subscriptionSummary['plan_label'] }}</strong>
                                </div>
                                <div class="profile-subscription-item">
                                    <span>{{ __('profile.status') }}</span>
                                    <strong>{{ $subscriptionSummary['status_label'] }}</strong>
                                </div>
                                <div class="profile-subscription-item">
                                    <span>{{ __('profile.price') }}</span>
                                    <strong>{{ $subscriptionSummary['price_label'] }}</strong>
                                </div>
                                <div class="profile-subscription-item">
                                    <span>{{ __('profile.billing_frequency') }}</span>
                                    <strong>{{ $subscriptionSummary['frequency_label'] }}</strong>
                                </div>
                                <div class="profile-subscription-item">
                                    <span>{{ __('profile.renewal') }}</span>
                                    <strong>{{ $subscriptionSummary['renewal_label'] }}</strong>
                                </div>
                                @if (! empty($subscriptionSummary['usage']['ai_checks']))
                                    <div class="profile-subscription-item">
                                        <span>{{ __('profile.usage_ai') }}</span>
                                        <strong>{{ $subscriptionSummary['usage']['ai_checks'] }}</strong>
                                    </div>
                                @endif
                                @if (! empty($subscriptionSummary['usage']['saved_sessions']))
                                    <div class="profile-subscription-item">
                                        <span>{{ __('profile.usage_sessions') }}</span>
                                        <strong>{{ $subscriptionSummary['usage']['saved_sessions'] }}</strong>
                                    </div>
                                @endif
                                @if (! empty($subscriptionSummary['usage']['ayah_search']))
                                    <div class="profile-subscription-item">
                                        <span>{{ __('profile.usage_search') }}</span>
                                        <strong>{{ $subscriptionSummary['usage']['ayah_search'] }}</strong>
                                    </div>
                                @endif
                            </div>
                            @if (! empty($subscriptionSummary['trial_label']))
                                <p class="profile-subscription-note">{{ $subscriptionSummary['trial_label'] }}</p>
                            @endif
                            @if ($subscriptionSummary['charge_disclosure'])
                                <p class="profile-subscription-note">{{ $subscriptionSummary['charge_disclosure'] }}</p>
                            @endif
                            @unless ($subscriptionSummary['is_super_admin'])
                                <h3 class="profile-subscription-subhead">{{ __('profile.payment_history') }}</h3>
                                <p class="profile-subscription-note">{{ __('profile.invoice_note') }}</p>
                                @forelse ($billingInvoices as $invoice)
                                    <p class="profile-subscription-note">
                                        {{ $invoice['date'] }} · {{ $invoice['amount'] }} · {{ $invoice['status_label'] }}
                                        @if ($invoice['receipt_url'])
                                            <a href="{{ $invoice['receipt_url'] }}" target="_blank" rel="noopener noreferrer">{{ __('profile.view_receipt') }}</a>
                                        @endif
                                        @if ($invoice['invoice_url'])
                                            <a href="{{ $invoice['invoice_url'] }}" target="_blank" rel="noopener noreferrer">{{ __('profile.download_invoice') }}</a>
                                        @endif
                                    </p>
                                @empty
                                    <p class="profile-subscription-note">{{ __('profile.billing_history_placeholder') }}</p>
                                @endforelse
                                <div class="profile-subscription-actions">
                                    <a class="{{ $subscriptionSummary['can_upgrade'] ? 'billing-primary-btn' : 'billing-secondary-btn' }} profile-action-btn" href="{{ route('pricing') }}">{{ __('profile.upgrade_to_pro') }}</a>
                                    @if ($subscriptionSummary['can_manage'])
                                        <form method="POST" action="{{ route('billing.portal') }}">
                                            @csrf
                                            <button type="submit" class="billing-secondary-btn profile-action-btn">{{ __('billing.manage_billing') }}</button>
                                        </form>
                                    @endif
                                    @if ($subscriptionSummary['can_cancel'])
                                        <form method="POST" action="{{ route('billing.portal') }}">
                                            @csrf
                                            <button type="submit" class="billing-secondary-btn profile-action-btn">{{ __('profile.cancel_subscription') }}</button>
                                        </form>
                                    @endif
                                </div>
                            @endunless
                            <div class="profile-subscription-actions">
                                <a class="billing-secondary-btn profile-action-btn" href="{{ route('dashboard', ['settings_section' => 'downloads']) }}">{{ __('profile.manage_downloads') }}</a>
                            </div>
                        </article>
                        <article class="profile-card profile-pane profile-card--details" data-profile-details id="personal-details">
                            <div class="profile-card-head">
                                <h2>{{ __('profile.personal_details') }}</h2>
                                <p>{{ __('profile.personal_details_desc') }}</p>
                            </div>

                            <form
                                method="POST"
                                action="{{ route('profile.update') }}"
                                class="profile-form"
                                data-profile-form
                                data-form-kind="profile"
                                novalidate
                            >
                                @csrf
                                @method('PUT')

                                <div class="profile-field" data-field="name">
                                    <label class="form-label" for="profileName">{{ __('profile.full_name') }}</label>
                                    <input
                                        id="profileName"
                                        name="name"
                                        type="text"
                                        class="form-control @error('name') is-invalid @enderror"
                                        value="{{ old('name', $user->name) }}"
                                        data-initial="{{ $user->name }}"
                                        placeholder="{{ __('profile.placeholder_name') }}"
                                        required
                                        maxlength="255"
                                        autocomplete="name"
                                        aria-describedby="profileNameError"
                                        @if ($errors->has('name')) aria-invalid="true" @endif
                                    >
                                    <p id="profileNameError" class="profile-field-error" data-error-for="name" role="alert">
                                        @error('name'){{ $message }}@enderror
                                    </p>
                                </div>

                                <div class="profile-field" data-field="email">
                                    <div class="profile-field-label-row">
                                        <label class="form-label" for="profileEmail">{{ __('profile.email') }}</label>
                                        @if ($pendingEmail)
                                            <span class="profile-badge profile-badge--pending">{{ __('profile.email_pending') }}</span>
                                        @elseif ($verificationRequired && ! $emailVerified)
                                            <span class="profile-badge profile-badge--unverified">{{ __('profile.email_unverified') }}</span>
                                        @endif
                                    </div>
                                    <input
                                        id="profileEmail"
                                        name="email"
                                        type="email"
                                        class="form-control @error('email') is-invalid @enderror"
                                        value="{{ old('email', $user->email) }}"
                                        data-initial="{{ $user->email }}"
                                        placeholder="{{ __('profile.placeholder_email') }}"
                                        required
                                        maxlength="255"
                                        autocomplete="email"
                                        aria-describedby="{{ ($pendingEmail || ($verificationRequired && ! $emailVerified)) ? 'profileEmailHint ' : '' }}profileEmailError"
                                        @if ($errors->has('email')) aria-invalid="true" @endif
                                    >
                                    @if ($pendingEmail)
                                        <p id="profileEmailHint" class="profile-field-note">{{ __('profile.email_change_pending', ['email' => $pendingEmail]) }}</p>
                                    @elseif ($verificationRequired && ! $emailVerified)
                                        <p id="profileEmailHint" class="profile-field-note">{{ __('profile.email_unverified_hint') }}</p>
                                    @endif
                                    <p id="profileEmailError" class="profile-field-error" data-error-for="email" role="alert">
                                        @error('email'){{ $message }}@enderror
                                    </p>
                                </div>

                                <button type="submit" class="billing-primary-btn profile-submit-btn profile-submit-btn--save" data-submit-btn disabled hidden>
                                    <span class="profile-submit-btn__state" data-state="idle">{{ __('profile.save_profile') }}</span>
                                    <span class="profile-submit-btn__state" data-state="loading" hidden>
                                        <i class="bi bi-arrow-repeat profile-submit-btn__spinner" aria-hidden="true"></i>
                                        {{ __('profile.saving') }}
                                    </span>
                                    <span class="profile-submit-btn__state" data-state="success" hidden>
                                        <i class="bi bi-check-lg" aria-hidden="true"></i>
                                        {{ __('profile.saved') }}
                                    </span>
                                </button>
                            </form>

                            @if ($pendingEmail || ($verificationRequired && ! $emailVerified))
                                <div class="profile-inline-actions">
                                    <form method="POST" action="{{ route('verification.resend') }}">
                                        @csrf
                                        <button type="submit" class="profile-text-btn">{{ __('profile.resend_verification') }}</button>
                                    </form>
                                    @if ($pendingEmail)
                                        <form method="POST" action="{{ route('profile.pending-email.destroy') }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="profile-text-btn">{{ __('profile.cancel_email_change') }}</button>
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </article>

                        <article class="profile-card profile-pane profile-card--password" id="password">
                            <div class="profile-card-head">
                                <h2>{{ $user->hasSetPassword() ? __('profile.change_password') : __('profile.set_password') }}</h2>
                                <p>{{ $user->hasSetPassword() ? __('profile.change_password_desc') : __('profile.set_password_desc') }}</p>
                            </div>
                            <form
                                method="POST"
                                action="{{ route('profile.password.update') }}"
                                class="profile-form"
                                data-password-form
                                data-form-kind="password"
                                novalidate
                            >
                                @csrf
                                @method('PUT')
                                @if ($user->hasSetPassword())
                                    <div class="profile-field" data-field="current_password">
                                        <label class="form-label" for="currentPassword">{{ __('profile.current_password') }}</label>
                                        <div class="profile-password-wrap">
                                            <input
                                                id="currentPassword"
                                                name="current_password"
                                                type="password"
                                                class="form-control profile-password-input @error('current_password') is-invalid @enderror"
                                                placeholder="{{ __('profile.placeholder_current_password') }}"
                                                autocomplete="current-password"
                                                @if ($errors->has('current_password')) aria-invalid="true" @endif
                                            >
                                            <button
                                                type="button"
                                                class="profile-password-toggle"
                                                data-password-toggle="currentPassword"
                                                aria-label="{{ __('ui.show_password') }}"
                                            >
                                                <i class="bi bi-eye" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                        <p class="profile-field-error" data-error-for="current_password" role="alert">
                                            @error('current_password'){{ $message }}@enderror
                                        </p>
                                    </div>
                                @endif
                                <div class="profile-field" data-field="password">
                                    <label class="form-label" for="newPassword">{{ __('profile.new_password') }}</label>
                                    <div class="profile-password-wrap">
                                        <input
                                            id="newPassword"
                                            name="password"
                                            type="password"
                                            class="form-control profile-password-input @error('password') is-invalid @enderror"
                                            placeholder="{{ __('profile.placeholder_new_password') }}"
                                            autocomplete="new-password"
                                            minlength="8"
                                            required
                                            @if ($errors->has('password')) aria-invalid="true" @endif
                                        >
                                        <button
                                            type="button"
                                            class="profile-password-toggle"
                                            data-password-toggle="newPassword"
                                            aria-label="{{ __('ui.show_password') }}"
                                        >
                                            <i class="bi bi-eye" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                    <div
                                        class="profile-password-strength"
                                        data-password-strength
                                        hidden
                                        data-label-weak="{{ __('profile.password_strength_weak') }}"
                                        data-label-fair="{{ __('profile.password_strength_fair') }}"
                                        data-label-strong="{{ __('profile.password_strength_strong') }}"
                                    >
                                        <div class="profile-password-strength__track" aria-hidden="true">
                                            <span></span><span></span><span></span>
                                        </div>
                                        <p class="profile-password-strength__label" data-strength-label></p>
                                    </div>
                                    <p class="profile-field-error" data-error-for="password" role="alert">
                                        @error('password'){{ $message }}@enderror
                                    </p>
                                </div>
                                <div class="profile-field" data-field="password_confirmation">
                                    <label class="form-label" for="newPasswordConfirmation">{{ __('profile.confirm_new_password') }}</label>
                                    <div class="profile-password-wrap">
                                        <input
                                            id="newPasswordConfirmation"
                                            name="password_confirmation"
                                            type="password"
                                            class="form-control profile-password-input @error('password_confirmation') is-invalid @enderror"
                                            placeholder="{{ __('profile.placeholder_confirm_password') }}"
                                            autocomplete="new-password"
                                            minlength="8"
                                            required
                                            @if ($errors->has('password_confirmation')) aria-invalid="true" @endif
                                        >
                                        <button
                                            type="button"
                                            class="profile-password-toggle"
                                            data-password-toggle="newPasswordConfirmation"
                                            aria-label="{{ __('ui.show_password') }}"
                                        >
                                            <i class="bi bi-eye" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                    <p class="profile-field-error" data-error-for="password_confirmation" role="alert">
                                        @error('password_confirmation'){{ $message }}@enderror
                                    </p>
                                </div>
                                <button type="submit" class="billing-primary-btn profile-submit-btn" data-submit-btn disabled hidden>
                                    <span class="profile-submit-btn__state" data-state="idle">{{ $user->hasSetPassword() ? __('profile.update_password') : __('profile.set_password') }}</span>
                                    <span class="profile-submit-btn__state" data-state="loading" hidden>
                                        <i class="bi bi-arrow-repeat profile-submit-btn__spinner" aria-hidden="true"></i>
                                        {{ __('profile.saving') }}
                                    </span>
                                    <span class="profile-submit-btn__state" data-state="success" hidden>
                                        <i class="bi bi-check-lg" aria-hidden="true"></i>
                                        {{ __('profile.saved') }}
                                    </span>
                                </button>
                            </form>
                        </article>

                        <article class="profile-card profile-pane profile-card-wide" id="appearance-preferences">
                            <div class="profile-card-head">
                                <h2>{{ __('profile.appearance') }}</h2>
                                <p>{{ __('profile.appearance_desc') }}</p>
                            </div>
                            <div class="profile-choice-grid profile-choice-grid--pair" data-theme-group role="radiogroup" aria-label="{{ __('profile.appearance') }}">
                                @foreach ($themeModes as $mode)
                                    <button
                                        type="button"
                                        class="profile-choice{{ $mode['id'] === $currentTheme ? ' is-selected' : '' }}"
                                        data-theme-choice="{{ $mode['id'] }}"
                                        role="radio"
                                        aria-checked="{{ $mode['id'] === $currentTheme ? 'true' : 'false' }}"
                                    >
                                        <i class="bi {{ $mode['icon'] }}" aria-hidden="true"></i>
                                        <span>{{ __('profile.'.$mode['label_key']) }}</span>
                                    </button>
                                @endforeach
                            </div>
                            <p class="profile-field-error" data-theme-error role="alert"></p>

                            @if (! $isAdmin)
                                <div class="profile-weekly-goal" data-weekly-goal>
                                    <label class="form-label" for="weeklyPracticeDaysGoal">{{ __('profile.weekly_practice_goal') }}</label>
                                    <p class="profile-field-hint">{{ __('profile.weekly_practice_goal_desc') }}</p>
                                    <select
                                        id="weeklyPracticeDaysGoal"
                                        class="form-select"
                                        data-weekly-goal-select
                                    >
                                        <option value="" @selected(($weeklyPracticeDaysGoal ?? null) === null)>
                                            {{ __('profile.weekly_practice_goal_none') }}
                                        </option>
                                        @for ($n = 1; $n <= 7; $n++)
                                            <option value="{{ $n }}" @selected(($weeklyPracticeDaysGoal ?? null) === $n)>
                                                {{ __('profile.weekly_practice_goal_option', ['n' => $n]) }}
                                            </option>
                                        @endfor
                                    </select>
                                    <p class="profile-field-error" data-weekly-goal-error role="alert"></p>
                                </div>
                            @endif
                        </article>

                        <article class="profile-card profile-pane profile-card-wide" id="sign-in-methods">
                            <div class="profile-card-head">
                                <h2>{{ __('profile.sign_in_methods') }}</h2>
                                <p>{{ __('profile.account_security_desc') }}</p>
                            </div>
                            @if ($errors->first('google'))
                                <p class="profile-field-error" role="alert">{{ $errors->first('google') }}</p>
                            @endif
                            <ul class="profile-method-list">
                                <li class="profile-method">
                                    <i class="bi bi-envelope" aria-hidden="true"></i>
                                    <span>{{ $user->hasSetPassword() ? __('profile.sign_in_email_password') : __('profile.sign_in_email_only') }}</span>
                                </li>
                                <li class="profile-method {{ $canLinkGoogle ? 'profile-method--action' : '' }}">
                                    <i class="bi bi-google" aria-hidden="true"></i>
                                    @if ($user->connectedWithGoogle())
                                        <span>{{ __('profile.connected_with_google', ['email' => $user->email]) }}</span>
                                    @elseif ($canLinkGoogle)
                                        <span>Google</span>
                                        <a class="billing-secondary-btn profile-mini-btn profile-link-google" href="{{ route('auth.google.redirect') }}">
                                            {{ __('profile.link_google') }}
                                        </a>
                                    @else
                                        <span>{{ __('profile.link_google_verify_first') }}</span>
                                    @endif
                                </li>
                            </ul>
                        </article>

                        @unless ($isAdmin)
                            <article class="profile-card profile-pane profile-card-wide profile-danger" id="delete-account">
                                <div class="profile-danger-item">
                                    <div class="profile-danger-item__copy">
                                        <strong>{{ __('profile.delete_account') }}</strong>
                                        <p>{{ __('profile.delete_account_desc') }}</p>
                                    </div>
                                    <button
                                        type="button"
                                        class="profile-danger-btn profile-danger-btn--delete"
                                        data-open-delete-dialog
                                    >
                                        {{ __('profile.delete_account') }}
                                    </button>
                                </div>
                            </article>
                        @endunless
                    </div>
                </section>
            </div>
        </div>
    </section>

    @unless ($isAdmin)
        <dialog
            class="profile-dialog"
            data-delete-dialog
            data-user-email="{{ $user->email }}"
            aria-labelledby="deleteAccountTitle"
        >
            <div class="profile-dialog__panel" data-delete-step="1">
                <h2 id="deleteAccountTitle">{{ __('profile.delete_account_confirm_title') }}</h2>
                <p>{{ __('profile.delete_account_confirm_step1') }}</p>
                <div class="profile-dialog__actions">
                    <button type="button" class="profile-danger-btn" data-close-delete-dialog>
                        {{ __('profile.delete_cancel') }}
                    </button>
                    <button type="button" class="profile-danger-btn profile-danger-btn--delete" data-delete-step-next>
                        {{ __('profile.delete_continue') }}
                    </button>
                </div>
            </div>

            <form
                method="POST"
                action="{{ route('profile.destroy') }}"
                class="profile-dialog__panel"
                data-delete-form
                data-delete-step="2"
                hidden
            >
                @csrf
                @method('DELETE')
                <h2>{{ __('profile.delete_account_confirm_title') }}</h2>
                <p>{{ __('profile.delete_account_confirm_body') }}</p>
                <div class="profile-field" data-field="confirmation">
                    <label class="form-label" for="deleteConfirmation">{{ __('profile.delete_confirm_label') }}</label>
                    <input
                        id="deleteConfirmation"
                        name="confirmation"
                        type="text"
                        class="form-control"
                        placeholder="{{ __('profile.placeholder_delete') }}"
                        autocomplete="off"
                        required
                        data-delete-confirm-input
                        aria-describedby="deleteConfirmError"
                        @if ($errors->has('confirmation')) aria-invalid="true" @endif
                    >
                    <p id="deleteConfirmError" class="profile-field-error" data-error-for="confirmation" role="alert">
                        @error('confirmation'){{ $message }}@enderror
                    </p>
                </div>
                <div class="profile-dialog__actions">
                    <button type="button" class="profile-danger-btn" data-delete-step-back>
                        {{ __('profile.delete_back') }}
                    </button>
                    <button type="submit" class="profile-danger-btn profile-danger-btn--delete" data-delete-submit disabled>
                        {{ __('profile.delete_confirm_submit') }}
                    </button>
                </div>
            </form>
        </dialog>
    @endunless

@endsection

@push('page-scripts')
    <script>
        (function () {
            function bootProfilePage() {
                if (document.documentElement.dataset.profilePageBooted === '1') return;
                if (!document.querySelector('[data-profile-form], [data-password-form], [data-profile-toast]')) return;
                document.documentElement.dataset.profilePageBooted = '1';

            const avatarImg = document.querySelector('[data-profile-avatar-img]');
            const avatarFallback = document.querySelector('[data-profile-avatar-fallback]');
            if (avatarImg && avatarFallback) {
                avatarImg.addEventListener('error', function () {
                    avatarImg.hidden = true;
                    avatarFallback.hidden = false;
                }, { once: true });
            }
            window.addEventListener('mutqin:profile-avatar-updated', function (event) {
                const nextUrl = event?.detail?.avatar_url;
                const initials = event?.detail?.initials;
                if (!avatarImg || !avatarFallback) return;
                if (nextUrl) {
                    avatarImg.hidden = false;
                    avatarFallback.hidden = true;
                    avatarImg.src = nextUrl;
                } else {
                    avatarImg.hidden = true;
                    avatarFallback.hidden = false;
                    if (initials) avatarFallback.textContent = initials;
                }
            });

            const toastEl = document.querySelector('[data-profile-toast]');
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            const messages = {
                weeklyGoalSaved: @json(__('profile.weekly_practice_goal_saved')),
                weeklyGoalError: @json(__('profile.weekly_practice_goal_error')),
                nameRequired: @json(__('profile.name_required')),
                nameMax: @json(__('profile.name_max')),
                emailRequired: @json(__('profile.email_required')),
                emailInvalid: @json(__('profile.email_invalid')),
                passwordRequired: @json(__('profile.new_password_required')),
                passwordMin: @json(__('profile.password_min')),
                mismatch: @json(__('profile.passwords_dont_match')),
                currentRequired: @json(__('profile.current_password_required')),
                deleteConfirm: @json(__('profile.delete_confirm_required')),
                preferenceSaved: @json(__('profile.preference_saved')),
                preferenceError: @json(__('profile.preference_error')),
            };

            function showToast(message, kind) {
                if (!message) return;
                if (typeof window.mutqinPushToast === 'function') {
                    window.mutqinPushToast(message, kind || 'success');
                    return;
                }
                if (!toastEl) return;
                toastEl.textContent = message;
                toastEl.hidden = false;
                toastEl.classList.add('is-visible');
                window.clearTimeout(showToast._timer);
                showToast._timer = window.setTimeout(function () {
                    toastEl.classList.remove('is-visible');
                    window.setTimeout(function () {
                        if (!toastEl.classList.contains('is-visible')) toastEl.hidden = true;
                    }, 220);
                }, 3200);
            }

            function setButtonState(button, state) {
                if (!button) return;
                button.querySelectorAll('[data-state]').forEach(function (node) {
                    node.hidden = node.getAttribute('data-state') !== state;
                });
                button.classList.toggle('is-loading', state === 'loading');
                button.classList.toggle('is-success', state === 'success');
                if (state === 'loading' || state === 'success') button.hidden = false;
                if (state === 'loading') button.setAttribute('aria-busy', 'true');
                else button.removeAttribute('aria-busy');
            }

            function setFieldError(form, name, message) {
                const field = form.querySelector('[data-field="' + name + '"]');
                if (!field) return;
                const input = field.querySelector('input');
                const error = field.querySelector('[data-error-for="' + name + '"]');
                if (input) {
                    input.classList.toggle('is-invalid', !!message);
                    input.setAttribute('aria-invalid', message ? 'true' : 'false');
                }
                if (error) error.textContent = message || '';
            }

            function clearErrors(form) {
                form.querySelectorAll('[data-field]').forEach(function (field) {
                    const name = field.getAttribute('data-field');
                    if (name) setFieldError(form, name, '');
                });
            }

            function wireSubmitButton(form, isDirtyFn, validateFn) {
                const button = form.querySelector('[data-submit-btn]');
                if (!button) return;

                function syncDirty() {
                    if (button.classList.contains('is-loading') || button.classList.contains('is-success')) return;
                    const dirty = !!isDirtyFn();
                    button.disabled = !dirty;
                    button.hidden = !dirty;
                }

                form.querySelectorAll('input').forEach(function (input) {
                    input.addEventListener('input', syncDirty);
                    input.addEventListener('change', syncDirty);
                });

                form.addEventListener('submit', function (event) {
                    if (form.dataset.submitting === '1') {
                        event.preventDefault();
                        return;
                    }
                    if (!isDirtyFn()) {
                        event.preventDefault();
                        syncDirty();
                        return;
                    }
                    if (validateFn && !validateFn()) {
                        event.preventDefault();
                        setButtonState(button, 'idle');
                        button.disabled = false;
                        return;
                    }
                    form.dataset.submitting = '1';
                    button.disabled = true;
                    setButtonState(button, 'loading');
                });

                syncDirty();
            }

            function flashSuccess(kind, message) {
                const form = document.querySelector('[data-form-kind="' + kind + '"]');
                const button = form ? form.querySelector('[data-submit-btn]') : null;
                showToast(message);
                if (!button) return;
                button.disabled = true;
                setButtonState(button, 'success');
                window.setTimeout(function () {
                    setButtonState(button, 'idle');
                    if (kind === 'password') {
                        form.reset();
                        const strength = form.querySelector('[data-password-strength]');
                        if (strength) {
                            strength.hidden = true;
                            strength.removeAttribute('data-level');
                        }
                    }
                    form.querySelector('input')?.dispatchEvent(new Event('input', { bubbles: true }));
                }, 1800);
            }

            const profileForm = document.querySelector('[data-profile-form]');
            if (profileForm) {
                const nameInput = profileForm.querySelector('#profileName');
                const emailInput = profileForm.querySelector('#profileEmail');

                function profileDirty() {
                    const name = (nameInput?.value || '').trim();
                    const email = (emailInput?.value || '').trim();
                    const initialName = (nameInput?.getAttribute('data-initial') || '').trim();
                    const initialEmail = (emailInput?.getAttribute('data-initial') || '').trim();
                    return name !== initialName || email.toLowerCase() !== initialEmail.toLowerCase();
                }

                function validateProfile() {
                    clearErrors(profileForm);
                    let valid = true;
                    const name = (nameInput?.value || '').trim();
                    const email = (emailInput?.value || '').trim();
                    if (!name) {
                        setFieldError(profileForm, 'name', messages.nameRequired);
                        valid = false;
                    } else if (name.length > 255) {
                        setFieldError(profileForm, 'name', messages.nameMax);
                        valid = false;
                    }
                    if (!email) {
                        setFieldError(profileForm, 'email', messages.emailRequired);
                        valid = false;
                    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                        setFieldError(profileForm, 'email', messages.emailInvalid);
                        valid = false;
                    }
                    return valid;
                }

                wireSubmitButton(profileForm, profileDirty, validateProfile);
            }

            const passwordForm = document.querySelector('[data-password-form]');
            if (passwordForm) {
                const newInput = passwordForm.querySelector('#newPassword');
                const confirmInput = passwordForm.querySelector('#newPasswordConfirmation');
                const currentInput = passwordForm.querySelector('#currentPassword');
                const strengthRoot = passwordForm.querySelector('[data-password-strength]');
                const strengthLabel = strengthRoot ? strengthRoot.querySelector('[data-strength-label]') : null;

                function scorePassword(value) {
                    let score = 0;
                    if (value.length >= 8) score += 1;
                    if (value.length >= 12) score += 1;
                    if (/[a-z]/.test(value) && /[A-Z]/.test(value)) score += 1;
                    if (/\d/.test(value)) score += 1;
                    if (/[^A-Za-z0-9]/.test(value)) score += 1;
                    if (score <= 2) return 'weak';
                    if (score <= 4) return 'fair';
                    return 'strong';
                }

                function updateStrength() {
                    if (!strengthRoot || !strengthLabel || !newInput) return;
                    const value = newInput.value || '';
                    if (!value) {
                        strengthRoot.hidden = true;
                        strengthRoot.removeAttribute('data-level');
                        strengthLabel.textContent = '';
                        return;
                    }
                    const level = scorePassword(value);
                    strengthRoot.hidden = false;
                    strengthRoot.setAttribute('data-level', level);
                    strengthLabel.textContent = strengthRoot.getAttribute('data-label-' + level) || level;
                }

                function passwordDirty() {
                    return !!(
                        (currentInput && currentInput.value.trim())
                        || (newInput && newInput.value)
                        || (confirmInput && confirmInput.value)
                    );
                }

                function validatePassword() {
                    clearErrors(passwordForm);
                    let valid = true;
                    if (currentInput && !currentInput.value.trim()) {
                        setFieldError(passwordForm, 'current_password', messages.currentRequired);
                        valid = false;
                    }
                    const password = newInput ? newInput.value : '';
                    const confirm = confirmInput ? confirmInput.value : '';
                    if (!password) {
                        setFieldError(passwordForm, 'password', messages.passwordRequired);
                        valid = false;
                    } else if (password.length < 8) {
                        setFieldError(passwordForm, 'password', messages.passwordMin);
                        valid = false;
                    }
                    if (!confirm) {
                        setFieldError(passwordForm, 'password_confirmation', messages.passwordRequired);
                        valid = false;
                    } else if (password && confirm !== password) {
                        setFieldError(passwordForm, 'password_confirmation', messages.mismatch);
                        valid = false;
                    }
                    return valid;
                }

                if (newInput) {
                    newInput.addEventListener('input', function () {
                        updateStrength();
                        if (confirmInput && confirmInput.value) {
                            setFieldError(
                                passwordForm,
                                'password_confirmation',
                                confirmInput.value === newInput.value ? '' : messages.mismatch
                            );
                        }
                    });
                }
                if (confirmInput) {
                    confirmInput.addEventListener('input', function () {
                        if (!newInput) return;
                        setFieldError(
                            passwordForm,
                            'password_confirmation',
                            !confirmInput.value || confirmInput.value === newInput.value ? '' : messages.mismatch
                        );
                    });
                }

                wireSubmitButton(passwordForm, passwordDirty, validatePassword);
                updateStrength();
            }

            const deleteDialog = document.querySelector('[data-delete-dialog]');
            const openDelete = document.querySelector('[data-open-delete-dialog]');
            const closeDeleteButtons = document.querySelectorAll('[data-close-delete-dialog]');
            const deleteStepNext = document.querySelector('[data-delete-step-next]');
            const deleteStepBack = document.querySelector('[data-delete-step-back]');
            const deleteStep1 = document.querySelector('[data-delete-step="1"]');
            const deleteStep2 = document.querySelector('[data-delete-step="2"]');
            const deleteConfirmInput = document.querySelector('[data-delete-confirm-input]');
            const deleteSubmit = document.querySelector('[data-delete-submit]');
            const deleteForm = document.querySelector('[data-delete-form]');
            const deleteUserEmail = (deleteDialog?.getAttribute('data-user-email') || '').trim().toLowerCase();

            function isDeleteConfirmationValid(value) {
                const trimmed = (value || '').trim();
                if (!trimmed) return false;
                if (trimmed === 'DELETE') return true;
                return deleteUserEmail !== '' && trimmed.toLowerCase() === deleteUserEmail;
            }

            function setDeleteStep(step) {
                if (deleteStep1) deleteStep1.hidden = step !== 1;
                if (deleteStep2) deleteStep2.hidden = step !== 2;
                if (step === 2) {
                    syncDeleteConfirm();
                    deleteConfirmInput?.focus();
                }
            }

            function resetDeleteDialog() {
                if (deleteConfirmInput) deleteConfirmInput.value = '';
                const error = deleteForm?.querySelector('[data-error-for="confirmation"]');
                if (error) error.textContent = '';
                setDeleteStep(1);
                syncDeleteConfirm();
            }

            function syncDeleteConfirm() {
                if (!deleteConfirmInput || !deleteSubmit) return;
                deleteSubmit.disabled = !isDeleteConfirmationValid(deleteConfirmInput.value);
            }

            if (openDelete && deleteDialog) {
                openDelete.addEventListener('click', function () {
                    resetDeleteDialog();
                    if (typeof deleteDialog.showModal === 'function') {
                        deleteDialog.showModal();
                    }
                });
            }
            closeDeleteButtons.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    deleteDialog?.close();
                    resetDeleteDialog();
                });
            });
            if (deleteStepNext) {
                deleteStepNext.addEventListener('click', function () {
                    setDeleteStep(2);
                });
            }
            if (deleteStepBack) {
                deleteStepBack.addEventListener('click', function () {
                    setDeleteStep(1);
                });
            }
            if (deleteConfirmInput) {
                deleteConfirmInput.addEventListener('input', syncDeleteConfirm);
            }
            if (deleteForm && deleteConfirmInput) {
                deleteForm.addEventListener('submit', function (event) {
                    if (deleteForm.dataset.submitting === '1') {
                        event.preventDefault();
                        return;
                    }
                    if (!isDeleteConfirmationValid(deleteConfirmInput.value)) {
                        event.preventDefault();
                        const error = deleteForm.querySelector('[data-error-for="confirmation"]');
                        if (error) error.textContent = messages.deleteConfirm;
                        syncDeleteConfirm();
                        return;
                    }
                    deleteForm.dataset.submitting = '1';
                    if (deleteSubmit) deleteSubmit.disabled = true;
                });
            }
            if (deleteDialog) {
                deleteDialog.addEventListener('close', resetDeleteDialog);
                const confirmationError = deleteForm?.querySelector('[data-error-for="confirmation"]');
                if (confirmationError && confirmationError.textContent.trim()) {
                    setDeleteStep(2);
                    if (typeof deleteDialog.showModal === 'function') {
                        deleteDialog.showModal();
                    }
                }
            }

            function jsonHeaders() {
                return {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
                };
            }

            function markChoice(group, attr, value, pressedAttr) {
                group.querySelectorAll('[' + attr + ']').forEach(function (btn) {
                    const selected = btn.getAttribute(attr) === value;
                    btn.setAttribute(pressedAttr, selected ? 'true' : 'false');
                    btn.classList.toggle('is-selected', selected);
                    if (selected) btn.setAttribute('aria-current', 'true');
                    else btn.removeAttribute('aria-current');
                });
            }

            const localeGroup = document.querySelector('[data-locale-group]');
            const localeError = document.querySelector('[data-locale-error]');
            if (localeGroup) {
                localeGroup.querySelectorAll('[data-locale-choice]').forEach(function (btn) {
                    btn.addEventListener('click', async function () {
                        const locale = btn.getAttribute('data-locale-choice');
                        if (!locale || localeGroup.dataset.saving === '1') return;
                        localeGroup.dataset.saving = '1';
                        localeGroup.querySelectorAll('button').forEach(function (node) { node.disabled = true; });
                        try {
                            const response = await fetch(@json(route('api.profile.locale')), {
                                method: 'PATCH',
                                headers: jsonHeaders(),
                                credentials: 'same-origin',
                                body: JSON.stringify({ locale: locale }),
                            });
                            if (!response.ok) throw new Error('locale');
                            markChoice(localeGroup, 'data-locale-choice', locale, 'aria-checked');
                            showToast(messages.preferenceSaved);
                            window.location.reload();
                        } catch (e) {
                            if (localeError) localeError.textContent = messages.preferenceError;
                            showToast(messages.preferenceError);
                            localeGroup.querySelectorAll('button').forEach(function (node) { node.disabled = false; });
                            localeGroup.dataset.saving = '0';
                        }
                    });
                });
            }

            const googleError = @json($errors->first('google'));
            if (googleError) showToast(googleError);

            const themeGroup = document.querySelector('[data-theme-group]');
            const themeError = document.querySelector('[data-theme-error]');
            if (themeGroup) {
                function syncThemeChoices(theme) {
                    markChoice(themeGroup, 'data-theme-choice', theme, 'aria-checked');
                }
                themeGroup.querySelectorAll('[data-theme-choice]').forEach(function (btn) {
                    btn.addEventListener('click', async function () {
                        const theme = btn.getAttribute('data-theme-choice');
                        if (!theme || themeGroup.dataset.saving === '1') return;
                        themeGroup.dataset.saving = '1';
                        try {
                            if (typeof window.mutqinSetTheme === 'function') {
                                window.mutqinSetTheme(theme);
                            } else {
                                throw new Error('theme');
                            }
                            syncThemeChoices(theme);
                            if (themeError) themeError.textContent = '';
                            showToast(messages.preferenceSaved);
                        } catch (e) {
                            if (themeError) themeError.textContent = messages.preferenceError;
                            showToast(messages.preferenceError);
                        } finally {
                            themeGroup.dataset.saving = '0';
                        }
                    });
                });
                window.addEventListener('mutqin:theme-change', function (event) {
                    const next = event?.detail?.theme;
                    if (next) syncThemeChoices(next);
                });
            }

            const weeklyGoalSelect = document.querySelector('[data-weekly-goal-select]');
            const weeklyGoalError = document.querySelector('[data-weekly-goal-error]');
            if (weeklyGoalSelect) {
                weeklyGoalSelect.addEventListener('change', async function () {
                    if (weeklyGoalSelect.dataset.saving === '1') return;
                    weeklyGoalSelect.dataset.saving = '1';
                    weeklyGoalSelect.disabled = true;
                    const raw = weeklyGoalSelect.value;
                    const payload = {
                        weekly_practice_days_goal: raw === '' ? null : Number(raw),
                    };
                    try {
                        const response = await fetch(@json(route('api.achievements.settings')), {
                            method: 'PATCH',
                            headers: jsonHeaders(),
                            credentials: 'same-origin',
                            body: JSON.stringify(payload),
                        });
                        if (!response.ok) throw new Error('weekly-goal');
                        if (weeklyGoalError) weeklyGoalError.textContent = '';
                        showToast(messages.weeklyGoalSaved);
                    } catch (e) {
                        if (weeklyGoalError) weeklyGoalError.textContent = messages.weeklyGoalError;
                        showToast(messages.weeklyGoalError);
                    } finally {
                        weeklyGoalSelect.disabled = false;
                        weeklyGoalSelect.dataset.saving = '0';
                    }
                });
            }

            if (toastEl) {
                const profileFlash = toastEl.getAttribute('data-flash-profile');
                const passwordFlash = toastEl.getAttribute('data-flash-password');
                const savedSuccess = @json(__('profile.saved_success'));
                if (profileFlash) {
                    if (profileFlash === savedSuccess) {
                        flashSuccess('profile', profileFlash);
                    } else {
                        showToast(profileFlash);
                    }
                }
                if (passwordFlash) flashSuccess('password', passwordFlash);
            }
            }

            if (document.documentElement.dataset.mutqinAppMounted === '1') {
                bootProfilePage();
            } else {
                window.addEventListener('mutqin:app-mounted', bootProfilePage, { once: true });
                window.setTimeout(bootProfilePage, 4000);
            }
        })();
    </script>
@endpush
