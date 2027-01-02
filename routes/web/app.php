<?php

use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FeedbackController as AdminFeedbackPageController;
use App\Http\Controllers\Admin\GrowthController as AdminGrowthController;
use App\Http\Controllers\Admin\TeacherBetaController as AdminTeacherBetaPageController;
use App\Http\Controllers\Admin\WaitingListController as AdminWaitingListController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\Auth\DemoLoginController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\AyahAudioController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\IndopakFontController;
use App\Http\Controllers\Internal\AlertTestController;
use App\Http\Controllers\Internal\ErrorTestController;
use App\Http\Controllers\Internal\HealthController as InternalHealthController;
use App\Http\Controllers\LandingPreviewAssetController;
use App\Http\Controllers\LandingPreviewDemoController;
use App\Http\Controllers\LandingPreviewReferenceController;
use App\Http\Controllers\MadaniPageController;
use App\Http\Controllers\Onboarding\ConnectionOnboardingController;
use App\Http\Controllers\Parent\DashboardController as ParentDashboardPageController;
use App\Http\Controllers\Parent\InvitationController as ParentInvitationPageController;
use App\Http\Controllers\Parent\LinkCodeController as ParentLinkCodePageController;
use App\Http\Controllers\PlatformSwitchController;
use App\Http\Controllers\ProfileAvatarDeliveryController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuranProxyController;
use App\Http\Controllers\ReferralPageController;
use App\Http\Controllers\RegisteredUserUnsubscribeController;
use App\Http\Controllers\Seo\SeoArticleController;
use App\Http\Controllers\Seo\SeoGuidesController;
use App\Http\Controllers\Teacher\DashboardController as TeacherDashboardPageController;
use App\Http\Controllers\Teacher\OnboardingController as TeacherOnboardingController;
use App\Http\Controllers\WaitingListController;
use App\Http\Controllers\WaitingListUnsubscribeController;
use App\Http\Middleware\EnsureArticlesVisible;
use App\Http\Middleware\EnsureDonationVisible;
use App\Http\Middleware\EnsureHowItWorksVisible;
use App\Models\User;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\SubscriptionEntitlement;
use App\Services\SpeechmaticsRateLimit;
use App\Services\SpeechmaticsUsageCap;
use App\Services\UserAiReciteUsageService;
use App\Support\ErrorReporting;
use App\Support\Seo\SeoLaunchPages;
use App\Support\TeacherBeta;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

// Authentication routes (from laravel/ui)
Auth::routes(['verify' => true, 'logout' => false]);

