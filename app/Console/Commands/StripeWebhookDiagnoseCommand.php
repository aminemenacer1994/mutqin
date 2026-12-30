<?php

namespace App\Console\Commands;

use App\Support\MutqinDomains;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class StripeWebhookDiagnoseCommand extends Command
{
    protected $signature = 'mutqin:stripe-webhook-diagnose
                            {--probe-url= : POST unsigned probe to this absolute webhook URL}';

    protected $description = 'Read-only billing webhook checks (env, route host, optional unsigned probe).';

    public function handle(): int
    {
        $webhookSecret = trim((string) config('services.stripe.webhook_secret'));
        $stripeSecret = trim((string) config('services.stripe.secret_key'));
        $live = str_starts_with($stripeSecret, 'sk_live_');
        $expectedUrl = 'https://'.MutqinDomains::appHost().'/api/stripe/webhook';

        $this->info('Expected webhook URL: '.$expectedUrl);
        $this->line('STRIPE_WEBHOOK_SECRET: '.($webhookSecret !== '' ? 'set (whsec_…)' : 'MISSING'));
        $this->line('STRIPE_SECRET_KEY mode: '.($stripeSecret === '' ? 'missing' : ($live ? 'live' : 'test')));
        $this->line('STRIPE_ACCOUNT_ID: '.(trim((string) config('services.stripe.account_id', '')) ?: '(unset — account guard skipped)'));

        $probe = trim((string) $this->option('probe-url'));
        if ($probe === '') {
            $probe = $expectedUrl;
        }

        try {
            $response = Http::timeout(15)->post($probe, ['id' => 'evt_diag_probe']);
            $this->line('Unsigned probe POST '.$probe.' → HTTP '.$response->status());
            if ($response->status() !== 400) {
                $this->warn('Expected HTTP 400 for unsigned payloads outside testing.');
            }
        } catch (\Throwable $e) {
            $this->error('Probe failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->line('If Stripe Dashboard shows persistent delivery failures:');
        $this->line('1. Match STRIPE_WEBHOOK_SECRET to the signing secret for endpoint '.config('billing_rollout.live.webhook_endpoint_id'));
        $this->line('2. Deploy inbox handlers + run pending billing migrations before replaying events.');
        $this->line('3. Check app logs for billing.webhook.received and 5xx during stripeGet inside the handler.');

        return $webhookSecret !== '' ? self::SUCCESS : self::FAILURE;
    }
}