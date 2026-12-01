<?php

namespace App\Services\Organisations;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\GroupMembership;
use App\Models\User;
use App\Support\TeacherFeatures;
use Illuminate\Support\Collection;

/**
 * Teacher access requires an approved shared group and the student's own consent.
 * A shared organisation id is never enough.
 */
class StudentAccessAuthorizer
{
    public function allows(User $actor, User $student): bool
    {
        if (! TeacherFeatures::enabled()) {
            return false;
        }

        if ($actor->trashed() || $student->trashed()) {
            return false;
        }

        if ((int) $actor->id === (int) $student->id) {
            return false;
        }

        if (! $actor->isTeacher() || (! $this->isConfiguredAnchor($student) && ! $student->isStudent())) {
            return false;
        }

        if ($actor->organisation_id === null) {
            return false;
        }

        return $this->authorizedStudentIds($actor)->contains((int) $student->id);
    }

    /**
     * Active or archived students this teacher may open for historical review.
     */
    public function allowsHistorical(User $actor, User $student): bool
    {
        return $this->allows($actor, $student)
            || $this->archivedStudentIds($actor)->contains((int) $student->id);
    }

    /**
     * Students archived by this teacher (revoked memberships with archived_at).
     *
     * @return Collection<int, int>
     */
    public function archivedStudentIds(User $actor): Collection
    {
        $groupIds = $this->teacherGroupIds($actor);
        if ($groupIds->isEmpty()) {
            return collect();
        }

        return GroupMembership::query()
            ->whereIn('learning_group_id', $groupIds)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Revoked->value)
            ->whereNotNull('archived_at')
            ->where('user_id', '!=', $actor->id)
            ->whereHas('learningGroup', function ($query) use ($actor) {
                $query->where('organisation_id', $actor->organisation_id);
            })
            ->whereHas('user', function ($query) {
                $query->where(function ($inner) {
                    $inner->where('account_role', AccountRole::Student->value)
                        ->orWhereHas('accountRoles', function ($roles) {
                            $roles->where('role', AccountRole::Student->value);
                        });
                });
            })
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    /**
     * @return Collection<int, int>
     */
    public function teacherGroupIds(User $actor): Collection
    {
        if (! TeacherFeatures::enabled()) {
            return collect();
        }

        if ($actor->trashed() || ! $actor->isTeacher() || $actor->organisation_id === null) {
            return collect();
        }

        return GroupMembership::query()
            ->where('user_id', $actor->id)
            ->where('membership_role', MembershipRole::Teacher->value)
            ->where('status', MembershipStatus::Approved->value)
            ->whereHas('learningGroup', function ($query) use ($actor) {
                $query->where('organisation_id', $actor->organisation_id);
            })
            ->pluck('learning_group_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    /**
     * Students this teacher may see. Organisation matching alone never qualifies.
     *
     * @return Collection<int, int>
     */
    public function authorizedStudentIds(User $actor): Collection
    {
        $groupIds = $this->teacherGroupIds($actor);
        if ($groupIds->isEmpty()) {
            return collect();
        }

        return GroupMembership::query()
            ->whereIn('learning_group_id', $groupIds)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Approved->value)
            ->where('analytics_consent_status', AnalyticsConsentStatus::Granted->value)
            ->where('analytics_consent_version', GroupMembership::ANALYTICS_CONSENT_VERSION)
            ->whereColumn('analytics_consent_user_id', 'user_id')
            ->where('user_id', '!=', $actor->id)
            ->whereHas('learningGroup', function ($query) use ($actor) {
                $query->where('organisation_id', $actor->organisation_id);
            })
            ->whereHas('user', function ($query) {
                $query->where(function ($inner) {
                    $inner->where('account_role', AccountRole::Student->value)
                        ->orWhereHas('accountRoles', function ($roles) {
                            $roles->where('role', AccountRole::Student->value);
                        });
                    $anchors = $this->configuredAnchorEmails();
                    if ($anchors !== []) {
                        $inner->orWhere(function ($emailQuery) use ($anchors) {
                            foreach ($anchors as $email) {
                                $emailQuery->orWhereRaw('LOWER(email) = ?', [$email]);
                            }
                        });
                    }
                });
            })
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    private function isConfiguredAnchor(User $student): bool
    {
        $email = strtolower(trim((string) $student->email));

        return $email !== '' && in_array($email, $this->configuredAnchorEmails(), true);
    }

    /**
     * @return list<string>
     */
    private function configuredAnchorEmails(): array
    {
        $configured = config('mutqin.teacher_anchor_student_emails', []);
        if (! is_array($configured)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $email): string => strtolower(trim((string) $email)),
            $configured,
        )));
    }
}