Route::post('/sign-out', [LoginController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::post('/login/demo', DemoLoginController::class)
    ->middleware('guest')
    ->name('login.demo');

Route::get('/auth/google', [GoogleAuthController::class, 'redirect']);
Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
Route::post('/auth/google/prepare', [GoogleAuthController::class, 'prepare'])
    ->middleware('guest')
    ->name('auth.google.prepare');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
Route::get('/auth/redirect', [GoogleAuthController::class, 'redirect']);
Route::get('/auth/callback', [GoogleAuthController::class, 'callback']);

Route::get('/health', HealthController::class)->name('health');

Route::get('/madani/page/{page}', [MadaniPageController::class, 'show'])
    ->whereNumber('page')
    ->name('madani.page');
Route::get('/madani/page/{page}/data', [MadaniPageController::class, 'data'])
    ->whereNumber('page')
    ->name('madani.page-data');
Route::get('/madani/font/p{page}.woff2', [MadaniPageController::class, 'font'])
    ->whereNumber('page')
    ->name('madani.page-font');
Route::get('/madani/verse-pages', [MadaniPageController::class, 'versePages'])
    ->name('madani.verse-pages');
Route::get('/madani/resolve/{surah}/{ayah}', [MadaniPageController::class, 'resolveVerse'])
    ->whereNumber(['surah', 'ayah'])
    ->name('madani.resolve-verse');

Route::get('/indopak/font/indopak-nastaleeq.woff2', [IndopakFontController::class, 'nastaleeq'])
    ->name('indopak.nastaleeq-font');
Route::get('/indopak/page/{page}', [IndopakFontController::class, 'page'])
    ->whereNumber('page')
    ->name('indopak.page');
Route::get('/indopak/page/{page}/data', [IndopakFontController::class, 'pageData'])
    ->whereNumber('page')
    ->name('indopak.page-data');
Route::get('/indopak/verse-pages', [IndopakFontController::class, 'versePages'])
    ->name('indopak.verse-pages');

Route::get('/internal/health', InternalHealthController::class)
    ->name('internal.health');

Route::get('/internal/alert-test', AlertTestController::class)
    ->name('internal.alert-test');

Route::get('/internal/error-test', ErrorTestController::class)
    ->name('internal.error-test');

// Public routes
Route::get('/', function (Request $request) {
    if (TeacherBeta::enforced($request)) {
        $user = $request->user();

        if ($user && TeacherBeta::isBetaAdministrator($user)) {
            return redirect()->route('admin.dashboard');
        }

        return redirect()->route($user?->isTeacher() ? 'teacher.dashboard' : 'login');
    }

    return view('home');
})->name('home');

Route::middleware(['auth', 'verified', 'landing.preview'])
    ->prefix('preview')
    ->name('preview.')
    ->group(function (): void {
        Route::view('/', 'preview.home')->name('home');
        Route::view('/pricing', 'preview.pricing')->name('pricing');
        Route::view('/teachers', 'preview.teachers')->name('teachers');
        Route::view('/students', 'preview.students')->name('students');
        Route::view('/parents', 'preview.parents')->name('parents');
        Route::view('/learning', 'preview.learning')->name('learning');
        Route::view('/institutions', 'preview.institutions')->name('institutions');
        Route::view('/resources', 'preview.resources')->name('resources');
        Route::get('/resources/files/{file}', LandingPreviewReferenceController::class)
            ->where('file', 'business-model|business-plan')
            ->name('resources.files');
        Route::view('/demo', 'preview.demo')->name('demo');
        Route::view('/demo/memorisation', 'preview.demo-memorisation')->name('demo.memorisation');
        Route::get('/demo/status', [LandingPreviewDemoController::class, 'status'])
            ->name('demo.status');
        Route::get('/demo/capabilities', [LandingPreviewDemoController::class, 'capabilities'])
            ->name('demo.capabilities');
        Route::post('/demo/enter', [LandingPreviewDemoController::class, 'enter'])
            ->middleware('throttle:preview-sandbox-enter')
            ->name('demo.enter');
        Route::post('/demo/reset', [LandingPreviewDemoController::class, 'reset'])
            ->name('demo.reset');
        Route::post('/demo/entitlement', [LandingPreviewDemoController::class, 'setEntitlement'])
            ->name('demo.entitlement');
        Route::post('/demo/switch', [LandingPreviewDemoController::class, 'switch'])
            ->middleware('throttle:preview-sandbox-enter')
            ->name('demo.switch');
        Route::post('/demo/guided', [LandingPreviewDemoController::class, 'toggleGuided'])
            ->name('demo.guided');
        Route::post('/demo/walkthrough/restart', [LandingPreviewDemoController::class, 'restartWalkthrough'])
            ->name('demo.walkthrough.restart');
        Route::get('/assets/{asset}', LandingPreviewAssetController::class)
            ->where('asset', '[A-Za-z0-9\-]+\.png')
            ->name('assets');
    });

Route::post('/preview/demo/exit', [LandingPreviewDemoController::class, 'exit'])
    ->middleware(['auth', 'landing.preview'])
    ->name('preview.demo.exit');

Route::get('/onboarding', function () {
    return redirect()->route('memorisation');
})->name('onboarding.page');

Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
Route::get('/billing/success', [BillingController::class, 'success'])->name('billing.success');
Route::get('/billing/checkout-preview', [BillingController::class, 'checkoutPreview'])
    ->middleware('auth')
    ->name('billing.checkout-preview');
Route::post('/checkout', [BillingController::class, 'checkout'])->name('checkout');
Route::post('/billing/checkout', [BillingController::class, 'checkout'])->name('billing.checkout');
Route::get('/billing/plan-change', [BillingController::class, 'planChangePreview'])
    ->middleware('auth')
    ->name('billing.plan-change');
Route::post('/billing/plan-change', [BillingController::class, 'confirmPlanChange'])
    ->middleware('auth')
    ->name('billing.plan-change.confirm');

Route::get('/memorisation', function (Request $request) {
    $justRegistered = (bool) $request->session()->pull('mutqin_just_registered', false);
    // Consumed here (not on /dashboard) so Welcome Back survives post-login overview.
    $justLoggedIn = (bool) $request->session()->pull('mutqin_just_logged_in', false);
    $startFirstSession = (bool) $request->session()->pull('mutqin_start_first_session', false);

    return view('memorisation', [
        'justRegistered' => $justRegistered,
        'justLoggedIn' => $justLoggedIn,
        'startFirstSession' => $startFirstSession,
    ]);
})->middleware(['auth', 'verified'])->name('memorisation');

Route::get('/hifz-examination', function (Request $request) {
    return view('hifz-examination', [
        'justRegistered' => false,
        'justLoggedIn' => false,
        'startFirstSession' => false,
    ]);
})->middleware(['auth', 'verified'])->name('hifz-examination');

Route::get('/memorisation/demo', function () {
    return view('memorisation', ['demoMode' => true]);
})->name('memorisation.demo');

// Same-origin proxy — browsers cannot call alquran.cloud / quran.com due to CORS.
Route::get('/memorisation/quran-proxy/{provider}/{path}', QuranProxyController::class)
    ->middleware('throttle:public-proxy')
    ->where('provider', 'alquran|qurancom')
    ->where('path', '.*')
    ->name('memorisation.quran-proxy');

// Bundled onboarding ayah audio — local file when present, otherwise CDN proxy.
Route::get('/audio/ayah/{reciter}/{ayah}.mp3', AyahAudioController::class)
    ->middleware('throttle:public-proxy')
    ->where('reciter', '[a-z0-9._-]+')
    ->where('ayah', '[1-9][0-9]{0,3}')
    ->name('memorisation.ayah-audio');

Route::view('/about', 'content.about-us')->name('about');
Route::redirect('/about-us', '/about', 301)->name('about-us');
Route::view('/pricing', 'content.pricing')->name('pricing');
Route::view('/privacy', 'content.privacy')->name('privacy');
Route::view('/our-mission', 'content.our-mission')->name('our-mission');
Route::middleware(EnsureDonationVisible::class)->group(function (): void {
    Route::view('/donate', 'content.donate')->name('donate');
    Route::post('/donate/checkout', [BillingController::class, 'donationCheckout'])
        ->middleware('throttle:10,1,donate-checkout')
        ->name('donate.checkout');
    Route::get('/donate/success', [BillingController::class, 'donationSuccess'])->name('donate.success');
});
Route::redirect('/waiting-list', '/register?intent=first', 301)->name('waiting-list');
Route::middleware(EnsureArticlesVisible::class)->group(function (): void {
    Route::view('/articles', 'content.articles')->name('articles');
    Route::get('/articles/{slug}', [ArticleController::class, 'show'])
        ->where('slug', '[a-z0-9\-]+')
        ->name('articles.show');
});
Route::post('/waiting-list', [WaitingListController::class, 'store'])
    ->middleware('throttle:5,1,waiting-list')
    ->name('waiting-list.store');

Route::get('/waiting-list/unsubscribe/{entry}', WaitingListUnsubscribeController::class)
    ->middleware('signed')
    ->name('waiting-list.unsubscribe');

Route::view('/email/unsubscribe/preview', 'content.waiting-list-unsubscribed')
    ->name('registered-user.unsubscribe.preview');

Route::get('/email/unsubscribe/{user}', RegisteredUserUnsubscribeController::class)
    ->middleware('signed')
    ->name('registered-user.unsubscribe');

Route::get('/guides', [SeoGuidesController::class, 'index'])->name('seo.guides');

foreach (SeoLaunchPages::paths() as $seoPath) {
    if ($seoPath === '/guides' || $seoPath === '/features') {
        continue;
    }
    Route::view($seoPath, 'content.seo-launch')->name('seo.launch.'.str_replace('/', '.', trim($seoPath, '/')));
}

Route::middleware(EnsureHowItWorksVisible::class)->group(function (): void {
    Route::view('/features', 'content.seo-launch')->name('seo.launch.features');
});

// File-based articles: after specific launch /guides/* routes so they take precedence.
Route::get('/guides/{slug}', [SeoArticleController::class, 'show'])
    ->where('slug', '[a-z0-9\-]+')
    ->name('seo.article');

// Profile stays auth-only so unverified users can update email / sign out.
Route::middleware(['auth'])->group(function () {
    Route::get('/profile/avatar/{user}', [ProfileAvatarDeliveryController::class, 'show'])
        ->whereNumber('user')
        ->name('profile.avatar.show');
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
    Route::delete('/profile/pending-email', [ProfileController::class, 'destroyPendingEmail'])->name('profile.pending-email.destroy');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Learner features require a verified email (Google OAuth users are marked verified
// when the provider reports a verified email — see GoogleSignInService).
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/progress', [DashboardController::class, 'index'])->name('progress.dashboard');
    Route::get('/referrals', [ReferralPageController::class, 'index'])->name('referrals');
    Route::get('/teacher', [TeacherDashboardPageController::class, 'index'])
        ->middleware('teacher.features')
        ->name('teacher.dashboard');
    Route::get('/teacher/tutorials/revise-surah', function () {
        $path = base_path('tutorials/videos/how-to-revise-a-surah.mp4');
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => 'video/mp4',
            'Content-Disposition' => 'inline; filename="how-to-revise-a-surah.mp4"',
        ]);
    })->middleware('teacher.features')->name('teacher.tutorial.revise-surah');
    Route::get('/teacher/onboarding', [TeacherOnboardingController::class, 'show'])
        ->middleware('teacher.features')
        ->name('teacher.onboarding');
    Route::post('/teacher/onboarding', [TeacherOnboardingController::class, 'update'])
        ->middleware('teacher.features')
        ->name('teacher.onboarding.update');
    Route::get('/parent', [ParentDashboardPageController::class, 'index'])
        ->middleware('parent.features')
        ->name('parent.dashboard');
    Route::get('/parent/settings', [ParentDashboardPageController::class, 'index'])
        ->middleware('parent.features')
        ->name('parent.settings');
    Route::get('/parent/profile', [ParentDashboardPageController::class, 'index'])
        ->middleware('parent.features')
        ->name('parent.profile');
    Route::get('/parent/children', [ParentDashboardPageController::class, 'index'])
        ->middleware('parent.features')
        ->name('parent.children');
    Route::get('/guardian/children/{student}/messages', [ParentDashboardPageController::class, 'index'])
        ->middleware('parent.features')
        ->whereNumber('student')
        ->name('guardian.children.messages');
    Route::get('/parent/invitations/{token}', [ParentInvitationPageController::class, 'show'])
        ->middleware('parent.features')
        ->where('token', '[A-Za-z0-9]+')
        ->name('parent.invitation.show');
    Route::get('/parent/link-code', [ParentLinkCodePageController::class, 'show'])
        ->middleware('parent.features')
        ->name('parent.link-code');
    Route::post('/platform/switch', [PlatformSwitchController::class, 'store'])
        ->name('platform.switch');
    Route::get('/onboarding/connections', [ConnectionOnboardingController::class, 'show'])
        ->name('onboarding.connections');
    Route::post('/billing/portal', [BillingController::class, 'portal'])->name('billing.portal');
    Route::get('/billing/refund', [BillingController::class, 'refundPreview'])
        ->middleware('throttle:10,1,billing-refund')
        ->name('billing.refund');
    Route::post('/billing/refund', [BillingController::class, 'refund'])
        ->middleware('throttle:5,1,billing-refund-confirm')
        ->name('billing.refund.confirm');

    Route::get('/memorisation/audio-download', function (Request $request) {
        $url = (string) $request->query('url', '');
        $filename = (string) $request->query('filename', 'ayah.mp3');
        $mode = (string) $request->query('mode', 'download');

        if (! $url) {
            abort(400, 'Missing audio URL');
        }

        $allowedHosts = ['cdn.islamic.network', 'cdn.alquran.cloud'];
        $candidates = [];
        $pushCandidate = static function (string $candidate) use (&$candidates, $allowedHosts) {
            $parts = parse_url($candidate);
            $host = $parts['host'] ?? '';
            $scheme = $parts['scheme'] ?? '';
            if ($scheme !== 'https' || ! in_array($host, $allowedHosts, true)) {
                return;
            }
            if (! in_array($candidate, $candidates, true)) {
                $candidates[] = $candidate;
            }
        };

        $pushCandidate($url);
        if (preg_match('#/(?:quran/audio/\d+|media/audio/ayah)/([a-z0-9.]+)/(\d+)(?:\.mp3)?#i', $url, $match)) {
            $reciter = $match[1];
            $ayah = (int) $match[2];
            foreach (AyahAudioController::remoteCandidateUrls($reciter, $ayah) as $candidate) {
                $pushCandidate($candidate);
            }
        }

        $path = parse_url($url, PHP_URL_PATH) ?: $url;
        if (preg_match('#^/audio/ayah/([a-z0-9._-]+)/(\d+)\.mp3$#i', (string) $path, $bundled)) {
            $reciter = $bundled[1];
            $ayah = (int) $bundled[2];
            foreach (AyahAudioController::remoteCandidateUrls($reciter, $ayah) as $candidate) {
                $pushCandidate($candidate);
            }
        }

        if ($candidates === []) {
            abort(403, 'Unsupported audio host');
        }

        $response = null;
        $lastStatus = 502;
        foreach ($candidates as $candidate) {
            try {
                $attempt = Http::timeout(20)
                    ->withOptions(['stream' => $mode !== 'play'])
                    ->get($candidate);
            } catch (ConnectionException) {
                $lastStatus = 502;

                continue;
            }

            if ($attempt->successful()) {
                $response = $attempt;
                break;
            }
            $lastStatus = $attempt->status() ?: 502;
        }

        if (! $response) {
            abort($lastStatus, 'Failed to fetch audio');
        }

        $safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '-', $filename) ?: 'ayah.mp3';

        if ($mode === 'play') {
            $body = $response->body();

            return response($body, 200, [
                'Content-Type' => 'audio/mpeg',
                'Content-Length' => (string) strlen($body),
                'Content-Disposition' => 'inline; filename="'.$safeFilename.'"',
                'Cache-Control' => 'public, max-age=86400',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $stream = $response->toPsrResponse()->getBody();

        return response()->streamDownload(function () use ($stream) {
            while (! $stream->eof()) {
                echo $stream->read(8192);
            }
        }, $safeFilename, [
            'Content-Type' => 'audio/mpeg',
        ]);
    })
        ->middleware('feature:offline_audio')
        ->name('memorisation.audio-download');

    Route::post('/memorisation/transcription-token', function (
        SpeechmaticsUsageCap $usageCap,
        SpeechmaticsRateLimit $rateLimit,
        UserAiReciteUsageService $lifetimeUsage,
    ) {
        $user = request()->user();
        $userId = $user instanceof User ? (int) $user->id : null;
        $purpose = strtolower(trim((string) request()->input('purpose', '')));
        $isFindAyah = $purpose === 'find_ayah';
        $assignmentId = (int) request()->input('teacher_assignment_recipient_id', 0);
        $assignmentSurah = (int) request()->input('surah_number', 0);
        $assignmentStart = (int) request()->input('ayah_start', 0);
        $assignmentEnd = (int) request()->input('ayah_end', 0);
        $assignedAi = $user instanceof User && ! $isFindAyah && $assignmentId > 0;

        if ($user instanceof User) {
            $entitlement = app(SubscriptionEntitlement::class);
            if (! $entitlement->canStartAiAssessment($user)) {
                return response()->json([
                    'available' => false,
                    'reason' => 'plan_required',
                    'message' => __('billing.plan_required', ['tier' => 'Premium']),
                    'tier' => 'premium',
                ], 403);
            }

            if ($isFindAyah && ! $entitlement->canStartFindAyah($user)) {
                $findAyah = $entitlement->getRemainingUsage($user, SubscriptionEntitlement::FIND_AYAH);
                $exhausted = $findAyah['limit'] !== null && $findAyah['limit'] > 0 && ($findAyah['remaining'] ?? 0) < 1;

                return response()->json([
                    'available' => false,
                    'reason' => $exhausted ? 'daily_limit' : 'plan_required',
                    'message' => $exhausted
                        ? __('billing.find_ayah_daily_limit', ['limit' => (int) ($findAyah['limit'] ?? 0)])
                        : __('billing.plan_required', ['tier' => 'Premium']),
                    'tier' => 'premium',
                    'upgrade' => ! app(EntitlementService::class)->overridesSubscription($user),
                    'pricing_url' => route('pricing'),
                    'resets_at' => $findAyah['resets_at'] ?? null,
                    'usage' => $findAyah,
                ], 403);
            }

            $lifetime = ($isFindAyah || $assignedAi) ? ['allowed' => true] : $lifetimeUsage->inspect($user);
            if (! $lifetime['allowed']) {
                $reason = $lifetime['reason'] ?? UserAiReciteUsageService::REASON;

                return response()->json([
                    'available' => false,
                    'reason' => $reason,
                    'message' => $lifetimeUsage->learnerMessageForReason($reason),
                    'speechmatics_status' => 429,
                ], 429);
            }
        }

        return $rateLimit->runExclusiveMint($userId, function () use ($usageCap, $userId, $user, $isFindAyah, $assignedAi, $assignmentId, $assignmentSurah, $assignmentStart, $assignmentEnd) {
            $cap = $usageCap->inspect($userId);
            if (! $cap['allowed']) {
                return response()->json([
                    'available' => false,
                    'reason' => SpeechmaticsUsageCap::REASON,
                    'message' => $usageCap->learnerMessageForScope($cap['scope']),
                    'speechmatics_status' => 429,
                ]);
            }

            $apiKey = trim((string) config('services.speechmatics.api_key', ''));
            $configuredRegion = strtolower(trim((string) config('services.speechmatics.region', '')));
            $tokenTtl = $usageCap->tokenTtlSeconds();
            $region = match ($configuredRegion) {
                'eu', 'eu1', 'europe' => [
                    'code' => 'eu',
                    'host' => 'eu.rt.speechmatics.com',
                ],
                'us', 'us1', 'usa', 'united-states' => [
                    'code' => 'us',
                    'host' => 'us.rt.speechmatics.com',
                ],
                default => null,
            };

            if (! $apiKey) {
                Log::warning('Speechmatics token request skipped: API key is not configured.', [
                    'user_id' => $userId,
                ]);

                return response()->json([
                    'available' => false,
                    'reason' => 'unavailable',
                    'message' => SpeechmaticsUsageCap::LEARNER_UNAVAILABLE,
                    'speechmatics_status' => 422,
                ]);
            }

            if (! $region) {
                Log::warning('Speechmatics token request skipped: region is not configured.', [
                    'user_id' => $userId,
                ]);

                return response()->json([
                    'available' => false,
                    'reason' => 'unavailable',
                    'message' => SpeechmaticsUsageCap::LEARNER_UNAVAILABLE,
                    'speechmatics_status' => 422,
                ]);
            }

            $reservationId = null;
            $reservationOwner = $user;
            $entitlement = app(SubscriptionEntitlement::class);
            if ($user instanceof User && ! $isFindAyah) {
                if ($assignedAi) {
                    $authorised = $entitlement->authoriseAssignedAiAssessment(
                        $user,
                        $assignmentId,
                        $assignmentSurah,
                        $assignmentStart,
                        $assignmentEnd,
                    );
                    $payerId = (int) ($authorised['payer_user_id'] ?? 0);
                    if ($payerId > 0) {
                        $reservationOwner = User::query()->find($payerId) ?? $user;
                    }
                } else {
                    $authorised = $entitlement->authoriseAiAssessmentStart($user);
                }
                if (! ($authorised['allowed'] ?? false)) {
                    $payload = $assignedAi
                        ? [
                            'message' => __('billing.assigned_ai_limit'),
                            'reason' => (string) ($authorised['reason'] ?? 'teacher_allowance'),
                            'upgrade' => false,
                        ]
                        : $entitlement->quotaPayload($user);

                    return response()->json(array_merge($payload, [
                        'available' => false,
                        'speechmatics_status' => 429,
                    ]), 429);
                }
                $reservationId = $authorised['reservation_id'] ?? null;
            }

            $releaseReservation = function () use (&$reservationId, $reservationOwner, $entitlement): void {
                if ($reservationOwner instanceof User && is_string($reservationId) && $reservationId !== '') {
                    $entitlement->releaseAiAssessment($reservationOwner, $reservationId);
                    $reservationId = null;
                }
            };

            try {
                $response = Http::withToken($apiKey)
                    ->acceptJson()
                    ->timeout(12)
                    ->post('https://mp.speechmatics.com/v1/api_keys?type=rt', [
                        'ttl' => $tokenTtl,
                    ]);
            } catch (Throwable $error) {
                $releaseReservation();
                ErrorReporting::reportProviderFailure('speechmatics', [
                    'feature' => 'speechmatics',
                    'status' => 0,
                    'reason' => 'connection',
                    'operation' => 'mint_token',
                ]);

                return response()->json([
                    'available' => false,
                    'reason' => 'unavailable',
                    'message' => SpeechmaticsUsageCap::LEARNER_UNAVAILABLE,
                    'speechmatics_status' => 502,
                ]);
            }

            if (! $response->successful()) {
                $releaseReservation();
                $status = $response->status() ?: 502;

                ErrorReporting::reportProviderFailure('speechmatics', [
                    'feature' => 'speechmatics',
                    'status' => $status,
                    'reason' => 'upstream_http',
                    'operation' => 'mint_token',
                ]);

                return response()->json([
                    'available' => false,
                    'reason' => 'unavailable',
                    'message' => SpeechmaticsUsageCap::LEARNER_UNAVAILABLE,
                    'speechmatics_status' => $status,
                ]);
            }

            // Treat a malformed 2xx response as unavailable. Recording a mint
            // without a usable RT key would consume the application budget and
            // leave the browser with a socket that can never authenticate.
            $accessToken = trim((string) $response->json('key_value', ''));
            if ($accessToken === '') {
                $releaseReservation();
                ErrorReporting::reportProviderFailure('speechmatics', [
                    'feature' => 'speechmatics',
                    'status' => $response->status() ?: 502,
                    'reason' => 'invalid_upstream_payload',
                    'operation' => 'mint_token',
                ]);

                return response()->json([
                    'available' => false,
                    'reason' => 'unavailable',
                    'message' => SpeechmaticsUsageCap::LEARNER_UNAVAILABLE,
                    'speechmatics_status' => 502,
                ]);
            }

            $usageCap->recordSuccessfulMint($userId);

            if ($user instanceof User) {
                $entitlement->noteSpeechmaticsCost($user, $isFindAyah ? SubscriptionEntitlement::FIND_AYAH : SubscriptionEntitlement::AI_ASSESSMENT);
            }

            return response()->json([
                'access_token' => $accessToken,
                'expires_in' => $tokenTtl,
                'region' => $region['code'],
                'websocket_host' => $region['host'],
                'allowance_reservation_id' => $reservationId,
                'usage' => $user instanceof User
                    ? $entitlement->getRemainingUsage($user, $isFindAyah ? SubscriptionEntitlement::FIND_AYAH : SubscriptionEntitlement::AI_ASSESSMENT)
                    : null,
            ]);
        });
    })
        ->middleware(['throttle:'.SpeechmaticsRateLimit::NAME])
        ->name('memorisation.transcription-token');
});

Route::middleware(['auth', 'can:access-admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/beta-teachers', [\App\Http\Controllers\Admin\BetaTeachersController::class, 'index'])->name('beta-teachers.index');
    Route::get('/beta-teachers/data', [\App\Http\Controllers\Admin\BetaTeachersController::class, 'data'])->name('beta-teachers.data');
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/growth', [AdminGrowthController::class, 'index'])->name('growth');
    Route::get('/contact-messages', [ContactMessageController::class, 'index'])->name('contact-messages.index');
    Route::patch('/contact-messages/{contactMessage}/resolve', [ContactMessageController::class, 'resolve'])->name('contact-messages.resolve');
    Route::delete('/contact-messages/{contactMessage}', [ContactMessageController::class, 'destroy'])->name('contact-messages.destroy');
    Route::get('/waiting-list', [AdminWaitingListController::class, 'index'])->name('waiting-list.index');
    Route::get('/waiting-list/export', [AdminWaitingListController::class, 'export'])->name('waiting-list.export');
    Route::delete('/waiting-list/{entry}', [AdminWaitingListController::class, 'destroy'])->name('waiting-list.destroy');
    Route::get('/feedback', [AdminFeedbackPageController::class, 'index'])->name('feedback.index');
    Route::get('/teacher-beta', [AdminTeacherBetaPageController::class, 'index'])->name('teacher-beta.index');
});

Route::post('/teacher/activity', \App\Http\Controllers\Teacher\ActivityController::class)
    ->middleware(['auth', 'teacher.features', 'throttle:12,1,teacher-activity'])
    ->name('teacher.activity');

Route::get('/beta/ended', function () {
    return view('auth.teacher-beta-ended');
})->name('teacher-beta.ended');

Route::permanentRedirect('/home', '/')->name('home.legacy');

Route::fallback(function (Request $request) {
    $path = ltrim($request->path(), '/');
    if ($path !== '' && ! str_contains($path, '..')) {
        $candidate = public_path($path);
        $publicRoot = realpath(public_path()) ?: public_path();
        $resolved = realpath($candidate);
        if ($resolved !== false && str_starts_with($resolved, $publicRoot) && is_file($resolved)) {
            return response()->file($resolved);
        }
    }

    abort(404);
});
