<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\Feedback;
use App\Models\MemorisationAssessment;
use App\Models\ProductEvent;
use App\Models\User;
use App\Services\Analytics\ProductEventRecorder;
use App\Services\TeacherBeta\TeacherBetaAnalyticsService;
use App\Services\TeacherBeta\TeacherBetaEventRecorder;
use App\Support\Analytics\ProductEventName;
use App\Support\Demo\TeacherDemoCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\CreatesBetaTeachers;
use Tests\TestCase;

class TeacherBetaObservabilityTest extends TestCase
{
    use CreatesBetaTeachers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-28 12:00:00', 'Europe/London'));
        config([
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'mutqin.admin_emails' => ['ops@mutqin.ai'],
            'app.url' => 'https://beta.mutqin.ai',
            'mutqin.teacher_beta.ai_cost_per_assessment_usd' => null,
        ]);
        URL::forceRootUrl('https://beta.mutqin.ai');
        $this->withServerVariables(['HTTP_HOST' => 'beta.mutqin.ai', 'HTTPS' => 'on']);
        $this->enableTeacherFeatures();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_teacher_beta_events_are_deduplicated_and_skip_demo_teachers(): void
    {
        $teacher = $this->betaTeacher('teacher@school.test', 'Teacher')['user']->fresh();
        $recorder = app(TeacherBetaEventRecorder::class);

        $recorder->registered($teacher, 'email');
        $recorder->registered($teacher, 'email');
        $recorder->firstRealStudentAdded($teacher);
        $recorder->firstRealStudentAdded($teacher);

        $this->assertSame(1, ProductEvent::query()->where('event_name', ProductEventName::TEACHER_BETA_REGISTERED)->count());
        $this->assertSame(1, ProductEvent::query()->where('event_name', ProductEventName::TEACHER_FIRST_STUDENT_ADDED)->count());

        $demo = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'stripe_customer_id' => TeacherDemoCatalog::MARKER.'1',
            'email_verified_at' => now(),
        ]);
        $recorder->registered($demo->fresh(), 'demo');
        $this->assertSame(1, ProductEvent::query()->where('event_name', ProductEventName::TEACHER_BETA_REGISTERED)->count());
    }

    public function test_browser_cannot_record_teacher_beta_completion_events(): void
    {
        $this->postJson('/api/product-events', [
            'event' => ProductEventName::TEACHER_ASSIGNMENT_CREATED,
            'idempotency_key' => 'forged-assignment',
        ])->assertStatus(422);
    }

    public function test_analytics_exclude_demo_teachers_and_sample_students(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'ops@mutqin.ai']);
        $teacher = $this->betaTeacher('teacher@school.test', 'Teacher')['user']->fresh();
        User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'stripe_customer_id' => TeacherDemoCatalog::MARKER.'9',
            'email' => 'demo-teacher@example.com',
            'email_verified_at' => now(),
        ]);
        User::factory()->create([
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $teacher->organisation_id,
            'email' => 'amina+1@students.beta.mutqin.test',
        ]);
        User::factory()->create([
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $teacher->organisation_id,
            'email' => 'real.student@school.test',
        ]);

        $response = $this->actingAs($admin)
            ->getJson('/api/admin/teacher-beta?from=2026-12-01&to=2026-12-28')
            ->assertOk()
            ->assertJsonPath('analytics.timezone', 'Europe/London')
            ->assertJsonPath('analytics.metrics.estimated_ai_cost.pricing_status', 'missing')
            ->assertJsonPath('analytics.metrics.estimated_ai_cost.amount', null);

        $this->assertGreaterThanOrEqual(1, (int) $response->json('analytics.metrics.activated'));
        $emails = collect($response->json('teachers'))->pluck('email')->all();
        $this->assertContains('teacher@school.test', $emails);
        $this->assertNotContains('demo-teacher@example.com', $emails);
    }

    public function test_teachers_cannot_read_admin_analytics_or_another_teachers_feedback(): void
    {
        $teacher = $this->betaTeacher('teacher@school.test', 'Teacher')['user']->fresh();
        $other = $this->betaTeacher('other@school.test', 'Other')['user']->fresh();

        $denied = $this->actingAs($teacher)->getJson('/api/admin/teacher-beta');
        $this->assertContains($denied->status(), [403, 404]);

        $this->actingAs($teacher)->postJson('/api/feedback', [
            'type' => 'suggestion',
            'message' => 'The attendance week view is clear.',
        ])->assertCreated();

        $feedback = Feedback::query()->firstOrFail();
        $cross = $this->actingAs($other)->getJson('/api/admin/feedback/'.$feedback->id);
        $this->assertContains($cross->status(), [403, 404]);
    }

    public function test_admin_can_open_analytics_and_guests_cannot(): void
    {
        $this->getJson('/api/admin/teacher-beta')->assertUnauthorized();

        $admin = User::factory()->admin()->create(['email' => 'ops@mutqin.ai']);
        $this->actingAs($admin)
            ->get('/admin/teacher-beta')
            ->assertOk();
        $this->actingAs($admin)
            ->getJson('/api/admin/teacher-beta')
            ->assertOk()
            ->assertJsonStructure(['analytics' => ['metrics', 'funnel', 'retention', 'health', 'definitions']]);
    }

    public function test_feedback_requires_a_message_and_stores_diagnostics_only_with_consent(): void
    {
        $teacher = $this->betaTeacher('teacher@school.test', 'Teacher')['user']->fresh();

        $this->actingAs($teacher)->postJson('/api/feedback', [
            'type' => 'bug',
            'message' => 'x',
        ])->assertStatus(422);

        $this->actingAs($teacher)->postJson('/api/feedback', [
            'type' => 'bug',
            'message' => 'Saving attendance failed on the phone.',
            'context' => [
                'route' => '/teacher?student=44',
                'device' => 'mobile · iPhone',
                'student_id' => 44,
                'diagnostic_consent' => false,
            ],
        ])->assertCreated();

        $without = Feedback::query()->latest('id')->firstOrFail();
        $this->assertFalse((bool) ($without->context['diagnostic_consent'] ?? true));
        $this->assertArrayNotHasKey('route', $without->context ?? []);
        $this->assertArrayNotHasKey('student_id', $without->context ?? []);

        $this->actingAs($teacher)->postJson('/api/feedback', [
            'type' => 'bug',
            'message' => 'Saving attendance failed on the phone again.',
            'context' => [
                'route' => '/teacher?student=44',
                'device' => 'mobile · iPhone',
                'student_id' => 44,
                'transcript' => 'بسم الله',
                'diagnostic_consent' => true,
            ],
        ])->assertCreated();

        $with = Feedback::query()->latest('id')->firstOrFail();
        $this->assertTrue((bool) ($with->context['diagnostic_consent'] ?? false));
        $this->assertSame('/teacher', $with->context['route'] ?? null);
        $this->assertArrayNotHasKey('student_id', $with->context ?? []);
        $this->assertArrayNotHasKey('transcript', $with->context ?? []);
        $this->assertSame(Feedback::STATUS_NEW, $with->status);
    }

    public function test_cost_distinguishes_missing_pricing_from_zero(): void
    {
        $analytics = app(TeacherBetaAnalyticsService::class);

        config(['mutqin.teacher_beta.ai_cost_per_assessment_usd' => null]);
        $missing = $analytics->estimatedCost(4);
        $this->assertSame('missing', $missing['pricing_status']);
        $this->assertNull($missing['amount']);

        config(['mutqin.teacher_beta.ai_cost_per_assessment_usd' => 0]);
        $zero = $analytics->estimatedCost(4);
        $this->assertSame('configured', $zero['pricing_status']);
        $this->assertSame(0.0, $zero['amount']);

        config(['mutqin.teacher_beta.ai_cost_per_assessment_usd' => 0.12]);
        $priced = $analytics->estimatedCost(4);
        $this->assertSame(0.48, $priced['amount']);
    }

    public function test_failed_assessment_records_a_deduplicated_event_without_blocking(): void
    {
        $user = User::factory()->create();
        $assessment = MemorisationAssessment::query()->create([
            'user_id' => $user->id,
            'surah_number' => 1,
            'start_ayah' => 1,
            'end_ayah' => 7,
            'assessment_type' => 'dashboard_ai_recite',
            'status' => MemorisationAssessment::STATUS_FAILED,
            'failure_reason' => 'processing_failed',
        ]);

        app(TeacherBetaEventRecorder::class)->aiFailed($user, (int) $assessment->id, 'processing_failed');
        app(TeacherBetaEventRecorder::class)->aiFailed($user, (int) $assessment->id, 'processing_failed');

        $this->assertSame(1, ProductEvent::query()->where('event_name', ProductEventName::AI_RECITE_FAILED)->count());
    }

    public function test_analytics_recording_failure_does_not_throw(): void
    {
        $recorder = app(ProductEventRecorder::class);
        $recorder->recordQuietly('not-a-real-event', null, null, 'bad key with spaces');
        $this->assertTrue(true);
    }

    public function test_restore_verify_refuses_when_no_archive_exists(): void
    {
        $this->artisan('mutqin:backup-restore-verify')
            ->assertFailed();
    }
}
