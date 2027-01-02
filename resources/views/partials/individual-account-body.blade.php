<div class="profile-stage">
    <h1 class="profile-page-title">{{ __('ui.profile') }}</h1>
    <div class="profile-hero-card">
        <div class="profile-hero-copy">
            <div class="profile-hero-identity">
                @if ($avatarUrl)
                    <img
                        class="profile-avatar"
                        src="{{ $avatarUrl }}"
                        alt="{{ $user->name }}"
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
                    @if (! \App\Support\TeacherBeta::enforced() && ! empty($accountRoleLabels))
                        <p class="profile-role-line">{{ implode(' · ', $accountRoleLabels) }}</p>
                    @endif
                    <a class="profile-hero-photo-link" href="{{ $isAdmin ? '#profile-photo' : $profilePhotoSettingsUrl }}">
                        <i class="bi bi-camera" aria-hidden="true"></i>{{ __('profile.avatar_edit_link') }}
                    </a>
                </div>
            </div>
            @if ($canOpenTeacherPlatform || (! \App\Support\TeacherBeta::enforced() && ($canOpenStudentPlatform || $canOpenParentPlatform)))
                <div class="profile-role-switch">
                    @if (! \App\Support\TeacherBeta::enforced() && $canOpenStudentPlatform)
                        <a class="billing-secondary-btn profile-mini-btn" href="{{ route('dashboard') }}" aria-label="{{ __('profile.open_student_platform') }}" title="{{ __('profile.open_student_platform') }}">@if($user->isStudent())<i class="bi bi-arrow-left" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('profile.open_student_platform') }}</span></a>
                    @endif
                    @if ($canOpenTeacherPlatform)
                        <a class="billing-secondary-btn profile-mini-btn" href="{{ route('teacher.dashboard') }}" aria-label="{{ __('profile.open_teacher_platform') }}" title="{{ __('profile.open_teacher_platform') }}">@if($user->isStudent())<i class="bi bi-arrow-up-right" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('profile.open_teacher_platform') }}</span></a>
                    @endif
                    @if (! \App\Support\TeacherBeta::enforced() && $canOpenParentPlatform)
                        <a class="billing-secondary-btn profile-mini-btn" href="{{ route('parent.dashboard') }}" aria-label="{{ __('profile.open_parent_platform') }}" title="{{ __('profile.open_parent_platform') }}">@if($user->isStudent())<i class="bi bi-arrow-up-right" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('profile.open_parent_platform') }}</span></a>
                    @endif
                </div>
            @endif
        </div>
    </div>

    @if (session('billing_status'))
        <div class="billing-alert billing-alert-success billing-confirmation-card" role="status">
            <strong>{{ __('billing.checkout_complete') }}</strong>
            <p>{{ session('billing_status') }}</p>
        </div>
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

    <div class="profile-tabs" role="tablist" aria-label="{{ __('profile.account_settings') }}">
        @foreach (['general' => 'tab_general', 'subscription' => 'tab_subscription', 'preferences' => 'tab_preferences', 'security' => 'tab_security'] as $tabId => $tabKey)
            <button
                type="button"
                class="profile-tab"
                role="tab"
                id="profile-tab-{{ $tabId }}"
                data-profile-tab="{{ $tabId }}"
                aria-controls="profile-panel-{{ $tabId }}"
                aria-selected="{{ $tabId === 'general' ? 'true' : 'false' }}"
                tabindex="{{ $tabId === 'general' ? '0' : '-1' }}"
            >{{ __('profile.'.$tabKey) }}</button>
        @endforeach
    </div>

    <div class="profile-layout">
        <section class="profile-account" aria-label="{{ __('profile.account_settings') }}">
            <div class="profile-grid">
                <div class="profile-panel" id="profile-panel-general" role="tabpanel" aria-labelledby="profile-tab-general" data-profile-panel="general">
                    @if ($isAdmin)
                        <article class="profile-card profile-pane profile-card--avatar" id="profile-photo">
                            <profile-avatar-settings :compact-actions="{{ $user->isStudent() ? 'true' : 'false' }}" display-name="{{ $user->name }}"></profile-avatar-settings>
                        </article>
                    @endif

                    <article class="profile-card profile-pane profile-card--details" data-profile-details id="personal-details">
                        <div class="profile-card-head">
                            <h2>{{ __('profile.personal_details') }}</h2>
                            <p>{{ __('profile.personal_details_desc') }}</p>
                        </div>
                        <form method="POST" action="{{ route('profile.update') }}" class="profile-form" data-profile-form data-form-kind="profile" novalidate>
                            @csrf
                            @method('PUT')
                            <div class="profile-field" data-field="name">
                                <label class="form-label" for="profileName">{{ __('profile.full_name') }}</label>
                                <input id="profileName" name="name" type="text" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $user->name) }}" data-initial="{{ $user->name }}" placeholder="{{ __('profile.placeholder_name') }}" required maxlength="255" autocomplete="name" aria-describedby="profileNameError" @if ($errors->has('name')) aria-invalid="true" @endif>
                                <p id="profileNameError" class="profile-field-error" data-error-for="name" role="alert">@error('name'){{ $message }}@enderror</p>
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
                                <input id="profileEmail" name="email" type="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $user->email) }}" data-initial="{{ $user->email }}" placeholder="{{ __('profile.placeholder_email') }}" required maxlength="255" autocomplete="email" aria-describedby="{{ ($pendingEmail || ($verificationRequired && ! $emailVerified)) ? 'profileEmailHint ' : '' }}profileEmailError" @if ($errors->has('email')) aria-invalid="true" @endif>
                                @if ($pendingEmail)
                                    <p id="profileEmailHint" class="profile-field-note">{{ __('profile.email_change_pending', ['email' => $pendingEmail]) }}</p>
                                @elseif ($verificationRequired && ! $emailVerified)
                                    <p id="profileEmailHint" class="profile-field-note">{{ __('profile.email_unverified_hint') }}</p>
                                @endif
                                <p id="profileEmailError" class="profile-field-error" data-error-for="email" role="alert">@error('email'){{ $message }}@enderror</p>
                            </div>
                            <button type="submit" class="billing-primary-btn profile-submit-btn profile-submit-btn--save" aria-label="{{ __('profile.save_changes') }}" title="{{ __('profile.save_changes') }}" data-submit-btn disabled hidden>
                                @if($user->isStudent())<i class="bi bi-check2 student-profile-save-icon" aria-hidden="true"></i>@endif<span class="profile-submit-btn__state student-profile-action-label" data-state="idle">{{ __('profile.save_changes') }}</span>
                                <span class="profile-submit-btn__state" data-state="loading" hidden><i class="bi bi-arrow-repeat profile-submit-btn__spinner" aria-hidden="true"></i>{{ __('profile.saving') }}</span>
                                <span class="profile-submit-btn__state" data-state="success" hidden><i class="bi bi-check-lg" aria-hidden="true"></i>{{ __('profile.saved') }}</span>
                            </button>
                        </form>
                        @if ($pendingEmail || ($verificationRequired && ! $emailVerified))
                            <div class="profile-inline-actions">
                                <form method="POST" action="{{ route('verification.resend') }}">
                                    @csrf
                                    <button type="submit" class="profile-text-btn" aria-label="{{ __('profile.resend_verification') }}" title="{{ __('profile.resend_verification') }}">@if($user->isStudent())<i class="bi bi-send" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('profile.resend_verification') }}</span></button>
                                </form>
                                @if ($pendingEmail)
                                    <form method="POST" action="{{ route('profile.pending-email.destroy') }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="profile-text-btn" aria-label="{{ __('profile.cancel_email_change') }}" title="{{ __('profile.cancel_email_change') }}">@if($user->isStudent())<i class="bi bi-x-lg" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('profile.cancel_email_change') }}</span></button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </article>

                </div>

                <div class="profile-panel" id="profile-panel-subscription" role="tabpanel" aria-labelledby="profile-tab-subscription" data-profile-panel="subscription" hidden>
                    <article class="profile-card profile-pane" id="subscription">
                        <div class="profile-card-head">
                            <h2>{{ __('profile.subscription') }}</h2>
                            <p>{{ $subscriptionSummary['is_super_admin'] ? __('profile.no_subscription_required') : __('profile.subscription_desc') }}</p>
                        </div>

                        @if ($subscriptionSummary['is_super_admin'])
                            <div class="profile-plan-summary">
                                <span>{{ __('profile.current_plan') }}</span>
                                <strong>{{ __('profile.role_super_admin') }}</strong>
                                <p>{{ __('profile.full_access_status') }}</p>
                                <p class="profile-plan-summary__note">{{ __('profile.super_admin_access') }}</p>
                            </div>
                            <ul class="profile-feature-list">
                                @foreach ($subscriptionSummary['unlocked_features'] as $feature)
                                    <li>{{ $feature }}</li>
                                @endforeach
                            </ul>
                        @else
                            <div class="profile-plan-summary">
                                <span>{{ __('profile.current_plan') }}</span>
                                <strong>{{ $subscriptionSummary['plan_label'] }}</strong>
                                @if (! empty($subscriptionSummary['effective_plan']) && ($subscriptionSummary['effective_plan'] ?? '') !== ($subscriptionSummary['purchased_plan'] ?? ''))
                                    <p>{{ __('profile.effective_access', ['plan' => $subscriptionSummary['effective_plan_label'], 'source' => $subscriptionSummary['access_source_label']]) }}</p>
                                @elseif (! empty($subscriptionSummary['access_source_label']) && $subscriptionSummary['access_source_label'] !== __('profile.current_plan') && $subscriptionSummary['access_source_label'] !== __('billing.access_source_plan'))
                                    <p>{{ $subscriptionSummary['access_source_label'] }}</p>
                                @endif
                                @if ($subscriptionSummary['show_price'])
                                    <p>{{ $subscriptionSummary['price_label'] }}@if ($subscriptionSummary['frequency_label'] !== '') · {{ $subscriptionSummary['frequency_label'] }}@endif</p>
                                    <p>{{ $subscriptionSummary['status_label'] }}</p>
                                @else
                                    <p>{{ __('profile.free_forever') }}</p>
                                @endif
                                @if ($subscriptionSummary['show_price'] && $subscriptionSummary['renewal_label'])
                                    <p class="profile-plan-summary__note">{{ $subscriptionSummary['renewal_label'] }}</p>
                                @endif
                                <p class="visually-hidden">{{ $subscriptionSummary['tier_label'] }}</p>
                            </div>
                        @endif

                        <div class="profile-usage">
                            @foreach ([
                                'ai_checks' => __('profile.usage_ai'),
                                'saved_sessions' => __('profile.usage_sessions'),
                                'ayah_search' => __('profile.usage_search'),
                            ] as $meterKey => $meterLabel)
                                @php $meter = $subscriptionSummary['meters'][$meterKey] ?? ['unlimited' => true, 'used' => 0, 'limit' => null, 'percent' => 0, 'daily' => false]; @endphp
                                <div class="profile-usage__row">
                                    <div class="profile-usage__meta">
                                        <span>{{ $meterLabel }}</span>
                                        <strong>
                                            @if (! empty($meter['loading']) || $meter['used'] === null)
                                                {{ __('profile.usage_loading') }}
                                            @elseif ($meter['unlimited'])
                                                {{ __('profile.usage_unlimited') }}
                                            @elseif ($meter['daily'])
                                                {{ __('profile.usage_per_day', ['used' => $meter['used'], 'limit' => $meter['limit']]) }}
                                            @else
                                                {{ __('profile.usage_capacity', ['used' => $meter['used'], 'limit' => $meter['limit']]) }}
                                            @endif
                                        </strong>
                                    </div>
                                    @unless ($meter['unlimited'])
                                        <div class="profile-usage__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $meter['percent'] }}">
                                            <span style="width: {{ $meter['percent'] }}%"></span>
                                        </div>
                                    @endunless
                                </div>
                            @endforeach
                            @unless ($subscriptionSummary['is_super_admin'])
                                <p class="profile-field-hint">{{ __('profile.ai_resets') }}</p>
                            @endunless
                        </div>

                        @if (! empty($subscriptionSummary['trial_label']))
                            <p class="profile-subscription-note">{{ $subscriptionSummary['trial_label'] }}</p>
                        @endif
                        @if (! empty($subscriptionSummary['charge_disclosure']))
                            <p class="profile-subscription-note">{{ $subscriptionSummary['charge_disclosure'] }}</p>
                        @endif

                        @unless ($subscriptionSummary['is_super_admin'])
                            @php
                                $unpaidInvoices = collect($billingInvoices)->filter(fn ($invoice) => ($invoice['status'] ?? '') === 'open');
                                $paidInvoices = collect($billingInvoices)->reject(fn ($invoice) => ($invoice['status'] ?? '') === 'open');
                            @endphp
                            @if ($unpaidInvoices->isNotEmpty())
                                <h3 class="profile-subscription-subhead">{{ __('profile.outstanding_invoices') }}</h3>
                                <p class="profile-subscription-note">{{ __('profile.outstanding_invoices_hint') }}</p>
                                @foreach ($unpaidInvoices as $invoice)
                                    <p class="profile-subscription-note">
                                        {{ $invoice['date'] }} · {{ $invoice['amount'] }} · {{ $invoice['status_label'] }}
                                        @if (! empty($invoice['pay_url']))
                                            <a href="{{ $invoice['pay_url'] }}" target="_blank" rel="noopener noreferrer" aria-label="{{ __('profile.pay_invoice') }}" title="{{ __('profile.pay_invoice') }}">@if($user->isStudent())<i class="bi bi-credit-card" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('profile.pay_invoice') }}</span></a>
                                        @endif
                                    </p>
                                @endforeach
                            @endif
                            @if ($paidInvoices->isNotEmpty())
                                <h3 class="profile-subscription-subhead">{{ __('profile.payment_history') }}</h3>
                                @foreach ($paidInvoices as $invoice)
                                    <p class="profile-subscription-note">
                                        {{ $invoice['date'] }} · {{ $invoice['amount'] }} · {{ $invoice['status_label'] }}
                                        @if ($invoice['receipt_url'])
                                            <a href="{{ $invoice['receipt_url'] }}" target="_blank" rel="noopener noreferrer" aria-label="{{ __('profile.view_receipt') }}" title="{{ __('profile.view_receipt') }}">@if($user->isStudent())<i class="bi bi-file-earmark-text" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('profile.view_receipt') }}</span></a>
                                        @endif
                                        @if ($invoice['invoice_url'])
                                            <a href="{{ $invoice['invoice_url'] }}" target="_blank" rel="noopener noreferrer" aria-label="{{ __('profile.download_invoice') }}" title="{{ __('profile.download_invoice') }}">@if($user->isStudent())<i class="bi bi-download" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('profile.download_invoice') }}</span></a>
                                        @endif
                                    </p>
                                @endforeach
                            @elseif ($unpaidInvoices->isEmpty())
                                <h3 class="profile-subscription-subhead">{{ __('profile.payment_history') }}</h3>
                                <p class="profile-subscription-note">{{ __('profile.no_payments') }}</p>
                            @endif
                            <div class="profile-subscription-actions">
                                @if (($subscriptionSummary['plan_action'] ?? null) === 'view_plans')
                                    <a class="billing-secondary-btn profile-action-btn" href="{{ route('pricing') }}" aria-label="{{ __('profile.view_plans') }}" title="{{ __('profile.view_plans') }}">@if($user->isStudent())<i class="bi bi-arrow-up-right" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('profile.view_plans') }}</span></a>
                                @endif
                                @if ($subscriptionSummary['can_manage'])
                                    <form method="POST" action="{{ route('billing.portal') }}">
                                        @csrf
                                        <button type="submit" class="billing-secondary-btn profile-action-btn" aria-label="{{ __('billing.manage_billing') }}" title="{{ __('billing.manage_billing') }}">@if($user->isStudent())<i class="bi bi-credit-card" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('billing.manage_billing') }}</span></button>
                                    </form>
                                @endif
                                @if ($subscriptionSummary['can_cancel'])
                                    <form method="POST" action="{{ route('billing.portal') }}">
                                        @csrf
                                        <button type="submit" class="billing-secondary-btn profile-action-btn" aria-label="{{ __('profile.cancel_subscription') }}" title="{{ __('profile.cancel_subscription') }}">@if($user->isStudent())<i class="bi bi-x-lg" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('profile.cancel_subscription') }}</span></button>
                                    </form>
                                @endif
                                @if (! empty($subscriptionSummary['refund']['eligible']))
                                    <a class="billing-secondary-btn profile-action-btn" href="{{ route('billing.refund') }}" aria-label="{{ __('billing.refund_request') }}" title="{{ __('billing.refund_request') }}">@if($user->isStudent())<i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('billing.refund_request') }}</span></a>
                                @endif
                            </div>
                        @endunless
                    </article>
                </div>

                <div class="profile-panel" id="profile-panel-preferences" role="tabpanel" aria-labelledby="profile-tab-preferences" data-profile-panel="preferences" hidden>
                    <article class="profile-card profile-pane profile-card-wide" id="appearance-preferences">
                        <div class="profile-card-head">
                            <h2>{{ __('profile.appearance') }}</h2>
                            <p>{{ __('profile.appearance_desc') }}</p>
                        </div>
                        <div class="profile-choice-grid profile-choice-grid--pair" data-theme-group role="radiogroup" aria-label="{{ __('profile.appearance') }}">
                            @foreach ($themeModes as $mode)
                                <button type="button" class="profile-choice{{ $mode['id'] === $currentTheme ? ' is-selected' : '' }}" data-theme-choice="{{ $mode['id'] }}" role="radio" aria-checked="{{ $mode['id'] === $currentTheme ? 'true' : 'false' }}">
                                    <i class="bi {{ $mode['icon'] }}" aria-hidden="true"></i>
                                    <span>{{ __('profile.'.$mode['label_key']) }}</span>
                                </button>
                            @endforeach
                        </div>
                        <p class="profile-field-error" data-theme-error role="alert"></p>

                        <div class="profile-weekly-goal" data-weekly-goal>
                            <label class="form-label" for="weeklyPracticeDaysGoal">{{ __('profile.weekly_practice_goal') }}</label>
                            <p class="profile-field-hint">{{ __('profile.weekly_practice_goal_desc') }}</p>
                            <select id="weeklyPracticeDaysGoal" class="form-select" data-weekly-goal-select>
                                <option value="" @selected(($weeklyPracticeDaysGoal ?? null) === null)>{{ __('profile.weekly_practice_goal_none') }}</option>
                                @for ($n = 1; $n <= 7; $n++)
                                    <option value="{{ $n }}" @selected(($weeklyPracticeDaysGoal ?? null) === $n)>{{ __('profile.weekly_practice_goal_option', ['n' => $n]) }}</option>
                                @endfor
                            </select>
                            <p class="profile-field-error" data-weekly-goal-error role="alert"></p>
                        </div>

                        <div class="profile-weekly-goal">
                            <label class="form-label" for="profileLocale">{{ __('profile.language') }}</label>
                            <p class="profile-field-hint">{{ __('profile.language_desc') }}</p>
                            <select id="profileLocale" class="form-select" data-profile-locale>
                                @foreach ($supportedLocales as $localeCode)
                                    <option value="{{ $localeCode }}" @selected(strtolower((string) ($user->locale ?: app()->getLocale())) === $localeCode)>{{ strtoupper($localeCode) }}</option>
                                @endforeach
                            </select>
                            <p class="profile-field-error" data-locale-error role="alert"></p>
                        </div>
                    </article>

                    @if ($offlineDownloadsEligible)
                        <article class="profile-card profile-pane" id="offline-downloads">
                            <individual-offline-downloads></individual-offline-downloads>
                        </article>
                    @endif
                </div>

                <div class="profile-panel" id="profile-panel-security" role="tabpanel" aria-labelledby="profile-tab-security" data-profile-panel="security" hidden>
                    <article class="profile-card profile-pane" id="password">
                        <div class="profile-security-row">
                            <div>
                                <h2>{{ $user->hasSetPassword() ? __('profile.change_password') : __('profile.set_password') }}</h2>
                                <p>{{ $user->hasSetPassword() ? __('profile.change_password_desc') : __('profile.set_password_desc') }}</p>
                            </div>
                            <button type="button" class="billing-secondary-btn profile-mini-btn" data-open-password-dialog aria-label="{{ $user->hasSetPassword() ? __('profile.change_password') : __('profile.set_password') }}" title="{{ $user->hasSetPassword() ? __('profile.change_password') : __('profile.set_password') }}">
                                @if($user->isStudent())<i class="bi bi-key" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ $user->hasSetPassword() ? __('profile.change_password') : __('profile.set_password') }}</span>
                            </button>
                        </div>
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
                                    <a class="billing-secondary-btn profile-mini-btn profile-link-google" href="{{ route('auth.google.redirect') }}" aria-label="{{ __('profile.link_google') }}" title="{{ __('profile.link_google') }}">@if($user->isStudent())<i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('profile.link_google') }}</span></a>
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
                                <button type="button" class="profile-danger-btn profile-danger-btn--delete" data-open-delete-dialog aria-label="{{ __('profile.delete_account') }}" title="{{ __('profile.delete_account') }}">@if($user->isStudent())<i class="bi bi-trash3" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('profile.delete_account') }}</span></button>
                            </div>
                        </article>
                    @endunless
                </div>
            </div>
        </section>
    </div>
