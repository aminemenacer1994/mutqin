<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Teacher\TeacherOnboardingMigration;
use App\Support\TeacherBeta;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Seeds the private-beta demo roster and classroom data without blocking HTTP. */
final class EnsureBetaDemoClassroomJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(
        public int $teacherUserId,
    ) {}

    public function handle(TeacherOnboardingMigration $migration): void
    {
        if (! TeacherBeta::enforced() && ! TeacherBeta::provisioningEnabled()) {
            return;
        }

        $teacher = User::query()->find($this->teacherUserId);
        if (! $teacher instanceof User || ! $teacher->isTeacher()) {
            return;
        }

        try {
            $migration->ensureBetaDemoClassroom($teacher);
        } catch (ValidationException $exception) {
            Log::warning('Beta demo classroom setup failed.', [
                'teacher_id' => $teacher->id,
                'errors' => $exception->errors(),
            ]);
        }
    }
}