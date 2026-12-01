<?php

namespace App\Services\Organisations;

use App\Enums\AnalyticsConsentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\User;
use App\Support\TeacherFeatures;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Membership decisions are made by the member. A teacher cannot approve
 * another person or record analytics consent on their behalf.
 */
class GroupMembershipService
{
    public function accept(User $actor, GroupMembership $membership): GroupMembership
    {
        TeacherFeatures::abortUnlessEnabled();
        Gate::forUser($actor)->authorize('accept', $membership);

        $membership->forceFill([
            'status' => MembershipStatus::Approved->value,
            'decided_by' => $actor->id,
            'decided_at' => now(),
        ])->save();

        return $membership->refresh();
    }

    public function reject(User $actor, GroupMembership $membership): GroupMembership
    {
        TeacherFeatures::abortUnlessEnabled();
        Gate::forUser($actor)->authorize('reject', $membership);

        $membership->forceFill([
            'status' => MembershipStatus::Rejected->value,
            'decided_by' => $actor->id,
            'decided_at' => now(),
            'analytics_consent_status' => AnalyticsConsentStatus::None->value,
            'analytics_consent_at' => null,
            'analytics_consent_version' => null,
            'analytics_consent_user_id' => null,
        ])->save();

        return $membership->refresh();
    }

    public function grantAnalyticsConsent(User $actor, GroupMembership $membership): GroupMembership
    {
        TeacherFeatures::abortUnlessEnabled();
        Gate::forUser($actor)->authorize('grantAnalyticsConsent', $membership);

        $membership->forceFill([
            'analytics_consent_status' => AnalyticsConsentStatus::Granted->value,
            'analytics_consent_at' => now(),
            'analytics_consent_version' => GroupMembership::ANALYTICS_CONSENT_VERSION,
            'analytics_consent_user_id' => $actor->id,
        ])->save();

        return $membership->refresh();
    }

    public function revokeAnalyticsConsent(User $actor, GroupMembership $membership): GroupMembership
    {
        TeacherFeatures::abortUnlessEnabled();
        Gate::forUser($actor)->authorize('revokeAnalyticsConsent', $membership);

        $membership->forceFill([
            'analytics_consent_status' => AnalyticsConsentStatus::Revoked->value,
            'analytics_consent_at' => now(),
            'analytics_consent_version' => null,
            'analytics_consent_user_id' => $actor->id,
        ])->save();

        return $membership->refresh();
    }

