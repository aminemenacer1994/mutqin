<?php

namespace App\Services\Billing;

use App\Models\AccessGrant;
use App\Models\BillingRecord;
use App\Models\MemorisationAssessment;
use App\Models\MemorisationSyncState;
use App\Models\User;
use App\Support\Billing\Catalogue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Projects stored user billing columns into billing facts and grants.
 * Dry-run never writes. Apply never deletes assessments, saved sessions,
 * usage counters, lifetime clocks, or classroom scope.
 */
class LegacyBillingBackfill
{
    public function __construct(
        private readonly Catalogue $catalogue,
        private readonly BillingProjector $projector,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function run(bool $dryRun = true, ?int $userId = null): array
    {
        $before = $this->counts();
        $conflicts = [];
        $unmapped = [];
        $exceptions = [];
        $projected = 0;
        $skipped = 0;

        $query = User::query()->orderBy('id');
        if ($userId !== null) {
            $query->whereKey($userId);
        }

        foreach ($query->cursor() as $user) {
            $row = $this->inspect($user);
            if ($row['unmapped'] !== null) {
                $unmapped[] = $row['unmapped'];
            }
            foreach ($row['conflicts'] as $conflict) {
                $conflicts[] = $conflict;
            }
            if ($row['exception'] !== null) {
                $exceptions[] = $row['exception'];
            }

            if ($dryRun) {
                $skipped++;

                continue;
            }

            if (! Schema::hasTable('billing_records') || ! Schema::hasTable('access_grants')) {
                $conflicts[] = [
                    'user_id' => $user->id,
                    'code' => 'tables_missing',
                ];
                $skipped++;

                continue;
            }

            $this->projector->project($user, AccessResolver::SCOPE_PERSONAL);
            $projected++;
        }

        $after = $this->counts();

        return [
            'dry_run' => $dryRun,
            'before' => $before,
            'after' => $after,
            'projected' => $projected,
            'inspected' => $projected + $skipped,
            'unmapped' => $unmapped,
            'conflicts' => $conflicts,
            'exceptions' => $exceptions,
            'preserved' => [
                'assessments_unchanged' => $before['assessments'] === $after['assessments'],
                'saved_session_rows_unchanged' => $before['sync_states'] === $after['sync_states'],
                'usage_counters_unchanged' => $before['usage_counters'] === $after['usage_counters'],
                'lifetime_users_unchanged' => $before['lifetime_users'] === $after['lifetime_users'],
                'classroom_grants_unchanged' => $before['classroom_grants'] === $after['classroom_grants'],
            ],
        ];
    }

    /**
     * @return array<string, int>
     */
    public function counts(): array
    {
        return [
            'users' => User::query()->count(),
            'billing_records' => Schema::hasTable('billing_records') ? BillingRecord::query()->count() : 0,
            'access_grants' => Schema::hasTable('access_grants') ? AccessGrant::query()->count() : 0,
            'lifetime_users' => User::query()->where('subscription_status', 'lifetime')->count(),
            'paid_users' => User::query()
                ->whereIn('subscription_tier', ['premium', 'pro'])
                ->whereIn('subscription_status', ['active', 'trialing', 'past_due', 'canceled', 'cancelled', 'lifetime'])
                ->count(),
            'assessments' => Schema::hasTable('memorisation_assessments') ? MemorisationAssessment::query()->count() : 0,
            'sync_states' => Schema::hasTable('memorisation_sync_states') ? MemorisationSyncState::query()->count() : 0,
            'usage_counters' => Schema::hasTable('feature_usage_counters')
                ? (int) DB::table('feature_usage_counters')->count()
                : 0,
            'classroom_grants' => Schema::hasTable('access_grants')
                ? AccessGrant::query()->where('scope', 'classroom')->count()
                : 0,
        ];
    }

    /**
     * @return array{unmapped: array<string, mixed>|null, conflicts: list<array<string, mixed>>, exception: array<string, mixed>|null}
     */
    private function inspect(User $user): array
    {
        $priceId = trim((string) $user->stripe_price_id);
        $mapped = $priceId !== '' ? $this->catalogue->canonicalPlanForPrice($priceId) : null;
        $mapping = $priceId !== '' ? $this->catalogue->mappingStatus($priceId) : null;
        $stored = $this->catalogue->canonicalPlanForTier($user->subscription_tier);
        $status = strtolower(trim((string) ($user->subscription_status ?: 'free'))) ?: 'free';
        $conflicts = [];
        $unmapped = null;
        $exception = null;

        if ($priceId !== '' && $mapped === null && $mapping === null) {
            $unmapped = [
                'user_id' => $user->id,
                'price_id' => $priceId,
                'stored_tier' => $user->subscription_tier,
                'status' => $status,
            ];
        }

        if ($mapping === 'unresolved_tier') {
            $conflicts[] = [
                'user_id' => $user->id,
                'code' => 'unresolved_tier',
                'price_id' => $priceId,
                'stored_plan' => $stored,
            ];
        }

        if ($mapped !== null && $stored !== 'free' && $mapped !== $stored) {
            $conflicts[] = [
                'user_id' => $user->id,
                'code' => 'mapped_plan_differs_from_stored_tier',
                'mapped_plan' => $mapped,
                'stored_plan' => $stored,
            ];
        }

        if ($status === 'lifetime') {
            $exception = [
                'user_id' => $user->id,
                'kind' => 'lifetime',
                'stored_plan' => $stored,
                'converted_to_subscription' => false,
            ];
            if ($user->stripe_subscription_id) {
                $conflicts[] = [
                    'user_id' => $user->id,
                    'code' => 'lifetime_has_subscription_id',
                ];
            }
        }

        if ($user->complimentary_pro_until || $user->admin_complimentary_tier) {
            $exception = [
                'user_id' => $user->id,
                'kind' => 'complimentary',
                'stored_plan' => $stored,
            ];
        }

        return [
            'unmapped' => $unmapped,
            'conflicts' => $conflicts,
            'exception' => $exception,
        ];
    }
}
