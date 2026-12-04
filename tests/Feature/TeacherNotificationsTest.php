<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\User;
use App\Notifications\LearningTaskNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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

    public function test_teacher_inbox_paginates_same_timestamp_rows_without_duplicates(): void
    {
        $teacher = User::factory()->create(['account_role' => AccountRole::Teacher->value]);
        $ids = [];

        foreach (['one', 'two', 'three'] as $key) {
            $teacher->notify(new LearningTaskNotification('student-submission:'.$key, [
                'type' => 'student_submission',
                'title' => $key,
                'body' => $key,
                'href' => '/teacher?view=assignments',
            ]));
            $ids[] = (string) $teacher->notifications()->latest('created_at')->firstOrFail()->id;
        }

        // An unrelated payload must not consume a page slot, even when it has
        // the same timestamp as the visible teacher notices.
        $teacher->notify(new LearningTaskNotification('parent-homework:ignored', [
            'type' => 'parent_homework',
            'title' => 'Ignored',
            'body' => 'Ignored',
            'href' => '/parent',
        ]));
        $ids[] = (string) $teacher->notifications()->latest('created_at')->firstOrFail()->id;

        $timestamp = Carbon::parse('2026-12-01 12:00:00');
        $teacher->notifications()->whereIn('id', $ids)->update(['created_at' => $timestamp]);

        $firstPage = $this->actingAs($teacher)
            ->getJson(route('api.teacher.notifications.index').'?limit=2')
            ->assertOk()
            ->json();
        $secondPage = $this->actingAs($teacher)
            ->getJson(route('api.teacher.notifications.index').'?limit=2&cursor='.$firstPage['next_cursor'])
            ->assertOk()
            ->json();

        $firstIds = collect($firstPage['notifications'])->pluck('id');
        $secondIds = collect($secondPage['notifications'])->pluck('id');

        $this->assertCount(2, $firstIds);
        $this->assertCount(1, $secondIds);
        $this->assertCount(0, $firstIds->intersect($secondIds));
        $this->assertSame('student_submission', $firstPage['notifications'][0]['type']);
        $this->assertSame('student_submission', $secondPage['notifications'][0]['type']);
    }
}
