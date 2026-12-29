<?php

namespace App\Services\Organisations;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\StudentImportBatchStatus;
use App\Enums\StudentImportRowStatus;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\OrganisationMembership;
use App\Models\StudentImportBatch;
use App\Models\StudentImportRow;
use App\Models\User;
use App\Support\TeacherFeatures;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Writes reviewed import rows into live teaching records (never during analysis).
 */
class StudentImportCommitService
{
    public function __construct(private readonly StudentImportClassResolver $classes) {}

    public function commit(User $teacher, StudentImportBatch $batch): StudentImportBatch
    {
        TeacherFeatures::abortUnlessEnabled();
        Gate::forUser($teacher)->authorize('manage', $batch);
        Gate::forUser($teacher)->authorize('manage', $batch->learningGroup);

        if ($teacher->organisation_id === null || (int) $teacher->organisation_id !== (int) $batch->organisation_id) {
            throw ValidationException::withMessages([
                'batch' => 'This import belongs to another institution.',
            ]);
        }

        $alreadyCompleted = false;
        $batch = DB::transaction(function () use ($batch, &$alreadyCompleted): StudentImportBatch {
            $locked = StudentImportBatch::query()->lockForUpdate()->findOrFail($batch->id);
            if ($locked->status === StudentImportBatchStatus::Completed && (int) $locked->rows_imported > 0) {
                $alreadyCompleted = true;

                return $locked;
            }

            if (! in_array($locked->status, [StudentImportBatchStatus::Ready, StudentImportBatchStatus::ReviewRequired], true)) {
                throw ValidationException::withMessages([
                    'batch' => 'This import batch is not ready to commit.',
                ]);
            }

            $locked->forceFill([
                'status' => StudentImportBatchStatus::Importing,
                'importing_started_at' => now(),
                'progress_percent' => 0,
                'error_summary' => null,
            ])->save();

            return $locked;
        });

        if ($alreadyCompleted) {
            return $batch->refresh();
        }

        $rows = StudentImportRow::query()
            ->where('student_import_batch_id', $batch->id)
            ->where('status', StudentImportRowStatus::Valid)
            ->orderBy('id')
            ->get();

        if ($rows->isEmpty()) {
            $batch->forceFill([
                'status' => StudentImportBatchStatus::Failed,
                'rows_imported' => 0,
                'failed_at' => now(),
                'progress_percent' => 100,
                'error_summary' => 'Import failed: no students were saved.',
            ])->save();

            throw ValidationException::withMessages([
                'batch' => 'No valid student rows are ready to import.',
            ]);
        }

        $organisationId = (int) $batch->organisation_id;
        $imported = 0;
        $failed = 0;
        $seenEmails = [];

        $total = max(1, $rows->count());
        foreach ($rows as $index => $row) {
            try {
                DB::transaction(function () use ($row, $batch, $organisationId, $teacher, &$imported, &$seenEmails): void {
                    $normalized = is_array($row->normalized) ? $row->normalized : [];
                    $email = strtolower(trim((string) ($normalized['email'] ?? '')));
                    $name = trim((string) ($normalized['name'] ?? ''));
                    if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        throw new \RuntimeException('Missing email.');
                    }

                    if (isset($seenEmails[$email])) {
                        throw new \RuntimeException('Duplicate email in this import.');
                    }
                    $seenEmails[$email] = true;

                    $resolved = $this->classes->resolve(
                        $teacher,
                        $batch,
                        is_string($normalized['class_name'] ?? null) ? $normalized['class_name'] : null,
                    );
                    if ($resolved['error'] !== null || ! $resolved['group'] instanceof LearningGroup) {
                        throw new \RuntimeException($resolved['error'] ?? 'You cannot import students into this class.');
                    }
                    Gate::forUser($teacher)->authorize('manage', $resolved['group']);

                    $user = $this->findOrCreateStudent($email, $name, $organisationId);
                    if ($user->organisation_id === null) {
                        $user->forceFill(['organisation_id' => $organisationId])->save();
                    } elseif ((int) $user->organisation_id !== $organisationId) {
                        throw new \RuntimeException('Student email belongs to another institution.');
                    }

                    if (! $user->isStudent() && $user->account_role !== null) {
                        throw new \RuntimeException('This email belongs to an account that cannot be enrolled as a student.');
                    }

                    if ($name !== '') {
                        $currentName = trim((string) $user->name);
                        if ($currentName === '' || strcasecmp($currentName, $name) !== 0) {
                            $user->forceFill(['name' => $name])->save();
                        }
                    }

                    $this->ensureOrganisationMembership($user, $organisationId, $teacher);
                    $this->ensureEnrolledGroupMembership($user, $resolved['group'], $teacher);

                    $row->forceFill([
                        'status' => StudentImportRowStatus::Imported,
                        'matched_user_id' => $user->id,
                    ])->save();
                    $imported++;
                });
            } catch (\Throwable $e) {
                report($e);
                $row->forceFill([
                    'status' => StudentImportRowStatus::Failed,
                    'errors' => array_merge($row->errors ?? [], [$e->getMessage()]),
                ])->save();
                $failed++;
            }

            $batch->forceFill([
                'progress_percent' => (int) min(99, round((($index + 1) / $total) * 100)),
            ])->save();
        }

