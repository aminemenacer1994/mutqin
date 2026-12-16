<?php

namespace Database\Seeders;

use App\Models\TeacherBetaSetting;
use App\Support\TeacherBeta;
use Illuminate\Database\Seeder;

/**
 * Idempotent private-beta program defaults for beta.mutqin.ai deploys.
 */
class TeacherBetaSeeder extends Seeder
{
    public function run(): void
    {
        if (! TeacherBeta::provisioningEnabled()) {
            $this->command?->warn('Skipped teacher beta seeding: APP_URL host does not match MUTQIN_TEACHER_BETA_HOST.');

            return;
        }

        if (TeacherBetaSetting::query()->exists()) {
            $this->command?->info('Teacher beta settings already present.');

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
}