</div>

<dialog class="profile-dialog" data-password-dialog aria-labelledby="passwordDialogTitle">
    <form method="POST" action="{{ route('profile.password.update') }}" class="profile-dialog__panel" data-password-form data-form-kind="password" novalidate>
        @csrf
        @method('PUT')
        <h2 id="passwordDialogTitle">{{ $user->hasSetPassword() ? __('profile.change_password') : __('profile.set_password') }}</h2>
        <p>{{ $user->hasSetPassword() ? __('profile.change_password_desc') : __('profile.set_password_desc') }}</p>
        @if ($user->hasSetPassword())
            <div class="profile-field" data-field="current_password">
                <label class="form-label" for="currentPassword">{{ __('profile.current_password') }}</label>
                <div class="profile-password-wrap">
                    <input id="currentPassword" name="current_password" type="password" class="form-control profile-password-input @error('current_password') is-invalid @enderror" placeholder="{{ __('profile.placeholder_current_password') }}" autocomplete="current-password" @if ($errors->has('current_password')) aria-invalid="true" @endif>
                    <button type="button" class="profile-password-toggle" data-password-toggle="currentPassword" aria-label="{{ __('ui.show_password') }}"><i class="bi bi-eye" aria-hidden="true"></i></button>
                </div>
                <p class="profile-field-error" data-error-for="current_password" role="alert">@error('current_password'){{ $message }}@enderror</p>
            </div>
        @endif
        <div class="profile-field" data-field="password">
            <label class="form-label" for="newPassword">{{ __('profile.new_password') }}</label>
            <div class="profile-password-wrap">
                <input id="newPassword" name="password" type="password" class="form-control profile-password-input @error('password') is-invalid @enderror" placeholder="{{ __('profile.placeholder_new_password') }}" autocomplete="new-password" minlength="8" required @if ($errors->has('password')) aria-invalid="true" @endif>
                <button type="button" class="profile-password-toggle" data-password-toggle="newPassword" aria-label="{{ __('ui.show_password') }}"><i class="bi bi-eye" aria-hidden="true"></i></button>
            </div>
            <div class="profile-password-strength" data-password-strength hidden data-label-weak="{{ __('profile.password_strength_weak') }}" data-label-fair="{{ __('profile.password_strength_fair') }}" data-label-strong="{{ __('profile.password_strength_strong') }}">
                <div class="profile-password-strength__track" aria-hidden="true"><span></span><span></span><span></span></div>
                <p class="profile-password-strength__label" data-strength-label></p>
            </div>
            <p class="profile-field-error" data-error-for="password" role="alert">@error('password'){{ $message }}@enderror</p>
        </div>
        <div class="profile-field" data-field="password_confirmation">
            <label class="form-label" for="newPasswordConfirmation">{{ __('profile.confirm_new_password') }}</label>
            <div class="profile-password-wrap">
                <input id="newPasswordConfirmation" name="password_confirmation" type="password" class="form-control profile-password-input @error('password_confirmation') is-invalid @enderror" placeholder="{{ __('profile.placeholder_confirm_password') }}" autocomplete="new-password" minlength="8" required @if ($errors->has('password_confirmation')) aria-invalid="true" @endif>
                <button type="button" class="profile-password-toggle" data-password-toggle="newPasswordConfirmation" aria-label="{{ __('ui.show_password') }}"><i class="bi bi-eye" aria-hidden="true"></i></button>
            </div>
            <p class="profile-field-error" data-error-for="password_confirmation" role="alert">@error('password_confirmation'){{ $message }}@enderror</p>
        </div>
        <div class="profile-dialog__actions">
            <button type="button" class="profile-danger-btn" data-close-password-dialog aria-label="{{ __('profile.close') }}" title="{{ __('profile.close') }}">@if($user->isStudent())<i class="bi bi-x-lg" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('profile.close') }}</span></button>
            <button type="submit" class="billing-primary-btn profile-submit-btn" aria-label="{{ __('profile.update_password') }}" title="{{ __('profile.update_password') }}" data-submit-btn disabled hidden>
                @if($user->isStudent())<i class="bi bi-check2 student-profile-save-icon" aria-hidden="true"></i>@endif
                <span class="profile-submit-btn__state" data-state="idle">{{ $user->hasSetPassword() ? __('profile.update_password') : __('profile.set_password') }}</span>
                <span class="profile-submit-btn__state" data-state="loading" hidden><i class="bi bi-arrow-repeat profile-submit-btn__spinner" aria-hidden="true"></i>{{ __('profile.saving') }}</span>
                <span class="profile-submit-btn__state" data-state="success" hidden><i class="bi bi-check-lg" aria-hidden="true"></i>{{ __('profile.saved') }}</span>
            </button>
        </div>
    </form>