        // Never report a successful import unless at least one record persisted.
        if ($imported === 0) {
            $batch->forceFill([
                'status' => StudentImportBatchStatus::Failed,
                'rows_imported' => 0,
                'failed_at' => now(),
                'progress_percent' => 100,
                'error_summary' => $failed > 0
                    ? "Import failed: {$failed} row(s) could not be saved."
                    : 'Import failed: no students were saved.',
            ])->save();
        } else {
            $batch->forceFill([
                'status' => StudentImportBatchStatus::Completed,
                'rows_imported' => $imported,
                'completed_at' => now(),
                'progress_percent' => 100,
                'error_summary' => $failed > 0 ? "{$failed} row(s) failed during import." : null,
            ])->save();
        }

        $batch = $batch->refresh();
        if ((int) $batch->rows_imported > 0) {
            $this->recordFirstRealStudent($teacher);
        }
        $this->recordImportOutcome($teacher, $batch, $failed);
        app(StudentImportBatchService::class)->discardStoredFiles($batch);

        return $batch;
    }

    private function recordImportOutcome(User $teacher, StudentImportBatch $batch, int $failed): void
    {
        try {
            $imported = (int) $batch->rows_imported;
            $feature = $imported > 0 && $failed === 0
                ? 'import-complete'
                : ($imported > 0 ? 'import-partial' : 'import-failed');
            app(\App\Services\TeacherBeta\TeacherBetaEventRecorder::class)
                ->studentImportOutcome($teacher, (int) $batch->id, $feature, $imported, $failed);
        } catch (\Throwable $error) {
            report($error);
        }
    }

    private function recordFirstRealStudent(User $teacher): void
    {
        try {
            $events = app(\App\Services\TeacherBeta\TeacherBetaEventRecorder::class);
            $hasReal = User::query()
                ->where('organisation_id', $teacher->organisation_id)
                ->where('account_role', \App\Enums\AccountRole::Student->value)
                ->where('email', 'not like', '%'.\App\Services\TeacherBeta\TeacherBetaEventRecorder::DEMO_STUDENT_EMAIL_SUFFIX)
                ->exists();
            if ($hasReal) {
                $events->firstRealStudentAdded($teacher);
            }
        } catch (\Throwable $error) {
            report($error);
        }
    }

    private function findOrCreateStudent(string $email, string $name, int $organisationId): User
    {
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
        if ($user instanceof User) {
            return $user;
        }

        $user = new User;
        try {
            $user->forceFill([
                'name' => $name !== '' ? $name : $email,
                'email' => $email,
                'password' => Hash::make(Str::password(32)),
                'account_role' => AccountRole::Student->value,
                'organisation_id' => $organisationId,
            ])->save();
        } catch (QueryException $exception) {
            $existing = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
            if ($existing instanceof User) {
                return $existing;
            }

            throw $exception;
        }

        return $user;
    }

    private function ensureOrganisationMembership(User $user, int $organisationId, User $teacher): void
    {
        $membership = OrganisationMembership::query()
            ->where('user_id', $user->id)
            ->where('organisation_id', $organisationId)
            ->first();

        if ($membership !== null && $membership->membership_role !== MembershipRole::Student) {
            throw new \RuntimeException('This email belongs to an account that cannot be enrolled as a student.');
        }

        if ($membership !== null && $membership->status === MembershipStatus::Approved) {
            return;
        }

        OrganisationMembership::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'organisation_id' => $organisationId,
            ],
            [
                'membership_role' => MembershipRole::Student->value,
                'status' => MembershipStatus::Approved->value,
                'decided_by' => $teacher->id,
                'decided_at' => now(),
            ],
        );
    }

    private function ensureEnrolledGroupMembership(User $user, LearningGroup $group, User $teacher): void
    {
        $existing = GroupMembership::query()
            ->where('learning_group_id', $group->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing !== null && $existing->membership_role !== MembershipRole::Student) {
            throw new \RuntimeException('This person is already in the class with a different role.');
        }

        if ($existing !== null
            && $existing->status === MembershipStatus::Approved
            && $existing->analytics_consent_status === AnalyticsConsentStatus::Granted
            && $existing->analytics_consent_version === GroupMembership::ANALYTICS_CONSENT_VERSION
            && (int) $existing->analytics_consent_user_id === (int) $user->id
            && $existing->archived_at === null) {
            return;
        }

        $at = now();
        $membership = $existing ?? new GroupMembership;
        $membership->forceFill([
            'learning_group_id' => $group->id,
            'user_id' => $user->id,
            'membership_role' => MembershipRole::Student->value,
            'status' => MembershipStatus::Approved->value,
            'decided_by' => $teacher->id,
            'decided_at' => $at,
            'archived_at' => null,
            'archived_by' => null,
            'analytics_consent_status' => AnalyticsConsentStatus::Granted->value,
            'analytics_consent_at' => $at,
            'analytics_consent_version' => GroupMembership::ANALYTICS_CONSENT_VERSION,
            'analytics_consent_user_id' => $user->id,
        ])->save();
    }
}
