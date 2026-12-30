<?php

namespace App\Services\Billing;

use App\Models\AccessGrant;
use App\Models\BillingRecord;
use App\Models\User;
use App\Support\Billing\Catalogue;
use App\Support\Billing\SubscriptionAccess;
use App\Support\TeacherBeta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Copies stored user billing columns into billing facts and scoped grants.
 * Complimentary, beta, and trial rows stay grants; they do not rewrite Stripe facts.
 */
class BillingProjector
{
    public function __construct(private readonly Catalogue $catalogue) {}

    public function project(User $user, string $scope = 'personal'): BillingRecord
    {
        $scope = $this->normalizeScope($scope);
        $priceId = trim((string) $user->stripe_price_id);
        $mappedPlan = $this->catalogue->canonicalPlanForPrice($priceId !== '' ? $priceId : null);
        $storedPlan = $this->catalogue->canonicalPlanForTier($user->subscription_tier);
        $purchased = $mappedPlan ?? ($storedPlan !== 'free' ? $storedPlan : null);
        if ($mappedPlan === null && $this->catalogue->mappingStatus($priceId) === 'unresolved_tier' && $storedPlan !== 'free') {
            $purchased = $storedPlan;
        }

        $status = strtolower(trim((string) ($user->subscription_status ?: 'free'))) ?: 'free';
        $syncState = $this->syncState($user, $priceId, $status);
        if (! Schema::hasTable('billing_records') || ! Schema::hasTable('access_grants')) {
            return $this->memoryRecord($user, $scope, $purchased, $status);
        }

        $record = BillingRecord::query()->updateOrCreate(
            [
                'owner_user_id' => $user->id,
                'scope' => $scope,
            ],
            [
                'stripe_customer_id' => $user->stripe_customer_id,
                'stripe_subscription_id' => $user->stripe_subscription_id,
                'stripe_price_id' => $priceId !== '' ? $priceId : null,
                'subscription_items' => $priceId !== '' ? [['price_id' => $priceId]] : [],
                'purchased_plan' => $purchased,
                'purchased_plan_key' => $user->subscription_plan,
                'status' => $status,
                'period_starts_at' => $user->subscription_current_period_starts_at,
                'period_ends_at' => $user->subscription_current_period_ends_at,
                'trial_starts_at' => $user->subscription_trial_started_at,
                'trial_ends_at' => $user->subscription_trial_ends_at,
                'cancel_at_period_end' => (bool) $user->subscription_cancel_at_period_end,
                'cancel_at' => $user->subscription_cancel_at
                    ?? ($user->subscription_cancel_at_period_end ? $user->subscription_current_period_ends_at : null),
                'collection_paused' => (bool) $user->subscription_collection_paused,
                'grace_ends_at' => $user->subscription_grace_ends_at,
                'has_payment_method' => $user->subscription_has_payment_method,
                'payment_action_required' => (bool) $user->subscription_payment_action_required,
                'scheduled_plan' => $user->subscription_scheduled_plan,
                'scheduled_at' => $user->subscription_scheduled_at,
                'sync_state' => $syncState,
                'state_at' => $user->subscription_state_at,
            ],
        );

        $this->replaceGrants($user, $record, $scope, $purchased, $status);

        return $record->fresh() ?? $record;
    }

    private function replaceGrants(User $user, BillingRecord $record, string $scope, ?string $purchased, string $status): void
    {
        AccessGrant::query()
            ->where('owner_user_id', $user->id)
            ->where('scope', $scope)
            ->delete();

        $paidPlan = $purchased && $purchased !== 'free' ? $purchased : $this->catalogue->canonicalPlanForTier($user->subscription_tier);
        $entitled = SubscriptionAccess::userGrantsStripeAccess($user);

        if ($status === 'lifetime' && in_array($paidPlan, ['premium', 'premium_plus'], true)) {
            $this->writeGrant($user, $record, $scope, AccessGrant::SOURCE_LIFETIME, $paidPlan, $user->subscription_current_period_starts_at, null, 'lifetime');
        } elseif ($entitled && in_array($paidPlan, ['premium', 'premium_plus'], true)) {
            if ($status === 'trialing') {
                $clockEnd = $user->subscription_trial_ends_at ?? $user->subscription_current_period_ends_at;
                $this->writeGrant(
                    $user,
                    $record,
                    $scope,
                    AccessGrant::SOURCE_TRIAL,
                    $paidPlan,
                    $user->subscription_trial_started_at,
                    $clockEnd,
                    'subscription_trial',
                );
            } else {
                $ends = $status === 'past_due'
                    ? SubscriptionAccess::graceEndsAt($user->subscription_current_period_ends_at, $user->subscription_grace_ends_at)
                    : ($user->subscription_cancel_at ?? $user->subscription_current_period_ends_at);
                $this->writeGrant($user, $record, $scope, AccessGrant::SOURCE_PAID, $paidPlan, $user->subscription_current_period_starts_at, $ends, 'subscription_period');
            }
        }

        $adminTier = SubscriptionAccess::adminComplimentaryTier($user);
        if ($adminTier !== null) {
            $this->writeGrant(
                $user,
                $record,
                $scope,
                AccessGrant::SOURCE_COMPLIMENTARY,
                $this->catalogue->canonicalPlanForTier($adminTier),
                null,
                $user->admin_complimentary_until,
                'admin_complimentary',
            );
        }

        if (SubscriptionAccess::hasComplimentaryPro($user)) {
            $this->writeGrant(
                $user,
                $record,
                $scope,
                AccessGrant::SOURCE_COMPLIMENTARY,
                'premium_plus',
                null,
                $user->complimentary_pro_until,
                'referral_complimentary',
            );
        }

        if ($scope === 'personal' && TeacherBeta::grantsComplimentaryEntitlements($user)) {
            $ends = $this->betaEndsAt();
            $this->writeGrant($user, $record, $scope, AccessGrant::SOURCE_BETA, 'premium_plus', $this->betaStartsAt(), $ends, 'teacher_beta');
        }
    }

