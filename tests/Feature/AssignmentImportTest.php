<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\ParentStudentLink;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AssignmentImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
        $this->enableParentFeatures();
    }

    public function test_sample_templates_import_and_a_repeat_does_not_duplicate(): void
    {
        [$teacher, $students, $group] = $this->classroom();
        $parent = User::factory()->create(['account_role' => AccountRole::Parent->value]);
        ParentStudentLink::factory()->approved()->create([
            'parent_user_id' => $parent->id,
            'student_user_id' => $students['sara']->id,
        ]);

        foreach (['csv', 'json', 'md'] as $format) {
            TeacherAssignment::query()->delete();
            $preview = $this->actingAs($teacher)->post('/api/teacher/assignment-imports/preview', [
                'file' => $this->sampleUpload($format),
            ], ['Accept' => 'application/json']);
            $preview->assertOk();
            $this->assertSame(4, $preview->json('ready'), $format.' '.json_encode($preview->json('rows')));
            $this->assertSame(0, $preview->json('invalid'));

            $commit = $this->actingAs($teacher)->postJson(route('api.teacher.assignment-imports.commit'), [
                'rows' => $preview->json('rows'),
            ])->assertOk();
            $this->assertSame(4, $commit->json('created'));

            $this->assertDatabaseHas('teacher_assignments', [
                'teacher_id' => $teacher->id,
                'title' => 'Al-Fatihah Nazra',
                'activity' => 'nazra',
                'surah_number' => 1,
                'ayah_start' => 1,
                'ayah_end' => 7,
                'repetition_target' => 3,
                'feedback' => 'Read clearly',
            ]);
            $classAssignment = TeacherAssignment::query()->where('title', 'Mulk revision')->first();
            $this->assertNotNull($classAssignment);
            $this->assertSame($group->id, (int) $classAssignment->learning_group_id);
            $this->assertEqualsCanonicalizing(
                [$students['sara']->id, $students['omar']->id, $students['layla']->id],
                TeacherAssignmentRecipient::query()->where('teacher_assignment_id', $classAssignment->id)->pluck('student_id')->all(),
            );
            $this->assertSame(6, TeacherAssignmentRecipient::query()->count());

            $again = $this->actingAs($teacher)->postJson(route('api.teacher.assignment-imports.commit'), [
                'rows' => $preview->json('rows'),
            ])->assertOk();
            $this->assertSame(0, $again->json('created'));
            $this->assertSame(4, TeacherAssignment::query()->count());
        }

        $this->actingAs($teacher)->getJson(route('api.teacher.assignments'))
            ->assertOk()
            ->assertJsonFragment(['title' => 'Al-Fatihah Nazra']);

        $this->actingAs($students['sara'])->getJson(route('api.me.assignments.index'))
            ->assertOk()
            ->assertJsonFragment(['title' => 'Al-Fatihah Nazra']);

        $this->actingAs($parent)->getJson(route('api.parent.shell'))
            ->assertOk()
            ->assertJsonFragment(['title' => 'Al-Fatihah Nazra']);
    }

    public function test_invalid_rows_stay_unchanged_and_valid_rows_still_import(): void
    {
        [$teacher, $students] = $this->classroom();
        $pasted = implode("\n", [
            'student,title,assignment_type,learning_category,surah,ayah_start,ayah_end,due_date,repetition_count',
            'sara@example.test,Valid Nazra,Nazra,sabqi,The Opening,1,4,2026-12-20,2',
            'missing@example.test,Missing student,Sabaq,,Al-Baqarah,1,3,2026-12-20,1',
            'omar@example.test,Bad ayah,Revision,sabqi,Al-Fatihah,1,8,2026-12-20,',
            'omar@example.test,Bad surah,Tajweed,sabqi,Not A Surah,1,2,2026-12-20,',
            'layla@example.test,Bad date,Manzil,,18,1,5,02/03/2026,',
            'sara@example.test; omar@example.test,Shared passage,Sabqi,,الكهف,1,3,2026-12-21,4',
        ]);

        $preview = $this->actingAs($teacher)->postJson(route('api.teacher.assignment-imports.preview'), [
            'pasted_text' => $pasted,
        ])->assertOk();

        $rows = $preview->json('rows');
        $this->assertCount(7, $rows);
        $this->assertTrue($rows[0]['valid']);
        $this->assertFalse($rows[1]['valid']);
        $this->assertStringContainsString('No shared student', implode(' ', $rows[1]['errors']));
        $this->assertSame('missing@example.test', $rows[1]['fields']['student']);
        $this->assertFalse($rows[2]['valid']);
        $this->assertStringContainsString('7 ayahs', implode(' ', $rows[2]['errors']));
        $this->assertSame('8', $rows[2]['fields']['ayah_end']);
        $this->assertFalse($rows[3]['valid']);
        $this->assertStringContainsString('Surah name', implode(' ', $rows[3]['errors']));
        $this->assertSame('Not A Surah', $rows[3]['fields']['surah']);
        $this->assertFalse($rows[4]['valid']);
        $this->assertStringContainsString('YYYY-MM-DD', implode(' ', $rows[4]['errors']));
        $this->assertSame('02/03/2026', $rows[4]['fields']['due_date']);
        $this->assertTrue($rows[5]['valid']);
        $this->assertTrue($rows[6]['valid']);
        $this->assertSame(18, $rows[5]['resolved']['surah_number']);
        $this->assertSame($students['sara']->id, $rows[5]['resolved']['student_id']);
        $this->assertSame($students['omar']->id, $rows[6]['resolved']['student_id']);

        $commit = $this->actingAs($teacher)->postJson(route('api.teacher.assignment-imports.commit'), [
            'rows' => $rows,
        ])->assertOk();
        $this->assertSame(3, $commit->json('created'));
        $this->assertSame(3, TeacherAssignment::query()->count());
        $this->assertDatabaseMissing('teacher_assignments', ['title' => 'Bad ayah']);
        $this->assertDatabaseMissing('teacher_assignments', ['title' => 'Missing student']);
    }

    public function test_ambiguous_names_are_flagged_until_the_teacher_chooses(): void
    {
        [$teacher] = $this->classroom();
        $this->enrol($teacher, 'Amina Yusuf', 'amina.one@example.test');
        $this->enrol($teacher, 'Amina Yusuf', 'amina.two@example.test');

        $preview = $this->actingAs($teacher)->postJson(route('api.teacher.assignment-imports.preview'), [
            'rows' => [[
                'student' => 'Amina Yusuf',
                'title' => 'Opening sabaq',
                'assignment_type' => 'Sabaq',
                'surah' => 'Al-Fatihah',
                'ayah_start' => '1',
                'ayah_end' => '3',
                'due_date' => '2026-12-19',
            ]],
        ])->assertOk();

        $this->assertFalse($preview->json('rows.0.valid'));
        $this->assertCount(2, $preview->json('rows.0.resolved.candidates'));
        $chosen = $preview->json('rows.0');
        $chosen['fields']['student_id'] = (string) $preview->json('rows.0.resolved.candidates.0.id');

        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-imports.commit'), [
            'rows' => [$chosen],
        ])->assertOk()->assertJsonPath('created', 1);

        $this->assertSame(1, TeacherAssignmentRecipient::query()->where('student_id', $chosen['fields']['student_id'])->count());
    }

    public function test_hifz_without_a_stage_and_a_conflicting_category_are_rejected(): void
    {
        [$teacher] = $this->classroom();
        $preview = $this->actingAs($teacher)->postJson(route('api.teacher.assignment-imports.preview'), [
            'rows' => [
                [
                    'student' => 'sara@example.test',
                    'title' => 'Hifz without stage',
                    'assignment_type' => 'Hifz',
                    'surah' => '1',
                    'ayah_start' => '1',
                    'ayah_end' => '2',
                    'due_date' => '2026-12-20',
                ],
                [
                    'student' => 'sara@example.test',
                    'title' => 'Conflicting stage',
                    'assignment_type' => 'Sabaq',
                    'learning_category' => 'manzil',
                    'surah' => '1',
                    'ayah_start' => '1',
                    'ayah_end' => '2',
                    'due_date' => '2026-12-20',
                ],
            ],
        ])->assertOk();

        $this->assertStringContainsString('Learning category is required for Hifz', implode(' ', $preview->json('rows.0.errors')));
        $this->assertStringContainsString('different stages', implode(' ', $preview->json('rows.1.errors')));
        $this->assertSame(0, TeacherAssignment::query()->count());
    }

    public function test_a_student_cannot_import_assignments(): void
    {
        [, $students] = $this->classroom();
        $this->actingAs($students['sara'])->postJson(route('api.teacher.assignment-imports.preview'), [
            'pasted_text' => "student,title\nsara@example.test,Nope\n",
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
        $this->enrol($teacher, 'Hidden Student', 'hidden@example.test', $group, consented: false);

        return [$teacher, $students, $group];
    }

    private function enrol(User $teacher, string $name, string $email, ?LearningGroup $group = null, bool $consented = true): User
    {
        $group ??= LearningGroup::query()->where('organisation_id', $teacher->organisation_id)->firstOrFail();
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

    private function sampleUpload(string $format): UploadedFile
    {
        $file = match ($format) {
            'json' => 'assignments-sample.json',
            'md' => 'assignments-sample.md',
            default => 'assignments-sample.csv',
        };

        return UploadedFile::fake()->createWithContent(
            $file,
            (string) file_get_contents(resource_path('assignment-import-samples/'.$file)),
        );
    }
}
