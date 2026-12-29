<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\LearningGroupInvitationStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\StudentImportBatchStatus;
use App\Enums\StudentImportRowStatus;
use App\Jobs\CommitStudentImportBatchJob;
use App\Jobs\ProcessStudentImportBatchJob;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\LearningGroupInvitation;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\StudentImportBatch;
use App\Models\StudentImportRow;
use App\Models\User;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Services\Organisations\StudentImportProcessingService;
use App\Support\Registration\OrganisationName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
        Bus::fake([ProcessStudentImportBatchJob::class, CommitStudentImportBatchJob::class]);
        Storage::fake('student_imports');
        config(['mutqin.student_import.disk' => 'student_imports']);
    }

    public function test_csv_import_stays_in_staging_until_commit(): void
    {
        [$teacher, $group] = $this->managedClassroom();
        $csv = "email,name\nnew.student@example.test,New Student\n";

        $response = $this->actingAs($teacher)->postJson(route('api.teacher.groups.imports.store', $group), [
            'files' => [
                UploadedFile::fake()->createWithContent('roster.csv', $csv),
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('rows.0.normalized.email', 'new.student@example.test');
        $batchId = $response->json('id');
        $this->assertNotNull($batchId);

        $batch = StudentImportBatch::query()->findOrFail($batchId);
        $this->assertSame(StudentImportBatchStatus::Ready, $batch->status);
        $this->assertSame(1, $batch->rows_valid);
        $this->assertDatabaseMissing('users', ['email' => 'new.student@example.test']);

        $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $batch))->assertOk();
        $this->assertDatabaseHas('users', ['email' => 'new.student@example.test']);
        $this->assertDatabaseHas('group_memberships', [
            'learning_group_id' => $group->id,
            'status' => MembershipStatus::Approved->value,
        ]);
        $this->assertTrue(
            app(StudentAccessAuthorizer::class)
                ->authorizedStudentIds($teacher)
                ->contains(User::query()->where('email', 'new.student@example.test')->value('id')),
        );
    }

    public function test_unsupported_binary_doc_is_reported_on_batch(): void
    {
        [$teacher, $group] = $this->managedClassroom();

        $response = $this->actingAs($teacher)->postJson(route('api.teacher.groups.imports.store', $group), [
            'files' => [
                UploadedFile::fake()->createWithContent('legacy.doc', 'not-a-real-doc', 'application/msword'),
            ],
        ]);

        $response->assertCreated();
        app(StudentImportProcessingService::class)->process((int) $response->json('id'));

        $show = $this->actingAs($teacher)->getJson(route('api.teacher.imports.show', $response->json('id')))->assertOk();
        $this->assertSame('unsupported', $show->json('files.0.status'));
        $this->assertStringContainsString('.doc', (string) $show->json('files.0.error_message'));
    }

    public function test_pasted_text_import_parses_tab_separated_rows(): void
    {
        [$teacher, $group] = $this->managedClassroom();

        $response = $this->actingAs($teacher)->postJson(route('api.teacher.groups.imports.store', $group), [
            'pasted_text' => "email\tname\npaste.student@example.test\tPaste Student\n",
        ]);

        $response->assertCreated();
        app(StudentImportProcessingService::class)->process((int) $response->json('id'));

        $show = $this->actingAs($teacher)->getJson(route('api.teacher.imports.show', $response->json('id')))->assertOk();
        $this->assertSame(1, $show->json('rows_valid'));
        $this->assertSame('paste.student@example.test', $show->json('rows.0.normalized.email'));
    }

    public function test_existing_student_in_same_org_is_matched_and_enrolled_on_commit(): void
    {
        [$teacher, $group] = $this->managedClassroom();
        $existing = User::factory()->create([
            'email' => 'existing@example.test',
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $group->organisation_id,
        ]);

        $response = $this->actingAs($teacher)->postJson(route('api.teacher.groups.imports.store', $group), [
            'pasted_text' => "email,name\nexisting@example.test,Existing Student\n",
        ]);
        $batchId = (int) $response->json('id');
        app(StudentImportProcessingService::class)->process($batchId);

        $show = $this->actingAs($teacher)->getJson(route('api.teacher.imports.show', $batchId))->assertOk();
        $this->assertSame($existing->id, $show->json('rows.0.matched_user_id'));

        $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $batchId))->assertOk();
        $this->assertDatabaseHas('group_memberships', [
            'learning_group_id' => $group->id,
            'user_id' => $existing->id,
            'status' => MembershipStatus::Approved->value,
        ]);
        $this->assertSame(1, User::query()->whereRaw('LOWER(email) = ?', ['existing@example.test'])->count());
    }

    public function test_commit_marks_row_failed_when_email_belongs_to_other_institution(): void
    {
        [$teacher, $group] = $this->managedClassroom();
        $otherOrg = Organisation::factory()->create();
        User::factory()->create([
            'email' => 'foreign@example.test',
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $otherOrg->id,
        ]);

        $response = $this->actingAs($teacher)->postJson(route('api.teacher.groups.imports.store', $group), [
            'pasted_text' => "email,name\nforeign@example.test,Foreign Student\n",
        ]);
        $batchId = (int) $response->json('id');
        app(StudentImportProcessingService::class)->process($batchId);

        $show = $this->actingAs($teacher)->getJson(route('api.teacher.imports.show', $batchId))->assertOk();
        $this->assertSame('invalid', $show->json('rows.0.status'));
        $this->assertStringContainsString('another institution', implode(' ', $show->json('rows.0.errors') ?? []));

        $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $batchId))
            ->assertStatus(422);
        $this->assertSame(0, GroupMembership::query()->where('user_id', User::query()->where('email', 'foreign@example.test')->value('id'))->count());

        $row = StudentImportRow::query()->where('student_import_batch_id', $batchId)->firstOrFail();
        $row->forceFill([
            'status' => StudentImportRowStatus::Valid,
            'errors' => [],
        ])->save();
        StudentImportBatch::query()->whereKey($batchId)->update([
            'status' => StudentImportBatchStatus::Ready->value,
            'rows_valid' => 1,
            'rows_invalid' => 0,
        ]);

        $commit = $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $batchId))->assertOk();
        $this->assertSame('failed', $commit->json('rows.0.status'));
        $this->assertStringContainsString('another institution', implode(' ', $commit->json('rows.0.errors') ?? []));
        $this->assertSame(0, (int) $commit->json('rows_imported'));
    }

    public function test_large_batch_commit_is_queued_async(): void
    {
        Bus::fake([ProcessStudentImportBatchJob::class, CommitStudentImportBatchJob::class]);
        [$teacher, $group] = $this->managedClassroom();

        $lines = ['email,name'];
        for ($i = 1; $i <= 51; $i++) {
            $lines[] = "bulk{$i}@example.test,Student {$i}";
        }
        $response = $this->actingAs($teacher)->postJson(route('api.teacher.groups.imports.store', $group), [
            'pasted_text' => implode("\n", $lines)."\n",
        ]);
        $batchId = (int) $response->json('id');
        app(StudentImportProcessingService::class)->process($batchId);

        $commit = $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $batchId))->assertOk();
        $this->assertTrue($commit->json('queued'));
        Bus::assertDispatched(CommitStudentImportBatchJob::class);
    }

    public function test_csv_import_benchmark_100_rows_under_five_seconds(): void
    {
        [$teacher, $group] = $this->managedClassroom();
        $lines = ['email,name'];
        for ($i = 1; $i <= 100; $i++) {
            $lines[] = "bench{$i}@example.test,Bench {$i}";
        }
        $csv = implode("\n", $lines)."\n";

        $response = $this->actingAs($teacher)->postJson(route('api.teacher.groups.imports.store', $group), [
            'files' => [
                UploadedFile::fake()->createWithContent('bench-100.csv', $csv),
            ],
        ])->assertCreated();

        $started = microtime(true);
        app(StudentImportProcessingService::class)->process((int) $response->json('id'));
        $elapsed = microtime(true) - $started;

        $batch = StudentImportBatch::query()->findOrFail((int) $response->json('id'));
        $this->assertSame(100, $batch->rows_valid);
        $this->assertLessThan(5.0, $elapsed, 'Processing 100 roster rows should stay under 5 seconds in CI');
    }

    public function test_process_endpoint_parses_pending_upload(): void
    {
        [$teacher, $group] = $this->managedClassroom();
        $csv = "email,name\nreprocess@example.test,Reprocess\n";

        $response = $this->actingAs($teacher)->postJson(route('api.teacher.groups.imports.store', $group), [
            'files' => [
                UploadedFile::fake()->createWithContent('roster.csv', $csv),
            ],
        ])->assertCreated();

        $batchId = (int) $response->json('id');
        $this->assertSame(StudentImportBatchStatus::Ready, StudentImportBatch::query()->findOrFail($batchId)->status);

        $stuck = StudentImportBatch::query()->findOrFail($batchId);
        $stuck->forceFill(['status' => StudentImportBatchStatus::Uploaded, 'progress_percent' => 0])->save();
        $stuck->files()->update(['status' => 'pending']);
        $stuck->rows()->delete();

        $this->actingAs($teacher)->postJson(route('api.teacher.imports.process', $stuck))->assertOk()
            ->assertJsonPath('status', StudentImportBatchStatus::Ready->value)
            ->assertJsonPath('rows.0.normalized.email', 'reprocess@example.test');
    }

    public function test_teacher_outside_group_cannot_view_batch(): void
    {
        [$teacher, $group] = $this->managedClassroom();
        $other = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $teacher->organisation_id,
        ]);

        $batch = StudentImportBatch::query()->create([
            'organisation_id' => $group->organisation_id,
            'learning_group_id' => $group->id,
            'initiated_by_user_id' => $teacher->id,
            'status' => StudentImportBatchStatus::Uploaded,
        ]);

        $this->actingAs($other)->getJson(route('api.teacher.imports.show', $batch))->assertForbidden();
    }

    public function test_duplicate_emails_in_batch_are_flagged_invalid(): void
    {
        [$teacher, $group] = $this->managedClassroom();

        $response = $this->actingAs($teacher)->postJson(route('api.teacher.groups.imports.store', $group), [
            'pasted_text' => "email,name\ndup@example.test,First\ndup@example.test,Second\n",
        ])->assertCreated();

        $batchId = (int) $response->json('id');
        app(StudentImportProcessingService::class)->process($batchId);

        $show = $this->actingAs($teacher)->getJson(route('api.teacher.imports.show', $batchId))->assertOk();
        $this->assertSame(1, $show->json('rows_valid'));
        $this->assertSame(1, $show->json('rows_invalid'));
        $this->assertSame('valid', $show->json('rows.0.status'));
        $this->assertSame('invalid', $show->json('rows.1.status'));
        $this->assertStringContainsString('Duplicate email', implode(' ', $show->json('rows.1.errors') ?? []));
    }

    public function test_commit_rejects_batch_with_no_valid_rows(): void
    {
        [$teacher, $group] = $this->managedClassroom();

        $response = $this->actingAs($teacher)->postJson(route('api.teacher.groups.imports.store', $group), [
            'pasted_text' => "email,name\nnot-an-email,Broken\n",
        ])->assertCreated();

        $batchId = (int) $response->json('id');
        app(StudentImportProcessingService::class)->process($batchId);

        $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $batchId))
            ->assertStatus(422);
        $this->assertDatabaseMissing('users', ['name' => 'Broken']);
    }

    public function test_sample_files_download_and_import_successfully(): void
    {
        [$teacher, $group] = $this->managedClassroom();

        $this->actingAs($teacher)->get(route('api.teacher.imports.samples.download', ['format' => 'csv']))
            ->assertOk();

        $csv = file_get_contents(resource_path('student-import-samples/students-sample.csv'));
        $this->assertNotFalse($csv);

        $response = $this->actingAs($teacher)->postJson(route('api.teacher.groups.imports.store', $group), [
            'files' => [
                UploadedFile::fake()->createWithContent('students-sample.csv', $csv),
            ],
        ])->assertCreated();

        $batchId = (int) $response->json('id');
        $batch = StudentImportBatch::query()->findOrFail($batchId);
        $this->assertGreaterThanOrEqual(2, $batch->rows_valid);

        $commit = $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $batchId))->assertOk();
        $this->assertSame(StudentImportBatchStatus::Completed->value, $commit->json('status'));
        $this->assertGreaterThanOrEqual(2, (int) $commit->json('rows_imported'));
        $this->assertDatabaseHas('users', ['email' => 'sara@example.test']);
        $this->assertSame('ليلى محمد', User::query()->where('email', 'layla@example.test')->value('name'));
    }

    public function test_duplicate_names_with_different_emails_both_import(): void
    {
        [$teacher, $group] = $this->managedClassroom();

        $batchId = $this->importPaste($teacher, $group, "email,name\none@example.test,محمد أحمد\ntwo@example.test,محمد أحمد\n");
        $show = $this->actingAs($teacher)->getJson(route('api.teacher.imports.show', $batchId))->assertOk();
        $this->assertSame(2, $show->json('rows_valid'));
        $this->assertSame(0, $show->json('rows_invalid'));

        $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $batchId))->assertOk();
        $this->assertSame(2, User::query()->where('name', 'محمد أحمد')->count());
        $this->assertSame(2, GroupMembership::query()->where('learning_group_id', $group->id)->where('membership_role', MembershipRole::Student->value)->count());
    }

    public function test_optional_fields_do_not_block_a_valid_student(): void
    {
        [$teacher, $group] = $this->managedClassroom();

        $batchId = $this->importPaste($teacher, $group, "email,name,parent_email,phone,notes,learning_category\nplain@example.test,Plain Student,,,,\nbad.parent@example.test,Bad Parent,not-an-email,,,custom track\n");
        $show = $this->actingAs($teacher)->getJson(route('api.teacher.imports.show', $batchId))->assertOk();
        $this->assertSame(2, $show->json('rows_valid'));
        $this->assertSame(0, $show->json('rows_invalid'));
        $this->assertNull($show->json('rows.0.normalized.parent_email'));
        $this->assertNull($show->json('rows.1.normalized.parent_email'));
        $this->assertNotEmpty($show->json('rows.1.normalized.warnings'));

        $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $batchId))->assertOk();
        $this->assertDatabaseHas('users', ['email' => 'plain@example.test', 'name' => 'Plain Student']);
        $this->assertDatabaseHas('users', ['email' => 'bad.parent@example.test']);
    }

    public function test_students_without_email_stay_out_and_the_rest_import(): void
    {
        [$teacher, $group] = $this->managedClassroom();

        $batchId = $this->importPaste($teacher, $group, "email,name\n,No Mail Student\nkept@example.test,Kept Student\n");
        $show = $this->actingAs($teacher)->getJson(route('api.teacher.imports.show', $batchId))->assertOk();
        $this->assertSame('invalid', $show->json('rows.0.status'));
        $this->assertSame('valid', $show->json('rows.1.status'));

        $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $batchId))->assertOk();
        $this->assertDatabaseMissing('users', ['name' => 'No Mail Student']);
        $studentId = (int) User::query()->where('email', 'kept@example.test')->value('id');
        $this->assertGreaterThan(0, $studentId);

        $directory = $this->actingAs($teacher)->getJson(route('api.teacher.students'))->assertOk();
        $this->assertTrue(collect($directory->json('data'))->contains(fn (array $row) => (int) $row['id'] === $studentId));

        $attendance = $this->actingAs($teacher)->getJson(route('api.teacher.attendance', [
            'group_id' => $group->id,
            'month' => now()->format('Y-m'),
        ]))->assertOk();
        $this->assertTrue(collect($attendance->json('students'))->contains(fn (array $row) => (int) $row['id'] === $studentId));
    }

    public function test_repeated_import_does_not_duplicate_the_account_relationship_or_invitation(): void
    {
        Mail::fake();
        [$teacher, $group] = $this->managedClassroom();
        $paste = "email,name\nrepeat@example.test,Repeat Student\n";

        $first = $this->importPaste($teacher, $group, $paste);
        $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $first))->assertOk();

        LearningGroupInvitation::query()->create([
            'learning_group_id' => $group->id,
            'invited_by_user_id' => $teacher->id,
            'invited_email' => 'repeat@example.test',
            'token_hash' => hash('sha256', 'import-token'),
            'code_hash' => hash('sha256', 'import-code'),
            'status' => LearningGroupInvitationStatus::Pending,
            'expires_at' => now()->addDay(),
        ]);

        $second = $this->importPaste($teacher, $group, $paste);
        $show = $this->actingAs($teacher)->getJson(route('api.teacher.imports.show', $second))->assertOk();
        $this->assertTrue((bool) $show->json('rows.0.normalized.already_enrolled'));
        $this->assertSame('invalid', $show->json('rows.0.status'));
        $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $second))->assertStatus(422);

        $studentId = (int) User::query()->where('email', 'repeat@example.test')->value('id');
        $this->assertSame(1, User::query()->whereRaw('LOWER(email) = ?', ['repeat@example.test'])->count());
        $this->assertSame(1, GroupMembership::query()->where('learning_group_id', $group->id)->where('user_id', $studentId)->count());
        $this->assertSame(1, LearningGroupInvitation::query()->count());
        Mail::assertNothingSent();
    }

    public function test_repeat_commit_of_the_same_batch_does_not_import_twice(): void
    {
        [$teacher, $group] = $this->managedClassroom();
        $batchId = $this->importPaste($teacher, $group, "email,name\nonce@example.test,Once Student\n");

        $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $batchId))->assertOk();
        $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $batchId))->assertOk();

        $this->assertSame(1, User::query()->where('email', 'once@example.test')->count());
        $this->assertSame(StudentImportBatchStatus::Completed, StudentImportBatch::query()->findOrFail($batchId)->status);
    }

    public function test_class_column_enrolls_the_named_class_the_teacher_teaches(): void
    {
        [$teacher, $group] = $this->managedClassroom();
        $circle = LearningGroup::factory()->create([
            'organisation_id' => $group->organisation_id,
            'name' => 'Hifz Circle',
            'name_canonical' => OrganisationName::canonical('Hifz Circle'),
        ]);
        GroupMembership::factory()->create([
            'learning_group_id' => $circle->id,
            'user_id' => $teacher->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
        ]);

        $batchId = $this->importPaste($teacher, $group, "email,name,class,learning_category\nclassed@example.test,Classed Student,Hifz Circle,sabqi\n");
        $show = $this->actingAs($teacher)->getJson(route('api.teacher.imports.show', $batchId))->assertOk();
        $this->assertSame('Hifz Circle', $show->json('rows.0.normalized.class_name'));
        $this->assertSame('sabqi', $show->json('rows.0.normalized.learning_category'));
        $this->assertSame($circle->id, $show->json('rows.0.normalized.learning_group_id'));

        $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $batchId))->assertOk();
        $studentId = (int) User::query()->where('email', 'classed@example.test')->value('id');
        $this->assertDatabaseHas('group_memberships', [
            'learning_group_id' => $circle->id,
            'user_id' => $studentId,
            'status' => MembershipStatus::Approved->value,
        ]);
        $this->assertDatabaseMissing('group_memberships', [
            'learning_group_id' => $group->id,
            'user_id' => $studentId,
        ]);
        $this->assertSame((int) $teacher->organisation_id, (int) User::query()->find($studentId)->organisation_id);

        $attendance = $this->actingAs($teacher)->getJson(route('api.teacher.attendance', [
            'group_id' => $circle->id,
            'month' => now()->format('Y-m'),
        ]))->assertOk();
        $this->assertTrue(collect($attendance->json('students'))->contains(fn (array $row) => (int) $row['id'] === $studentId));
    }

    public function test_unknown_class_and_non_student_account_can_be_excluded(): void
    {
        [$teacher, $group] = $this->managedClassroom();
        $staff = User::factory()->create([
            'email' => 'staff@example.test',
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $group->organisation_id,
        ]);

        $batchId = $this->importPaste($teacher, $group, "email,name,class\nstaff@example.test,Staff Person,\nmissing@example.test,Missing Class,No Such Circle\n");
        $show = $this->actingAs($teacher)->getJson(route('api.teacher.imports.show', $batchId))->assertOk();
        $this->assertSame('invalid', $show->json('rows.0.status'));
        $this->assertSame('valid', $show->json('rows.1.status'));
        $this->assertStringContainsString('cannot be enrolled', implode(' ', $show->json('rows.0.errors') ?? []));
        $this->assertSame($group->id, $show->json('rows.1.normalized.learning_group_id'));
        $this->assertSame('No Such Circle', $show->json('rows.1.normalized.class_name'));
        $this->assertStringContainsString($group->name, implode(' ', $show->json('rows.1.normalized.warnings') ?? []));

        $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $batchId))->assertOk();
        $this->assertSame(0, GroupMembership::query()->where('user_id', $staff->id)->where('membership_role', MembershipRole::Student->value)->count());
        $studentId = (int) User::query()->where('email', 'missing@example.test')->value('id');
        $this->assertDatabaseHas('group_memberships', [
            'learning_group_id' => $group->id,
            'user_id' => $studentId,
            'status' => MembershipStatus::Approved->value,
        ]);
    }

    public function test_new_students_with_unmatched_class_names_join_the_selected_class(): void
    {
        [$teacher, $group] = $this->managedClassroom();
        $circle = LearningGroup::factory()->create([
            'organisation_id' => $group->organisation_id,
            'name' => 'Hifz A',
            'name_canonical' => OrganisationName::canonical('Hifz A'),
        ]);
        GroupMembership::factory()->create([
            'learning_group_id' => $circle->id,
            'user_id' => $teacher->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
        ]);

        $batchId = $this->importPaste($teacher, $group, implode("\n", [
            'email,name,class,learning_category',
            'zayd@example.test,Zayd Rahman,Hifz A,Hifz',
            'layla@example.test,Layla Qasim,Nazra A,Nazra',
            'bilal@example.test,Bilal Farooq,Tajweed A,Tajweed',
        ]));
        $show = $this->actingAs($teacher)->getJson(route('api.teacher.imports.show', $batchId))->assertOk();
        $this->assertSame(3, $show->json('rows_valid'));
        $this->assertSame(0, $show->json('rows_invalid'));
        $this->assertSame($circle->id, $show->json('rows.0.normalized.learning_group_id'));
        $this->assertSame('hifz', $show->json('rows.0.normalized.learning_category'));
        $this->assertSame($group->id, $show->json('rows.1.normalized.learning_group_id'));
        $this->assertSame('Nazra A', $show->json('rows.1.normalized.class_name'));
        $this->assertSame('nazra', $show->json('rows.1.normalized.learning_category'));
        $this->assertSame([], $show->json('rows.1.errors'));
        $this->assertStringContainsString($group->name, implode(' ', $show->json('rows.1.normalized.warnings') ?? []));
        $this->assertSame('tajweed', $show->json('rows.2.normalized.learning_category'));

        $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $batchId))->assertOk();
        $laylaId = (int) User::query()->where('email', 'layla@example.test')->value('id');
        $zaydId = (int) User::query()->where('email', 'zayd@example.test')->value('id');
        $this->assertDatabaseHas('group_memberships', [
            'learning_group_id' => $group->id,
            'user_id' => $laylaId,
            'membership_role' => MembershipRole::Student->value,
        ]);
        $this->assertDatabaseHas('group_memberships', [
            'learning_group_id' => $circle->id,
            'user_id' => $zaydId,
            'membership_role' => MembershipRole::Student->value,
        ]);
        $this->assertDatabaseMissing('group_memberships', [
            'learning_group_id' => $group->id,
            'user_id' => $zaydId,
        ]);
    }

    public function test_first_and_last_names_and_arabic_headers_map(): void
    {
        [$teacher, $group] = $this->managedClassroom();

        $batchId = $this->importPaste($teacher, $group, "first_name,last_name,email\nAmina,Yusuf,amina.yusuf@example.test\n");
        $show = $this->actingAs($teacher)->getJson(route('api.teacher.imports.show', $batchId))->assertOk();
        $this->assertSame('Amina Yusuf', $show->json('rows.0.normalized.name'));

        $arabic = $this->importPaste($teacher, $group, "البريد الإلكتروني,الاسم,الصف\nfatima@example.test,فاطمة الزهراء,\n");
        $arabicShow = $this->actingAs($teacher)->getJson(route('api.teacher.imports.show', $arabic))->assertOk();
        $this->assertSame('فاطمة الزهراء', $arabicShow->json('rows.0.normalized.name'));
        $this->assertSame('valid', $arabicShow->json('rows.0.status'));
    }

    public function test_malformed_json_does_not_create_students(): void
    {
        [$teacher, $group] = $this->managedClassroom();

        $response = $this->actingAs($teacher)->postJson(route('api.teacher.groups.imports.store', $group), [
            'files' => [
                UploadedFile::fake()->createWithContent('broken.json', '{not-json'),
            ],
        ])->assertCreated();

        $this->assertSame('failed', $response->json('files.0.status'));
        $this->assertDatabaseMissing('users', ['email' => 'not-json']);
        $this->assertSame(0, (int) $response->json('rows_imported'));
    }

    private function importPaste(User $teacher, LearningGroup $group, string $paste): int
    {
        $response = $this->actingAs($teacher)->postJson(route('api.teacher.groups.imports.store', $group), [
            'pasted_text' => $paste,
        ])->assertCreated();

        return (int) $response->json('id');
    }

    public function test_foreign_org_only_failures_do_not_report_successful_import(): void
    {
        [$teacher, $group] = $this->managedClassroom();
        $otherOrg = Organisation::factory()->create();
        User::factory()->create([
            'email' => 'foreign-only@example.test',
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $otherOrg->id,
        ]);

        $response = $this->actingAs($teacher)->postJson(route('api.teacher.groups.imports.store', $group), [
            'pasted_text' => "email,name\nforeign-only@example.test,Foreign Only\n",
        ]);
        $batchId = (int) $response->json('id');
        app(StudentImportProcessingService::class)->process($batchId);

        $this->actingAs($teacher)->postJson(route('api.teacher.imports.commit', $batchId))
            ->assertStatus(422);
        $batch = StudentImportBatch::query()->findOrFail($batchId);
        $this->assertNotSame(StudentImportBatchStatus::Completed, $batch->status);
        $this->assertSame(0, (int) $batch->rows_imported);
        $this->assertSame(0, GroupMembership::query()->where('user_id', User::query()->where('email', 'foreign-only@example.test')->value('id'))->where('learning_group_id', $group->id)->count());
    }

    /**
     * @return array{0: User, 1: LearningGroup}
     */
    private function managedClassroom(): array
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
        $group = LearningGroup::factory()->create(['organisation_id' => $organisation->id]);
        GroupMembership::factory()->create([
            'learning_group_id' => $group->id,
            'user_id' => $teacher->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
        ]);

        return [$teacher, $group];
    }
}
