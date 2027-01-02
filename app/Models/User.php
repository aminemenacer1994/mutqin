<?php

namespace App\Models;

use App\Enums\AccountRole;
use App\Enums\PlatformContext;
use App\Enums\PlatformRole;
use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use App\Services\Billing\EntitlementService;
use App\Services\Profile\ProfileAvatarService;
use App\Support\AdminEmails;
use App\Support\Billing\SubscriptionAccess;
use App\Support\EmailVerification;
use App\Support\TeacherBeta;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * Default attribute values for brand-new accounts.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'theme' => 'light',
    ];

    /**
     * Free unique login/billing keys so a soft-deleted mailbox can register again.
     */
    public function releaseUniqueIdentifiers(): void
    {
        if (str_contains((string) $this->email, '@deleted.invalid')) {
            return;
        }

        if (filled($this->avatar_upload_path)) {
            app(ProfileAvatarService::class)->deleteStoredUpload($this);
        }

        $this->forceFill([
            'name' => 'Deleted user',
            'email' => sprintf('deleted+%d-%s@deleted.invalid', $this->id, Str::lower(Str::random(10))),
            'pending_email' => null,
            'google_id' => null,
            'avatar' => null,
            'avatar_upload_path' => null,
            'avatar_preset_key' => null,
            'stripe_customer_id' => null,
            'stripe_subscription_id' => null,
            'remember_token' => null,
            'is_admin' => false,
        ])->saveQuietly();
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'pending_email',
        'google_id',
        'avatar',
        'avatar_upload_path',
        'avatar_preset_key',
        'password',
        'password_set_at',
        'stripe_customer_id',
        'stripe_subscription_id',
        'stripe_price_id',
        'subscription_tier',
        'subscription_plan',
        'subscription_scheduled_plan',
        'subscription_scheduled_at',
        'subscription_status',
        'subscription_cancel_at_period_end',
        'subscription_cancel_at',
        'subscription_collection_paused',
        'subscription_grace_ends_at',
        'subscription_has_payment_method',
        'subscription_payment_action_required',
        'subscription_trial_ends_at',
        'subscription_trial_started_at',
        'premium_plus_trial_used_at',
        'subscription_current_period_starts_at',
        'premium_ai_allowance_started_at',
        'subscription_current_period_ends_at',
        'subscription_state_at',
        'locale',
        'theme',
        'onboarding_completed_at',
        'preferred_platform',
        'connection_onboarding',
        'teacher_onboarding',
        'ai_audio_consent_status',
        'ai_audio_consent_version',
        'ai_audio_consent_at',
        'ai_session_settings',
        'practice_preferences',
        'widget_preferences',
        'teacher_suggestion_defaults',
        'ai_recite_lifetime_limit',
        'ai_recite_bonus_checks',
        'complimentary_pro_until',
        'admin_complimentary_tier',
        'admin_complimentary_until',
        'referral_free_months_granted',
        'marketing_unsubscribed_at',
        'signup_utm_source',
        'signup_utm_medium',
        'signup_utm_campaign',
        'signup_referral_code',
        'referral_code',
        'referred_by_user_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'last_active_at',
        'password',
        'remember_token',
        'marketing_unsubscribed_at',
        'signup_utm_source',
        'signup_utm_medium',
        'signup_utm_campaign',
        'signup_referral_code',
        'referral_code',
        'referred_by_user_id',
        'complimentary_pro_until',
        'admin_complimentary_tier',
        'admin_complimentary_until',
        'referral_free_months_granted',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'password_set_at' => 'datetime',
            'is_admin' => 'boolean',
            'last_login_at' => 'datetime',
            'last_active_at' => 'datetime',
            'onboarding_completed_at' => 'datetime',
            'preferred_platform' => PlatformContext::class,
            'connection_onboarding' => 'array',
            'teacher_onboarding' => 'array',
            'subscription_cancel_at_period_end' => 'boolean',
            'subscription_cancel_at' => 'datetime',
            'subscription_collection_paused' => 'boolean',
            'subscription_grace_ends_at' => 'datetime',
            'subscription_has_payment_method' => 'boolean',
            'subscription_payment_action_required' => 'boolean',
            'subscription_trial_ends_at' => 'datetime',
            'subscription_trial_started_at' => 'datetime',
            'premium_plus_trial_used_at' => 'datetime',
            'subscription_scheduled_at' => 'datetime',
            'subscription_current_period_starts_at' => 'datetime',
            'premium_ai_allowance_started_at' => 'datetime',
            'subscription_current_period_ends_at' => 'datetime',
            'subscription_state_at' => 'integer',
            'ai_audio_consent_at' => 'datetime',
            'ai_session_settings' => 'array',
            'practice_preferences' => 'array',
            'widget_preferences' => 'array',
            'teacher_suggestion_defaults' => 'array',
            'parent_notice_preferences' => 'array',
            'ai_recite_lifetime_limit' => 'integer',
            'ai_recite_bonus_checks' => 'integer',
            'complimentary_pro_until' => 'datetime',
            'admin_complimentary_until' => 'datetime',
            'referral_free_months_granted' => 'integer',
            'marketing_unsubscribed_at' => 'datetime',
            'account_role' => AccountRole::class,
        ];
    }

    public function achievements(): HasMany
    {
        return $this->hasMany(UserAchievement::class);
    }

    public function billingRecords(): HasMany
    {
        return $this->hasMany(BillingRecord::class, 'owner_user_id');
    }

    public function accessGrants(): HasMany
    {
        return $this->hasMany(AccessGrant::class, 'owner_user_id');
    }

    public function revisionReminders(): HasMany
    {
        return $this->hasMany(RevisionReminder::class);
    }

    public function referralsGiven(): HasMany
    {
        return $this->hasMany(Referral::class, 'referrer_user_id');
    }

    public function referralReceived(): HasOne
    {
        return $this->hasOne(Referral::class, 'referred_user_id');
    }

    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by_user_id');
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function groupMemberships(): HasMany
    {
        return $this->hasMany(GroupMembership::class);
    }

    public function organisationMemberships(): HasMany
    {
        return $this->hasMany(OrganisationMembership::class);
    }

    public function accountRoles(): HasMany
    {
        return $this->hasMany(UserAccountRole::class);
    }

    public function parentStudentLinks(): HasMany
    {
        return $this->hasMany(ParentStudentLink::class, 'parent_user_id');
    }

    public function studentParentLinks(): HasMany
    {
        return $this->hasMany(ParentStudentLink::class, 'student_user_id');
    }

    public function linkedChildren(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'parent_student_links', 'parent_user_id', 'student_user_id')
            ->withPivot(['status', 'relationship', 'permissions', 'approved_at', 'revoked_at'])
            ->withTimestamps();
    }

    public function linkedGuardians(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'parent_student_links', 'student_user_id', 'parent_user_id')
            ->withPivot(['status', 'relationship', 'permissions', 'approved_at', 'revoked_at'])
            ->withTimestamps();
    }

    public function hasAccountRole(AccountRole $role): bool
    {
        if ($this->account_role === $role) {
            return true;
        }

        if ($this->relationLoaded('accountRoles')) {
            return $this->accountRoles->contains(
                static fn (UserAccountRole $row): bool => $row->role === $role,
            );
        }

        return $this->accountRoles()->where('role', $role->value)->exists();
    }

    public function isTeacher(): bool
    {
        return $this->hasAccountRole(AccountRole::Teacher);
    }

    public function isStudent(): bool
    {
        return $this->hasAccountRole(AccountRole::Student);
    }

    public function isParent(): bool
    {
        return $this->hasAccountRole(AccountRole::Parent);
    }

    /**
     * @return array{role: ?string, completed: list<string>, skipped: list<string>, finished: bool}
     */
    public function connectionOnboardingState(): array
    {
        $state = is_array($this->connection_onboarding) ? $this->connection_onboarding : [];

        return [
            'role' => isset($state['role']) && is_string($state['role']) ? $state['role'] : null,
            'completed' => array_values(array_filter(
                is_array($state['completed'] ?? null) ? $state['completed'] : [],
                static fn (mixed $step): bool => is_string($step) && $step !== '',
            )),
            'skipped' => array_values(array_filter(
                is_array($state['skipped'] ?? null) ? $state['skipped'] : [],
                static fn (mixed $step): bool => is_string($step) && $step !== '',
            )),
            'finished' => (bool) ($state['finished'] ?? false),
        ];
    }

    /**
     * @param  array{role?: ?string, completed?: list<string>, skipped?: list<string>, finished?: bool}  $state
     */
    public function storeConnectionOnboarding(array $state): void
    {
        $current = $this->connectionOnboardingState();
        $this->forceFill([
            'connection_onboarding' => [
                'role' => array_key_exists('role', $state) ? $state['role'] : $current['role'],
                'completed' => array_values($state['completed'] ?? $current['completed']),
                'skipped' => array_values($state['skipped'] ?? $current['skipped']),
                'finished' => (bool) ($state['finished'] ?? $current['finished']),
            ],
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public function storeTeacherOnboarding(array $state): void
    {
        $this->forceFill(['teacher_onboarding' => $state])->save();
    }

    public function touchLastLogin(): void
    {
        try {
            $at = now('UTC');
            \Illuminate\Support\Facades\DB::table('users')->where('id', $this->id)->update(['last_login_at' => $at]);
            $this->setAttribute('last_login_at', $at);
        } catch (\Throwable) {
            // Authentication must remain available if timestamp tracking fails.
        }
    }

    public function hasCompletedOnboarding(): bool
    {
        return $this->onboarding_completed_at !== null;
    }

    public function markOnboardingCompleted(): void
    {
        if ($this->onboarding_completed_at !== null) {
            return;
        }

        $this->forceFill(['onboarding_completed_at' => now()])->save();
    }

    public function hasVerifiedEmail(): bool
    {
        if (! EmailVerification::required()) {
            return true;
        }

        return $this->email_verified_at !== null;
    }

    public function sendEmailVerificationNotification(): void
    {
        if (! EmailVerification::required()) {
            return;
        }

        $this->notify(new VerifyEmail);
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPassword($token));
    }

    public function getEmailForVerification(): string
    {
        return $this->hasPendingEmailChange()
            ? (string) $this->pending_email
            : (string) $this->email;
    }

    public function routeNotificationForMail(mixed $notification = null): array|string
    {
        if ($notification instanceof VerifyEmail && $this->hasPendingEmailChange()) {
            return (string) $this->pending_email;
        }

        return (string) $this->email;
    }

    public function preferredLocale(): string
    {
        $locale = strtolower(substr((string) ($this->locale ?: 'en'), 0, 2));

        return in_array($locale, ['en', 'ar', 'fr', 'id', 'tr', 'es', 'ur'], true)
            ? $locale
            : 'en';
    }

    public function hasPendingEmailChange(): bool
    {
        return filled($this->pending_email);
    }

    public function hasSetPassword(): bool
    {
        return $this->password_set_at !== null;
    }

    public function connectedWithGoogle(): bool
    {
        return filled($this->google_id);
    }

    public function memorisationSyncState(): HasOne
    {
        return $this->hasOne(MemorisationSyncState::class);
    }

    public function learningSessions(): HasMany
    {
        return $this->hasMany(UserSession::class);
    }

    public function sessionRecommendations(): HasMany
    {
        return $this->hasMany(SessionRecommendation::class);
    }

    public function lastPosition(): HasOne
    {
        return $this->hasOne(UserLastPosition::class);
    }

    public function memorisationProgress(): HasMany
    {
        return $this->hasMany(MemorisationProgress::class);
    }

    public function learningAnalytics(): HasMany
    {
        return $this->hasMany(LearningAnalytic::class);
    }

    public function ayahNotes(): HasMany
    {
        return $this->hasMany(AyahNote::class);
    }

    public function memorisationAssessments(): HasMany
    {
        return $this->hasMany(MemorisationAssessment::class);
    }

    public function memorisationPracticePlans(): HasMany
    {
        return $this->hasMany(MemorisationPracticePlan::class);
    }

    public function memorisationWeakSpots(): HasMany
    {
        return $this->hasMany(MemorisationWeakSpot::class);
    }

    public function memorisationAttemptComparisons(): HasMany
    {
        return $this->hasMany(MemorisationAttemptComparison::class);
    }

    public function memorisationAssessmentWords(): HasMany
    {
        return $this->hasMany(MemorisationAssessmentWord::class);
    }

    public function aiReciteAttempts(): HasMany
    {
        return $this->hasMany(AiReciteAttempt::class);
    }

    public function learningHistoryAuditLogs(): HasMany
    {
        return $this->hasMany(LearningHistoryAuditLog::class, 'subject_user_id');
    }

    public function hasPaidAccess(): bool
    {
        return SubscriptionAccess::grantsPaidAccess($this);
    }

    /**
     * Real Stripe customer ids only — demo/seed placeholders cannot open Checkout or the portal.
     */
    public function hasBillableStripeCustomer(): bool
    {
        $id = trim((string) $this->stripe_customer_id);

        return $id !== ''
            && str_starts_with($id, 'cus_')
            && ! str_starts_with($id, 'cus_demo');
    }

    /**
     * Effective plan tier from Stripe state and complimentary access.
     * The super-admin feature bypass is not applied here.
     */
    public function billingSubscriptionTier(): string
    {
        return SubscriptionAccess::effectiveTier($this);
    }

    public function effectiveSubscriptionTier(): string
    {
        return app(EntitlementService::class)->effectiveTier($this);
    }

    public function hasPremiumAccess(): bool
    {
        return app(EntitlementService::class)->hasPremiumAccess($this);
    }

    public function hasProAccess(): bool
    {
        return app(EntitlementService::class)->hasProAccess($this);
    }

    public function platformRole(): PlatformRole
    {
        return $this->isSuperAdmin()
            ? PlatformRole::SuperAdmin
            : PlatformRole::Member;
    }

    public function isAdmin(): bool
    {
        return $this->isSuperAdmin();
    }

    /**
     * Admin navigation is limited to the configured owner mailboxes.
     * The address lives in config, not in this class.
     */
    public function showsAdminNavigation(): bool
    {
        if (! $this->isAdmin()) {
            return false;
        }

        $owners = config('mutqin.admin_navigation_emails', []);
        if (! is_array($owners) || $owners === []) {
            return true;
        }

        $email = strtolower(trim((string) $this->email));
        foreach ($owners as $owner) {
            if ($email === strtolower(trim((string) $owner))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Learner/teacher Progress link in the main nav. Hidden for nav owners when
     * dual Admin+Progress is disabled (production default).
     */
    public function showsLearnerDashboardNavLink(): bool
    {
        if ($this->showsAdminNavigation() && ! self::adminNavigationShowsDualProgress()) {
            return false;
        }

        return true;
    }

    public static function adminNavigationShowsDualProgress(): bool
    {
        return filter_var(config('mutqin.admin_navigation_dual_progress', false), FILTER_VALIDATE_BOOL);
    }

    public function scopeWithoutSeededDemoAccounts($query)
    {
        return $query
            ->where('email', 'not like', '%@mutqin.test')
            ->where('email', 'not like', 'practice%@example.com')
            ->where('email', '<>', 'test@example.com');
    }

    /**
     * Platform super admin (Mutqin ops console). Sensitive bulk actions such as
     * waiting-list launch email require this role explicitly.
     */
    public function isSuperAdmin(): bool
    {
        // Privilege is the persisted role flag — never granted from a request email.
        if (! $this->hasPersistedAdminRole()) {
            return false;
        }

        // MVP allowlist: require a verified mailbox that still matches config.
        if ($this->email_verified_at === null) {
            return false;
        }

        if (TeacherBeta::enforced() && TeacherBeta::isPrimaryOperatorEmail((string) $this->email)) {
            return true;
        }

        return AdminEmails::matchesAllowlist($this->email);
    }

    /**
     * Raw DB admin flag (ignores verification / allowlist). Used for profile rules
     * and eligibility re-evaluation, not as the authorization boundary.
     */
    public function hasPersistedAdminRole(): bool
    {
        return (bool) $this->is_admin;
    }

    /**
     * After email changes, drop the admin flag if the mailbox is no longer eligible.
     */
    public function revaluateAdminEligibility(): void
    {
        if (! $this->hasPersistedAdminRole()) {
            return;
        }

        if (AdminEmails::matchesAllowlist($this->email)) {
            return;
        }

        $this->forceFill(['is_admin' => false])->save();

        Log::warning('auth.security.admin_privilege_revoked', [
            'user_id' => $this->id,
            'email_hash' => hash('sha256', AdminEmails::normalize($this->email)),
            'reason' => 'email_no_longer_allowlisted',
        ]);
    }
}
