<?php

namespace App\Services\Billing;

use App\Jobs\ProcessStripeWebhookEventJob;
use App\Models\StripeWebhookEvent;
use App\Support\MutqinLog;
use Illuminate\Database\UniqueConstraintViolationException;

final class StripeWebhookInbox
{
    /**
     * Persist the event before acknowledgement. Duplicate processed IDs are ignored.
     *
     * @param  array<string, mixed>  $event
     */
    public function accept(array $event): StripeWebhookEvent|string
    {
        $eventId = (string) ($event['id'] ?? '');
        $eventType = (string) ($event['type'] ?? 'unknown');

        if ($eventId === '') {
            ProcessStripeWebhookEventJob::dispatchSyncPayload($event);

            return 'processed';
        }

        $existing = StripeWebhookEvent::query()->where('stripe_event_id', $eventId)->first();
        if ($existing && in_array((string) $existing->status, ['processed', 'rejected'], true)) {
            MutqinLog::info('billing.webhook.duplicate', [
                'event_id' => $eventId,
                'event_type' => $eventType,
            ]);

            return 'duplicate';
        }

        try {
            $row = $existing ?? StripeWebhookEvent::query()->create([
                'stripe_event_id' => $eventId,
                'event_type' => $eventType,
                'status' => 'received',
                'livemode' => array_key_exists('livemode', $event) ? (bool) $event['livemode'] : null,
                'payload' => $event,
                'attempts' => 0,
                'processed_at' => null,
                'available_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            $row = StripeWebhookEvent::query()->where('stripe_event_id', $eventId)->first();
            if ($row && (string) $row->status === 'processed') {
                return 'duplicate';
            }
        } catch (\Throwable $e) {
            MutqinLog::error('billing.webhook.inbox_failed', [
                'event_id' => $eventId,
                'event_type' => $eventType,
                'message' => $e->getMessage(),
            ]);
            ProcessStripeWebhookEventJob::dispatchSyncPayload($event);

            return 'processed_inline';
        }

        if (! $row instanceof StripeWebhookEvent) {
            ProcessStripeWebhookEventJob::dispatchSyncPayload($event);

            return 'processed_inline';
        }

        if ($row->payload === null) {
            $row->forceFill(['payload' => $event, 'status' => 'received'])->save();
        }

        ProcessStripeWebhookEventJob::dispatch($row->id);

        return $row;
    }

    public function process(StripeWebhookEvent $event): void
    {
        if (in_array((string) $event->status, ['processed', 'rejected'], true)) {
            return;
        }

        $payload = is_array($event->payload) ? $event->payload : [];
        $event->forceFill([
            'status' => 'processing',
            'attempts' => (int) $event->attempts + 1,
        ])->save();

        try {
            app(StripeWebhookProcessor::class)->handle($payload);
            $event->forceFill([
                'status' => 'processed',
                'processed_at' => now(),
                'last_error' => null,
            ])->save();
        } catch (\Throwable $e) {
            $event->forceFill([
                'status' => 'failed',
                'last_error' => $e->getMessage(),
                'available_at' => now()->addSeconds(min(300, 15 * max(1, (int) $event->attempts))),
            ])->save();

            throw $e;
        }
    }
}
