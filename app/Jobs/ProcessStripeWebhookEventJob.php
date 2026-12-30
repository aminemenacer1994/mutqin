<?php

namespace App\Jobs;

use App\Models\StripeWebhookEvent;
use App\Services\Billing\StripeWebhookInbox;
use App\Services\Billing\StripeWebhookProcessor;
use App\Support\Monitoring\HealthHeartbeat;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ProcessStripeWebhookEventJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public int $timeout = 60;

    public function __construct(public readonly int $stripeWebhookEventId) {}

    /**
     * Testing payloads without an event ID skip the inbox.
     *
     * @param  array<string, mixed>  $event
     */
    public static function dispatchSyncPayload(array $event): void
    {
        app(StripeWebhookProcessor::class)->handle($event);
    }

    public function handle(StripeWebhookInbox $inbox): void
    {
        $event = StripeWebhookEvent::query()->find($this->stripeWebhookEventId);
        if ($event === null) {
            return;
        }

        $inbox->process($event);
        app(HealthHeartbeat::class)->touch(HealthHeartbeat::KIND_WORKER);
    }
}
