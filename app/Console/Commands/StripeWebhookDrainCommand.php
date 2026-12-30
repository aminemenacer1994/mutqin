<?php

namespace App\Console\Commands;

use App\Models\StripeWebhookEvent;
use App\Services\Billing\StripeWebhookInbox;
use App\Support\Monitoring\HealthHeartbeat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class StripeWebhookDrainCommand extends Command
{
    protected $signature = 'mutqin:stripe-webhook-drain {--limit=50 : Maximum pending events to process}';

    protected $description = 'Retry pending Stripe webhook inbox events when a queue worker is not running.';

    public function handle(StripeWebhookInbox $inbox): int
    {
        if (! Schema::hasTable('stripe_webhook_events') || ! Schema::hasColumn('stripe_webhook_events', 'status')) {
            $this->warn('Webhook inbox columns are not migrated.');

            return self::SUCCESS;
        }

        $limit = max(1, (int) $this->option('limit'));
        $pending = StripeWebhookEvent::query()
            ->whereIn('status', ['received', 'failed', 'processing'])
            ->where(function ($query): void {
                $query->whereNull('available_at')->orWhere('available_at', '<=', now());
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $processed = 0;
        foreach ($pending as $event) {
            $inbox->process($event);
            $processed++;
        }

        if ($processed > 0) {
            app(HealthHeartbeat::class)->touch(HealthHeartbeat::KIND_WORKER);
        }

        $this->info('processed='.$processed);

        return self::SUCCESS;
    }
}
