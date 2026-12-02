<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\User;
use App\Notifications\LearningTaskNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
    }

    public function test_teacher_inbox_lists_submissions_and_marks_read(): void
    {
        $teacher = User::factory()->create(['account_role' => AccountRole::Teacher->value]);

        $teacher->notify(new LearningTaskNotification('student-submission:1:1', [
            'type' => 'student_submission',
            'title' => 'Task submitted',
            'body' => 'A student submitted work for review.',
            'href' => '/teacher?view=assignments&assignment_recipient=1',
            'teacher_assignment_recipient_id' => 1,
        ]));
        $teacher->notify(new LearningTaskNotification('parent-homework:1', [
            'type' => 'parent_homework',
            'title' => 'Should not appear',
            'body' => 'Parent-only type',
            'href' => '/parent',
        ]));

        $list = $this->actingAs($teacher)
            ->getJson(route('api.teacher.notifications.index'))
            ->assertOk()
            ->json();

        $this->assertSame(1, $list['unread_count']);
        $this->assertCount(1, $list['notifications']);
        $this->assertSame('student_submission', $list['notifications'][0]['type']);

        $id = $list['notifications'][0]['id'];

        $this->actingAs($teacher)
            ->postJson(route('api.teacher.notifications.read', $id))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
    }
}