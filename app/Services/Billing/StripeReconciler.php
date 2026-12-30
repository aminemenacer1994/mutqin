<?php

namespace App\Services\Billing;

use App\Models\AccessGrant;
use App\Models\StripeWebhookEvent;
use App\Models\User;
use App\Support\Billing\SubscriptionAccess;
use Illuminate\Support\Facades\Schema;

final class StripeReconciler
{
    public function __construct(
        private readonly StripeApi $stripe,
        private readonly StripeSubscriptionSync $sync,
        private readonly BillingProjector $projector,
        private readonly StripeWebhookInbox $inbox,
    ) {}

    /**
     * @return array{checked: int, updated: int, expired: int, recovered_events: int, skipped: int, errors: list<string>, dry_run: bool}
     */
    public function run(bool $dryRun = true, ?int $userId = null): array
    {
        $report = [
            'checked' => 0,
            'updated' => 0,
            'expired' => 0,
            'recovered_events' => 0,
            'skipped' => 0,
            'errors' => [],
            'dry_run' => $dryRun,
        ];

        $report['recovered_events'] = $this->recoverInbox($dryRun);

        $query = User::query()->where(function ($builder): void {
            $builder->whereNotNull('stripe_subscription_id')
                ->orWhereNotNull('stripe_customer_id')
                ->orWhere('subscription_status', 'lifetime');
        });
        if ($userId !== null) {
            $query->whereKey($userId);
        }

        $canRetrieve = filled(config('services.stripe.secret_key'));

        foreach ($query->cursor() as $user) {
            $report['checked']++;
            try {
                $changed = $this->reconcileUser($user, $dryRun, $canRetrieve);
                if ($changed === 'updated') {
                    $report['updated']++;
                } elseif ($changed === 'expired') {
                    $report['expired']++;
                } else {
                    $report['skipped']++;
                }
            } catch (\Throwable $e) {
                $report['errors'][] = 'user '.$user->id.': '.$e->getMessage();
                $this->preserveKnownAccess($user, $dryRun);
            }
        }

        return $report;
    }

    private function recoverInbox(bool $dryRun): int
    {
        if (! Schema::hasTable('stripe_webhook_events') || ! Schema::hasColumn('stripe_webhook_events', 'status')) {
            return 0;
        }

        $pending = StripeWebhookEvent::query()
            ->whereIn('status', ['received', 'failed', 'processing'])
            ->where(function ($query): void {
                $query->whereNull('available_at')->orWhere('available_at', '<=', now());
            })
            ->orderBy('id')
            ->limit(100)
            ->get();

        if ($dryRun) {
            return $pending->count();
        }

        $recovered = 0;
        foreach ($pending as $event) {
            $this->inbox->process($event);
            $recovered++;
        }

        return $recovered;
    }

    private function reconcileUser(User $user, bool $dryRun, bool $canRetrieve): string
    {
        if (strtolower((string) $user->subscription_status) === 'lifetime') {
            if (! $dryRun) {
                $this->projector->project($user);
            }

            return 'skipped';
        }

        $subscriptionId = trim((string) $user->stripe_subscription_id);
        if ($subscriptionId !== '' && $canRetrieve) {
            $remote = $this->stripe->get('subscriptions/'.$subscriptionId);
            $remoteStatus = strtolower((string) ($remote['status'] ?? ''));
            $localStatus = strtolower((string) $user->subscription_status);
            $needsWrite = $remoteStatus !== $localStatus
                || (string) ($remote['id'] ?? '') !== $subscriptionId;

            if ($needsWrite && ! $dryRun) {
                $this->sync->apply($user, $remote, time(), true);
            }

            if (! $dryRun) {
                $this->projector->project($user->fresh() ?? $user);
            }

            return $needsWrite ? 'updated' : ($this->expireIfNeeded($user->fresh() ?? $user, $dryRun) ? 'expired' : 'skipped');
        }

        return $this->expireIfNeeded($user, $dryRun) ? 'expired' : 'skipped';
    }

    private function expireIfNeeded(User $user, bool $dryRun): bool
    {
        if (SubscriptionAccess::userGrantsStripeAccess($user)) {
            if (! $dryRun) {
                $this->projector->project($user);
            }

            return false;
        }

        $hadPaid = in_array((string) $user->subscription_tier, ['premium', 'pro'], true)
            || (Schema::hasTable('access_grants') && AccessGrant::query()
                ->where('owner_user_id', $user->id)
                ->where('scope', 'personal')
                ->whereIn('source', [AccessGrant::SOURCE_PAID, AccessGrant::SOURCE_TRIAL])
                ->exists());

        if (! $hadPaid) {
            return false;
        }

        if (! $dryRun) {
            if (in_array(strtolower((string) $user->subscription_status), ['active', 'trialing', 'past_due', 'canceled', 'cancelled', 'unpaid', 'paused'], true)
                && ! SubscriptionAccess::userGrantsStripeAccess($user)) {
                $user->forceFill([
                    'subscription_tier' => 'free',
                ])->save();
            }
            $this->projector->project($user->fresh() ?? $user);
        }

        return true;
    }

    /**
     * During a Stripe outage, keep stored access only while local clocks still
     * grant it. Do not invent a longer grace period.
     */
    private function preserveKnownAccess(User $user, bool $dryRun): void
    {
        if ($dryRun) {
            return;
        }

        $this->projector->project($user);
    }
}
