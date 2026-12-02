<?php

namespace App\Services\Organisations;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\StudentImportRowStatus;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\StudentImportBatch;
use App\Models\User;

/**
 * Turns parsed cells into a reviewable row: class, institution, and existing account.
 * Duplicate names are not treated as the same student.
 */
final class StudentImportRowFinalizer
{
    public function __construct(
        private readonly StudentImportRowValidator $validator,
        private readonly StudentImportClassResolver $classes,
    ) {}

    /**
     * @param  array<string, mixed>  $fields
     * @return array{normalized: array<string, mixed>, errors: list<string>, status: StudentImportRowStatus, matched_user_id: int|null}
     */
    public function finalize(User $teacher, StudentImportBatch $batch, array $fields): array
    {
        $validation = $this->validator->validate($fields);
        /** @var array<string, mixed> $normalized */
        $normalized = $validation['normalized'];
        /** @var list<string> $errors */
        $errors = $validation['errors'];

        $resolved = $this->classes->resolve(
            $teacher,
            $batch,
            is_string($normalized['class_name'] ?? null) ? $normalized['class_name'] : null,
        );
        if ($resolved['error'] !== null) {
            $errors[] = $resolved['error'];
        } elseif ($resolved['group'] instanceof LearningGroup) {
            $normalized['learning_group_id'] = (int) $resolved['group']->id;
            if (($resolved['warning'] ?? null) === null && trim((string) ($normalized['class_name'] ?? '')) !== '') {
                $normalized['class_name'] = $resolved['group']->name;
            }
        }

        $matchedUserId = null;
        $email = $normalized['email'] ?? null;
        if (is_string($email) && $email !== '') {
            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
            if ($user instanceof User) {
                $matchedUserId = (int) $user->id;
                if ($user->organisation_id !== null && (int) $user->organisation_id !== (int) $batch->organisation_id) {
                    $errors[] = 'Student email belongs to another institution.';
                } elseif (! $this->canEnroll($user)) {
                    $errors[] = 'This email belongs to an account that cannot be enrolled as a student.';
                } elseif ($resolved['group'] instanceof LearningGroup && $this->alreadyEnrolled($user, $resolved['group'])) {
                    $normalized['already_enrolled'] = true;
                }
            }
        }

        $warnings = $validation['warnings'];
        if (is_string($resolved['warning'] ?? null) && $resolved['warning'] !== '') {
            $warnings[] = $resolved['warning'];
        }
        if ($warnings !== []) {
            $normalized['warnings'] = array_values($warnings);
        }

        $valid = $errors === [] && is_string($normalized['email'] ?? null) && $normalized['email'] !== '';

        return [
            'normalized' => $normalized,
            'errors' => array_values($errors),
            'status' => $valid ? StudentImportRowStatus::Valid : StudentImportRowStatus::Invalid,
            'matched_user_id' => $matchedUserId,
        ];
    }

    private function canEnroll(User $user): bool
    {
        if ($user->isStudent()) {
            return true;
        }

        return $user->account_role === null;
    }

    private function alreadyEnrolled(User $user, LearningGroup $group): bool
    {
        return GroupMembership::query()
            ->where('learning_group_id', $group->id)
            ->where('user_id', $user->id)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Approved->value)
            ->whereNull('archived_at')
            ->exists();
    }
}
