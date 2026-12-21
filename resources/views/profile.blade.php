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
            background: color-mix(in srgb, var(--surface, #f6f7f6) 97%, #fff) !important;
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
        .profile-page {
            --accent: var(--success, #2d6a4f);
            --accent-strong: var(--success-strong, #245a42);
            --accent-light: var(--success-soft, rgba(45, 106, 79, 0.14));
            --text-on-accent: #fff;
        }
        html[data-theme="dark"] .profile-page { --text-on-accent: #10241a; }
        .profile-page .profile-stage { width: min(100%, 46rem); }
        .profile-page .profile-avatar--initials,
        .profile-page .mutqin-profile-avatar__initials { background: var(--accent) !important; color: var(--text-on-accent) !important; }
        .profile-page .profile-role-line { margin: 0.15rem 0 0; color: var(--text-muted); font-size: 0.82rem; }
        .profile-page .profile-role-switch { display: flex; flex-wrap: wrap; gap: 0.5rem; margin-top: 0.75rem; }
        .profile-page .profile-role-switch .profile-mini-btn { width: auto; }
        @media (max-width: 991.98px) {
            .profile-page .profile-role-switch { flex-direction: column; }
            .profile-page .profile-role-switch .profile-mini-btn { width: 100%; }
        }
        .profile-tabs { display: flex; gap: 0.25rem; overflow-x: auto; border-bottom: 1px solid var(--border); }
        .profile-tab { appearance: none; background: transparent; border: 0; border-bottom: 2px solid transparent; color: var(--text-muted); font: inherit; font-size: 0.92rem; font-weight: 650; padding: 0.7rem 0.85rem; cursor: pointer; white-space: nowrap; }
        .profile-tab.is-selected, .profile-tab[aria-selected="true"] { color: var(--accent-strong); border-bottom-color: var(--accent); }
        .profile-tab:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
        .profile-page .profile-panel[hidden] { display: none !important; }
        .profile-achievements-compact__row, .profile-security-row { display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
        .profile-achievements-compact h2, .profile-security-row h2 { margin: 0; font-size: 1rem; }
        .profile-achievements-compact p, .profile-security-row p { margin: 0.2rem 0 0; color: var(--text-muted); font-size: 0.86rem; }
        .profile-plan-summary span { display: block; color: var(--text-muted); font-size: 0.75rem; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; }
        .profile-plan-summary strong { display: block; margin-top: 0.2rem; font-size: 1.25rem; }
        .profile-plan-summary p { margin: 0.2rem 0 0; }
        .profile-plan-summary__note { color: var(--text-muted); font-size: 0.86rem; }
        .profile-usage { display: grid; gap: 0.75rem; margin-top: 1rem; }
        .profile-usage__meta { display: flex; justify-content: space-between; gap: 1rem; font-size: 0.9rem; }
        .profile-usage__track { height: 6px; border-radius: 999px; background: color-mix(in srgb, var(--border) 70%, transparent); overflow: hidden; margin-top: 0.35rem; }
        .profile-usage__track span { display: block; height: 100%; background: var(--accent); }
        .profile-feature-list { margin: 0.8rem 0 0; padding: 0; list-style: none; display: grid; gap: 0.35rem; }
        .profile-feature-list li { font-size: 0.9rem; }
        .profile-page .profile-subscription-actions { display: flex !important; flex-wrap: wrap; gap: 0.5rem; margin-top: 1rem; grid-template-columns: none !important; }
        .profile-page .profile-subscription-actions .profile-action-btn,
        .profile-page .profile-subscription-actions form { width: auto !important; grid-column: auto !important; }
        .profile-page .billing-primary-btn { background: var(--accent); border-color: var(--accent); color: var(--text-on-accent); }
        .profile-page .profile-choice.is-selected { background: var(--accent); border-color: var(--accent); color: var(--text-on-accent); }
        @media (max-width: 640px) {
            .profile-achievements-compact__row, .profile-security-row { align-items: flex-start; flex-direction: column; }
        }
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
        @if (\App\Support\TeacherBeta::enforced() && $user->isTeacher())
            <form method="POST" action="{{ route('teacher.onboarding.update') }}" class="mb-3">
                @csrf
                <input type="hidden" name="action" value="restart">
                <button class="btn btn-outline-secondary btn-sm">{{ __('ui.beta_restart_guidance') }}</button>
            </form>
        @endif
        @include('partials.individual-account-body')
    </section>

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
                const cookieToken = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
                const xsrf = cookieToken ? decodeURIComponent(cookieToken[1]) : '';
                return {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : (csrf ? { 'X-CSRF-TOKEN': csrf } : {})),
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

            const tabButtons = Array.prototype.slice.call(document.querySelectorAll('[data-profile-tab]'));
            const tabPanels = Array.prototype.slice.call(document.querySelectorAll('[data-profile-panel]'));
            const tabAliases = {
                general: 'general',
                subscription: 'subscription',
                preferences: 'preferences',
                security: 'security',
                password: 'security',
                'sign-in-methods': 'security',
                'delete-account': 'security',
                'appearance-preferences': 'preferences',
                'personal-details': 'general',
                'profile-photo': 'general',
            };
            function showProfileTab(id) {
                const next = tabAliases[id] || 'general';
                tabButtons.forEach(function (button) {
                    const selected = button.getAttribute('data-profile-tab') === next;
                    button.setAttribute('aria-selected', selected ? 'true' : 'false');
                    button.tabIndex = selected ? 0 : -1;
                    button.classList.toggle('is-selected', selected);
                });
                tabPanels.forEach(function (panel) {
                    panel.hidden = panel.getAttribute('data-profile-panel') !== next;
                });
            }
            tabButtons.forEach(function (button, index) {
                button.addEventListener('click', function () {
                    const id = button.getAttribute('data-profile-tab');
                    showProfileTab(id);
                    if (window.history && window.history.replaceState) {
                        window.history.replaceState(null, '', '#' + id);
                    }
                });
                button.addEventListener('keydown', function (event) {
                    if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') return;
                    event.preventDefault();
                    const delta = event.key === 'ArrowRight' ? 1 : -1;
                    const next = tabButtons[(index + delta + tabButtons.length) % tabButtons.length];
                    next.focus();
                    next.click();
                });
            });
            const initialHash = (window.location.hash || '').replace('#', '');
            showProfileTab(tabAliases[initialHash] || 'general');

            if (new URLSearchParams(window.location.search).get('billing_portal') === '1') {
                showProfileTab('subscription');
                if (typeof window.refreshEntitlements === 'function') {
                    window.refreshEntitlements();
                }
                const cleanUrl = window.location.pathname + (window.location.hash || '#subscription');
                window.history.replaceState({}, '', cleanUrl);
            }

            const passwordDialog = document.querySelector('[data-password-dialog]');
            const openPassword = document.querySelector('[data-open-password-dialog]');
            if (openPassword && passwordDialog) {
                openPassword.addEventListener('click', function () {
                    if (typeof passwordDialog.showModal === 'function') passwordDialog.showModal();
                });
            }
            document.querySelectorAll('[data-close-password-dialog]').forEach(function (button) {
                button.addEventListener('click', function () {
                    passwordDialog?.close();
                });
            });
            if (passwordDialog) {
                const hasPasswordError = Array.prototype.some.call(passwordDialog.querySelectorAll('.profile-field-error'), function (node) {
                    return node.textContent.trim() !== '';
                });
                if (hasPasswordError) {
                    showProfileTab('security');
                    if (typeof passwordDialog.showModal === 'function') passwordDialog.showModal();
                }
            }

            const localeSelect = document.querySelector('[data-profile-locale]');
            if (localeSelect) {
                localeSelect.addEventListener('change', async function () {
                    const locale = localeSelect.value;
                    localeSelect.disabled = true;
                    try {
                        const response = await fetch(@json(route('api.profile.locale')), {
                            method: 'PATCH',
                            headers: jsonHeaders(),
                            credentials: 'same-origin',
                            body: JSON.stringify({ locale: locale }),
                        });
                        if (!response.ok) throw new Error('locale');
                        showToast(messages.preferenceSaved);
                        window.location.reload();
                    } catch (e) {
                        if (localeError) localeError.textContent = messages.preferenceError;
                        showToast(messages.preferenceError);
                        localeSelect.disabled = false;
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
