<?php

namespace App\Services\Billing;

use App\Models\FeatureAllowanceReservation;
use App\Models\FeatureUsageCounter;
use App\Models\User;
use App\Services\UserAiReciteUsageService;
use App\Support\Billing\EntitlementCache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Daily allowance counters and provider-cost rows.
 * Subscription allowances and provider usage are separate features so a
 * bypass of the allowance still leaves a cost record.
 */
class UsageService
{
    public const RESETTABLE_FEATURES = ['ai_assessment', 'find_ayah', 'assigned_ai_assessment'];

    public function consumedToday(User $user, string $feature, ?Carbon $day = null): int
    {
        $period = ($day ?? Carbon::now('UTC'))->copy()->utc()->toDateString();

        $row = FeatureUsageCounter::query()
            ->where('user_id', $user->id)
            ->where('feature', $feature)
            ->whereDate('period_on', $period)
            ->first(['consumed', 'reserved']);

        if ($row === null) {
            return 0;
        }

        return (int) $row->consumed + (int) $row->reserved;
    }

    public function consumedOnlyToday(User $user, string $feature, ?Carbon $day = null): int
    {
        $period = ($day ?? Carbon::now('UTC'))->copy()->utc()->toDateString();

        return (int) (FeatureUsageCounter::query()
            ->where('user_id', $user->id)
            ->where('feature', $feature)
            ->whereDate('period_on', $period)
            ->value('consumed') ?? 0);
    }

