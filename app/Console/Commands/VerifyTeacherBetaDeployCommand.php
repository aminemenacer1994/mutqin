<?php

namespace App\Console\Commands;

use App\Support\MutqinDomains;
use App\Support\ParentFeatures;
use App\Support\TeacherBeta;
use Illuminate\Console\Command;

/**
 * Validates that this deployment is configured for beta.mutqin.ai (Option B).
 */
class VerifyTeacherBetaDeployCommand extends Command
{
    protected $signature = 'mutqin:verify-teacher-beta-deploy';

    protected $description = 'Check env alignment for the teacher-only beta on beta.mutqin.ai';

    private const CANONICAL_HOST = 'beta.mutqin.ai';

    public function handle(): int
    {
        $failures = 0;

        $this->line('Teacher beta deploy checks (Option B: '.self::CANONICAL_HOST.')');
        $this->newLine();

        if (! TeacherBeta::enabled()) {
            $this->error('MUTQIN_TEACHER_BETA_ENABLED is not true.');
            $failures++;
        } else {
            $this->info('Teacher beta flag: enabled');
        }

        $configuredHost = TeacherBeta::host();
        if ($configuredHost !== self::CANONICAL_HOST) {
            $this->error("MUTQIN_TEACHER_BETA_HOST is \"{$configuredHost}\", expected ".self::CANONICAL_HOST.'.');
            $failures++;
        } else {
            $this->info('Beta enforcement host: '.self::CANONICAL_HOST);
        }

        $appHost = MutqinDomains::normalizeHost((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if ($appHost !== self::CANONICAL_HOST) {
            $this->error("APP_URL host is \"{$appHost}\", expected ".self::CANONICAL_HOST.'.');
            $failures++;
        } else {
            $this->info('APP_URL host: '.self::CANONICAL_HOST);
        }

        if (! TeacherBeta::provisioningEnabled()) {
            $this->warn('Provisioning (invite-teacher) is off: APP_URL host must match the beta host.');
            $failures++;
        } else {
            $this->info('Invite provisioning: ready');
        }

        if (! (bool) config('mutqin.teacher_features_enabled')) {
            $this->error('MUTQIN_TEACHER_FEATURES_ENABLED is not true.');
            $failures++;
        } else {
            $this->info('Teacher features: enabled');
        }

        if (ParentFeatures::enabled()) {
            $this->warn('MUTQIN_PARENT_FEATURES_ENABLED is true; beta should keep this false.');
            $failures++;
        } else {
            $this->info('Parent features: disabled (expected on beta)');
        }

        $marketing = MutqinDomains::normalizeHost((string) config('mutqin.domains.marketing_host'));
        $app = MutqinDomains::normalizeHost((string) config('mutqin.domains.app_host'));
        if ($marketing !== self::CANONICAL_HOST || $app !== self::CANONICAL_HOST) {
            $this->error("MUTQIN_MARKETING_HOST / MUTQIN_APP_HOST should both be ".self::CANONICAL_HOST." (got marketing={$marketing}, app={$app}).");
            $failures++;
        } else {
            $this->info('Marketing / app hosts: '.self::CANONICAL_HOST);
        }

        if (! TeacherBeta::billingDisabled()) {
            $this->warn('MUTQIN_TEACHER_BETA_BILLING_DISABLED is not true.');
        } else {
            $this->info('Beta billing: disabled');
        }

        if (filter_var(config('app.show_demo_accounts'), FILTER_VALIDATE_BOOL)) {
            $this->error('SHOW_DEMO_ACCOUNTS is true; set SHOW_DEMO_ACCOUNTS=false on the teacher beta.');
            $failures++;
        } else {
            $this->info('Demo login on /login: disabled');
        }

        if (! \App\Support\GoogleOAuthConfig::isConfigured()) {
            $this->warn('Google OAuth is not configured (optional). Continue with Google stays hidden until GOOGLE_CLIENT_ID/SECRET are set.');
        } else {
            $redirect = trim((string) config('services.google.redirect'));
            if (! str_contains($redirect, self::CANONICAL_HOST)) {
                $this->warn('GOOGLE_REDIRECT_URI should include '.self::CANONICAL_HOST.' (got: '.$redirect.')');
            } else {
                $this->info('Google OAuth: configured for beta host');
            }
        }

        $this->newLine();

        if ($failures > 0) {
            $this->error("{$failures} check(s) failed. Set env vars in Laravel Cloud, redeploy, then run: php artisan config:cache");

            return self::FAILURE;
        }

        $this->info('All checks passed. Browse https://beta.mutqin.ai/ — guests should reach register, not the public homepage.');

        return self::SUCCESS;
    }
}