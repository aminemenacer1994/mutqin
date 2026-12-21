<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\AssignmentStatus;
use App\Enums\LearningPlanItemStatus;
use App\Enums\LearningPlanStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\LearningPlan;
use App\Models\LearningPlanItem;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\TeacherAssignmentRecipient;
use App\Models\User;
use App\Services\Teacher\TeacherDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class LearningPlanImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
    }

    public function test_sample_rows_become_draft_plans_and_a_repeat_does_not_duplicate(): void
    {
        [$teacher, $students] = $this->classroom();

        $preview = $this->actingAs($teacher)->post('/api/teacher/learning-plan-imports/preview', [
            'file' => UploadedFile::fake()->createWithContent(
                'learning-plans-sample.csv',
                (string) file_get_contents(resource_path('learning-plan-import-samples/learning-plans-sample.csv')),
            ),
        ], ['Accept' => 'application/json']);

        $preview->assertOk();
        $this->assertSame(7, $preview->json('ready'), json_encode($preview->json('rows')));
        $this->assertSame(0, $preview->json('invalid'));

        $commit = $this->actingAs($teacher)->postJson(route('api.teacher.learning-plan-imports.commit'), [
            'rows' => $preview->json('rows'),
        ])->assertOk();

        $this->assertSame(5, $commit->json('created'), json_encode($commit->json('rows')));
        $this->assertSame(5, LearningPlan::query()->count());
        $this->assertSame(
            3,
            LearningPlan::query()->where('student_id', $students['sara']->id)->where('title', 'December Hifz')->firstOrFail()->items()->count(),
        );
        $omar = LearningPlan::query()->where('student_id', $students['omar']->id)->where('title', 'Morning circle plan')->firstOrFail();
        $this->assertSame('Review only', $omar->notes);
        $this->assertSame(LearningPlanStatus::Draft, $omar->status);
        $this->assertSame(2, $omar->items()->count());

        $again = $this->actingAs($teacher)->postJson(route('api.teacher.learning-plan-imports.preview'), [
            'rows' => $preview->json('rows'),
        ])->assertOk();
        $this->assertSame(0, $again->json('ready'));
        $this->assertSame(7, $again->json('duplicate'));

        $this->actingAs($teacher)->postJson(route('api.teacher.learning-plan-imports.commit'), [
            'rows' => $again->json('rows'),
        ])->assertOk()->assertJsonPath('created', 0);
        $this->assertSame(5, LearningPlan::query()->count());
    }

    public function test_an_invalid_task_stays_out_while_a_valid_plan_is_saved(): void
    {
        [$teacher] = $this->classroom();
        $pasted = implode("\n", [
            'plan_title,student,cadence,starts_on,ends_on,task_type,learning_category,surah,ayah_start,ayah_end,due_date',
            'Valid week,sara@example.test,weekly,2026-12-01,2026-12-08,Nazra,sabqi,Al-Fatihah,1,4,2026-12-03',
            'Broken week,omar@example.test,weekly,2026-12-01,2026-12-08,Nazra,sabqi,Al-Fatihah,1,8,2026-12-03',
        ]);

        $preview = $this->actingAs($teacher)->postJson(route('api.teacher.learning-plan-imports.preview'), [
            'pasted_text' => $pasted,
        ])->assertOk();
        $rows = $preview->json('rows');
        $this->assertTrue($rows[0]['valid']);
        $this->assertFalse($rows[1]['valid']);
        $this->assertSame('8', $rows[1]['fields']['ayah_end']);

        $this->actingAs($teacher)->postJson(route('api.teacher.learning-plan-imports.commit'), [
            'rows' => $rows,
        ])->assertOk()->assertJsonPath('created', 1);

        $this->assertDatabaseHas('learning_plans', ['title' => 'Valid week']);
        $this->assertDatabaseMissing('learning_plans', ['title' => 'Broken week']);
    }

    public function test_sample_files_parse_to_the_same_plans_and_warn_about_overlaps(): void
    {
        [$teacher] = $this->classroom();
        $signatures = [];
        foreach (['csv', 'json', 'md'] as $format) {
            $download = $this->actingAs($teacher)->get(route('api.teacher.learning-plan-imports.samples.download', ['format' => $format]));
            $download->assertOk();
            $preview = $this->actingAs($teacher)->post('/api/teacher/learning-plan-imports/preview', [
                'file' => UploadedFile::fake()->createWithContent('learning-plans-sample.'.$format, $download->streamedContent()),
            ], ['Accept' => 'application/json'])->assertOk();
            $this->assertSame(0, $preview->json('invalid'), $format);
            $signatures[$format] = $this->signature($preview->json('plans'));
        }

        $this->assertSame($signatures['csv'], $signatures['json']);
        $this->assertSame($signatures['csv'], $signatures['md']);
        $december = collect($signatures['csv'])->firstWhere('title', 'December Hifz');
        $this->assertSame('weekly', $december['cadence']);
        $this->assertSame(['2026-12-03', '2026-12-10', '2026-12-17'], array_column($december['tasks'], 'due_on'));
        $this->assertSame('Needs slower pacing', $december['requirements']);
        $omar = collect($signatures['csv'])->first(fn (array $plan) => $plan['title'] === 'Morning circle plan' && $plan['student'] === 'omar@example.test');
        $this->assertSame('Review only', $omar['requirements']);
        $this->assertSame('Revise Juz Amma', $omar['objective']);

        $preview = $this->actingAs($teacher)->post('/api/teacher/learning-plan-imports/preview', [
            'file' => UploadedFile::fake()->createWithContent(
                'learning-plans-sample.csv',
                (string) file_get_contents(resource_path('learning-plan-import-samples/learning-plans-sample.csv')),
            ),
        ], ['Accept' => 'application/json'])->assertOk();
        $decemberPlan = collect($preview->json('plans'))->first(fn (array $plan) => $plan['resolved']['title'] === 'December Hifz');
        $this->assertStringContainsString('Morning circle plan', implode(' ', $decemberPlan['warnings']));
    }

    public function test_missing_fields_and_conflicting_types_are_rejected(): void
    {
        [$teacher] = $this->classroom();
        $preview = $this->actingAs($teacher)->postJson(route('api.teacher.learning-plan-imports.preview'), [
            'rows' => [[
                'student' => 'sara@example.test',
                'cadence' => 'yearly',
                'starts_on' => '2026-12-01',
                'ends_on' => '2026-11-01',
                'task_type' => 'Sabaq',
                'learning_category' => 'manzil',
                'surah' => 'Not A Surah',
                'ayah_start' => '1',
                'ayah_end' => '2',
                'due_date' => '02/03/2026',
            ]],
        ])->assertOk();

        $plan = $preview->json('plans.0');
        $this->assertFalse($plan['valid']);
        $blob = implode(' ', array_merge($plan['errors'], $plan['tasks'][0]['errors']));
        $this->assertStringContainsString('Learning plan title is required.', $blob);
        $this->assertStringContainsString('daily, weekly, or monthly', $blob);
        $this->assertStringContainsString('End date must be on or after', $blob);
        $this->assertStringContainsString('different stages', $blob);
        $this->assertStringContainsString('Surah name', $blob);
        $this->assertStringContainsString('YYYY-MM-DD', $blob);

        $this->actingAs($teacher)->postJson(route('api.teacher.learning-plan-imports.commit'), [
            'plans' => $preview->json('plans'),
        ])->assertOk()->assertJsonPath('created', 0);
        $this->assertSame(0, LearningPlan::query()->count());
    }

    public function test_existing_drafts_are_replaced_only_after_confirmation(): void
    {
        [$teacher, $students] = $this->classroom();
        $existing = $this->actingAs($teacher)->postJson(route('api.teacher.learning-plans.store'), [
            'student_id' => $students['sara']->id,
            'title' => 'December Hifz',
            'cadence' => 'weekly',
            'starts_on' => '2026-12-01',
            'ends_on' => '2026-12-21',
            'notes' => 'Original requirements',
            'items' => [[
                'kind' => 'practice',
                'activity' => 'nazra',
                'hifz_category' => 'sabqi',
                'surah_number' => 1,
                'ayah_start' => 1,
                'ayah_end' => 1,
                'due_on' => '2026-12-02',
                'origin' => 'assigned',
            ]],
        ])->assertCreated()->json('plan');

        $rows = [[
            'plan_title' => 'December Hifz',
            'student' => 'sara@example.test',
            'learning_requirements' => 'Needs slower pacing',
            'cadence' => 'weekly',
            'starts_on' => '2026-12-01',
            'ends_on' => '2026-12-21',
            'learning_category' => 'sabaq',
            'task_type' => 'Hifz',
            'surah' => 'Al-Fatihah',
            'ayah_start' => '1',
            'ayah_end' => '4',
            'repetition_count' => '5',
            'instructions' => 'Listen then recite',
            'due_date' => '2026-12-03',
        ]];
        $preview = $this->actingAs($teacher)->postJson(route('api.teacher.learning-plan-imports.preview'), [
            'rows' => $rows,
        ])->assertOk();
        $this->assertTrue($preview->json('plans.0.requires_confirmation'));
        $this->assertSame(0, $preview->json('ready'));

        $this->actingAs($teacher)->postJson(route('api.teacher.learning-plan-imports.commit'), [
            'rows' => $preview->json('rows'),
        ])->assertOk()->assertJsonPath('created', 0);
        $this->assertSame('Original requirements', LearningPlan::query()->find($existing['id'])->notes);

        $confirmed = $preview->json('rows');
        $confirmed[0]['confirm_overwrite'] = true;
        $saved = $this->actingAs($teacher)->postJson(route('api.teacher.learning-plan-imports.commit'), [
            'rows' => $confirmed,
            'activate' => false,
        ])->assertOk();
        $this->assertSame(1, $saved->json('created'));
        $this->assertSame($existing['id'], $saved->json('plans.0.learning_plan_id'));
        $plan = LearningPlan::query()->find($existing['id']);
        $this->assertSame(LearningPlanStatus::Draft, $plan->status);
        $this->assertSame('Needs slower pacing', $plan->notes);
        $this->assertSame(4, (int) $plan->items()->first()->ayah_end);
        $this->assertSame(LearningPlanItemStatus::Planned, $plan->items()->first()->item_status);

        $this->actingAs($teacher)->postJson(route('api.teacher.learning-plans.status', $plan->id), [
            'status' => 'active',
        ])->assertOk();

        $blocked = $this->actingAs($teacher)->postJson(route('api.teacher.learning-plan-imports.preview'), [
            'rows' => $rows,
        ])->assertOk();
        $this->assertFalse($blocked->json('plans.0.valid'));
        $this->assertStringContainsString('assigned tasks', implode(' ', $blocked->json('plans.0.errors')));
        $blockedRows = $blocked->json('rows');
        $blockedRows[0]['confirm_overwrite'] = true;
        $this->actingAs($teacher)->postJson(route('api.teacher.learning-plan-imports.commit'), [
            'rows' => $blockedRows,
        ])->assertOk()->assertJsonPath('created', 0);
        $this->assertNotNull(LearningPlanItem::query()->where('learning_plan_id', $plan->id)->value('teacher_assignment_id'));

        $extra = $blocked->json('rows');
        $extra[0]['allow_duplicate'] = true;
        $this->actingAs($teacher)->postJson(route('api.teacher.learning-plan-imports.commit'), [
            'rows' => $extra,
            'activate' => false,
        ])->assertOk()->assertJsonPath('created', 1);
        $this->assertSame(2, LearningPlan::query()->where('title', 'December Hifz')->count());
        $this->assertSame(1, LearningPlan::query()->where('status', LearningPlanStatus::Active->value)->count());
    }

    public function test_activated_import_is_visible_to_the_student_and_stays_incomplete(): void
    {
        [$teacher, $students, $group] = $this->classroom();
        $this->enrol($teacher, 'Hidden Student', 'hidden@example.test', $group, consented: false);

        $preview = $this->actingAs($teacher)->post('/api/teacher/learning-plan-imports/preview', [
            'file' => UploadedFile::fake()->createWithContent(
                'learning-plans-sample.csv',
                (string) file_get_contents(resource_path('learning-plan-import-samples/learning-plans-sample.csv')),
            ),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->actingAs($teacher)->postJson(route('api.teacher.learning-plan-imports.commit'), [
            'rows' => $preview->json('rows'),
            'activate' => true,
        ])->assertOk()->assertJsonPath('created', 5);

        $this->assertSame(0, TeacherAssignmentRecipient::query()->where('status', AssignmentStatus::Completed->value)->count());
        $this->assertSame(0, LearningPlan::query()->where('student_id', User::query()->where('email', 'hidden@example.test')->value('id'))->count());

        $support = app(TeacherDashboardService::class)->learnerSupport($students['sara']);
        $learner = collect($support['circle']['learning_plans'] ?? [])->firstWhere('title', 'December Hifz');
        $this->assertIsArray($learner);
        $this->assertSame('Memorise the opening', $learner['student_goal']);
        $this->assertSame(0, $learner['progress']['completed']);
        $this->assertSame(3, $learner['progress']['total']);
        $this->assertSame('Listen then recite', $learner['items'][0]['instructions']);
        $this->assertNotSame('completed', $learner['items'][0]['task_status']);
        $this->assertSame(LearningPlanStatus::Active, LearningPlan::query()->where('title', 'Layla revision')->firstOrFail()->status);
    }

    public function test_a_student_cannot_import_learning_plans(): void
    {
        [, $students] = $this->classroom();
        $this->actingAs($students['sara'])->postJson(route('api.teacher.learning-plan-imports.preview'), [
            'pasted_text' => "plan_title,student\nNope,sara@example.test\n",
        ])->assertForbidden();
    }

    /**
     * @return array{0: User, 1: array<string, User>, 2: LearningGroup}
     */
    private function classroom(): array
    {
        $organisation = Organisation::factory()->create();
        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $organisation->id,
        ]);
        OrganisationMembership::query()->create([
            'user_id' => $teacher->id,
            'organisation_id' => $organisation->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
            'decided_by' => $teacher->id,
            'decided_at' => now(),
        ]);
        $group = LearningGroup::factory()->create([
            'organisation_id' => $organisation->id,
            'name' => 'Morning Halaqa',
        ]);
        GroupMembership::factory()->create([
            'learning_group_id' => $group->id,
            'user_id' => $teacher->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
        ]);

        $students = [];
        foreach ([
            'sara' => ['Sara Ahmed', 'sara@example.test'],
            'omar' => ['Omar Hassan', 'omar@example.test'],
            'layla' => ['Layla Mohamed', 'layla@example.test'],
        ] as $key => [$name, $email]) {
            $students[$key] = $this->enrol($teacher, $name, $email, $group);
        }

        return [$teacher, $students, $group];
    }

    /**
     * @param  list<array<string, mixed>>  $plans
     * @return list<array<string, mixed>>
     */
    private function signature(array $plans): array
    {
        $rows = [];
        foreach ($plans as $plan) {
            $tasks = [];
            foreach ($plan['tasks'] as $task) {
                $resolved = $task['resolved'];
                $tasks[] = [
                    'activity' => $resolved['activity'],
                    'hifz_category' => $resolved['hifz_category'],
                    'surah_number' => $resolved['surah_number'],
                    'ayah_start' => $resolved['ayah_start'],
                    'ayah_end' => $resolved['ayah_end'],
                    'due_on' => $resolved['due_on'],
                    'repetition_target' => $resolved['repetition_target'],
                    'instructions' => $resolved['instructions'],
                ];
            }
            $rows[] = [
                'title' => $plan['resolved']['title'],
                'student' => $plan['fields']['student'],
                'cadence' => $plan['resolved']['cadence'],
                'starts' => $plan['resolved']['starts_on'],
                'ends' => $plan['resolved']['ends_on'],
                'objective' => $plan['resolved']['learning_objective'],
                'requirements' => $plan['resolved']['learning_requirements'],
                'tasks' => $tasks,
            ];
        }
        usort($rows, fn (array $left, array $right) => [$left['title'], $left['student']] <=> [$right['title'], $right['student']]);

        return $rows;
    }

    private function enrol(User $teacher, string $name, string $email, LearningGroup $group, bool $consented = true): User
    {
        $student = User::factory()->create([
            'name' => $name,
            'email' => $email,
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $teacher->organisation_id,
        ]);
        GroupMembership::factory()->create([
            'learning_group_id' => $group->id,
            'user_id' => $student->id,
            'membership_role' => MembershipRole::Student->value,
            'status' => MembershipStatus::Approved->value,
            'analytics_consent_status' => $consented ? AnalyticsConsentStatus::Granted->value : AnalyticsConsentStatus::None->value,
            'analytics_consent_version' => $consented ? GroupMembership::ANALYTICS_CONSENT_VERSION : null,
            'analytics_consent_user_id' => $consented ? $student->id : null,
        ]);

        return $student;
    }
}
