<?php

namespace App\Services\Teacher\AssignmentImport;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\User;
use App\Services\Organisations\StudentAccessAuthorizer;
use Illuminate\Support\Collection;

/**
 * Matches a row to a shared student or a class the teacher already teaches.
 * A name that matches more than one student is left for the teacher to choose.
 */
final class AssignmentImportStudentResolver
{
    public function __construct(private readonly StudentAccessAuthorizer $access) {}

    /**
     * @param  array<string, string|null>  $fields
     * @param  Collection<int, User>  $students
     * @param  Collection<int, LearningGroup>  $groups
     * @return array{errors: list<string>, student_id: int|null, student_ids: list<int>, learning_group_id: int|null, student_name: string|null, class_name: string|null, candidates: list<array{id: int, name: string, email: string}>}
     */
    public function resolve(User $teacher, array $fields, Collection $students, Collection $groups): array
    {
        $errors = [];
        $attemptedStudent = $this->attemptedStudent($fields);
        $student = $this->student($fields, $students, $errors);
        $group = $this->group($fields['class_name'] ?? null, $groups, $errors);

        if ($student instanceof User && $group instanceof LearningGroup && ! $this->enrolled($student, $group)) {
            $errors[] = 'That student is not in this class.';
        }

        $studentIds = [];
        if ($student instanceof User) {
            $studentIds = [(int) $student->id];
        } elseif (! $attemptedStudent && $group instanceof LearningGroup && ! $this->hasBlockingIdentityError($errors)) {
            $studentIds = $this->classRecipients($teacher, $group);
            if ($studentIds === []) {
                $errors[] = 'No students in this class have approved practice sharing.';
            }
        }

        $candidates = $this->candidates($errors);
        $classAssignment = ! $attemptedStudent && $studentIds !== [] && $group instanceof LearningGroup;

        return [
            'errors' => $errors,
            'student_id' => $student instanceof User ? (int) $student->id : null,
            'student_ids' => $studentIds,
            'learning_group_id' => $classAssignment ? (int) $group->id : null,
            'student_name' => $student instanceof User ? (string) $student->name : null,
            'class_name' => $group instanceof LearningGroup ? (string) $group->name : null,
            'candidates' => $candidates,
        ];
    }

    /**
     * @param  array<string, string|null>  $fields
     * @param  Collection<int, User>  $students
     * @param  list<string>  $errors
     */
    private function student(array $fields, Collection $students, array &$errors): ?User
    {
        $id = $fields['student_id'] ?? null;
        if ($id !== null && preg_match('/^\d+$/', $id) === 1) {
            $match = $students->first(fn (User $user) => (int) $user->id === (int) $id);
            if (! $match instanceof User) {
                $errors[] = 'No shared student matches this identifier.';

                return null;
            }
            if (! $this->textAgrees($fields, $match)) {
                $errors[] = 'Selected student does not match the student name or email.';

                return null;
            }

            return $match;
        }

        $email = $fields['student_email'] ?? null;
        if ($email !== null) {
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Student email is not valid.';

                return null;
            }

            return $this->unique(
                $students->filter(fn (User $user) => strcasecmp((string) $user->email, $email) === 0)->values(),
                $errors,
            );
        }

        $token = $fields['student'] ?? null;
        if ($token !== null) {
            if (str_contains($token, '@')) {
                if (! filter_var($token, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'Student email is not valid.';

                    return null;
                }

                return $this->unique(
                    $students->filter(fn (User $user) => strcasecmp((string) $user->email, $token) === 0)->values(),
                    $errors,
                );
            }
            if (preg_match('/^\d+$/', $token) === 1) {
                return $this->unique(
                    $students->filter(fn (User $user) => (int) $user->id === (int) $token)->values(),
                    $errors,
                );
            }

            return $this->byName($students, $token, $errors);
        }

        $name = $fields['student_name'] ?? null;
        if ($name !== null) {
            return $this->byName($students, $name, $errors);
        }

        return null;
    }

    /**
     * @param  Collection<int, User>  $matches
     * @param  list<string>  $errors
     */
    private function unique(Collection $matches, array &$errors): ?User
    {
        if ($matches->count() === 1) {
            /** @var User $user */
            $user = $matches->first();

            return $user;
        }
        if ($matches->isEmpty()) {
            $errors[] = 'No shared student matches this identifier.';
        }

        return null;
    }