</dialog>

@unless ($isAdmin)
    <dialog class="profile-dialog" data-delete-dialog data-user-email="{{ $user->email }}" aria-labelledby="deleteAccountTitle">
        <div class="profile-dialog__panel" data-delete-step="1">
            <h2 id="deleteAccountTitle">{{ __('profile.delete_account_confirm_title') }}</h2>
            <p>{{ __('profile.delete_account_confirm_step1') }}</p>
            <div class="profile-dialog__actions">
                <button type="button" class="profile-danger-btn" data-close-delete-dialog aria-label="{{ __('profile.delete_cancel') }}" title="{{ __('profile.delete_cancel') }}">@if($user->isStudent())<i class="bi bi-x-lg" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('profile.delete_cancel') }}</span></button>
                <button type="button" class="profile-danger-btn profile-danger-btn--delete" data-delete-step-next aria-label="{{ __('profile.delete_continue') }}" title="{{ __('profile.delete_continue') }}">@if($user->isStudent())<i class="bi bi-arrow-right" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('profile.delete_continue') }}</span></button>
            </div>
        </div>
        <form method="POST" action="{{ route('profile.destroy') }}" class="profile-dialog__panel" data-delete-form data-delete-step="2" hidden>
            @csrf
            @method('DELETE')
            <h2>{{ __('profile.delete_account_confirm_title') }}</h2>
            <p>{{ __('profile.delete_account_confirm_body') }}</p>
            <div class="profile-field" data-field="confirmation">
                <label class="form-label" for="deleteConfirmation">{{ __('profile.delete_confirm_label') }}</label>
                <input id="deleteConfirmation" name="confirmation" type="text" class="form-control" placeholder="{{ __('profile.placeholder_delete') }}" autocomplete="off" required data-delete-confirm-input aria-describedby="deleteConfirmError" @if ($errors->has('confirmation')) aria-invalid="true" @endif>
                <p id="deleteConfirmError" class="profile-field-error" data-error-for="confirmation" role="alert">@error('confirmation'){{ $message }}@enderror</p>
            </div>
            <div class="profile-dialog__actions">
                <button type="button" class="profile-danger-btn" data-delete-step-back aria-label="{{ __('profile.delete_back') }}" title="{{ __('profile.delete_back') }}">@if($user->isStudent())<i class="bi bi-arrow-left" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('profile.delete_back') }}</span></button>
                <button type="submit" class="profile-danger-btn profile-danger-btn--delete" data-delete-submit disabled aria-label="{{ __('profile.delete_confirm_submit') }}" title="{{ __('profile.delete_confirm_submit') }}">@if($user->isStudent())<i class="bi bi-trash3" aria-hidden="true"></i>@endif<span class="student-profile-action-label">{{ __('profile.delete_confirm_submit') }}</span></button>
            </div>
        </form>
    </dialog>
@endunless
