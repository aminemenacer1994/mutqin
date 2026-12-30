<?php

use App\Http\Controllers\Api\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\Admin\FeedbackController as AdminFeedbackController;
use App\Http\Controllers\Api\Admin\GrowthController as AdminGrowthController;
use App\Http\Controllers\Api\Admin\RegisteredUserBroadcastController as AdminRegisteredUserBroadcastController;
use App\Http\Controllers\Api\Admin\SubscriptionController as AdminSubscriptionController;
use App\Http\Controllers\Api\Admin\TeacherBetaController as AdminTeacherBetaController;
use App\Http\Controllers\Api\Admin\WaitingListController as AdminWaitingListController;
use App\Http\Controllers\Api\Billing\BillingSummaryController;
use App\Http\Controllers\Api\Billing\CheckoutStatusController;
use App\Http\Controllers\Api\Billing\EntitlementController;
use App\Http\Controllers\Api\Billing\FeatureAllowanceController;
use App\Http\Controllers\Api\ClientErrorController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\FeedbackController;
use App\Http\Controllers\Api\Hifz\HifzExaminationController;
use App\Http\Controllers\Api\Internal\TeacherBetaAnalyticsController as InternalTeacherBetaAnalyticsController;
use App\Http\Controllers\Api\Learning\AchievementController;
use App\Http\Controllers\Api\Learning\AiReciteAttemptController;
use App\Http\Controllers\Api\Learning\AnalyticsController;
use App\Http\Controllers\Api\Learning\AyahNoteController;
use App\Http\Controllers\Api\Learning\ContinueController;
use App\Http\Controllers\Api\Learning\HifzPlanController;
use App\Http\Controllers\Api\Learning\IndividualReportExportController;
use App\Http\Controllers\Api\Learning\LearnerCircleController;
use App\Http\Controllers\Api\Learning\LearnerClassInviteController;
use App\Http\Controllers\Api\Learning\LearnerGuardianController;
use App\Http\Controllers\Api\Learning\LearnerSupportController;
use App\Http\Controllers\Api\Learning\MigrateLocalStorageController;
use App\Http\Controllers\Api\Learning\MutashabihatController;
use App\Http\Controllers\Api\Learning\ProgressController;
use App\Http\Controllers\Api\Learning\RecommendationController;
use App\Http\Controllers\Api\Learning\RevisionReminderController;
use App\Http\Controllers\Api\Learning\SessionController;
use App\Http\Controllers\Api\Learning\StateSyncController;
use App\Http\Controllers\Api\Learning\StudentNotificationController;
use App\Http\Controllers\Api\Memorisation\MemorisationDetectionController;
use App\Http\Controllers\Api\Memorisation\MemorisationHistoryController;
use App\Http\Controllers\Api\Organisations\OrganisationInstitutionController;
use App\Http\Controllers\Api\Organisations\OrganisationMembershipController;
use App\Http\Controllers\Api\Parent\ParentAssistantController;
use App\Http\Controllers\Api\Parent\ParentChildController;
use App\Http\Controllers\Api\Parent\ParentDashboardController;
use App\Http\Controllers\Api\Parent\ParentInvitationController;
use App\Http\Controllers\Api\Parent\ParentMessageController;
use App\Http\Controllers\Api\Parent\ParentNotificationController;
use App\Http\Controllers\Api\Parent\ParentReportController;
use App\Http\Controllers\Api\Parent\ParentStudentProgressReportController;
use App\Http\Controllers\Api\ProductEventController;
use App\Http\Controllers\Api\ProfileAvatarController;
use App\Http\Controllers\Api\ReferralController;
use App\Http\Controllers\Api\Teacher\StudentProgressReportController;
use App\Http\Controllers\Api\Teacher\TeacherAssignmentImportController;
use App\Http\Controllers\Api\Teacher\TeacherAssignmentScheduleController;
use App\Http\Controllers\Api\Teacher\TeacherClassInviteController;
use App\Http\Controllers\Api\Teacher\TeacherDashboardController;
use App\Http\Controllers\Api\Teacher\TeacherGuardianController;
use App\Http\Controllers\Api\Teacher\TeacherLearningPlanImportController;
use App\Http\Controllers\Api\Teacher\TeacherMembershipTransferController;
use App\Http\Controllers\Api\Teacher\TeacherMushafAnnotationController;
use App\Http\Controllers\Api\Teacher\TeacherNotificationController;
use App\Http\Controllers\Api\Teacher\TeacherRecitationPlaybackController;
use App\Http\Controllers\Api\Teacher\TeacherStudentImportController;
use App\Http\Controllers\Api\Widgets\V1\WidgetDeviceController;
use App\Http\Controllers\Api\Widgets\V1\WidgetSettingsController;
use App\Http\Controllers\Api\Widgets\V1\WidgetSnapshotController;
use App\Http\Controllers\AskMutqinCommandController;
use App\Http\Controllers\Auth\RegistrationOrganisationController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\ContactSubmissionController;
use App\Http\Controllers\Onboarding\ConnectionOnboardingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Teacher\BetaOnboardingController;
use App\Http\Middleware\EnsureTeacherBetaAnalyticsToken;
use App\Http\Middleware\ForwardMarketingClientErrors;
use Illuminate\Support\Facades\Route;

Route::post('/product-events', [ProductEventController::class, 'store'])
    ->middleware('throttle:60,1,api-product-events')
    ->name('api.product-events.store');

Route::post('/client-errors', [ClientErrorController::class, 'store'])
    ->middleware([ForwardMarketingClientErrors::class, 'throttle:20,1,api-client-errors'])
    ->name('api.client-errors.store');

Route::middleware([EnsureTeacherBetaAnalyticsToken::class, 'throttle:30,1,api-internal-teacher-beta'])->group(function () {
    Route::get('/internal/teacher-beta', [InternalTeacherBetaAnalyticsController::class, 'show'])
        ->name('api.internal.teacher-beta.show');
    Route::put('/internal/teacher-beta/settings', [InternalTeacherBetaAnalyticsController::class, 'updateSettings'])
        ->name('api.internal.teacher-beta.settings.update');
});

Route::post('/stripe/webhook', [BillingController::class, 'webhook'])->name('stripe.webhook');
Route::post('/contact', [ContactSubmissionController::class, 'store'])
    ->middleware('throttle:5,1,api-contact')
    ->name('api.contact.store');

Route::middleware('throttle:120,1,api-public-catalog')->group(function () {
    Route::get('/registration/organisations', [RegistrationOrganisationController::class, 'index'])
        ->middleware('guest')
        ->name('api.registration.organisations');
    Route::get('/mutashabihat/catalog', [MutashabihatController::class, 'catalog'])
        ->name('api.mutashabihat.catalog');
    Route::get('/mutashabihat/for-ayah', [MutashabihatController::class, 'forAyah'])
        ->name('api.mutashabihat.for-ayah');
});

