<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class StripeBillingRolloutCommand extends Command
{
    protected $signature = 'mutqin:stripe-billing-rollout
                            {--target= : live or sandbox}
                            {--apply : Write Stripe changes (default is dry-run)}
                            {--create-sandbox-webhook : Create sandbox endpoint when BILLING_SANDBOX_WEBHOOK_URL is set}';

    protected $description = 'Sync billing webhook events and Customer Portal URLs (dry-run by default).';

    public function handle(): int
    {
        $target = strtolower(trim((string) $this->option('target')));
        if (! in_array($target, ['live', 'sandbox'], true)) {
            $this->error('--target=live or --target=sandbox is required.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $rollout = config('billing_rollout');
        $profile = $rollout[$target] ?? [];
        $events = $rollout['webhook_events'] ?? [];
        $portal = $rollout['portal'] ?? [];

        $secret = $this->resolveSecret($target);
        if ($secret === '') {
            $this->error($target === 'live'
                ? 'STRIPE_SECRET_KEY must be sk_live_ for --target=live.'
                : 'STRIPE_SECRET_KEY must be sk_test_ (or use a sandbox-only env) for --target=sandbox.');

            return self::FAILURE;
        }

        if ($target === 'live' && ! $apply) {
            $this->warn('Live rollout is dry-run. Re-run with --apply after Phase 7 blockers are resolved and rollout is approved.');
        }

        $webhookId = trim((string) ($profile['webhook_endpoint_id'] ?? ''));
        $webhookUrl = trim((string) ($profile['webhook_url'] ?? ''));

        if ($target === 'sandbox' && $webhookId === '' && $this->option('create-sandbox-webhook')) {
            if ($webhookUrl === '') {
                $this->error('Set BILLING_SANDBOX_WEBHOOK_URL (public HTTPS, non-production) before --create-sandbox-webhook.');

                return self::FAILURE;
            }

            $this->line($apply ? 'Creating sandbox webhook…' : '[dry-run] Would create sandbox webhook at '.$webhookUrl);
            if ($apply) {
                $created = $this->stripePost($secret, 'webhook_endpoints', $this->webhookPayload($webhookUrl, $events));
                $webhookId = (string) ($created['id'] ?? '');
                if ($webhookId === '') {
                    $this->error('Sandbox webhook creation failed.');

                    return self::FAILURE;
                }
                $this->info('Sandbox webhook: '.$webhookId);
                $this->warn('Save STRIPE_SANDBOX_WEBHOOK_ENDPOINT_ID='.$webhookId.' and the whsec_ signing secret in your isolated sandbox app env.');
            }
        }

        if ($webhookId !== '') {
            $current = $this->stripeGet($secret, 'webhook_endpoints/'.$webhookId);
            $this->displayWebhookDiff($current, $events, $webhookUrl);
            if ($apply) {
                $payload = $this->formPayload([
                    'enabled_events' => $events,
                ]);
                if ($webhookUrl !== '' && ($current['url'] ?? '') !== $webhookUrl) {
                    $payload['url'] = $webhookUrl;
                }
                $this->stripePost($secret, 'webhook_endpoints/'.$webhookId, $payload);
                $this->info('Webhook '.$webhookId.' updated.');
            }
        } else {
            $this->warn('No webhook endpoint id for '.$target.'; skipped webhook sync.');
        }

        $portalId = trim((string) ($profile['portal_configuration_id'] ?? ''));
        if ($portalId === '') {
            $this->warn('No portal configuration id; skipped portal sync.');

            return self::SUCCESS;
        }

        $currentPortal = $this->stripeGet($secret, 'billing_portal/configurations/'.$portalId);
        $this->displayPortalDiff($currentPortal, $portal);

        if ($apply) {
            $body = [
                'default_return_url' => $portal['default_return_url'] ?? null,
                'business_profile' => array_filter([
                    'privacy_policy_url' => $portal['privacy_policy_url'] ?? null,
                    'terms_of_service_url' => $portal['terms_of_service_url'] ?? null,
                ], fn ($v) => is_string($v) && $v !== ''),
            ];
            $pause = $portal['subscription_pause'] ?? [];
            if (is_array($pause)) {
                $body['features']['subscription_pause'] = array_filter([
                    'enabled' => array_key_exists('enabled', $pause) ? (bool) $pause['enabled'] : null,
                    'mode' => is_string($pause['mode'] ?? null) ? $pause['mode'] : null,
                ], fn ($v) => $v !== null);
            }
            $this->stripePost($secret, 'billing_portal/configurations/'.$portalId, $this->formPayload(array_filter($body)));
            $this->info('Portal '.$portalId.' updated.');
        }

        return self::SUCCESS;
    }

    private function resolveSecret(string $target): string
    {
        $secret = trim((string) config('services.stripe.secret_key'));
        if ($target === 'live') {
            return str_starts_with($secret, 'sk_live_') ? $secret : '';
        }

        return str_starts_with($secret, 'sk_test_') ? $secret : trim((string) env('STRIPE_SANDBOX_SECRET_KEY', ''));
    }

    /**
     * @param  list<string>  $events
     * @return array<string, mixed>
     */
    private function webhookPayload(string $url, array $events): array
    {
        return $this->formPayload([
            'url' => $url,
            'description' => 'Mutqin billing (sandbox)',
            'enabled_events' => $events,
        ]);
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  list<string>  $desired
     */
    private function displayWebhookDiff(array $current, array $desired, string $expectedUrl): void
    {
        $this->line('Webhook '.($current['id'] ?? '(unknown)'));
        $this->line('  URL: '.($current['url'] ?? '').($expectedUrl !== '' && ($current['url'] ?? '') !== $expectedUrl ? ' → '.$expectedUrl : ''));
        $currentEvents = array_values((array) ($current['enabled_events'] ?? []));
        sort($currentEvents);
        $want = $desired;
        sort($want);
        $missing = array_diff($want, $currentEvents);
        $extra = array_diff($currentEvents, $want);
        if ($missing === [] && $extra === []) {
            $this->info('  Events already match rollout list ('.count($want).').');
        } else {
            if ($missing !== []) {
                $this->line('  + add: '.implode(', ', $missing));
            }
            if ($extra !== []) {
                $this->line('  - keep unless removed manually: '.implode(', ', $extra));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $desired
     */
    private function displayPortalDiff(array $current, array $desired): void
    {
        $this->line('Portal '.($current['id'] ?? ''));
        foreach ([
            'default_return_url' => $desired['default_return_url'] ?? null,
            'privacy_policy_url' => $desired['privacy_policy_url'] ?? null,
            'terms_of_service_url' => $desired['terms_of_service_url'] ?? null,
        ] as $label => $want) {
            $have = $label === 'default_return_url'
                ? ($current['default_return_url'] ?? null)
                : ($current['business_profile'][$label] ?? null);
            if ($want && $have !== $want) {
                $this->line("  {$label}: ".($have ?: '(null)').' → '.$want);
            }
        }

        $pause = $desired['subscription_pause'] ?? [];
        if (is_array($pause) && $pause !== []) {
            $havePause = (array) ($current['features']['subscription_pause'] ?? []);
            foreach (['enabled', 'mode'] as $key) {
                if (! array_key_exists($key, $pause)) {
                    continue;
                }
                $want = $pause[$key];
                $have = $havePause[$key] ?? null;
                if ($have !== $want) {
                    $this->line("  subscription_pause.{$key}: ".json_encode($have).' → '.json_encode($want));
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function stripeGet(string $secret, string $path, array $query = []): array
    {
        $response = Http::withToken($secret)
            ->acceptJson()
            ->get('https://api.stripe.com/v1/'.$path, $query);

        if (! $response->successful()) {
            $this->error('Stripe GET '.$path.' failed: '.$response->body());

            throw new \RuntimeException('Stripe GET failed');
        }

        return $response->json() ?? [];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function stripePost(string $secret, string $path, array $payload): array
    {
        $response = Http::withToken($secret)
            ->asForm()
            ->post('https://api.stripe.com/v1/'.$path, $payload);

        if (! $response->successful()) {
            $this->error('Stripe POST '.$path.' failed: '.$response->body());

            throw new \RuntimeException('Stripe POST failed');
        }

        return $response->json() ?? [];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function formPayload(array $payload): array
    {
        $flat = [];
        foreach ($payload as $key => $value) {
            if ($key === 'enabled_events' && is_array($value)) {
                foreach (array_values($value) as $index => $event) {
                    $flat["enabled_events[{$index}]"] = $event;
                }

                continue;
            }
            if ($key === 'business_profile' && is_array($value)) {
                foreach ($value as $subKey => $subValue) {
                    if (is_string($subValue) && $subValue !== '') {
                        $flat["business_profile[{$subKey}]"] = $subValue;
                    }
                }

                continue;
            }
            if ($key === 'features' && is_array($value)) {
                foreach ($value as $feature => $settings) {
                    if (! is_array($settings)) {
                        continue;
                    }
                    foreach ($settings as $subKey => $subValue) {
                        if (is_bool($subValue)) {
                            $flat["features[{$feature}][{$subKey}]"] = $subValue ? 'true' : 'false';
                        } elseif (is_string($subValue) && $subValue !== '') {
                            $flat["features[{$feature}][{$subKey}]"] = $subValue;
                        }
                    }
                }

                continue;
            }
            $flat[$key] = $value;
        }

        return $flat;
    }
}