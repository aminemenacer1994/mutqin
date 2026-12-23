<?php

namespace Database\Seeders;

use App\Enums\AccountRole;
use App\Models\TeacherBetaSetting;
use App\Models\User;
use App\Services\Auth\TeacherBetaAccountService;
use App\Services\Teacher\TeacherOnboardingMigration;
use App\Support\AdminEmails;
use App\Support\TeacherBeta;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Idempotent private-beta deploy seed: program settings, operator workspaces, and
 * full demo classroom data for authorised beta administrators.
 */
class TeacherBetaSeeder extends Seeder
{
    public function run(): void
    {
        if (! TeacherBeta::provisioningEnabled()) {
            $this->command?->warn('Skipped teacher beta seeding: APP_URL host does not match MUTQIN_TEACHER_BETA_HOST.');

            return;
        }

        $this->seedProgramSettings();
        $this->seedBetaAdministrators();
    }

    private function seedProgramSettings(): void
    {
        if (TeacherBetaSetting::query()->exists()) {
            $this->command?->info('Teacher beta program settings already present.');

            return;
        }

        TeacherBetaSetting::query()->create([
            'active' => true,
            'max_teachers' => null,
            'starts_at' => config('mutqin.teacher_beta.starts_at') ?: null,
            'ends_at' => config('mutqin.teacher_beta.ends_at') ?: null,
            'invite_ttl_hours' => (int) config('mutqin.teacher_beta.invite_link_ttl_hours', 168),
            'ai_daily_limit' => max(0, (int) config('mutqin.teacher_beta.ai_recite_daily_limit', 5)),
            'real_student_imports' => (bool) config('mutqin.teacher_beta.real_student_imports', false),
        ]);

        $this->command?->info('Teacher beta program settings seeded.');
    }

    private function seedBetaAdministrators(): void
    {
        $emails = TeacherBeta::betaAdministratorEmails();
        if ($emails === []) {
            $this->command?->warn('No beta administrator emails configured (MUTQIN_ADMIN_EMAILS).');

            return;
        }

        $operatorPassword = trim((string) config('mutqin.teacher_beta.operator_password', ''));
        $mayCreateUsers = strlen($operatorPassword) >= 8;

        if (! $mayCreateUsers) {
            $this->command?->warn(
                'Skipped operator account provisioning: set MUTQIN_TEACHER_BETA_OPERATOR_PASSWORD (8+ chars) to create or refresh login passwords.'
            );
        }

        $accounts = app(TeacherBetaAccountService::class);
        $migration = app(TeacherOnboardingMigration::class);
        $provisioned = 0;

        foreach ($emails as $email) {
            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

            if (! $user instanceof User) {
                if (! $mayCreateUsers) {
                    $this->command?->line("No account for {$email}; skipped.");

                    continue;
                }

                $user = new User;
                $user->forceFill([
                    'name' => $this->operatorDisplayName($email),
                    'email' => $email,
                    'account_role' => AccountRole::Individual->value,
                    'password' => Hash::make($operatorPassword),
                    'email_verified_at' => now(),
                    'password_set_at' => now(),
                    'locale' => 'en',
                    'is_admin' => true,
                ])->save();

                $this->command?->info("Created beta operator {$email}.");
            } else {
                $updates = [];
                if (! $user->is_admin) {
                    $updates['is_admin'] = true;
                }
                if ($user->email_verified_at === null) {
                    $updates['email_verified_at'] = now();
                }
                if ($mayCreateUsers) {
                    $updates['password'] = Hash::make($operatorPassword);
                    $updates['password_set_at'] = now();
                }
                if ($updates !== []) {
                    $user->forceFill($updates)->save();
                }
            }

            if (! TeacherBeta::isBetaAdministrator($user->fresh() ?? $user)) {
                throw new RuntimeException("Refusing to seed non-administrator mailbox [{$email}].");
            }

            $teacher = $accounts->provisionBetaAdministratorWorkspace($user->fresh() ?? $user);
            $migration->ensureBetaDemoClassroom($teacher->fresh() ?? $teacher);
            $provisioned++;
            $this->command?->info("Beta operator workspace seeded for {$email}.");
        }

        if ($provisioned > 0) {
            $this->command?->info("Teacher beta operators provisioned: {$provisioned}.");
        }
    }

    private function operatorDisplayName(string $email): string
    {
        $local = explode('@', AdminEmails::normalize($email), 2)[0] ?? 'operator';

        return 'Beta operator — '.ucfirst(str_replace(['.', '_', '-'], ' ', $local));
    }
}