// Backend-driven learning persistence (Sanctum SPA cookie auth, user scoped).
Route::middleware('auth:sanctum')->group(function () {
    Route::middleware('can:access-admin')->group(function () {
        Route::get('/admin/dashboard', [AdminDashboardController::class, 'show'])->name('api.admin.dashboard.show');
        Route::get('/admin/growth', [AdminGrowthController::class, 'show'])->name('api.admin.growth.show');
        Route::get('/admin/users', [AdminDashboardController::class, 'users'])->name('api.admin.users');
        Route::post('/admin/users', [AdminDashboardController::class, 'userStore'])->name('api.admin.users.store');
        Route::post('/admin/users/bulk', [AdminDashboardController::class, 'usersBulk'])->name('api.admin.users.bulk');
        Route::get('/admin/subscriptions/overview', [AdminSubscriptionController::class, 'overview'])->name('api.admin.subscriptions.overview');
        Route::get('/admin/users/{user}/subscription', [AdminSubscriptionController::class, 'show'])->name('api.admin.users.subscription.show');
        Route::post('/admin/users/{user}/subscription/complimentary', [AdminSubscriptionController::class, 'grant'])->name('api.admin.users.subscription.grant');
        Route::patch('/admin/users/{user}/subscription/complimentary', [AdminSubscriptionController::class, 'updateExpiry'])->name('api.admin.users.subscription.expiry');
        Route::delete('/admin/users/{user}/subscription/complimentary', [AdminSubscriptionController::class, 'revoke'])->name('api.admin.users.subscription.revoke');
        Route::post('/admin/users/{user}/subscription/allowance-reset', [AdminSubscriptionController::class, 'resetAllowance'])->name('api.admin.users.subscription.reset');
        Route::get('/admin/users/{user}', [AdminDashboardController::class, 'userShow'])->name('api.admin.users.show');
        Route::patch('/admin/users/{user}', [AdminDashboardController::class, 'userUpdate'])->name('api.admin.users.update');
        Route::delete('/admin/users/{user}', [AdminDashboardController::class, 'userDestroy'])->name('api.admin.users.destroy');
        Route::post('/admin/users/{user}/restore', [AdminDashboardController::class, 'userRestore'])->name('api.admin.users.restore');
        Route::delete('/admin/users/{user}/force', [AdminDashboardController::class, 'userForceDestroy'])->name('api.admin.users.force-destroy');
        Route::get('/admin/activity', [AdminDashboardController::class, 'activity'])->name('api.admin.activity');
        Route::get('/admin/sessions', [AdminDashboardController::class, 'sessions'])->name('api.admin.sessions');
        Route::get('/admin/ai-checks', [AdminDashboardController::class, 'aiChecks'])->name('api.admin.ai-checks');
        Route::get('/admin/notes', [AdminDashboardController::class, 'notes'])->name('api.admin.notes');
        Route::delete('/admin/notes/{note}', [AdminDashboardController::class, 'noteDestroy'])->name('api.admin.notes.destroy');
        Route::get('/admin/contacts', [AdminDashboardController::class, 'contacts'])->name('api.admin.contacts');
        Route::patch('/admin/contacts/{contactMessage}/resolve', [AdminDashboardController::class, 'resolveContact'])
            ->name('api.admin.contacts.resolve');
        Route::delete('/admin/contacts/{contactMessage}', [AdminDashboardController::class, 'destroyContact'])
            ->name('api.admin.contacts.destroy');
        Route::get('/admin/feedback', [AdminFeedbackController::class, 'index'])->name('api.admin.feedback.index');
        Route::get('/admin/feedback/sync', [AdminFeedbackController::class, 'sync'])->name('api.admin.feedback.sync');
        Route::get('/admin/feedback/metrics', [AdminFeedbackController::class, 'metrics'])->name('api.admin.feedback.metrics');
        Route::get('/admin/feedback/{feedback}', [AdminFeedbackController::class, 'show'])->name('api.admin.feedback.show');
        Route::patch('/admin/feedback/{feedback}', [AdminFeedbackController::class, 'update'])->name('api.admin.feedback.update');
        Route::delete('/admin/feedback/{feedback}', [AdminFeedbackController::class, 'destroy'])->name('api.admin.feedback.destroy');
        Route::get('/admin/feedback/{feedback}/screenshot', [AdminFeedbackController::class, 'screenshot'])->name('api.admin.feedback.screenshot');
        Route::get('/admin/teacher-beta', [AdminTeacherBetaController::class, 'show'])->name('api.admin.teacher-beta.show');
        Route::put('/admin/teacher-beta/settings', [AdminTeacherBetaController::class, 'updateSettings'])->name('api.admin.teacher-beta.settings.update');
        Route::get('/admin/waiting-list', [AdminWaitingListController::class, 'index'])->name('api.admin.waiting-list.index');
        Route::get('/admin/waiting-list/storage', [AdminWaitingListController::class, 'storage'])->name('api.admin.waiting-list.storage');
        Route::post('/admin/waiting-list/import', [AdminWaitingListController::class, 'importCsv'])->name('api.admin.waiting-list.import');
        Route::post('/admin/waiting-list/sync-alternate', [AdminWaitingListController::class, 'syncAlternate'])
            ->name('api.admin.waiting-list.sync-alternate');
        Route::post('/admin/waiting-list/restore-archived', [AdminWaitingListController::class, 'restoreArchived'])
            ->name('api.admin.waiting-list.restore-archived');
        Route::get('/admin/waiting-list/export', [AdminWaitingListController::class, 'export'])->name('api.admin.waiting-list.export');
        Route::get('/admin/waiting-list/analytics', [AdminWaitingListController::class, 'analytics'])->name('api.admin.waiting-list.analytics');
        Route::middleware('can:manage-waitlist-launch-email')->group(function () {
            Route::get('/admin/waiting-list/launch-email/preview', [AdminWaitingListController::class, 'launchEmailPreview'])
                ->name('api.admin.waiting-list.launch-email.preview');
            Route::get('/admin/waiting-list/launch-email/status', [AdminWaitingListController::class, 'launchEmailStatus'])
                ->name('api.admin.waiting-list.launch-email.status');
            Route::post('/admin/waiting-list/launch-email/send', [AdminWaitingListController::class, 'launchEmailSend'])
                ->name('api.admin.waiting-list.launch-email.send');
            Route::post('/admin/waiting-list/launch-email/pump', [AdminWaitingListController::class, 'launchEmailPump'])
                ->name('api.admin.waiting-list.launch-email.pump');
        });
        Route::middleware('can:manage-registered-user-broadcast-email')->group(function () {
            Route::get('/admin/users/broadcast-email/preview', [AdminRegisteredUserBroadcastController::class, 'preview'])
                ->name('api.admin.users.broadcast-email.preview');
            Route::get('/admin/users/broadcast-email/status', [AdminRegisteredUserBroadcastController::class, 'status'])
                ->name('api.admin.users.broadcast-email.status');
            Route::post('/admin/users/broadcast-email/send', [AdminRegisteredUserBroadcastController::class, 'send'])
                ->name('api.admin.users.broadcast-email.send');
            Route::post('/admin/users/broadcast-email/pump', [AdminRegisteredUserBroadcastController::class, 'pump'])
                ->name('api.admin.users.broadcast-email.pump');
        });
        Route::get('/admin/waiting-list/{entry}', [AdminWaitingListController::class, 'show'])
            ->whereNumber('entry')
            ->name('api.admin.waiting-list.show');
        Route::patch('/admin/waiting-list/{entry}', [AdminWaitingListController::class, 'update'])
            ->whereNumber('entry')
            ->name('api.admin.waiting-list.update');
        Route::post('/admin/waiting-list/{entry}/restore', [AdminWaitingListController::class, 'restore'])
            ->whereNumber('entry')
            ->name('api.admin.waiting-list.restore');
        Route::delete('/admin/waiting-list/{entry}', [AdminWaitingListController::class, 'destroy'])
            ->whereNumber('entry')
            ->name('api.admin.waiting-list.destroy');
    });

    // Preferences remain available while waiting to verify email.
    Route::get('/profile/account', [ProfileController::class, 'account'])->name('api.profile.account.show');
    Route::patch('/profile/account', [ProfileController::class, 'updateAccount'])->name('api.profile.account.update');
    Route::patch('/profile/password', [ProfileController::class, 'updatePasswordApi'])
        ->middleware('throttle:10,1,api-profile-password')
        ->name('api.profile.password.update');
    Route::patch('/profile/locale', [ProfileController::class, 'updateLocale'])->name('api.profile.locale');
    Route::get('/profile/theme', [ProfileController::class, 'showTheme'])->name('api.profile.theme.show');
    Route::patch('/profile/theme', [ProfileController::class, 'updateTheme'])->name('api.profile.theme');
    Route::patch('/profile/onboarding', [ProfileController::class, 'updateOnboarding'])
        ->name('api.profile.onboarding');
    Route::get('/profile/ai-audio-consent', [ProfileController::class, 'showAiAudioConsent'])
        ->name('api.profile.ai-audio-consent.show');
    Route::patch('/profile/ai-audio-consent', [ProfileController::class, 'updateAiAudioConsent'])
        ->name('api.profile.ai-audio-consent.update');
    Route::get('/profile/ai-session-settings', [ProfileController::class, 'showAiSessionSettings'])
        ->name('api.profile.ai-session-settings.show');
    Route::patch('/profile/ai-session-settings', [ProfileController::class, 'updateAiSessionSettings'])
        ->name('api.profile.ai-session-settings.update');
    Route::get('/profile/avatar', [ProfileAvatarController::class, 'show'])
        ->name('api.profile.avatar.show');
    Route::post('/profile/avatar', [ProfileAvatarController::class, 'store'])
        ->middleware('throttle:20,1,api-profile-avatar-upload')
        ->name('api.profile.avatar.store');
    Route::put('/profile/avatar/preset', [ProfileAvatarController::class, 'storePreset'])
        ->middleware('throttle:30,1,api-profile-avatar-preset')
        ->name('api.profile.avatar.preset');
    Route::delete('/profile/avatar', [ProfileAvatarController::class, 'destroy'])
        ->name('api.profile.avatar.destroy');

    Route::middleware('verified')->group(function () {
        Route::post('/feedback', [FeedbackController::class, 'store'])
            ->middleware('throttle:10,1,api-feedback')
            ->name('api.feedback.store');

        Route::get('/dashboard', [DashboardController::class, 'show'])->name('api.dashboard.show');
        Route::get('/dashboard/progress', [DashboardController::class, 'progress'])->name('api.dashboard.progress');
        Route::get('/dashboard/individual-progress', [DashboardController::class, 'individualProgress'])->name('api.dashboard.individual-progress');
        Route::get('/learning/individual-reports/export', IndividualReportExportController::class)
            ->middleware('throttle:20,1,api-individual-report-export')
            ->name('api.learning.individual-reports.export');
        Route::get('/me/notifications', [StudentNotificationController::class, 'index'])->name('api.me.notifications.index');
        Route::post('/me/notifications/read-all', [StudentNotificationController::class, 'markAllRead'])->name('api.me.notifications.read-all');
        Route::post('/me/notifications/{notification}/read', [StudentNotificationController::class, 'markRead'])->name('api.me.notifications.read');
        Route::get('/referrals', [ReferralController::class, 'show'])->name('api.referrals.show');
        Route::post('/referrals/acknowledge', [ReferralController::class, 'acknowledge'])
            ->middleware('throttle:30,1,api-referrals-ack')
            ->name('api.referrals.acknowledge');
        Route::get('/achievements', [AchievementController::class, 'index'])->name('api.achievements.index');
        Route::get('/achievements/report', [AchievementController::class, 'report'])->name('api.achievements.report');
        Route::get('/achievements/{achievement}/download', [AchievementController::class, 'download'])
            ->name('api.achievements.download');
        Route::post('/achievements/acknowledge', [AchievementController::class, 'acknowledge'])
            ->middleware('throttle:30,1,api-achievements-ack')
            ->name('api.achievements.acknowledge');
        Route::patch('/achievements/settings', [AchievementController::class, 'updateSettings'])
            ->middleware('throttle:20,1,api-achievements-settings')
            ->name('api.achievements.settings');
        Route::get('/onboarding/connections', [ConnectionOnboardingController::class, 'state'])->name('api.onboarding.connections.show');
        Route::patch('/onboarding/connections', [ConnectionOnboardingController::class, 'update'])->name('api.onboarding.connections.update');

        Route::get('/assignment-audio/{asset}/stream', [LearnerSupportController::class, 'assignmentInstructionAudio'])
            ->whereNumber('asset')
            ->name('api.assignment-audio.stream');
        // Teachers, students and linked parents share this stream. Authorisation
        // lives in TeacherAssignmentMessageAudioService; the student-only gate
        // would 404 every teacher and parent playback request.
        Route::get('/task-messages/{note}/audio', [LearnerSupportController::class, 'assignmentMessageAudio'])
            ->name('api.task-messages.audio');

        Route::middleware('learner.teacher.section')->group(function () {
            Route::get('/me/circle', [LearnerCircleController::class, 'show'])->name('api.me.circle');
            Route::post('/me/groups/{group}/request', [LearnerSupportController::class, 'requestGroup'])->name('api.me.groups.request');
            Route::post('/me/memberships/{membership}/consent', [LearnerSupportController::class, 'grantConsent'])->name('api.me.memberships.consent');
            Route::post('/me/memberships/{membership}/reject', [LearnerSupportController::class, 'rejectMembership'])->name('api.me.memberships.reject');
            Route::post('/me/class-invites/preview', [LearnerClassInviteController::class, 'preview'])->middleware('throttle:20,1,api-me-class-invites-preview')->name('api.me.class-invites.preview');
            Route::post('/me/class-invites/redeem', [LearnerClassInviteController::class, 'redeem'])->middleware('throttle:10,1,api-me-class-invites-redeem')->name('api.me.class-invites.redeem');
        });

        Route::middleware(['learner.teacher.section', 'learner.learning.network'])->group(function () {
            Route::get('/me/support', [LearnerSupportController::class, 'show'])->name('api.me.support');
            Route::get('/me/assignments', [LearnerSupportController::class, 'assignments'])->name('api.me.assignments.index');
            Route::get('/me/assignments/{recipient}', [LearnerSupportController::class, 'assignment'])->whereNumber('recipient')->name('api.me.assignments.show');
            Route::post('/me/assignments/{recipient}/start', [LearnerSupportController::class, 'startAssignment'])->name('api.me.assignments.start');
            Route::post('/me/assignments/{recipient}/complete', [LearnerSupportController::class, 'completeAssignment'])->name('api.me.assignments.complete');
            Route::get('/me/assignments/{recipient}/examination', [HifzExaminationController::class, 'show'])->whereNumber('recipient')->name('api.me.assignments.examination.show');
            Route::post('/me/assignments/{recipient}/examination/submit', [HifzExaminationController::class, 'submit'])->whereNumber('recipient')->name('api.me.assignments.examination.submit');
            Route::post('/me/examination/questions/{question}/answer', [HifzExaminationController::class, 'answerQuestion'])->whereNumber('question')->name('api.me.examination.questions.answer');
            Route::post('/me/self-assessments', [LearnerSupportController::class, 'storeSelfAssessment'])->name('api.me.self-assessments.store');
            Route::get('/me/assignments/{recipient}/messages', [LearnerSupportController::class, 'assignmentMessages'])->name('api.me.assignments.messages.index');
            Route::post('/me/assignments/{recipient}/notes', [LearnerSupportController::class, 'storeAssignmentMessage'])->middleware('throttle:20,1,api-me-assignment-notes')->name('api.me.assignments.notes.store');
            Route::post('/me/teachers/{teacher}/messages', [LearnerSupportController::class, 'storeTeacherMessage'])->middleware('throttle:20,1,api-me-teacher-messages')->name('api.me.teachers.messages.store');
            Route::get('/me/teachers/{teacher}/messages', [LearnerSupportController::class, 'teacherMessages'])->name('api.me.teachers.messages.index');
        });

        Route::middleware('teacher.features')->group(function () {
            Route::get('/organisations/memberships', [OrganisationMembershipController::class, 'index'])->name('api.organisations.memberships.index');
            Route::post('/organisations/memberships', [OrganisationMembershipController::class, 'store'])->name('api.organisations.memberships.store');
            Route::get('/organisations/memberships/pending', [OrganisationMembershipController::class, 'pending'])->name('api.organisations.memberships.pending');
            Route::post('/organisations/{organisation}/switch', [OrganisationMembershipController::class, 'switchActive'])->name('api.organisations.switch');
            Route::post('/organisations/memberships/{membership}/approve', [OrganisationMembershipController::class, 'approve'])->name('api.organisations.memberships.approve');
            Route::post('/organisations/memberships/{membership}/reject', [OrganisationMembershipController::class, 'reject'])->name('api.organisations.memberships.reject');
            Route::get('/organisations/active/institution', [OrganisationInstitutionController::class, 'show'])->name('api.organisations.active.institution');
            Route::patch('/organisations/active/institution', [OrganisationInstitutionController::class, 'update'])->name('api.organisations.active.institution.update');
            Route::post('/organisations/active/staff/{membership}/revoke', [OrganisationInstitutionController::class, 'revokeStaff'])->name('api.organisations.active.staff.revoke');
            Route::post('/organisations/active/staff/{membership}/admin', [OrganisationInstitutionController::class, 'setStaffAdmin'])->name('api.organisations.active.staff.admin');
            Route::post('/organisations/active/teacher-invitations', [OrganisationInstitutionController::class, 'storeTeacherInvitation'])->middleware('throttle:10,1,api-org-teacher-invites')->name('api.organisations.active.teacher-invitations.store');
            Route::post('/organisations/active/teacher-invitations/{invitation}/revoke', [OrganisationInstitutionController::class, 'revokeTeacherInvitation'])->name('api.organisations.active.teacher-invitations.revoke');
            Route::post('/organisations/teacher-invitations/accept', [OrganisationInstitutionController::class, 'acceptTeacherInvitation'])->middleware('throttle:10,1,api-org-teacher-invites-accept')->name('api.organisations.teacher-invitations.accept');
        });

        Route::middleware('parent.features')->group(function () {
            Route::post('/me/guardians/{link}/approve', [LearnerGuardianController::class, 'approve'])->name('api.me.guardians.approve');
            Route::post('/me/guardians/{link}/reject', [LearnerGuardianController::class, 'reject'])->name('api.me.guardians.reject');
            Route::prefix('parent')->middleware('parent.platform')->group(function () {
                Route::post('/assistant', [ParentAssistantController::class, 'ask'])->middleware('throttle:10,1,api-parent-assistant')->name('api.parent.assistant');
                Route::get('/reports', [ParentReportController::class, 'index'])->name('api.parent.reports.index');
                Route::get('/reports/{report}', [ParentReportController::class, 'show'])->whereNumber('report')->name('api.parent.reports.show');
                Route::get('/reports/{report}/download', [ParentReportController::class, 'download'])->whereNumber('report')->name('api.parent.reports.download');
                Route::get('/progress-reports', [ParentStudentProgressReportController::class, 'index'])->name('api.parent.progress-reports.index');
                Route::get('/progress-reports/{report}', [ParentStudentProgressReportController::class, 'show'])->whereNumber('report')->name('api.parent.progress-reports.show');
                Route::get('/progress-reports/{report}/download', [ParentStudentProgressReportController::class, 'download'])->whereNumber('report')->name('api.parent.progress-reports.download');
                Route::get('/shell', [ParentDashboardController::class, 'shell'])->name('api.parent.shell');
                Route::get('/children/{student}', [ParentDashboardController::class, 'showChild'])->name('api.parent.children.show');
                Route::get('/children/{student}/assignments', [ParentChildController::class, 'assignments'])->name('api.parent.children.assignments');
                Route::post('/children/{student}/assignments/{recipient}/supervision', [ParentChildController::class, 'acknowledgeSupervision'])->whereNumber('recipient')->name('api.parent.children.assignments.supervision');
                Route::post('/children/{student}/feedback/{note}/seen', [ParentChildController::class, 'acknowledgeFeedbackSeen'])->whereNumber('note')->name('api.parent.children.feedback.seen');
                Route::get('/children/{student}/progress', [ParentChildController::class, 'progress'])->name('api.parent.children.progress');
                Route::get('/children/{student}/profile', [ParentChildController::class, 'profile'])->name('api.parent.children.profile');
                Route::get('/children/{student}/attendance', [ParentChildController::class, 'attendance'])->name('api.parent.children.attendance');
                Route::get('/messages', [ParentMessageController::class, 'index'])->name('api.parent.messages.index');
                Route::get('/notification-preferences', [ParentMessageController::class, 'preferences'])->name('api.parent.notification-preferences.show');
                Route::put('/notification-preferences', [ParentMessageController::class, 'updatePreferences'])->name('api.parent.notification-preferences.update');
                Route::get('/notifications', [ParentNotificationController::class, 'index'])->name('api.parent.notifications.index');
                Route::post('/notifications/read-all', [ParentNotificationController::class, 'markAllRead'])->name('api.parent.notifications.read-all');
                Route::post('/notifications/{notification}/read', [ParentNotificationController::class, 'markRead'])->name('api.parent.notifications.read');
                Route::get('/messages/{teacher}/{student}', [ParentMessageController::class, 'show'])->whereNumber('teacher')->whereNumber('student')->name('api.parent.messages.show');
                Route::post('/messages/{teacher}/{student}', [ParentMessageController::class, 'store'])->whereNumber('teacher')->whereNumber('student')->middleware('throttle:20,1,api-parent-messages')->name('api.parent.messages.store');
                Route::post('/messages/{note}/report', [ParentMessageController::class, 'report'])->middleware('throttle:10,1,api-parent-messages-report')->name('api.parent.messages.report');
                Route::post('/invitations/accept', [ParentInvitationController::class, 'accept'])->middleware('throttle:10,1,api-parent-invitations-accept')->name('api.parent.invitations.accept');
                Route::post('/invitations/reject', [ParentInvitationController::class, 'reject'])->middleware('throttle:10,1,api-parent-invitations-reject')->name('api.parent.invitations.reject');
                Route::post('/link-codes', [ParentInvitationController::class, 'issueCode'])->middleware('throttle:5,1,api-parent-link-codes-store')->name('api.parent.link-codes.store');
                Route::post('/link-codes/redeem', [ParentInvitationController::class, 'redeemCode'])->middleware('throttle:8,1,api-parent-link-codes-redeem')->name('api.parent.link-codes.redeem');
            });
        });

        Route::middleware('teacher.features')->group(function () {
            Route::prefix('teacher')->group(function () {
                Route::get('/notifications', [TeacherNotificationController::class, 'index'])->name('api.teacher.notifications.index');
                Route::post('/notifications/read-all', [TeacherNotificationController::class, 'markAllRead'])->name('api.teacher.notifications.read-all');
                Route::post('/notifications/{notification}/read', [TeacherNotificationController::class, 'markRead'])->name('api.teacher.notifications.read');
                Route::get('/overview', [TeacherDashboardController::class, 'overview'])->name('api.teacher.overview');
                Route::post('/guidance/dismiss', [TeacherDashboardController::class, 'dismissGuidance'])->name('api.teacher.guidance.dismiss');
                Route::patch('/onboarding', [BetaOnboardingController::class, 'update']);
                Route::post('/onboarding/students', [BetaOnboardingController::class, 'addStudent'])->middleware('throttle:10,1,api-teacher-onboarding-students');
                Route::post('/onboarding/students/sample', [BetaOnboardingController::class, 'addSampleStudents'])->middleware('throttle:5,1,api-teacher-onboarding-sample');
                Route::get('/students', [TeacherDashboardController::class, 'students'])->name('api.teacher.students');
                Route::post('/students', [TeacherDashboardController::class, 'storeStudent'])->middleware('throttle:20,1,api-teacher-students-store')->name('api.teacher.students.store');
                Route::get('/attendance', [TeacherDashboardController::class, 'attendance'])->name('api.teacher.attendance');
                Route::post('/attendance/groups/{group}/lessons', [TeacherDashboardController::class, 'scheduleLesson'])->name('api.teacher.attendance.lessons.store');
                Route::put('/attendance/groups/{group}/students/{student}', [TeacherDashboardController::class, 'setAttendance'])->name('api.teacher.attendance.set');
                Route::post('/attendance/groups/{group}/bulk', [TeacherDashboardController::class, 'bulkAttendance'])->name('api.teacher.attendance.bulk');
                Route::get('/students/{student}', [TeacherDashboardController::class, 'show'])->name('api.teacher.students.show');
                Route::get('/students/{student}/guardians', [TeacherGuardianController::class, 'index'])->name('api.teacher.students.guardians');
                Route::post('/students/{student}/guardians/invitations', [TeacherGuardianController::class, 'store'])->middleware('throttle:10,1,api-teacher-guardian-invites')->name('api.teacher.students.guardians.invitations.store');
                Route::post('/students/{student}/guardians/links/{link}/revoke', [TeacherGuardianController::class, 'revokeLink'])->name('api.teacher.students.guardians.links.revoke');
                Route::post('/guardian-invitations/{invitation}/resend', [TeacherGuardianController::class, 'resend'])->middleware('throttle:10,1,api-teacher-guardian-resend')->name('api.teacher.guardian-invitations.resend');
                Route::post('/guardian-invitations/{invitation}/revoke', [TeacherGuardianController::class, 'revoke'])->name('api.teacher.guardian-invitations.revoke');
                Route::delete('/students/{student}', [TeacherDashboardController::class, 'deleteStudent'])->name('api.teacher.students.destroy');
                Route::post('/students/{student}/archive', [TeacherDashboardController::class, 'archiveStudent'])->name('api.teacher.students.archive');
                Route::post('/students/{student}/restore', [TeacherDashboardController::class, 'restoreStudent'])->name('api.teacher.students.restore');
                Route::get('/students/{student}/report', [TeacherDashboardController::class, 'report'])->name('api.teacher.students.report');
                Route::get('/students/{student}/progress-reports', [StudentProgressReportController::class, 'index'])->name('api.teacher.students.progress-reports.index');
                Route::post('/students/{student}/progress-reports', [StudentProgressReportController::class, 'store'])->name('api.teacher.students.progress-reports.store');
                Route::get('/progress-reports/{report}', [StudentProgressReportController::class, 'show'])->whereNumber('report')->name('api.teacher.progress-reports.show');
                Route::patch('/progress-reports/{report}', [StudentProgressReportController::class, 'update'])->whereNumber('report')->name('api.teacher.progress-reports.update');
                Route::post('/progress-reports/{report}/refresh', [StudentProgressReportController::class, 'refresh'])->whereNumber('report')->name('api.teacher.progress-reports.refresh');
                Route::post('/progress-reports/{report}/approve', [StudentProgressReportController::class, 'approve'])->whereNumber('report')->name('api.teacher.progress-reports.approve');
                Route::get('/progress-reports/{report}/download', [StudentProgressReportController::class, 'download'])->whereNumber('report')->name('api.teacher.progress-reports.download');
                Route::get('/students/{student}/messages', [TeacherDashboardController::class, 'studentMessages'])->name('api.teacher.students.messages');
                Route::post('/students/{student}/messages', [TeacherDashboardController::class, 'sendStudentMessage'])->middleware('throttle:20,1,api-teacher-student-messages')->name('api.teacher.students.messages.store');
                Route::delete('/students/{student}/messages/{note}', [TeacherDashboardController::class, 'deleteStudentMessage'])->name('api.teacher.students.messages.destroy');
                Route::get('/students/{student}/guardian-messages', [TeacherDashboardController::class, 'guardianMessages'])->name('api.teacher.students.guardian-messages');
                Route::post('/students/{student}/guardian-messages', [TeacherDashboardController::class, 'sendGuardianMessage'])->middleware('throttle:20,1,api-teacher-guardian-messages')->name('api.teacher.students.guardian-messages.store');
                Route::put('/students/{student}/attempts/{attempt}/assessment', [TeacherDashboardController::class, 'assessRecitation'])->name('api.teacher.students.attempts.assess');
                Route::get('/students/{student}/attempts/{attempt}/playback', [TeacherRecitationPlaybackController::class, 'show'])->whereNumber('attempt')->name('api.teacher.students.attempts.playback');
                Route::post('/students/{student}/attempts/{attempt}/playback/review', [TeacherRecitationPlaybackController::class, 'review'])->whereNumber('attempt')->name('api.teacher.students.attempts.playback.review');
                Route::post('/students/{student}/attempts/{attempt}/playback/feedback', [TeacherRecitationPlaybackController::class, 'feedback'])->whereNumber('attempt')->middleware('throttle:20,1,api-teacher-playback-feedback')->name('api.teacher.students.attempts.playback.feedback');
                Route::post('/students/{student}/attempts/{attempt}/playback/private-note', [TeacherRecitationPlaybackController::class, 'privateNote'])->whereNumber('attempt')->middleware('throttle:40,1,api-teacher-playback-private-note')->name('api.teacher.students.attempts.playback.private-note');
                Route::post('/students/{student}/attempts/{attempt}/playback/revision', [TeacherRecitationPlaybackController::class, 'revision'])->whereNumber('attempt')->name('api.teacher.students.attempts.playback.revision');
                Route::post('/students/{student}/attempts/{attempt}/playback/words', [TeacherRecitationPlaybackController::class, 'word'])->whereNumber('attempt')->middleware('throttle:30,1,api-teacher-playback-words')->name('api.teacher.students.attempts.playback.words');
                Route::delete('/students/{student}/attempts/{attempt}/playback/corrections/{correction}/audio', [TeacherRecitationPlaybackController::class, 'deleteWordAudio'])->whereNumber('attempt')->whereNumber('correction')->name('api.teacher.students.attempts.playback.corrections.audio.destroy');
                Route::delete('/students/{student}/attempts/{attempt}/playback/corrections/{correction}', [TeacherRecitationPlaybackController::class, 'destroyWord'])->whereNumber('attempt')->whereNumber('correction')->name('api.teacher.students.attempts.playback.corrections.destroy');
                Route::get('/students/{student}/mushaf-annotations', [TeacherMushafAnnotationController::class, 'index'])->name('api.teacher.students.mushaf-annotations.index');
                Route::post('/students/{student}/mushaf-annotations', [TeacherMushafAnnotationController::class, 'store'])->middleware('throttle:30,1,api-teacher-mushaf-annotations')->name('api.teacher.students.mushaf-annotations.store');
                Route::delete('/students/{student}/mushaf-annotations/{annotation}', [TeacherMushafAnnotationController::class, 'destroy'])->whereNumber('annotation')->name('api.teacher.students.mushaf-annotations.destroy');
                Route::get('/mushaf-annotations/{annotation}/audio', [TeacherMushafAnnotationController::class, 'audio'])->whereNumber('annotation')->name('api.teacher.mushaf-annotations.audio');
                Route::post('/students/{student}/attempts/{attempt}/playback/segments', [TeacherRecitationPlaybackController::class, 'storeSegment'])->whereNumber('attempt')->middleware('throttle:30,1,api-teacher-playback-segments')->name('api.teacher.students.attempts.playback.segments.store');
                Route::patch('/students/{student}/attempts/{attempt}/playback/segments/{segment}', [TeacherRecitationPlaybackController::class, 'updateSegment'])->whereNumber('attempt')->whereNumber('segment')->name('api.teacher.students.attempts.playback.segments.update');
                Route::delete('/students/{student}/attempts/{attempt}/playback/segments/{segment}', [TeacherRecitationPlaybackController::class, 'deleteSegment'])->whereNumber('attempt')->whereNumber('segment')->name('api.teacher.students.attempts.playback.segments.destroy');
                Route::delete('/students/{student}/attempts/{attempt}/playback/segments/{segment}/audio', [TeacherRecitationPlaybackController::class, 'deleteSegmentAudio'])->whereNumber('attempt')->whereNumber('segment')->name('api.teacher.students.attempts.playback.segments.audio.destroy');
                Route::get('/word-coaching-corrections/{correction}/audio', [TeacherRecitationPlaybackController::class, 'correctionAudio'])->whereNumber('correction')->name('api.teacher.word-coaching-corrections.audio');
                Route::get('/feedback-segments/{segment}/audio', [TeacherRecitationPlaybackController::class, 'segmentAudio'])->whereNumber('segment')->name('api.teacher.feedback-segments.audio');
                Route::post('/students/{student}/reviews/{practicePlan}/complete', [TeacherDashboardController::class, 'completeReview'])->name('api.teacher.students.reviews.complete');
                Route::post('/students/{student}/notes', [TeacherDashboardController::class, 'storeNote'])->name('api.teacher.students.notes');
                Route::get('/students/{student}/private-notes', [TeacherDashboardController::class, 'privateNotes'])->name('api.teacher.students.private-notes.index');
                Route::post('/students/{student}/private-notes', [TeacherDashboardController::class, 'storePrivateNote'])->middleware('throttle:40,1,api-teacher-private-notes')->name('api.teacher.students.private-notes.store');
                Route::patch('/students/{student}/private-notes/{privateNote}', [TeacherDashboardController::class, 'updatePrivateNote'])->name('api.teacher.students.private-notes.update');
                Route::delete('/students/{student}/private-notes/{privateNote}', [TeacherDashboardController::class, 'destroyPrivateNote'])->name('api.teacher.students.private-notes.destroy');
                Route::post('/students/{student}/private-notes/{privateNote}/archive', [TeacherDashboardController::class, 'archivePrivateNote'])->name('api.teacher.students.private-notes.archive');
                Route::post('/students/{student}/private-notes/{privateNote}/unarchive', [TeacherDashboardController::class, 'unarchivePrivateNote'])->name('api.teacher.students.private-notes.unarchive');
                Route::post('/students/{student}/private-notes/{privateNote}/share', [TeacherDashboardController::class, 'sharePrivateNote'])->middleware('throttle:20,1,api-teacher-private-notes-share')->name('api.teacher.students.private-notes.share');
                Route::get('/groups', [TeacherDashboardController::class, 'groups'])->name('api.teacher.groups');
                Route::post('/groups', [TeacherDashboardController::class, 'storeGroup'])->name('api.teacher.groups.store');
                Route::get('/groups/{group}', [TeacherDashboardController::class, 'showGroup'])->name('api.teacher.groups.show');
                Route::post('/groups/{group}/join', [TeacherDashboardController::class, 'joinGroup'])->name('api.teacher.groups.join');
                Route::post('/memberships/{membership}/approve', [TeacherDashboardController::class, 'approveMembership'])->name('api.teacher.memberships.approve');
                Route::post('/memberships/{membership}/reject', [TeacherDashboardController::class, 'rejectMembership'])->name('api.teacher.memberships.reject');
                Route::post('/memberships/{membership}/remove', [TeacherDashboardController::class, 'removeMembership'])->name('api.teacher.memberships.remove');
                Route::post('/memberships/{membership}/transfer', [TeacherMembershipTransferController::class, 'store'])->name('api.teacher.memberships.transfer');
                Route::get('/imports/formats', [TeacherStudentImportController::class, 'supportedFormats'])->name('api.teacher.imports.formats');
                Route::get('/imports/samples/{format}', [TeacherStudentImportController::class, 'downloadSample'])->name('api.teacher.imports.samples.download');
                Route::post('/groups/{group}/imports', [TeacherStudentImportController::class, 'store'])->middleware('throttle:10,1,api-teacher-student-imports')->name('api.teacher.groups.imports.store');
                Route::get('/imports/{import}', [TeacherStudentImportController::class, 'show'])->name('api.teacher.imports.show');
                Route::post('/imports/{import}/process', [TeacherStudentImportController::class, 'process'])->name('api.teacher.imports.process');
                Route::patch('/imports/{import}/rows/{row}', [TeacherStudentImportController::class, 'updateRow'])->name('api.teacher.imports.rows.update');
                Route::post('/imports/{import}/rows/{row}/skip', [TeacherStudentImportController::class, 'skipRow'])->name('api.teacher.imports.rows.skip');
                Route::post('/imports/{import}/commit', [TeacherStudentImportController::class, 'commit'])->middleware('throttle:10,1,api-teacher-student-imports-commit')->name('api.teacher.imports.commit');
                Route::get('/assignment-imports/samples/{format}', [TeacherAssignmentImportController::class, 'downloadSample'])->name('api.teacher.assignment-imports.samples.download');
                Route::post('/assignment-imports/preview', [TeacherAssignmentImportController::class, 'preview'])->middleware('throttle:20,1,api-teacher-assignment-imports')->name('api.teacher.assignment-imports.preview');
                Route::post('/assignment-imports/commit', [TeacherAssignmentImportController::class, 'commit'])->middleware('throttle:10,1,api-teacher-assignment-imports-commit')->name('api.teacher.assignment-imports.commit');
                Route::get('/learning-plan-imports/samples/{format}', [TeacherLearningPlanImportController::class, 'downloadSample'])->name('api.teacher.learning-plan-imports.samples.download');
                Route::post('/learning-plan-imports/preview', [TeacherLearningPlanImportController::class, 'preview'])->middleware('throttle:20,1,api-teacher-learning-plan-imports')->name('api.teacher.learning-plan-imports.preview');
                Route::post('/learning-plan-imports/commit', [TeacherLearningPlanImportController::class, 'commit'])->middleware('throttle:10,1,api-teacher-learning-plan-imports-commit')->name('api.teacher.learning-plan-imports.commit');
                Route::post('/groups/{group}/invitations', [TeacherClassInviteController::class, 'store'])->middleware('throttle:10,1,api-teacher-class-invites')->name('api.teacher.groups.invitations.store');
                Route::post('/group-invitations/{invitation}/revoke', [TeacherClassInviteController::class, 'revoke'])->name('api.teacher.group-invitations.revoke');
                Route::get('/assignments', [TeacherDashboardController::class, 'assignments'])->name('api.teacher.assignments');
                Route::post('/assignments', [TeacherDashboardController::class, 'storeAssignment'])->name('api.teacher.assignments.store');
                Route::get('/assignments/recipients/{recipient}/examination', [HifzExaminationController::class, 'teacherShowAttempt'])->whereNumber('recipient')->name('api.teacher.assignments.recipients.examination');
                Route::put('/examination/questions/{question}/mark', [HifzExaminationController::class, 'teacherMarkQuestion'])->whereNumber('question')->name('api.teacher.examination.questions.mark');
                Route::put('/assignments/{assignment}', [TeacherDashboardController::class, 'updateAssignment'])->name('api.teacher.assignments.update');
                Route::delete('/assignments/{assignment}', [TeacherDashboardController::class, 'destroyAssignment'])->name('api.teacher.assignments.destroy');
                Route::post('/assignment-recipients/{recipient}/notes', [TeacherDashboardController::class, 'storeAssignmentMessage'])->name('api.teacher.assignment-recipients.notes.store');
                Route::delete('/notes/{note}', [TeacherDashboardController::class, 'destroyAssignmentMessage'])->name('api.teacher.notes.destroy');
                Route::post('/assignment-recipients/{recipient}/submission', [TeacherDashboardController::class, 'recordAssignmentSubmission'])->name('api.teacher.assignment-recipients.submission');
                Route::post('/assignment-recipients/{recipient}/approve', [TeacherDashboardController::class, 'approveAssignmentRecipient'])->name('api.teacher.assignment-recipients.approve');
                Route::post('/assignment-recipients/{recipient}/correction', [TeacherDashboardController::class, 'requestAssignmentCorrection'])->name('api.teacher.assignment-recipients.correction');
                Route::post('/assignment-recipients/{recipient}/reopen', [TeacherDashboardController::class, 'reopenAssignmentRecipient'])->name('api.teacher.assignment-recipients.reopen');
                Route::post('/assignment-recipients/{recipient}/cancel', [TeacherDashboardController::class, 'cancelAssignmentRecipient'])->name('api.teacher.assignment-recipients.cancel');
                Route::post('/assignment-recipients/{recipient}/reassign', [TeacherDashboardController::class, 'reassignAssignmentRecipient'])->name('api.teacher.assignment-recipients.reassign');
                Route::post('/assignments/{assignment}/duplicate', [TeacherDashboardController::class, 'duplicateAssignment'])->name('api.teacher.assignments.duplicate');
                Route::get('/assignment-schedules/{schedule}', [TeacherAssignmentScheduleController::class, 'show'])->whereNumber('schedule')->name('api.teacher.assignment-schedules.show');
                Route::put('/assignment-schedules/{schedule}', [TeacherAssignmentScheduleController::class, 'update'])->whereNumber('schedule')->name('api.teacher.assignment-schedules.update');
                Route::post('/assignment-schedules/{schedule}/pause', [TeacherAssignmentScheduleController::class, 'pause'])->whereNumber('schedule')->name('api.teacher.assignment-schedules.pause');
                Route::post('/assignment-schedules/{schedule}/resume', [TeacherAssignmentScheduleController::class, 'resume'])->whereNumber('schedule')->name('api.teacher.assignment-schedules.resume');
                Route::get('/recitation-difficulties', [TeacherDashboardController::class, 'recitationDifficultyQueue'])->name('api.teacher.recitation-difficulties.queue');
                Route::get('/students/{student}/recitation-difficulties', [TeacherDashboardController::class, 'studentRecitationDifficulties'])->name('api.teacher.students.recitation-difficulties.index');
                Route::get('/students/{student}/recitation-difficulties/{spot}', [TeacherDashboardController::class, 'showStudentRecitationDifficulty'])->name('api.teacher.students.recitation-difficulties.show');
                Route::post('/students/{student}/recitation-difficulties/{spot}/review', [TeacherDashboardController::class, 'reviewStudentRecitationDifficulty'])->name('api.teacher.students.recitation-difficulties.review');
                Route::get('/learning-plans', [TeacherDashboardController::class, 'learningPlans'])->name('api.teacher.learning-plans.index');
                Route::post('/learning-plans', [TeacherDashboardController::class, 'storeLearningPlan'])->name('api.teacher.learning-plans.store');
                Route::put('/learning-plans/{plan}', [TeacherDashboardController::class, 'updateLearningPlan'])->name('api.teacher.learning-plans.update');
                Route::post('/learning-plans/{plan}/status', [TeacherDashboardController::class, 'setLearningPlanStatus'])->name('api.teacher.learning-plans.status');
                Route::post('/learning-plan-items/{item}/approve', [TeacherDashboardController::class, 'approveLearningPlanItem'])->name('api.teacher.learning-plan-items.approve');
                Route::post('/learning-plan-items/{item}/skip', [TeacherDashboardController::class, 'skipLearningPlanItem'])->name('api.teacher.learning-plan-items.skip');
                Route::post('/learning-plan-items/{item}/reschedule', [TeacherDashboardController::class, 'rescheduleLearningPlanItem'])->name('api.teacher.learning-plan-items.reschedule');
                Route::post('/students/{student}/revision-recommendations', [TeacherDashboardController::class, 'revisionRecommendations'])->name('api.teacher.students.revision-recommendations');
                Route::patch('/revision-recommendations/{recommendation}', [TeacherDashboardController::class, 'updateRevisionRecommendation'])->name('api.teacher.revision-recommendations.update');
                Route::post('/revision-recommendations/{recommendation}/accept', [TeacherDashboardController::class, 'acceptRevisionRecommendation'])->name('api.teacher.revision-recommendations.accept');
                Route::post('/revision-recommendations/{recommendation}/dismiss', [TeacherDashboardController::class, 'dismissRevisionRecommendation'])->name('api.teacher.revision-recommendations.dismiss');
                Route::post('/revision-recommendations/{recommendation}/assign', [TeacherDashboardController::class, 'assignRevisionRecommendation'])->name('api.teacher.revision-recommendations.assign');
                Route::get('/students/{student}/learning-plan-suggestions', [TeacherDashboardController::class, 'learningPlanSuggestions'])->name('api.teacher.students.learning-plan-suggestions');
                Route::get('/students/{student}/assignment-suggestions', [TeacherDashboardController::class, 'assignmentSuggestions'])->name('api.teacher.students.assignment-suggestions');
                Route::get('/students/{student}/assignment-suggestion-preferences', [TeacherDashboardController::class, 'studentAssignmentSuggestionPreferences'])->name('api.teacher.students.assignment-suggestion-preferences.show');
                Route::patch('/students/{student}/assignment-suggestion-preferences', [TeacherDashboardController::class, 'updateStudentAssignmentSuggestionPreferences'])->name('api.teacher.students.assignment-suggestion-preferences.update');
                Route::get('/assignment-suggestion-defaults', [TeacherDashboardController::class, 'assignmentSuggestionDefaults'])->name('api.teacher.assignment-suggestion-defaults.show');
                Route::patch('/assignment-suggestion-defaults', [TeacherDashboardController::class, 'updateAssignmentSuggestionDefaults'])->name('api.teacher.assignment-suggestion-defaults.update');
                Route::post('/assignment-suggestions/{suggestion}/dismiss', [TeacherDashboardController::class, 'dismissAssignmentSuggestion'])->name('api.teacher.assignment-suggestions.dismiss');
                Route::get('/learning-plan-templates', [TeacherDashboardController::class, 'learningPlanTemplates'])->name('api.teacher.learning-plan-templates.index');
                Route::post('/learning-plan-templates', [TeacherDashboardController::class, 'storeLearningPlanTemplate'])->name('api.teacher.learning-plan-templates.store');
                Route::post('/learning-plan-templates/{template}/apply', [TeacherDashboardController::class, 'applyLearningPlanTemplate'])->name('api.teacher.learning-plan-templates.apply');
            });
        });
        Route::get('/dashboard/activity', [DashboardController::class, 'activity'])->name('api.dashboard.activity');

        Route::get('/session', [SessionController::class, 'show'])->name('api.session.show');
        Route::get('/session/current', [SessionController::class, 'current'])->name('api.session.current');
        Route::get('/sessions/history', [SessionController::class, 'history'])->name('api.sessions.history');
        Route::get('/sessions/{session}/analysis', [SessionController::class, 'analysis'])
            ->whereNumber('session')
            ->name('api.sessions.analysis');
        Route::post('/session', [SessionController::class, 'store'])->middleware('throttle:60,1,api-session')->name('api.session.store');
        Route::post('/session/start', [SessionController::class, 'start'])->middleware('throttle:60,1,api-session')->name('api.session.start');
        Route::post('/session/pause', [SessionController::class, 'pause'])->middleware('throttle:60,1,api-session')->name('api.session.pause');
        Route::post('/session/resume', [SessionController::class, 'resume'])->middleware('throttle:60,1,api-session')->name('api.session.resume');
        Route::post('/session/end', [SessionController::class, 'end'])->middleware('throttle:60,1,api-session')->name('api.session.end');

        Route::get('/ai-recite-attempts', [AiReciteAttemptController::class, 'index'])->name('api.ai-recite-attempts.index');
        Route::get('/ai-recite-attempts/stats', [AiReciteAttemptController::class, 'stats'])
            ->name('api.ai-recite-attempts.stats');
        Route::get('/ai-recite-attempts/{attempt}', [AiReciteAttemptController::class, 'show'])
            ->whereNumber('attempt')
            ->name('api.ai-recite-attempts.show');
        Route::post('/ai-recite-attempts/{attempt}/audio', [AiReciteAttemptController::class, 'storeAudio'])
            ->whereNumber('attempt')
            ->middleware('throttle:30,1,api-ai-recite-audio')
            ->name('api.ai-recite-attempts.audio.store');
        Route::get('/ai-recite-attempts/{attempt}/audio', [AiReciteAttemptController::class, 'audio'])
            ->whereNumber('attempt')
            ->name('api.ai-recite-attempts.audio');
        Route::patch('/ai-recite-attempts/{attempt}/peek', [AiReciteAttemptController::class, 'markPeek'])
            ->whereNumber('attempt')
            ->name('api.ai-recite-attempts.peek');

        Route::get('/continue', [ContinueController::class, 'show'])->name('api.continue.show');
        Route::post('/continue', [ContinueController::class, 'store'])->name('api.continue.store');

        Route::get('/progress', [ProgressController::class, 'index'])->name('api.progress.index');
        Route::post('/progress', [ProgressController::class, 'store'])->name('api.progress.store');

        Route::post('/mutashabihat/compare', [MutashabihatController::class, 'compare'])
            ->middleware('throttle:60,1,api-mutashabihat-compare')
            ->name('api.mutashabihat.compare');
        Route::get('/mutashabihat/progress', [MutashabihatController::class, 'progressIndex'])
            ->name('api.mutashabihat.progress.index');
        Route::post('/mutashabihat/confusion', [MutashabihatController::class, 'recordConfusion'])
            ->middleware('throttle:30,1,api-mutashabihat-confusion')
            ->name('api.mutashabihat.confusion.store');
        Route::post('/mutashabihat/practice', [MutashabihatController::class, 'recordPractice'])
            ->middleware('throttle:60,1,api-mutashabihat-practice')
            ->name('api.mutashabihat.practice.store');

        Route::get('/hifz-plan', [HifzPlanController::class, 'show'])->name('api.hifz-plan.show');
        Route::put('/hifz-plan', [HifzPlanController::class, 'upsert'])
            ->middleware('feature:hifz_plan_write')
            ->name('api.hifz-plan.upsert');
        Route::delete('/hifz-plan', [HifzPlanController::class, 'destroy'])
            ->middleware('feature:hifz_plan_write')
            ->name('api.hifz-plan.destroy');

        // Private per-āyah notes & reflections (user-scoped).
        Route::get('/ayah-notes/counts', [AyahNoteController::class, 'counts'])->name('api.ayah-notes.counts');
        Route::get('/ayah-notes', [AyahNoteController::class, 'index'])->name('api.ayah-notes.index');
        Route::post('/ayah-notes', [AyahNoteController::class, 'store'])->name('api.ayah-notes.store');
        Route::put('/ayah-notes/{ayahNote}', [AyahNoteController::class, 'update'])->name('api.ayah-notes.update');
        Route::delete('/ayah-notes/{ayahNote}', [AyahNoteController::class, 'destroy'])->name('api.ayah-notes.destroy');

        Route::get('/entitlements', [EntitlementController::class, 'show'])->name('api.entitlements.show');
        Route::get('/billing/summary', [BillingSummaryController::class, 'show'])->name('api.billing.summary');
        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('api.analytics.index');
        Route::post('/analytics', [AnalyticsController::class, 'store'])->name('api.analytics.store');
        Route::get('/analytics/advanced', [AnalyticsController::class, 'advanced'])
            ->name('api.analytics.advanced');

        // Personalised next-session recommendations.
        Route::get('/recommendations/next', [RecommendationController::class, 'show'])->name('api.recommendations.next');
        Route::get('/recommendations/history', [RecommendationController::class, 'history'])->name('api.recommendations.history');
        Route::post('/recommendations/start', [RecommendationController::class, 'start'])->name('api.recommendations.start');
        Route::post('/recommendations/reject', [RecommendationController::class, 'reject'])->name('api.recommendations.reject');
        Route::post('/recommendations/confidence', [RecommendationController::class, 'confidence'])->name('api.recommendations.confidence');
        Route::post('/recommendations/settings', [RecommendationController::class, 'settings'])->name('api.recommendations.settings');
        Route::post('/recommendations/ai-assessment', [RecommendationController::class, 'aiAssessment'])
            ->name('api.recommendations.ai-assessment');
        Route::post('/recommendations/adaptive-assessment', [RecommendationController::class, 'adaptiveAssessment'])
            ->middleware('feature:adaptive_assessment')
            ->name('api.recommendations.adaptive-assessment');

        // AI Memorisation Detection — assessment, personalised plan, practice execution.
        Route::post('/memorisation/ask-mutqin/interpret', [AskMutqinCommandController::class, 'interpret'])
            ->middleware('throttle:ask-mutqin-interpret')
            ->name('memorisation.ask-mutqin.interpret');
        Route::post('/memorisation/ask-mutqin/interpret-session', [AskMutqinCommandController::class, 'interpretSession'])
            ->middleware('throttle:ask-mutqin-interpret')
            ->name('memorisation.ask-mutqin.interpret-session');
        Route::post('/memorisation/ask-mutqin/voice-metrics', [AskMutqinCommandController::class, 'recordVoiceMetrics'])
            ->middleware('throttle:ask-mutqin-interpret')
            ->name('memorisation.ask-mutqin.voice-metrics');

        Route::get('/billing/checkout-status', [CheckoutStatusController::class, 'show'])
            ->middleware('throttle:30,1,api-billing-checkout-status')
            ->name('api.billing.checkout-status');
        Route::get('/billing/allowances', [FeatureAllowanceController::class, 'show'])
            ->name('api.billing.allowances');
        Route::get('/billing/invoices', [FeatureAllowanceController::class, 'invoices'])
            ->middleware('throttle:20,1,api-billing-invoices')
            ->name('api.billing.invoices');
        Route::post('/billing/find-ayah', [FeatureAllowanceController::class, 'completeFindAyah'])
            ->middleware('throttle:30,1,api-find-ayah')
            ->name('api.billing.find-ayah');
        Route::post('/billing/ai-assessment/release', [FeatureAllowanceController::class, 'releaseAiAssessment'])
            ->middleware('throttle:30,1,api-ai-assessment-release')
            ->name('api.billing.ai-assessment.release');

        Route::post('/memorisation/assessments', [MemorisationDetectionController::class, 'storeAssessment'])
            ->middleware(['throttle:20,1,api-memorisation-assessments'])
            ->name('api.memorisation.assessments.store');
        Route::post('/memorisation/assessments/failed', [MemorisationDetectionController::class, 'storeFailedAssessment'])
            ->middleware(['throttle:20,1,api-memorisation-assessments-failed'])
            ->name('api.memorisation.assessments.failed');
        Route::get('/memorisation/assessments', [MemorisationHistoryController::class, 'attemptIndex'])
            ->name('api.memorisation.assessments.index');
        Route::get('/memorisation/assessments/{assessment}', [MemorisationHistoryController::class, 'attemptShow'])
            ->name('api.memorisation.assessments.show');
        Route::get('/memorisation/sessions/history', [MemorisationHistoryController::class, 'sessionIndex'])
            ->name('api.memorisation.sessions.history');
        Route::get('/memorisation/weak-spots', [MemorisationHistoryController::class, 'weakSpots'])
            ->middleware('feature:weak_ayahs')
            ->name('api.memorisation.weak-spots');
        Route::get('/memorisation/practice-plans', [MemorisationHistoryController::class, 'recommendations'])
            ->name('api.memorisation.practice-plans.index');
        Route::get('/memorisation/comparisons/lookup', [MemorisationHistoryController::class, 'comparisonLookup'])
            ->middleware('feature:analytics.advanced')
            ->name('api.memorisation.comparisons.lookup');
        Route::get('/memorisation/comparisons/{comparison}', [MemorisationHistoryController::class, 'comparisonShow'])
            ->middleware('feature:analytics.advanced')
            ->name('api.memorisation.comparisons.show');
        Route::get('/memorisation/history/dashboard', [MemorisationHistoryController::class, 'dashboard'])
            ->name('api.memorisation.history.dashboard');
        Route::patch('/memorisation/practice-plans/{practicePlan}', [MemorisationDetectionController::class, 'adjustPlan'])
            ->name('api.memorisation.practice-plans.adjust');
        Route::post('/memorisation/practice-plans/{practicePlan}/accept', [MemorisationDetectionController::class, 'acceptPlan'])
            ->name('api.memorisation.practice-plans.accept');
        Route::post('/memorisation/practice-plans/{practicePlan}/dismiss', [MemorisationDetectionController::class, 'dismissPlan'])
            ->name('api.memorisation.practice-plans.dismiss');
        Route::post('/memorisation/practice-plans/{practicePlan}/start', [MemorisationDetectionController::class, 'startPlan'])
            ->name('api.memorisation.practice-plans.start');
        Route::post('/memorisation/practice-plans/{practicePlan}/complete', [MemorisationDetectionController::class, 'completePlan'])
            ->name('api.memorisation.practice-plans.complete');
        Route::post('/memorisation/practice-plans/{practicePlan}/retest', [MemorisationDetectionController::class, 'retestPlan'])
            ->middleware(['feature:practice_plan_retest', 'throttle:20,1,api-memorisation-retest'])
            ->name('api.memorisation.practice-plans.retest');

        // Automated revision reminders (murājaʿah + teacher tasks).
        Route::get('/revision-reminders', [RevisionReminderController::class, 'index'])
            ->name('api.revision-reminders.index');
        Route::get('/revision-reminders/preferences', [RevisionReminderController::class, 'preferences'])
            ->name('api.revision-reminders.preferences');
        Route::patch('/revision-reminders/preferences', [RevisionReminderController::class, 'updatePreferences'])
            ->name('api.revision-reminders.preferences.update');
        Route::post('/revision-reminders/{revisionReminder}/snooze', [RevisionReminderController::class, 'snooze'])
            ->whereNumber('revisionReminder')
            ->name('api.revision-reminders.snooze');
        Route::post('/revision-reminders/{revisionReminder}/dismiss', [RevisionReminderController::class, 'dismiss'])
            ->whereNumber('revisionReminder')
            ->name('api.revision-reminders.dismiss');

        // Full-fidelity state blob used as the live persistence boundary.
        Route::get('/state', [StateSyncController::class, 'show'])->name('api.state.show');
        Route::post('/state', [StateSyncController::class, 'store'])
            ->middleware('throttle:30,1,api-state-store')
            ->name('api.state.store');

        Route::post('/migrate-local-storage', [MigrateLocalStorageController::class, 'store'])
            ->middleware('throttle:5,1,api-migrate-local-storage')
            ->name('api.migrate-local-storage');

        Route::prefix('v1/widgets')
            ->middleware('widget.features')
            ->name('api.v1.widgets.')
            ->group(function () {
                Route::middleware('widget.enrollment')->group(function () {
                    Route::get('/catalog', [WidgetSettingsController::class, 'catalog'])
                        ->name('catalog');
                    Route::get('/preferences', [WidgetSettingsController::class, 'preferences'])
                        ->name('preferences.show');
                    Route::patch('/preferences', [WidgetSettingsController::class, 'updatePreferences'])
                        ->name('preferences.update');
                    Route::get('/preview', [WidgetSettingsController::class, 'preview'])
                        ->middleware('throttle:30,1,api-widget-preview')
                        ->name('preview');
                    Route::get('/devices', [WidgetDeviceController::class, 'index'])
                        ->name('devices.index');
                    Route::post('/devices', [WidgetDeviceController::class, 'store'])
                        ->middleware('throttle:10,1,api-widget-devices')
                        ->name('devices.store');
                    Route::delete('/devices/{deviceUuid}', [WidgetDeviceController::class, 'destroy'])
                        ->whereUuid('deviceUuid')
                        ->name('devices.destroy');
                });

                Route::get('/snapshot', [WidgetSnapshotController::class, 'show'])
                    ->middleware(['widget.device', 'throttle:60,1,api-widget-snapshot'])
                    ->name('snapshot');
            });
    });
});
