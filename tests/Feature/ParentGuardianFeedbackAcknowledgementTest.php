<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\AssignmentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\ParentGuardianPermission;
use App\Enums\TeacherNoteKind;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\Organisation;
use App\Models\ParentGuardianFeedbackAcknowledgement;
use App\Models\ParentStudentLink;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherNote;
use App\Models\User;
use App\Notifications\LearningTaskNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ParentGuardianFeedbackAcknowledgementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableParentFeatures();
        $this->enableTeacherFeatures();
    }

    public function test_parent_marks_feedback_seen_without_changing_student_workflow(): void
    {
        $organisation = Organisation::factory()->create();
        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $organisation->id,
        ]);
        $parent = User::factory()->create(['account_role' => AccountRole::Parent->value]);
        $child = User::factory()->create(['account_role' => AccountRole::Student->value]);
        ParentStudentLink::factory()->approved()->create([
            'parent_user_id' => $parent->id,
            'student_user_id' => $child->id,
        ]);

        $group = $this->linkTeacherStudent($teacher, $child, $organisation);
        $assignment = TeacherAssignment::factory()->create([
            'teacher_id' => $teacher->id,
            'organisation_id' => $organisation->id,
            'learning_group_id' => $group->id,
        ]);
        $recipient = TeacherAssignmentRecipient::factory()->create([
            'teacher_assignment_id' => $assignment->id,
            'student_id' => $child->id,
            'status' => AssignmentStatus::Pending->value,
        ]);
        $note = TeacherNote::factory()->create([
            'teacher_id' => $teacher->id,
            'student_id' => $child->id,
            'organisation_id' => $organisation->id,
            'teacher_assignment_id' => $assignment->id,
            'kind' => TeacherNoteKind::Feedback->value,
            'body' => 'Steady and clear tone.',
            'read_at' => null,
        ]);

        $this->actingAs($parent)
            ->getJson(route('api.parent.shell'))
            ->assertOk()
            ->assertJsonPath('feedback.0.id', $note->id)
            ->assertJsonPath('feedback.0.seen', false)
            ->assertJsonPath('feedback.0.unread', true);

        $this->actingAs($parent)
            ->postJson(route('api.parent.children.feedback.seen', [$child, $note]))
            ->assertOk()
            ->assertJsonPath('seen', true);

        $note->refresh();
        $this->assertNull($note->read_at);
        $this->assertSame(AssignmentStatus::Pending, $recipient->fresh()->status);

        $this->actingAs($parent)
            ->getJson(route('api.parent.shell'))
            ->assertOk()
            ->assertJsonPath('feedback.0.seen', true)
            ->assertJsonPath('feedback.0.unread', false);

        $this->assertSame(1, ParentGuardianFeedbackAcknowledgement::query()->count());
    }

    public function test_duplicate_acknowledge_does_not_duplicate_teacher_notice(): void
    {
        $organisation = Organisation::factory()->create();
        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $organisation->id,
        ]);
        $parent = User::factory()->create(['account_role' => AccountRole::Parent->value, 'name' => 'Amina Guardian']);
        $child = User::factory()->create(['account_role' => AccountRole::Student->value]);
        ParentStudentLink::factory()->approved()->create([
            'parent_user_id' => $parent->id,
            'student_user_id' => $child->id,
        ]);
        $this->linkTeacherStudent($teacher, $child, $organisation);

        $note = TeacherNote::factory()->create([
            'teacher_id' => $teacher->id,
            'student_id' => $child->id,
            'organisation_id' => $organisation->id,
            'kind' => TeacherNoteKind::Feedback->value,
            'body' => 'Keep the pace measured.',
        ]);

        $this->actingAs($parent)->postJson(route('api.parent.children.feedback.seen', [$child, $note]))->assertOk();
        $this->actingAs($parent)->postJson(route('api.parent.children.feedback.seen', [$child, $note]))->assertOk();

        $notices = $teacher->notifications()
            ->where('type', LearningTaskNotification::class)
            ->get()
            ->filter(fn ($row) => ($row->data['type'] ?? '') === 'parent_feedback_seen');

        $this->assertCount(1, $notices);
    }

    public function test_feedback_seen_requires_view_messages_permission(): void
    {
        $parent = User::factory()->create(['account_role' => AccountRole::Parent->value]);
        $child = User::factory()->create(['account_role' => AccountRole::Student->value]);
        ParentStudentLink::factory()->approved()->create([
            'parent_user_id' => $parent->id,
            'student_user_id' => $child->id,
            'permissions' => [ParentGuardianPermission::ViewAssignments->value],
        ]);
        $note = TeacherNote::factory()->create([
            'student_id' => $child->id,
            'kind' => TeacherNoteKind::Feedback->value,
            'body' => 'Hidden from this guardian.',
        ]);

        $this->actingAs($parent)
            ->postJson(route('api.parent.children.feedback.seen', [$child, $note]))
            ->assertNotFound();
    }

    public function test_teacher_assignment_thread_shows_guardian_acknowledgement(): void
    {
        $organisation = Organisation::factory()->create();
        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $organisation->id,
        ]);
        $parent = User::factory()->create(['account_role' => AccountRole::Parent->value, 'name' => 'Umm Adam']);
        $child = User::factory()->create(['account_role' => AccountRole::Student->value]);
        ParentStudentLink::factory()->approved()->create([
            'parent_user_id' => $parent->id,
            'student_user_id' => $child->id,
        ]);
        $group = $this->linkTeacherStudent($teacher, $child, $organisation);
        $assignment = TeacherAssignment::factory()->create([
            'teacher_id' => $teacher->id,
            'organisation_id' => $organisation->id,
            'learning_group_id' => $group->id,
        ]);
        TeacherAssignmentRecipient::factory()->create([
            'teacher_assignment_id' => $assignment->id,
            'student_id' => $child->id,
        ]);
        $note = TeacherNote::factory()->create([
            'teacher_id' => $teacher->id,
            'student_id' => $child->id,
            'organisation_id' => $organisation->id,
            'teacher_assignment_id' => $assignment->id,
            'kind' => TeacherNoteKind::Feedback->value,
            'body' => 'Well paced.',
        ]);

        $this->actingAs($parent)->postJson(route('api.parent.children.feedback.seen', [$child, $note]))->assertOk();

        $payload = $this->actingAs($teacher)
            ->getJson(route('api.teacher.assignments'))
            ->assertOk()
            ->json('data.0.recipients.0.messages.0');

        $this->assertSame('Umm Adam', $payload['guardian_acknowledgements'][0]['parent_name'] ?? null);
    }

    private function linkTeacherStudent(User $teacher, User $student, Organisation $organisation): LearningGroup
    {
        $student->forceFill(['organisation_id' => $organisation->id])->save();
        $group = LearningGroup::factory()->create(['organisation_id' => $organisation->id]);
        foreach ([[$group, $teacher, MembershipRole::Teacher, false], [$group, $student, MembershipRole::Student, true]] as [$grp, $user, $role, $consent]) {
            GroupMembership::factory()->create([
                'learning_group_id' => $grp->id,
                'user_id' => $user->id,
                'membership_role' => $role->value,
                'status' => MembershipStatus::Approved->value,
                'analytics_consent_status' => $consent ? AnalyticsConsentStatus::Granted->value : AnalyticsConsentStatus::None->value,
                'analytics_consent_version' => $consent ? GroupMembership::ANALYTICS_CONSENT_VERSION : null,
                'analytics_consent_user_id' => $consent ? $user->id : null,
            ]);
        }

        return $group;
    }
}