<?php

namespace App\Http\Controllers;

use App\Enums\AccountRole;
use App\Http\Requests\UpdateAiSessionSettingsRequest;
use App\Models\MemorisationProgress;
use App\Models\User;
use App\Models\UserAchievement;
use App\Services\Achievements\PracticePreferences;
use App\Services\Auth\AiAudioConsentService;
use App\Services\Auth\AiSessionSettingsService;
use App\Services\Auth\SuperAdminProvisioner;
use App\Services\Billing\BillingHistory;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\SubscriptionEntitlement;
use App\Services\Memorisation\LearningHistoryRetentionService;
use App\Support\AdminEmails;
use App\Support\Billing\SubscriptionAccess;
use App\Support\EmailVerification;
use App\Support\ParentFeatures;
use App\Support\TeacherBeta;
use App\Support\TeacherFeatures;
use App\Support\Theme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        app(SuperAdminProvisioner::class)->provisionExisting();
        $user = $request->user()->fresh() ?? $request->user();
        $user->loadMissing('accountRoles');

        // Keep Individual account management inside the workspace shell.
        if (! $user->isStudent() && ! $request->boolean('legacy') && ! TeacherBeta::enforced($request)) {
            $section = strtolower((string) $request->query('section', $request->query('tab', 'general')));
            if ($request->boolean('billing_portal')) {
                $section = 'subscription';
            }
            $aliases = [
                'profile' => 'general',
                'general' => 'general',
                'photo' => 'general',
                'personal-details' => 'general',
                'plan' => 'subscription',
                'billing' => 'subscription',
                'subscription' => 'subscription',
                'downloads' => 'preferences',
                'preferences' => 'preferences',
                'security' => 'security',
                'password' => 'security',
                'sign-in-methods' => 'security',
                'delete-account' => 'security',
            ];
            $normalized = $aliases[$section] ?? 'general';

            return redirect()->route('progress.dashboard', [
                'tab' => 'profile',
                'section' => $normalized,
            ]);
        }

        $isAdmin = $user->isAdmin();
        $planLabels = $this->planLabels();

        $memorisedAyahCount = (int) MemorisationProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['memorised', 'mastered'])
            ->count();

        $achievementUnlockedCount = (int) UserAchievement::query()
            ->where('user_id', $user->id)
            ->count();
        $recentAchievements = UserAchievement::query()
            ->where('user_id', $user->id)
            ->orderByDesc('unlocked_at')
            ->orderByDesc('id')
            ->limit(3)
            ->get(['achievement_id', 'unlocked_at']);

        $prefs = is_array($user->practice_preferences) ? $user->practice_preferences : [];
        $weeklyPracticeDaysGoal = isset($prefs['weekly_practice_days_goal'])
            ? (int) $prefs['weekly_practice_days_goal']
            : null;

        $allowances = app(SubscriptionEntitlement::class)->allowanceSnapshot($user);
        $entitlementSnapshot = app(EntitlementService::class)->snapshot($user);

        return view('profile', [
            'user' => $user,
            'isAdmin' => $isAdmin,
            'accountRoleLabels' => $this->accountRoleLabels($user),
            'canOpenStudentPlatform' => $user->isStudent(),
            'canOpenTeacherPlatform' => TeacherFeatures::enabled() && $user->isTeacher(),
            'canOpenParentPlatform' => ParentFeatures::enabled() && $user->isParent(),
            'offlineDownloadsEligible' => (bool) ($entitlementSnapshot['offline_audio_playback'] ?? false),
            'planLabels' => $planLabels,
            'subscriptionSummary' => $this->subscriptionSummary($user, $planLabels, $allowances, $entitlementSnapshot),
            'billingInvoices' => app(BillingHistory::class)->invoices($user),
            'verificationRequired' => EmailVerification::required(),
            'emailVerified' => $user->hasVerifiedEmail(),
            'supportedLocales' => ['en', 'ar', 'fr', 'id', 'tr', 'es', 'ur'],
            'themeModes' => Theme::modes(),
            'currentTheme' => Theme::toDataTheme($user->theme),
            'memorisedAyahCount' => $memorisedAyahCount,
            'recentAchievements' => $recentAchievements,
            'achievementUnlockedCount' => $achievementUnlockedCount,
            'weeklyPracticeDaysGoal' => $weeklyPracticeDaysGoal,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        return back()->with('profile_status', $this->saveAccount($request));
    }

    public function account(Request $request, PracticePreferences $preferences): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'name' => $user->name,
            'email' => $user->email,
            'pending_email' => $user->pending_email,
            'email_verified' => $user->hasVerifiedEmail(),
            'verification_required' => EmailVerification::required(),
            'has_password' => $user->hasSetPassword(),
            'locale' => $user->locale ?: app()->getLocale(),
            'theme' => Theme::normalizePreference($user->theme),
            'weekly_practice_days_goal' => $preferences->weeklyPracticeDaysGoal($user),
        ]);
    }

    public function updateAccount(Request $request, PracticePreferences $preferences): JsonResponse
    {
        $status = $this->saveAccount($request);

        return response()->json([
            'status' => $status,
            'account' => $this->account($request, $preferences)->getData(true),
        ]);
    }

    private function saveAccount(Request $request): string
    {
        $user = $request->user();

        $emailRules = [
            'required',
            'string',
            'email',
            'max:255',
            Rule::unique('users', 'email')->ignore($user->id),
            Rule::unique('users', 'pending_email')->ignore($user->id),
        ];
        if (! $user->hasPersistedAdminRole()) {
            $emailRules[] = Rule::notIn(AdminEmails::reserved());
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => $emailRules,
        ], [
            'name.required' => __('profile.name_required'),
            'name.max' => __('profile.name_max'),
            'email.required' => __('profile.email_required'),
            'email.email' => __('profile.email_invalid'),
            'email.unique' => __('profile.email_taken'),
            'email.not_in' => __('profile.email_reserved'),
        ]);

        $user->forceFill(['name' => $validated['name']])->save();

        return $this->applyEmailChange($user, $validated['email']);
    }

    public function destroyPendingEmail(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasPendingEmailChange()) {
            return back()->with('profile_status', __('profile.saved_success'));
        }

        $user->forceFill(['pending_email' => null])->save();

        return back()->with('profile_status', __('profile.email_change_cancelled'));
    }

    public function updateLocale(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in(['en', 'ar', 'fr', 'id', 'tr', 'es', 'ur'])],
        ]);

        $request->user()->forceFill([
            'locale' => $validated['locale'],
        ])->save();

        return response()->json([
            'locale' => $validated['locale'],
        ]);
    }

    public function updateTheme(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'theme' => ['required', 'string', Rule::in(Theme::acceptedInput())],
        ]);

        $theme = Theme::normalizePreference($validated['theme']);

        $request->user()->forceFill([
            'theme' => $theme,
        ])->save();

        if ($request->hasSession()) {
            $request->session()->put('mutqin_theme', $theme);
        }

        return response()->json([
            'theme' => $theme,
        ])
            ->cookie(Theme::COOKIE, $theme, 60 * 24 * 365, null, null, false, false, false, 'lax')
            ->cookie(Theme::CHOSEN_COOKIE, '1', 60 * 24 * 365, null, null, false, false, false, 'lax');
    }

    public function updateOnboarding(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->markOnboardingCompleted();

        return response()->json([
            'onboarding_completed_at' => $user->fresh()?->onboarding_completed_at?->toIso8601String(),
        ]);
    }

    public function showTheme(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'theme' => Theme::normalizePreference($user->theme),
        ]);
    }

    public function showAiAudioConsent(Request $request, AiAudioConsentService $consent): JsonResponse
    {
        return response()->json($consent->snapshot($request->user()));
    }

    public function updateAiAudioConsent(Request $request, AiAudioConsentService $consent): JsonResponse
    {
        $validated = $request->validate([
            'accepted' => ['required', 'boolean'],
        ]);

        return response()->json(
            $consent->record($request->user(), (bool) $validated['accepted'])
        );
    }

    public function showAiSessionSettings(Request $request, AiSessionSettingsService $settings): JsonResponse
    {
        return response()->json($settings->snapshot($request->user()));
    }

    public function updateAiSessionSettings(
        UpdateAiSessionSettingsRequest $request,
        AiSessionSettingsService $settings
    ): JsonResponse {
        return response()->json(
            $settings->update($request->user(), $request->settingsPatch())
        );
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $this->savePassword($request);

        return back()->with('password_status', __('profile.password_updated'));
    }

    public function updatePasswordApi(Request $request): JsonResponse
    {
        $this->savePassword($request);

        return response()->json(['status' => __('profile.password_updated')]);
    }

    private function savePassword(Request $request): void
    {
        $user = $request->user();
        $isChange = $user->hasSetPassword();

        $rules = [
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];

        if ($isChange) {
            $rules['current_password'] = ['required', 'current_password'];
        }

        $validated = $request->validate($rules, [
            'current_password.required' => __('profile.current_password_required'),
            'current_password.current_password' => __('profile.current_password_incorrect'),
            'password.required' => __('profile.new_password_required'),
            'password.min' => __('profile.password_min'),
            'password.confirmed' => __('profile.passwords_dont_match'),
        ]);

        $user->forceFill([
            'password' => $validated['password'],
            'password_set_at' => now(),
        ])->save();

    }

    /**
     * Never silently replace a verified mailbox. When verification is on, the
     * current address stays active until the new one is confirmed.
     */
    private function applyEmailChange(User $user, string $nextEmail): string
    {
        $nextEmail = strtolower(trim($nextEmail));
        $currentEmail = strtolower((string) $user->email);
        $pendingEmail = strtolower((string) ($user->pending_email ?? ''));

        if ($nextEmail === $currentEmail) {
            return __('profile.saved_success');
        }

        if ($pendingEmail !== '' && $nextEmail === $pendingEmail) {
            if (EmailVerification::required()) {
                $user->sendEmailVerificationNotification();
            }

            return __('profile.email_change_pending', ['email' => $user->pending_email]);
        }

        if (EmailVerification::required() && $user->email_verified_at !== null) {
            $user->forceFill(['pending_email' => $nextEmail])->save();
            $user->sendEmailVerificationNotification();

            return __('profile.email_change_pending', ['email' => $nextEmail]);
        }

        $user->forceFill([
            'email' => $nextEmail,
            'pending_email' => null,
            'email_verified_at' => null,
        ])->save();

        $user->revaluateAdminEligibility();

        if (EmailVerification::required()) {
            $user->sendEmailVerificationNotification();
        }

        return __('profile.saved_success');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasPersistedAdminRole()) {
            return back()->with('billing_error', __('profile.delete_admin_blocked'));
        }

        $confirmation = trim((string) $request->input('confirmation', ''));
        $emailMatches = strcasecmp($confirmation, (string) $user->email) === 0;
        $phraseMatches = $confirmation === 'DELETE';

        if ($confirmation === '' || (! $emailMatches && ! $phraseMatches)) {
            return back()
                ->withErrors(['confirmation' => __('profile.delete_confirm_required')])
                ->withInput();
        }

        Auth::logout();

        app(LearningHistoryRetentionService::class)->deleteUserAccount($user);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', __('profile.account_deleted'));
    }

    private function planLabels(): array
    {
        return [
            'free' => __('profile.free_access'),
            'premium_monthly' => __('profile.plan_premium_monthly'),
            'premium_yearly' => __('profile.plan_premium_yearly'),
            'premium_lifetime' => __('profile.plan_premium_lifetime'),
            'premium_plus_monthly' => __('profile.plan_premium_plus_monthly'),
            'premium_plus_yearly' => __('profile.plan_premium_plus_yearly'),
            'premium_plus_lifetime' => __('profile.plan_premium_plus_lifetime'),
            'legacy_premium_monthly' => __('profile.plan_premium_plus_monthly'),
            'legacy_premium_yearly' => __('profile.plan_premium_plus_yearly'),
            'pro_monthly' => __('profile.plan_premium_plus_monthly'),
            'pro_yearly' => __('profile.plan_premium_plus_yearly'),
            'pro_lifetime' => __('profile.plan_premium_plus_lifetime'),
        ];
    }

    /**
     * @param  array<string, string>  $planLabels
     * @return array{
     *     plan_label: string,
     *     status_label: string,
     *     tier_label: string,
     *     renewal_label: string,
     *     trial_label: string|null,
     *     price_label: string,
     *     frequency_label: string,
     *     cancellation_label: string|null,
     *     charge_disclosure: string|null,
     *     can_manage: bool,
     *     can_upgrade: bool,
     *     can_cancel: bool,
     *     is_super_admin: bool,
     *     plan_action: string|null,
     *     show_price: bool,
     *     usage: array{ai_checks: string, saved_sessions: string, ayah_search: string},
     *     meters: array<string, array<string, mixed>>,
     *     unlocked_features: list<string>
     * }
     */
    private function subscriptionSummary(User $user, array $planLabels, array $allowances = [], array $entitlementSnapshot = []): array
    {
        $usage = [
            'ai_checks' => $this->usageLine($allowances['ai_assessment'] ?? [], false),
            'saved_sessions' => $this->usageLine($allowances['saved_sessions'] ?? [], true),
            'ayah_search' => $this->usageLine($allowances['find_ayah'] ?? [], false),
        ];
        $meters = [
            'ai_checks' => $this->usageMeter($allowances['ai_assessment'] ?? [], false),
            'saved_sessions' => $this->usageMeter($allowances['saved_sessions'] ?? [], true),
            'ayah_search' => $this->usageMeter($allowances['find_ayah'] ?? [], false),
        ];

        if (app(EntitlementService::class)->overridesSubscription($user)) {
            $unlimited = [
                'ai_checks' => __('profile.usage_unlimited'),
                'saved_sessions' => __('profile.usage_unlimited'),
                'ayah_search' => __('profile.usage_unlimited'),
            ];

            return [
                'plan_label' => __('profile.super_admin_access'),
                'status_label' => __('profile.full_access_status'),
                'tier_label' => __('profile.role_super_admin'),
                'renewal_label' => __('profile.no_subscription_required'),
                'trial_label' => null,
                'price_label' => __('profile.full_access_status'),
                'frequency_label' => '',
                'cancellation_label' => null,
                'charge_disclosure' => null,
                'can_manage' => false,
                'can_upgrade' => false,
                'can_cancel' => false,
                'refund' => ['eligible' => false],
                'is_super_admin' => true,
                'plan_action' => null,
                'show_price' => false,
                'usage' => $unlimited,
                'meters' => [
                    'ai_checks' => $this->unlimitedMeter(),
                    'saved_sessions' => $this->unlimitedMeter(),
                    'ayah_search' => $this->unlimitedMeter(),
                ],
                'unlocked_features' => $this->unlockedFeatureLines($entitlementSnapshot),
            ];
        }

        $paid = $user->hasPaidAccess();
        $planKey = strtolower((string) ($user->subscription_plan ?: 'free'));
        $planLabel = $paid
            ? ($planLabels[$planKey] ?? $planLabels['free'])
            : $planLabels['free'];

        $status = strtolower((string) ($user->subscription_status ?: 'free'));
        if (! $paid && ! in_array($status, ['canceled', 'incomplete', 'past_due', 'unpaid'], true)) {
            $status = 'free';
        }
        $statusKey = 'profile.status_'.$status;
        $statusLabel = __($statusKey);
        if ($statusLabel === $statusKey) {
            $statusLabel = $paid ? __('profile.status_active') : __('profile.status_free');
        }

        $tier = $user->billingSubscriptionTier();
        $tierLabel = __("profile.tier_{$tier}");
        if ($tierLabel === "profile.tier_{$tier}") {
            $tierLabel = __('profile.tier_free');
        }

        $renewalLabel = __('profile.renewal_free_never');
        $trialLabel = null;
        $cancellationLabel = null;
        $plan = is_array(config('billing.plans.'.$planKey)) ? config('billing.plans.'.$planKey) : [];
        $periodEnd = $user->subscription_current_period_ends_at;
        $trialEnd = $user->subscription_trial_ends_at;
        $periodDate = $periodEnd
            ? $periodEnd->timezone(config('app.timezone'))->format('j M Y')
            : null;

        $chargeDisclosure = null;
        if ($trialEnd && $status === 'trialing') {
            $exactEnd = $trialEnd->timezone(config('app.timezone'))->format('j M Y, H:i T');
            $trialLabel = __('profile.trial_ends', ['date' => $exactEnd]);
            $renewalLabel = $trialLabel;
            $chargeDisclosure = __('billing.trial_renewal_disclosure', [
                'date' => $exactEnd,
                'amount' => isset($plan['audited_unit_amount'])
                    ? config('billing.currency_symbol', '£').number_format(((int) $plan['audited_unit_amount']) / 100, 2, '.', '')
                    : (string) ($plan['display_amount'] ?? ''),
                'interval' => ($plan['interval'] ?? '') === 'year'
                    ? __('billing.per_year_word')
                    : __('billing.per_month_word'),
            ]);
        } elseif (SubscriptionAccess::cancellationScheduled($user) && ($user->subscription_cancel_at || $periodEnd)) {
            $cancelDate = ($user->subscription_cancel_at ?? $periodEnd)?->timezone(config('app.timezone'))->format('j M Y');
            $cancellationLabel = __('profile.cancels_on', ['date' => $cancelDate]);
            $renewalLabel = $cancellationLabel;
        } elseif ($paid && str_contains($planKey, 'lifetime')) {
            $renewalLabel = __('profile.renewal_lifetime');
        } elseif ($periodEnd && $paid) {
            $renewalLabel = __('profile.renewal_on', ['date' => $periodDate]);
        } elseif ($paid) {
            $renewalLabel = __('profile.renewal_not_scheduled');
        }

        if (! SubscriptionAccess::cancellationScheduled($user) && $user->subscription_scheduled_plan && $user->subscription_scheduled_at) {
            $scheduledKey = strtolower((string) $user->subscription_scheduled_plan);
            $renewalLabel = __('profile.downgrades_on', [
                'plan' => $planLabels[$scheduledKey] ?? $scheduledKey,
                'date' => $user->subscription_scheduled_at->timezone(config('app.timezone'))->format('j M Y, H:i T'),
            ]);
        }

        $verified = $user->hasVerifiedEmail();
        $interval = (string) ($plan['interval'] ?? 'month');
        $frequencyLabel = match ($interval) {
            'year' => __('profile.yearly'),
            'lifetime' => __('profile.lifetime'),
            default => __('profile.monthly'),
        };
        if (! $paid) {
            $planLabel = __('profile.plan_free');
            $priceLabel = __('profile.free_forever');
            $frequencyLabel = '';
            $renewalLabel = __('profile.free_forever');
            $statusLabel = __('profile.free_forever');
        } elseif (isset($plan['audited_unit_amount'])) {
            $priceLabel = config('billing.currency_symbol', '£').number_format(((int) $plan['audited_unit_amount']) / 100, 2, '.', '').$this->priceSuffix($interval);
        } elseif (filled($plan['display_amount'] ?? null)) {
            $priceLabel = config('billing.currency_symbol', '£').$plan['display_amount'].$this->priceSuffix($interval);
        } else {
            $priceLabel = __('profile.billed_in_stripe');
        }

        $canManage = $verified && $user->hasBillableStripeCustomer();
        $billing = app(\App\Services\Billing\BillingSummaryPresenter::class)->present($user);
        $planLabel = (string) ($billing['purchased_plan_label'] ?? $planLabel);
        $statusLabel = (string) ($billing['status_label'] ?? $statusLabel);
        $renewalLabel = (string) ($billing['renewal_label'] ?? $renewalLabel);
        $priceLabel = (string) ($billing['price_label'] ?? $priceLabel);
        $frequencyLabel = (string) ($billing['interval_label'] ?? $frequencyLabel);
        if (! empty($billing['trial']['active']) && ! empty($billing['trial']['ends_at'])) {
            $trialLabel = (string) $billing['renewal_label'];
        }

        return [
            'plan_label' => $planLabel,
            'effective_plan_label' => (string) ($billing['effective_plan_label'] ?? $planLabel),
            'access_source_label' => (string) ($billing['access_source_label'] ?? ''),
            'purchased_plan' => (string) ($billing['purchased_plan'] ?? 'free'),
            'effective_plan' => (string) ($billing['effective_plan'] ?? 'free'),
            'status_label' => $statusLabel,
            'tier_label' => $tierLabel,
            'renewal_label' => $renewalLabel,
            'trial_label' => $trialLabel,
            'price_label' => $priceLabel,
            'frequency_label' => $frequencyLabel,
            'cancellation_label' => $cancellationLabel,
            'charge_disclosure' => $chargeDisclosure,
            'can_manage' => $canManage,
            'can_upgrade' => $verified && (! $paid || $tier !== 'pro'),
            'can_cancel' => $canManage
                && $paid
                && ! SubscriptionAccess::cancellationScheduled($user)
                && ! str_contains($planKey, 'lifetime'),
            'refund' => app(\App\Services\Billing\BillingRefundService::class)->preview($user),
            'is_super_admin' => false,
            'plan_action' => $verified && ! $paid
                ? 'view_plans'
                : (($verified && $tier !== 'pro') ? 'change_plan' : null),
            'show_price' => $paid,
            'usage' => $usage,
            'meters' => $meters,
            'unlocked_features' => [],
        ];
    }

    /**
     * @return list<string>
     */
    private function accountRoleLabels(User $user): array
    {
        $labels = [];
        $primary = $user->account_role;

        if ($primary === null || $primary === AccountRole::Individual) {
            $labels[] = __('profile.role_individual');
        }

        if ($user->isStudent()) {
            $labels[] = __('profile.role_student');
        }

        if ($user->isTeacher()) {
            $labels[] = __('profile.role_teacher');
        }

        if ($user->isParent()) {
            $labels[] = __('profile.role_parent');
        }

        if ($user->isSuperAdmin()) {
            $labels[] = __('profile.role_super_admin');
        }

        return array_values(array_unique($labels));
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return list<string>
     */
    private function unlockedFeatureLines(array $snapshot): array
    {
        $features = is_array($snapshot['features'] ?? null) ? $snapshot['features'] : [];
        $lines = [
            __('profile.all_features_unlocked'),
            __('profile.no_subscription_required'),
        ];

        $memorisation = (string) ($features['memorisation'] ?? '');
        if ($memorisation !== '') {
            $lines[] = __('profile.feature_memorisation_all');
        }

        $analytics = (string) ($features['analytics'] ?? '');
        if ($analytics !== '') {
            $lines[] = __('profile.feature_analytics_all');
        }

        if (($features['word_by_word'] ?? false) === true) {
            $lines[] = __('profile.feature_word_by_word');
        }

        if (($features['offline_audio'] ?? false) === true || ($snapshot['offline_audio_playback'] ?? false) === true) {
            $lines[] = __('profile.feature_offline_audio');
        }

        return $lines;
    }

    /**
     * @return array{unlimited: bool, used: int, limit: int|null, percent: int, daily: bool}
     */
    private function unlimitedMeter(): array
    {
        return [
            'unlimited' => true,
            'used' => 0,
            'limit' => null,
            'percent' => 0,
            'daily' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $meter
     * @return array{unlimited: bool, used: int, limit: int|null, percent: int, daily: bool}
     */
    private function usageMeter(array $meter, bool $capacity): array
    {
        if ($meter === []) {
            return [
                'unlimited' => false,
                'used' => null,
                'limit' => null,
                'percent' => 0,
                'daily' => ! $capacity,
                'loading' => true,
            ];
        }

        $limit = array_key_exists('limit', $meter) ? $meter['limit'] : null;
        $unlimited = $limit === null || ($meter['unlimited'] ?? false) === true;
        $used = (int) ($meter['used'] ?? 0);
        $percent = ! $unlimited && is_numeric($limit) && (int) $limit > 0
            ? min(100, (int) round(($used / (int) $limit) * 100))
            : 0;

        return [
            'unlimited' => $unlimited,
            'used' => $used,
            'limit' => $unlimited ? null : (int) $limit,
            'percent' => $percent,
            'daily' => ! $capacity,
        ];
    }

    /**
     * @param  array<string, mixed>  $meter
     */
    private function usageLine(array $meter, bool $capacity): string
    {
        if ($meter === []) {
            return '';
        }

        if (($meter['unlimited'] ?? false) === true || ($meter['limit'] ?? null) === null) {
            return __('profile.usage_unlimited');
        }

        if ($capacity) {
            return __('profile.usage_capacity', [
                'used' => (int) ($meter['used'] ?? 0),
                'limit' => (int) $meter['limit'],
            ]);
        }

        return __('profile.usage_remaining', [
            'remaining' => (int) ($meter['remaining'] ?? 0),
            'limit' => (int) $meter['limit'],
        ]);
    }

    private function priceSuffix(string $interval): string
    {
        return match ($interval) {
            'year' => __('profile.per_year'),
            'lifetime' => __('profile.once'),
            default => __('profile.per_month'),
        };
    }
}