    /**
     * @param  Collection<int, User>  $students
     * @param  list<string>  $errors
     */
    private function byName(Collection $students, string $name, array &$errors): ?User
    {
        $needle = $this->fold($name);
        $matches = $students->filter(fn (User $user) => $this->fold((string) $user->name) === $needle)->values();
        if ($matches->count() === 1) {
            /** @var User $user */
            $user = $matches->first();

            return $user;
        }
        if ($matches->isEmpty()) {
            $errors[] = 'No shared student matches this name.';

            return null;
        }

        $errors[] = 'ambiguous_student';
        $this->rememberCandidates($matches);

        return null;
    }

    /** @var list<array{id: int, name: string, email: string}> */
    private array $pendingCandidates = [];

    /**
     * @param  Collection<int, User>  $matches
     */
    private function rememberCandidates(Collection $matches): void
    {
        $this->pendingCandidates = $matches->map(fn (User $user) => [
            'id' => (int) $user->id,
            'name' => (string) $user->name,
            'email' => (string) $user->email,
        ])->values()->all();
    }

    /**
     * @param  list<string>  $errors
     * @return list<array{id: int, name: string, email: string}>
     */
    private function candidates(array &$errors): array
    {
        $candidates = $this->pendingCandidates;
        $this->pendingCandidates = [];
        if (! in_array('ambiguous_student', $errors, true)) {
            return [];
        }

        $errors = array_values(array_filter(
            $errors,
            fn (string $error) => $error !== 'ambiguous_student',
        ));
        $errors[] = 'More than one shared student uses this name. Choose the correct student.';

        return $candidates;
    }

    /**
     * @param  Collection<int, LearningGroup>  $groups
     * @param  list<string>  $errors
     */
    private function group(?string $name, Collection $groups, array &$errors): ?LearningGroup
    {
        if ($name === null || trim($name) === '') {
            return null;
        }
        if (preg_match('/^\d+$/', $name) === 1) {
            $match = $groups->first(fn (LearningGroup $group) => (int) $group->id === (int) $name);

            return $match instanceof LearningGroup ? $match : $this->missingClass($errors);
        }

        $needle = $this->fold($name);
        $matches = $groups->filter(fn (LearningGroup $group) => $this->fold((string) $group->name) === $needle)->values();
        if ($matches->count() === 1) {
            /** @var LearningGroup $group */
            $group = $matches->first();

            return $group;
        }
        if ($matches->isEmpty()) {
            return $this->missingClass($errors);
        }

        $errors[] = 'More than one class uses this name. Choose the class by its id.';

        return null;
    }

    /**
     * @param  list<string>  $errors
     */
    private function missingClass(array &$errors): null
    {
        $errors[] = 'No class with this name is available to you.';

        return null;
    }

    /**
     * @return list<int>
     */
    private function classRecipients(User $teacher, LearningGroup $group): array
    {
        $authorized = $this->access->authorizedStudentIds($teacher);

        return GroupMembership::query()
            ->where('learning_group_id', $group->id)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Approved->value)
            ->whereIn('user_id', $authorized->isEmpty() ? [0] : $authorized->all())
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function enrolled(User $student, LearningGroup $group): bool
    {
        return GroupMembership::query()
            ->where('learning_group_id', $group->id)
            ->where('user_id', $student->id)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Approved->value)
            ->exists();
    }

    /**
     * @param  array<string, string|null>  $fields
     */
    private function textAgrees(array $fields, User $student): bool
    {
        $email = $fields['student_email'] ?? null;
        if ($email !== null && strcasecmp($email, (string) $student->email) !== 0) {
            return false;
        }
        $token = $fields['student'] ?? null;
        if ($token !== null && ! $this->tokenMatches($token, $student)) {
            return false;
        }
        $name = $fields['student_name'] ?? null;
        if ($name !== null && $this->fold($name) !== $this->fold((string) $student->name)) {
            return false;
        }

        return true;
    }

    private function tokenMatches(string $token, User $student): bool
    {
        if (str_contains($token, '@')) {
            return strcasecmp($token, (string) $student->email) === 0;
        }
        if (preg_match('/^\d+$/', $token) === 1) {
            return (int) $token === (int) $student->id;
        }

        return $this->fold($token) === $this->fold((string) $student->name);
    }

    /**
     * @param  array<string, string|null>  $fields
     */
    private function attemptedStudent(array $fields): bool
    {
        foreach (['student', 'student_email', 'student_name', 'student_id'] as $key) {
            if (($fields[$key] ?? null) !== null && trim((string) $fields[$key]) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $errors
     */
    private function hasBlockingIdentityError(array $errors): bool
    {
        foreach ($errors as $error) {
            if ($error !== 'ambiguous_student') {
                return true;
            }
        }

        return false;
    }

    private function fold(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }
}
