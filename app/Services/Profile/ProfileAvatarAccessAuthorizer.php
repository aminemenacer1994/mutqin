<?php

namespace App\Services\Profile;

use App\Enums\ParentGuardianPermission;
use App\Models\User;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Services\Parent\ParentAccessAuthorizer;

class ProfileAvatarAccessAuthorizer
{
    public function __construct(
        private StudentAccessAuthorizer $teachers,
        private ParentAccessAuthorizer $parents,
    ) {}

    public function canView(?User $viewer, User $subject): bool
    {
        if ($subject->trashed()) {
            return false;
        }

        if ($viewer === null) {
            return false;
        }

        if ((int) $viewer->id === (int) $subject->id) {
            return true;
        }

        if ($this->teachers->allows($viewer, $subject)) {
            return true;
        }

        return $this->parents->allows($viewer, $subject, ParentGuardianPermission::ManageAvatar->value);
    }

    public function canManage(User $actor, User $subject): bool
    {
        if ($subject->trashed() || $actor->trashed()) {
            return false;
        }

        if ((int) $actor->id === (int) $subject->id) {
            return true;
        }

        return $this->parents->allows($actor, $subject, ParentGuardianPermission::ManageAvatar->value);
    }
}