    private function writeGrant(
        User $user,
        BillingRecord $record,
        string $scope,
        string $source,
        string $plan,
        mixed $starts,
        mixed $ends,
        string $clock,
    ): void {
        AccessGrant::query()->create([
            'owner_user_id' => $user->id,
            'scope' => $scope,
            'source' => $source,
            'plan' => $plan,
            'starts_at' => $starts,
            'ends_at' => $ends,
            'billing_record_id' => $record->id,
            'clock' => $clock,
            'metadata' => ['catalogue_version' => $this->catalogue->version()],
        ]);
    }

    private function betaEndsAt(): ?Carbon
    {
        $raw = config('mutqin.teacher_beta.ends_at');

        return is_string($raw) && $raw !== '' ? Carbon::parse($raw) : null;
    }

    private function betaStartsAt(): ?Carbon
    {
        $raw = config('mutqin.teacher_beta.starts_at');

        return is_string($raw) && $raw !== '' ? Carbon::parse($raw) : null;
    }

    private function normalizeScope(string $scope): string
    {
        $scope = strtolower(trim($scope));

        return in_array($scope, ['personal', 'classroom'], true) ? $scope : 'personal';
    }

    private function memoryRecord(User $user, string $scope, ?string $purchased, string $status): BillingRecord
    {
        $record = new BillingRecord([
            'owner_user_id' => $user->id,
            'scope' => $scope,
            'stripe_customer_id' => $user->stripe_customer_id,
            'stripe_subscription_id' => $user->stripe_subscription_id,
            'stripe_price_id' => $user->stripe_price_id,
            'subscription_items' => $user->stripe_price_id ? [['price_id' => $user->stripe_price_id]] : [],
            'purchased_plan' => $purchased,
            'purchased_plan_key' => $user->subscription_plan,
            'status' => $status,
            'period_starts_at' => $user->subscription_current_period_starts_at,
            'period_ends_at' => $user->subscription_current_period_ends_at,
            'trial_starts_at' => $user->subscription_trial_started_at,
            'trial_ends_at' => $user->subscription_trial_ends_at,
            'cancel_at_period_end' => (bool) $user->subscription_cancel_at_period_end,
            'cancel_at' => $user->subscription_cancel_at,
            'collection_paused' => (bool) $user->subscription_collection_paused,
            'grace_ends_at' => $user->subscription_grace_ends_at,
            'has_payment_method' => $user->subscription_has_payment_method,
            'payment_action_required' => (bool) $user->subscription_payment_action_required,
            'scheduled_plan' => $user->subscription_scheduled_plan,
            'scheduled_at' => $user->subscription_scheduled_at,
            'sync_state' => 'local',
            'state_at' => $user->subscription_state_at,
        ]);
        $record->exists = false;

        return $record;
    }

    private function syncState(User $user, string $priceId, string $status): string
    {
        if ($priceId !== '' && $this->catalogue->mappingStatus($priceId) === null && $this->catalogue->canonicalPlanForPrice($priceId) === null) {
            return 'needs_reconcile';
        }
        if ($priceId !== '' && $this->catalogue->mappingStatus($priceId) === 'unresolved_tier') {
            return 'needs_reconcile';
        }
        if (! SubscriptionAccess::isKnownStatus($status)) {
            return 'needs_reconcile';
        }

        return $user->stripe_subscription_id || $status === 'lifetime' ? 'synced' : 'local';
    }
}