    /**
     * Reserve one unit when the row is still under the allowance.
     * A null limit is unlimited and does not write a subscription counter.
     */
    public function tryConsume(User $user, string $feature, ?int $limit): bool
    {
        if ($limit === null) {
            return true;
        }

        if ($limit < 1) {
            return false;
        }

        $period = Carbon::now('UTC')->toDateString();
        $now = now();

        DB::table('feature_usage_counters')->insertOrIgnore([
            'user_id' => $user->id,
            'feature' => $feature,
            'period_on' => $period,
            'consumed' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $updated = DB::update(
            'update feature_usage_counters set consumed = consumed + 1, updated_at = ? where user_id = ? and feature = ? and period_on = ? and consumed + reserved < ?',
            [$now, $user->id, $feature, $period, $limit]
        );

        if ($updated === 1) {
            app(EntitlementCache::class)->invalidate($user);
        }

        return $updated === 1;
    }

    /**
     * Provider usage kept for cost monitoring. This is not a subscription allowance.
     */
    public function recordProviderUsage(User $user, string $feature, int $units = 1): void
    {
        $feature = 'provider_'.preg_replace('/[^a-z0-9_]+/', '_', strtolower($feature));
        $feature = substr($feature, 0, 64);
        $units = max(1, $units);
        $period = Carbon::now('UTC')->toDateString();
        $now = now();

        DB::table('feature_usage_counters')->insertOrIgnore([
            'user_id' => $user->id,
            'feature' => $feature,
            'period_on' => $period,
            'consumed' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::update(
            'update feature_usage_counters set consumed = consumed + ?, updated_at = ? where user_id = ? and feature = ? and period_on = ?',
            [$units, $now, $user->id, $feature, $period]
        );
    }

    public function resetsAt(): Carbon
    {
        return Carbon::now('UTC')->addDay()->startOfDay();
    }

    /**
     * Clear today's allowance for features an administrator is allowed to reset.
     * Provider-cost rows are left intact.
     *
     * @param  list<string>  $features
     */
    public function resetAuthorisedAllowance(User $user, array $features): int
    {
        $features = array_values(array_unique(array_intersect($features, self::RESETTABLE_FEATURES)));
        if ($features === []) {
            return 0;
        }

        foreach ($features as $feature) {
            $held = FeatureAllowanceReservation::query()
                ->where('user_id', $user->id)
                ->where('feature', $feature)
                ->where('status', FeatureAllowanceReservation::STATUS_HELD)
                ->pluck('public_id');
            foreach ($held as $publicId) {
                $this->releaseReservation($user, (string) $publicId);
            }
        }

        return FeatureUsageCounter::query()
            ->where('user_id', $user->id)
            ->whereIn('feature', $features)
            ->whereDate('period_on', Carbon::now('UTC')->toDateString())
            ->update([
                'consumed' => 0,
                'reserved' => 0,
                'updated_at' => now(),
            ]);
    }

    /**
     * Hold one unit before a check starts. Null when the allowance is full.
     * A null limit is unlimited and does not write a counter hold.
     */
    public function tryReserve(User $user, string $feature, ?int $limit, bool $tracksCounter = true, int $ttlSeconds = 1200): ?string
    {
        return DB::transaction(function () use ($user, $feature, $limit, $tracksCounter, $ttlSeconds) {
            $this->releaseExpiredHolds($user, $feature);

            if ($tracksCounter) {
                if ($limit === null || $limit < 1) {
                    return null;
                }

                $period = Carbon::now('UTC')->toDateString();
                $now = now();
                $seed = $feature === 'ai_assessment'
                    ? app(UserAiReciteUsageService::class)->dailyAllowanceAssessmentCount($user)
                    : 0;
                DB::table('feature_usage_counters')->insertOrIgnore([
                    'user_id' => $user->id,
                    'feature' => $feature,
                    'period_on' => $period,
                    'consumed' => $seed,
                    'reserved' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $updated = DB::update(
                    'update feature_usage_counters set reserved = reserved + 1, updated_at = ? where user_id = ? and feature = ? and period_on = ? and consumed + reserved < ?',
                    [$now, $user->id, $feature, $period, $limit]
                );
                if ($updated !== 1) {
                    return null;
                }
            }

            $publicId = (string) Str::uuid();
            FeatureAllowanceReservation::query()->create([
                'public_id' => $publicId,
                'user_id' => $user->id,
                'feature' => $feature,
                'period_on' => Carbon::now('UTC')->toDateString(),
                'status' => FeatureAllowanceReservation::STATUS_HELD,
                'tracks_counter' => $tracksCounter,
                'expires_at' => now()->addSeconds($ttlSeconds),
            ]);

            app(EntitlementCache::class)->invalidate($user);

            return $publicId;
        });
    }

    public function holdsReservation(User $user, string $publicId): bool
    {
        $this->releaseExpiredHolds($user);

        return FeatureAllowanceReservation::query()
            ->where('user_id', $user->id)
            ->where('public_id', $publicId)
            ->where('status', FeatureAllowanceReservation::STATUS_HELD)
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->exists();
    }

    public function settleReservation(User $user, string $publicId): bool
    {
        return DB::transaction(function () use ($user, $publicId) {
            $row = $this->lockedReservation($user, $publicId);
            if ($row === null) {
                return false;
            }
            if ($row->status === FeatureAllowanceReservation::STATUS_SETTLED) {
                return true;
            }
            if ($row->status !== FeatureAllowanceReservation::STATUS_HELD) {
                return false;
            }
            if ($row->expires_at !== null && $row->expires_at->lte(now())) {
                $this->markReleased($user, $row);

                return false;
            }

            if ($row->tracks_counter) {
                $period = $row->period_on?->toDateString() ?? Carbon::now('UTC')->toDateString();
                $updated = DB::update(
                    'update feature_usage_counters set consumed = consumed + 1, reserved = case when reserved > 0 then reserved - 1 else 0 end, updated_at = ? where user_id = ? and feature = ? and period_on = ? and reserved > 0',
                    [now(), $user->id, $row->feature, $period]
                );
                if ($updated !== 1) {
                    return false;
                }
            }

            $row->forceFill(['status' => FeatureAllowanceReservation::STATUS_SETTLED])->save();
            app(EntitlementCache::class)->invalidate($user);

            return true;
        });
    }

    public function releaseReservation(User $user, string $publicId): bool
    {
        return DB::transaction(function () use ($user, $publicId) {
            $row = $this->lockedReservation($user, $publicId);
            if ($row === null) {
                return false;
            }
            if ($row->status !== FeatureAllowanceReservation::STATUS_HELD) {
                return true;
            }

            $this->markReleased($user, $row);

            return true;
        });
    }

    public function releaseExpiredHolds(User $user, ?string $feature = null): void
    {
        $query = FeatureAllowanceReservation::query()
            ->where('user_id', $user->id)
            ->where('status', FeatureAllowanceReservation::STATUS_HELD)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now());
        if ($feature !== null) {
            $query->where('feature', $feature);
        }

        $ids = $query->pluck('public_id');
        foreach ($ids as $publicId) {
            $this->releaseReservation($user, (string) $publicId);
        }
    }

    private function lockedReservation(User $user, string $publicId): ?FeatureAllowanceReservation
    {
        return FeatureAllowanceReservation::query()
            ->where('user_id', $user->id)
            ->where('public_id', $publicId)
            ->lockForUpdate()
            ->first();
    }

    private function markReleased(User $user, FeatureAllowanceReservation $row): void
    {
        if ($row->tracks_counter) {
            $period = $row->period_on?->toDateString() ?? Carbon::now('UTC')->toDateString();
            DB::update(
                'update feature_usage_counters set reserved = case when reserved > 0 then reserved - 1 else 0 end, updated_at = ? where user_id = ? and feature = ? and period_on = ?',
                [now(), $user->id, $row->feature, $period]
            );
        } elseif ($row->feature === 'ai_assessment') {
            app(UserAiReciteUsageService::class)->grantBonusChecks($user, 1);
        }

        $row->forceFill(['status' => FeatureAllowanceReservation::STATUS_RELEASED])->save();
    }
}