    public function requestJoin(User $student, LearningGroup $group): GroupMembership
    {
        TeacherFeatures::abortUnlessEnabled();
        Gate::forUser($student)->authorize('requestJoin', $group);

        return DB::transaction(function () use ($student, $group) {
            $existing = GroupMembership::query()
                ->where('learning_group_id', $group->id)
                ->where('user_id', $student->id)
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->membership_role !== MembershipRole::Student) {
                throw ValidationException::withMessages([
                    'group' => 'This group membership cannot be requested.',
                ]);
            }

            if ($existing && $existing->status === MembershipStatus::Approved) {
                throw ValidationException::withMessages([
                    'group' => 'You already belong to this group.',
                ]);
            }

            if ($existing) {
                $existing->forceFill([
                    'membership_role' => MembershipRole::Student->value,
                    'status' => MembershipStatus::Pending->value,
                    'decided_by' => null,
                    'decided_at' => null,
                    'analytics_consent_status' => AnalyticsConsentStatus::None->value,
                    'analytics_consent_at' => null,
                    'analytics_consent_version' => null,
                    'analytics_consent_user_id' => null,
                ])->save();

                return $existing->refresh();
            }

            $membership = new GroupMembership;
            $membership->forceFill([
                'learning_group_id' => $group->id,
                'user_id' => $student->id,
                'membership_role' => MembershipRole::Student->value,
                'status' => MembershipStatus::Pending->value,
                'analytics_consent_status' => AnalyticsConsentStatus::None->value,
            ])->save();

            return $membership->refresh();
        });
    }

    public function joinAsTeacher(User $teacher, LearningGroup $group): GroupMembership
    {
        TeacherFeatures::abortUnlessEnabled();
        Gate::forUser($teacher)->authorize('teach', $group);

        return DB::transaction(function () use ($teacher, $group) {
            $existing = GroupMembership::query()
                ->where('learning_group_id', $group->id)
                ->where('user_id', $teacher->id)
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->membership_role !== MembershipRole::Teacher) {
                throw ValidationException::withMessages([
                    'group' => 'A student membership cannot be converted into a teacher membership.',
                ]);
            }

            if ($existing && $existing->status === MembershipStatus::Approved) {
                return $existing;
            }

            if ($existing) {
                $existing->forceFill([
                    'membership_role' => MembershipRole::Teacher->value,
                    'status' => MembershipStatus::Approved->value,
                    'decided_by' => $teacher->id,
                    'decided_at' => now(),
                ])->save();

                return $existing->refresh();
            }

            $membership = new GroupMembership;
            $membership->forceFill([
                'learning_group_id' => $group->id,
                'user_id' => $teacher->id,
                'membership_role' => MembershipRole::Teacher->value,
                'status' => MembershipStatus::Approved->value,
                'decided_by' => $teacher->id,
                'decided_at' => now(),
                'analytics_consent_status' => AnalyticsConsentStatus::None->value,
            ])->save();

            return $membership->refresh();
        });
    }

    public function teacherApprove(User $teacher, GroupMembership $membership): GroupMembership
    {
        TeacherFeatures::abortUnlessEnabled();
        Gate::forUser($teacher)->authorize('review', $membership);

        if ($membership->status !== MembershipStatus::Pending) {
            throw ValidationException::withMessages([
                'membership' => 'Only a pending request can be approved.',
            ]);
        }

        $consented = $membership->analytics_consent_status === AnalyticsConsentStatus::Granted
            && $membership->analytics_consent_version === GroupMembership::ANALYTICS_CONSENT_VERSION
            && (int) $membership->analytics_consent_user_id === (int) $membership->user_id;

        if (! $consented) {
            throw ValidationException::withMessages([
                'membership' => 'The student has not allowed practice sharing.',
            ]);
        }

        $membership->forceFill([
            'status' => MembershipStatus::Approved->value,
            'decided_by' => $teacher->id,
            'decided_at' => now(),
        ])->save();

        return $membership->refresh();
    }

    public function teacherReject(User $teacher, GroupMembership $membership): GroupMembership
    {
        TeacherFeatures::abortUnlessEnabled();
        Gate::forUser($teacher)->authorize('review', $membership);

        if ($membership->status !== MembershipStatus::Pending) {
            throw ValidationException::withMessages([
                'membership' => 'Only a pending request can be rejected.',
            ]);
        }

        $this->closeMembership($membership, $teacher);

        return $membership->refresh();
    }

    public function teacherRemove(User $teacher, GroupMembership $membership): GroupMembership
    {
        TeacherFeatures::abortUnlessEnabled();
        Gate::forUser($teacher)->authorize('review', $membership);

        if ($membership->status !== MembershipStatus::Approved) {
            throw ValidationException::withMessages([
                'membership' => 'Only an approved student can be removed.',
            ]);
        }

        $this->closeMembership($membership, $teacher);

        return $membership->refresh();
    }

    /**
     * Archive an active student from this teacher's classes without deleting their account.
     */
    public function teacherArchiveStudent(User $teacher, User $student): int
    {
        TeacherFeatures::abortUnlessEnabled();
        abort_unless($teacher->isTeacher() && $student->isStudent(), 404);

        $groupIds = app(StudentAccessAuthorizer::class)->teacherGroupIds($teacher);
        if ($groupIds->isEmpty()) {
            throw ValidationException::withMessages([
                'student' => 'No classes are available to archive this student from.',
            ]);
        }

        $memberships = GroupMembership::query()
            ->whereIn('learning_group_id', $groupIds)
            ->where('user_id', $student->id)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Approved->value)
            ->get();

        if ($memberships->isEmpty()) {
            throw ValidationException::withMessages([
                'student' => 'This student is not on your active roster.',
            ]);
        }

        foreach ($memberships as $membership) {
            Gate::forUser($teacher)->authorize('review', $membership);
            $this->archiveMembership($membership, $teacher);
        }

        return $memberships->count();
    }

    /**
     * Restore a previously archived student to the active roster in this teacher's classes.
     */
    public function teacherRestoreStudent(User $teacher, User $student): int
    {
        TeacherFeatures::abortUnlessEnabled();
        abort_unless($teacher->isTeacher() && $student->isStudent(), 404);

        $groupIds = app(StudentAccessAuthorizer::class)->teacherGroupIds($teacher);
        if ($groupIds->isEmpty()) {
            throw ValidationException::withMessages([
                'student' => 'No archived class memberships were found.',
            ]);
        }

        $memberships = GroupMembership::query()
            ->whereIn('learning_group_id', $groupIds)
            ->where('user_id', $student->id)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Revoked->value)
            ->whereNotNull('archived_at')
            ->get();

        if ($memberships->isEmpty()) {
            throw ValidationException::withMessages([
                'student' => 'This student is not archived in your classes.',
            ]);
        }

        foreach ($memberships as $membership) {
            Gate::forUser($teacher)->authorize('review', $membership);
            $this->restoreArchivedMembership($membership, $teacher);
        }

        return $memberships->count();
    }

    /**
     * Move a student to another class in the same active organisation.
     * Consent is not copied; the destination membership starts pending.
     */
    public function transfer(User $actor, GroupMembership $membership, LearningGroup $destination): GroupMembership
    {
        TeacherFeatures::abortUnlessEnabled();

        $membership->loadMissing(['learningGroup', 'user']);
        $source = $membership->learningGroup;
        $student = $membership->user;
        abort_unless($source instanceof LearningGroup && $student instanceof User, 404);

        if ((int) $source->organisation_id !== (int) $destination->organisation_id) {
            throw ValidationException::withMessages([
                'group' => 'Transfers stay inside the same institution.',
            ]);
        }

        if ((int) $source->id === (int) $destination->id) {
            throw ValidationException::withMessages([
                'group' => 'Choose a different class.',
            ]);
        }

        $isTeacher = $actor->isTeacher()
            && (int) $actor->organisation_id === (int) $source->organisation_id;
        $isSelf = (int) $actor->id === (int) $student->id;

        if ($isTeacher) {
            Gate::forUser($actor)->authorize('review', $membership);
        } elseif (! $isSelf) {
            abort(403);
        }

        return DB::transaction(function () use ($actor, $membership, $destination, $student, $isTeacher) {
            if ($membership->status === MembershipStatus::Approved || $membership->status === MembershipStatus::Pending) {
                $this->closeMembership($membership, $isTeacher ? $actor : $student);
            }

            return $this->requestJoin($student, $destination);
        });
    }

    private function closeMembership(GroupMembership $membership, User $teacher): void
    {
        $membership->forceFill([
            'status' => MembershipStatus::Rejected->value,
            'decided_by' => $teacher->id,
            'decided_at' => now(),
            'archived_at' => null,
            'archived_by' => null,
            'archive_consent_snapshot' => null,
            'analytics_consent_status' => AnalyticsConsentStatus::None->value,
            'analytics_consent_at' => null,
            'analytics_consent_version' => null,
            'analytics_consent_user_id' => null,
        ])->save();
    }

    private function archiveMembership(GroupMembership $membership, User $teacher): void
    {
        $snapshot = [
            'analytics_consent_status' => $membership->analytics_consent_status?->value ?? (string) $membership->analytics_consent_status,
            'analytics_consent_at' => $membership->analytics_consent_at?->toIso8601String(),
            'analytics_consent_version' => $membership->analytics_consent_version,
            'analytics_consent_user_id' => $membership->analytics_consent_user_id,
        ];

        $membership->forceFill([
            'status' => MembershipStatus::Revoked->value,
            'decided_by' => $teacher->id,
            'decided_at' => now(),
            'archived_at' => now(),
            'archived_by' => $teacher->id,
            'archive_consent_snapshot' => $snapshot,
            'analytics_consent_status' => AnalyticsConsentStatus::None->value,
            'analytics_consent_at' => null,
            'analytics_consent_version' => null,
            'analytics_consent_user_id' => null,
        ])->save();
    }

    private function restoreArchivedMembership(GroupMembership $membership, User $teacher): void
    {
        $snapshot = is_array($membership->archive_consent_snapshot) ? $membership->archive_consent_snapshot : [];
        $consentStatus = (string) ($snapshot['analytics_consent_status'] ?? AnalyticsConsentStatus::None->value);
        $consentStatus = AnalyticsConsentStatus::tryFrom($consentStatus) ?? AnalyticsConsentStatus::None;
        $consentAt = isset($snapshot['analytics_consent_at']) && is_string($snapshot['analytics_consent_at'])
            ? Carbon::parse($snapshot['analytics_consent_at'])
            : null;

        $membership->forceFill([
            'status' => MembershipStatus::Approved->value,
            'decided_by' => $teacher->id,
            'decided_at' => now(),
            'archived_at' => null,
            'archived_by' => null,
            'archive_consent_snapshot' => null,
            'analytics_consent_status' => $consentStatus->value,
            'analytics_consent_at' => $consentAt,
            'analytics_consent_version' => $snapshot['analytics_consent_version'] ?? null,
            'analytics_consent_user_id' => $snapshot['analytics_consent_user_id'] ?? null,
        ])->save();
    }
}

