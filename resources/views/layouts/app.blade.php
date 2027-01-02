@php
    $appLocale = $appLocale ?? app()->getLocale();
    // Keep the server-rendered shell in the same direction as the client i18n
    // runtime. English (and every other non-RTL locale) must never inherit an
    // earlier Arabic/Urdu document direction during first paint.
    $appDirection = $appDirection ?? (in_array($appLocale, ['ar', 'ur'], true) ? 'rtl' : 'ltr');
    $appThemePreference = $appThemePreference ?? session('mutqin_theme', \App\Support\Theme::DEFAULT_PREFERENCE);
    $appTheme = $appTheme ?? \App\Support\Theme::toDataTheme($appThemePreference);
    $appThemeChrome = \App\Support\Theme::chrome($appTheme);
    $appThemeColor = $appThemeChrome['theme_color'];
    $appColorScheme = $appThemeChrome['color_scheme'];
    $appThemeModes = \App\Support\Theme::modes();
    $activeThemeMode = \App\Support\Theme::mode($appTheme);
    // Pair the cache-reset marker with the generated Mix manifest. A deploy can
    // change a lazy-loaded workspace chunk without changing MUTQIN_ASSET_BUILD;
    // in that case installed/mobile clients still need to discard the old chunk.
    $mixManifestPath = public_path('mix-manifest.json');
    $mixManifestFingerprint = \App\Support\MixAssetUrl::manifestFingerprint($mixManifestPath);
    // Mix's version hash can stay the same when only lazy-loaded chunks change.
    // Tie the entry assets to the full manifest too, so a browser with an
    // already-open workspace fetches the updated chunk map after a deploy.
    $appScriptUrl = \App\Support\MixAssetUrl::withManifestBuild('js/app.js', $mixManifestPath);
    $appStylesUrl = \App\Support\MixAssetUrl::withManifestBuild('css/app.css', $mixManifestPath);
    $mutqinPosthogKey = trim((string) config('services.posthog.key', ''));
    $mutqinPosthogHost = rtrim(trim((string) config('services.posthog.host', 'https://eu.i.posthog.com')), '/');
    if ($mutqinPosthogHost !== 'https://eu.i.posthog.com') {
        $mutqinPosthogHost = 'https://eu.i.posthog.com';
    }
    $mutqinPosthogEnabled = preg_match('/\Aphc_[A-Za-z0-9]{8,180}\z/', $mutqinPosthogKey) === 1;
    $mutqinPosthogEnvironment = \App\Support\Analytics\AnalyticsEnvironment::label();
    // Vue component CSS is emitted outside Mix's manifest. Version it directly
    // so an already-open workspace cannot keep a stale modal/reader stylesheet
    // after a frontend build.
    $vueStylesPath = public_path('css/vue-styles.css');
    $vueStylesFingerprint = is_file($vueStylesPath) ? substr(md5_file($vueStylesPath), 0, 12) : 'no-vue-styles';
    $assetBuildMarker = config('error_tracking.asset_build', 'v207').'-'.$mixManifestFingerprint.'-'.\App\Support\BrandIcons::version();
    $switcherLocales = ['en', 'fr', 'es'];
    $languageEndonyms = [
        'en' => 'English',
        'fr' => 'Français',
        'ar' => 'العربية',
        'id' => 'Bahasa Indonesia',
        'tr' => 'Türkçe',
        'es' => 'Español',
        'ur' => 'اردو',
    ];
    $appLocaleOptions = [
        'en' => ['flag' => '🇬🇧', 'label' => 'EN'],
        'fr' => ['flag' => '🇫🇷', 'label' => 'FR'],
        'es' => ['flag' => '🇪🇸', 'label' => 'ES'],
    ];
    $supportedDocumentLocales = ['en', 'ar', 'fr', 'id', 'tr', 'es', 'ur'];
    $activeLocaleOption = $appLocaleOptions[$appLocale] ?? ['flag' => '🇬🇧', 'label' => strtoupper($appLocale)];
    $navUser = auth()->user();
    $onParentWorkspace = request()->routeIs(
        'parent.dashboard',
        'parent.settings',
        'parent.profile',
        'parent.children',
        'parent.invitation.show',
        'parent.link-code',
        'guardian.children.messages',
    );
    $navAvatarPayload = $navUser ? \App\Support\ProfileAvatar::payload($navUser) : null;
    $navAvatarUrl = $navAvatarPayload['avatar_url'] ?? null;
    $navAvatarSrcset = $navAvatarPayload['avatar_srcset'] ?? null;
    $navAvatarInitials = $navAvatarPayload['initials'] ?? 'U';
    $navAvatarKind = $navAvatarPayload['kind'] ?? 'initials';
    $profilePhotoMenuUrl = $navUser ? \App\Support\ProfileAvatar::photoSettingsUrl($navUser) : route('profile.show').'#profile-photo';
    $authAwaitingVerification = $navUser !== null
        && \App\Support\EmailVerification::required()
        && ! $navUser->hasVerifiedEmail();
    $teacherBetaEnforced = \App\Support\TeacherBeta::enforced(request());
    $lifetimeBillingEnabled = (bool) config('billing.lifetime_billing_enabled');
    $catalogueDisplay = app(\App\Support\Billing\Catalogue::class)->uiPayload();
    $cataloguePlans = $catalogueDisplay['plans'];
    $mutqinBillingDisplay = [
        'currency' => config('billing.currency', 'GBP'),
        'currencySymbol' => $catalogueDisplay['currency_symbol'],
        'catalogue' => $catalogueDisplay,
        'catalogueVersion' => $catalogueDisplay['version'],
        'premiumMonthly' => (string) $cataloguePlans['premium']['prices']['month']['display'],
        'premiumYearlyMonthly' => (string) $cataloguePlans['premium']['yearly_monthly_equivalent']['display'],
        'premiumYearlyTotal' => (string) $cataloguePlans['premium']['prices']['year']['display'],
        'premiumLifetime' => $lifetimeBillingEnabled ? (string) config('billing.plans.premium_lifetime.display_amount', '') : '',
        'premiumPlusMonthly' => (string) $cataloguePlans['premium_plus']['prices']['month']['display'],
        'premiumPlusYearlyMonthly' => (string) $cataloguePlans['premium_plus']['yearly_monthly_equivalent']['display'],
        'premiumPlusYearlyTotal' => (string) $cataloguePlans['premium_plus']['prices']['year']['display'],
        'premiumPlusLifetime' => $lifetimeBillingEnabled ? (string) config('billing.plans.premium_plus_lifetime.display_amount', '') : '',
        'proMonthly' => (string) $cataloguePlans['premium_plus']['prices']['month']['display'],
        'proYearlyMonthly' => (string) $cataloguePlans['premium_plus']['yearly_monthly_equivalent']['display'],
        'proYearlyTotal' => (string) $cataloguePlans['premium_plus']['prices']['year']['display'],
        'proLifetime' => $lifetimeBillingEnabled ? (string) config('billing.plans.premium_plus_lifetime.display_amount', '') : '',
        'annualDiscountPercent' => (int) $catalogueDisplay['annual_savings_percent'],
        'lifetimeDiscountPercent' => $lifetimeBillingEnabled ? (int) config('billing.plans.premium_lifetime.lifetime_discount_percent', 50) : 0,
        'annualEnabled' => (bool) $catalogueDisplay['annual_enabled'],
        'lifetimeEnabled' => $lifetimeBillingEnabled,
        'publicCheckoutEnabled' => ! \App\Support\TeacherBeta::blocksBillingFor($navUser),
        'freeAiAssessmentsPerDay' => $cataloguePlans['free']['allowances']['ai_checks_per_day']['limit'],
        'premiumAiAssessmentsPerDay' => $cataloguePlans['premium']['allowances']['ai_checks_per_day']['limit'],
        'premiumSavedSessions' => $cataloguePlans['premium']['allowances']['saved_sessions']['limit'],
        'premiumFindAyahPerDay' => $cataloguePlans['premium']['allowances']['ayah_searches_per_day']['limit'],
        'freeSavedSessions' => $cataloguePlans['free']['allowances']['saved_sessions']['limit'],
        'freeFindAyahPerDay' => $cataloguePlans['free']['allowances']['ayah_searches_per_day']['limit'],
        'trialOperational' => app(\App\Services\Billing\BillingSummaryPresenter::class)->trialOperational(),
    ];
    $mutqinEntitlements = $navUser
        ? app(\App\Services\Billing\EntitlementService::class)->snapshot($navUser)
        : null;
    $mutqinSubscription = $navUser ? array_merge(
        \App\Support\Billing\SubscriptionLifecycle::payload($navUser),
        [
        'plan' => (string) ($navUser->subscription_plan ?: 'free'),
        'scheduled_plan' => $navUser->subscription_scheduled_plan,
        'scheduled_at' => $navUser->subscription_scheduled_at?->toIso8601String(),
        'cancel_at_period_end' => (bool) $navUser->subscription_cancel_at_period_end,
        'trial_ends_at' => $navUser->subscription_trial_ends_at?->toIso8601String(),
        'trial_used' => $navUser->premium_plus_trial_used_at !== null,
        'super_admin' => $navUser->isSuperAdmin(),
        ]
    ) : null;
@endphp
<!doctype html>
<html lang="{{ $appLocale }}" dir="{{ $appDirection }}" data-theme="{{ $appTheme }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ $appThemeColor }}">
    <meta name="color-scheme" content="{{ $appColorScheme }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    @include('partials.theme-fouc-script')
    <meta name="apple-mobile-web-app-title" content="Mutqin">
    <meta name="application-name" content="Mutqin">
    @include('partials.seo-head')
    @stack('head')
    @include('partials.marketing-consent')
    @include('partials.google-analytics')
    @include('partials.ackee-config')
    @include('partials.brand-icons-head')
    <link rel="preconnect" href="https://verses.quran.foundation" crossorigin>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    {{-- Icon font starts with the stylesheet instead of waiting to be discovered inside it. --}}
    <link rel="preload" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/fonts/bootstrap-icons.woff2" as="font" type="font/woff2" crossorigin>
    @include('partials.font-links')
    {{-- app.js stays deferred and low priority so CSS and the LCP image are not queued behind a multi-megabyte script. --}}
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="{{ $appStylesUrl }}">
    {{-- This stylesheet is emitted by webpack's Vue loader, not by a Mix entry.
         It is therefore not guaranteed to be present in mix-manifest.json. --}}
    <link rel="stylesheet" href="{{ asset('css/vue-styles.css').'?v='.$vueStylesFingerprint }}">
    @if($onParentWorkspace || request()->routeIs('teacher.dashboard', 'teacher.onboarding', 'dashboard', 'progress.dashboard'))
        @php
            $teacherStylesUrl = \App\Support\MixAssetUrl::withManifestBuild('css/teacher-dashboard.css', $mixManifestPath);
        @endphp
        <link rel="stylesheet" href="{{ $teacherStylesUrl }}" id="mutqin-teacher-dashboard-styles">
    @endif
    @if(request()->routeIs('dashboard', 'progress.dashboard'))
        @php
            $studentStylesUrl = \App\Support\MixAssetUrl::withManifestBuild('css/student-dashboard.css', $mixManifestPath);
        @endphp
        <link rel="stylesheet" href="{{ $studentStylesUrl }}" id="mutqin-student-dashboard-styles">
    @endif
    @php
        $mobileSystemStylesUrl = \App\Support\MixAssetUrl::withManifestBuild('css/mobile-system.css', $mixManifestPath);
    @endphp
    <link rel="stylesheet" href="{{ $mobileSystemStylesUrl }}" id="mutqin-mobile-system-styles">
    <script>
      (function () {
        try {
          document.documentElement.dataset.mutqinViewport = window.matchMedia('(max-width: 991.98px)').matches ? 'mobile' : 'desktop';
        } catch (e) {}
      })();
    </script>
    <style id="mutqin-no-horizontal-scroll">
      html, body {
        width: 100%;
        max-width: 100%;
        overflow-x: hidden;
        overflow-x: clip;
        overscroll-behavior-x: none;
        -webkit-text-size-adjust: 100%;
        -ms-text-size-adjust: 100%;
        text-size-adjust: 100%;
      }
      @media (max-width: 1024px) {
        html, body { scrollbar-gutter: auto; }
      }
    </style>
    @if(request()->boolean('mutqin_embed'))
    <style id="mutqin-embed-shell">
      .app-navbar,
      .navbar.app-navbar,
      footer.site-footer,
      .app-footer {
        display: none !important;
      }
      body {
        padding-top: 0 !important;
      }
    </style>
    @endif
    <meta name="mutqin-build" content="{{ $assetBuildMarker }}">
    <meta name="mutqin-asset-build" content="{{ $assetBuildMarker }}">
    <meta name="mutqin-release" content="{{ \App\Support\ErrorReporting::release() }}">
    <meta name="mutqin-environment" content="{{ app()->environment() }}">
    <script>
      document.documentElement.dataset.mutqinAssetBuild = @json($assetBuildMarker);
    </script>
    @include('partials.meta-pixel')
    <style id="mutqin-ai-recite-force-v125">
      #mutqin-build-stamp {
        display: none !important;
      }
      .ai-recite-clean,
      .ai-recite-clean-overlay,
      .recordings-library-overlay,
      .self-check-library-shortcut-btn:not(.self-check-back-to-session-btn),
      .self-check-ayah-action-manual,
      .self-check-modal-overlay .recitation-check-error,
      .self-check-modal-overlay .recitation-check-error-card {
        display: none !important;
      }
      .self-check-modal-overlay .ai-check-step-guide {
        display: none !important;
      }
      .self-check-modal-overlay .self-check-modal-ayah-shell {
        display: block !important;
        min-height: 7.5rem !important;
        padding: 1.1rem 1.15rem !important;
        border-radius: 16px !important;
        background: #ffffff !important;
        border: 1px solid rgba(120, 80, 40, 0.12) !important;
      }
      .self-check-modal-overlay .self-check-modal-ayah,
      .self-check-modal-overlay .self-check-modal-ayah .session-evaluation-ayah {
        direction: rtl !important;
        text-align: right !important;
        color: #2c1d12 !important;
        opacity: 1 !important;
        visibility: visible !important;
      }
      .self-check-modal-overlay .recitation-live-review-compact .recitation-word-stream,
      .self-check-modal-overlay .recitation-live-review-compact .recitation-live-word-stream,
      .self-check-modal-overlay .recitation-live-review-compact .recitation-word-chip {
        display: flex !important;
        flex-wrap: wrap !important;
        visibility: visible !important;
      }
    </style>
    <script>
      (function () {
        // When MUTQIN_ASSET_BUILD changes, drop SW/Cache Storage so the next
        // navigation uses fresh HTML + Mix ?id= URLs. Do NOT force a navigation
        // reload here — that caused refresh loops with stale HTML. ChunkLoadError
        // recovery (resources/js/utils/chunkLoadRecovery.js) handles mid-session
        // stale chunks with at most one controlled reload.
        var BUILD = @json($assetBuildMarker);
        var STORE = 'mutqin.asset.build';
        try {
          if (localStorage.getItem(STORE) === BUILD) {
            // Strip leftover force params from older recovery scripts.
            var clean = new URL(window.location.href);
            if (clean.searchParams.has('mutqin_force') || clean.searchParams.has('_')) {
              clean.searchParams.delete('mutqin_force');
              clean.searchParams.delete('_');
              window.history.replaceState({}, '', clean.pathname + clean.search + clean.hash);
            }
            return;
          }
          Object.keys(localStorage).forEach(function (k) {
            if (k.indexOf('mutqin.asset') === 0) localStorage.removeItem(k);
          });
        } catch (e) {}

        var tasks = [];
        if ('serviceWorker' in navigator) {
          tasks.push(navigator.serviceWorker.getRegistrations().then(function (regs) {
            return Promise.all(regs.map(function (r) { return r.unregister(); }));
          }).catch(function () {}));
        }
        if ('caches' in window) {
          tasks.push(caches.keys().then(function (keys) {
            return Promise.all(keys.filter(function (k) {
              return k.indexOf('mutqin-') === 0;
            }).map(function (k) { return caches.delete(k); }));
          }).catch(function () {}));
        }

        var finish = function () {
          try { localStorage.setItem(STORE, BUILD); } catch (e) {}
        };
        var watchdog = window.setTimeout(finish, 2500);
        Promise.all(tasks).then(function () {
          window.clearTimeout(watchdog);
          finish();
        }).catch(function () {
          window.clearTimeout(watchdog);
          finish();
        });
      })();
    </script>
    @if(request()->routeIs('memorisation', 'memorisation.demo'))
    {{-- Survives stale memorisation JS chunks: HTML is network-first / not JS-chunk-cached.
         Canonical source for button semantics is resources/sass/app.scss (.btn-primary, etc.). --}}
    <style id="mutqin-mobile-bottom-glass-v202">
      /*
       * Shared dock geometry + stronger liquid glass.
       * Reading bar and fullscreen Madani bar MUST share these tokens.
       */
      @media (max-width: 767.98px) {
        html {
          --mq-dock-inset-l: max(0.7rem, env(safe-area-inset-left, 0px));
          --mq-dock-inset-r: max(0.7rem, env(safe-area-inset-right, 0px));
          --mq-dock-inset-b: max(0.65rem, env(safe-area-inset-bottom, 0px));
          --mq-dock-height: 3rem;
          --mq-dock-pad-y: 0.25rem;
          --mq-dock-pad-x: 0.65rem;
          --mq-bottom-bar-glass: linear-gradient(
            165deg,
            rgba(255, 255, 255, 0.24) 0%,
            rgba(255, 255, 255, 0.08) 42%,
            rgba(255, 255, 255, 0.03) 100%
          );
          --mq-bottom-bar-glass-shadow:
            0 1.5px 0 rgba(255, 255, 255, 0.82) inset,
            0 -0.5px 0 rgba(255, 255, 255, 0.2) inset,
            0 14px 40px rgba(28, 20, 12, 0.16),
            0 4px 14px rgba(28, 20, 12, 0.08);
          --mq-bottom-bar-glass-blur: blur(44px) saturate(2.05) brightness(1.06);
          --mq-bottom-bar-glass-border: rgba(255, 255, 255, 0.36);
        }

        html[data-theme="sepia"],
        html:has(.app[data-theme="sepia"]) {
          --mq-bottom-bar-glass: linear-gradient(
            165deg,
            rgba(255, 250, 240, 0.22) 0%,
            rgba(255, 248, 236, 0.08) 40%,
            rgba(247, 239, 226, 0.03) 100%
          );
          --mq-bottom-bar-glass-border: rgba(255, 252, 244, 0.38);
          --mq-bottom-bar-glass-shadow:
            0 1.5px 0 rgba(255, 255, 255, 0.7) inset,
            0 -0.5px 0 rgba(255, 255, 255, 0.18) inset,
            0 14px 40px rgba(60, 40, 18, 0.15),
            0 4px 14px rgba(60, 40, 18, 0.07);
        }

        html[data-theme="dark"],
        html:has(.app[data-theme="dark"]) {
          --mq-bottom-bar-glass: linear-gradient(
            165deg,
            rgba(115, 101, 88, 0.22) 0%,
            rgba(55, 47, 41, 0.12) 45%,
            rgba(22, 19, 17, 0.08) 100%
          );
          --mq-bottom-bar-glass-border: rgba(255, 255, 255, 0.28);
          --mq-bottom-bar-glass-blur: blur(44px) saturate(1.9) brightness(1.08);
          --mq-bottom-bar-glass-shadow:
            0 1.5px 0 rgba(255, 255, 255, 0.22) inset,
            0 -0.5px 0 rgba(255, 255, 255, 0.06) inset,
            0 16px 42px rgba(0, 0, 0, 0.4),
            0 4px 14px rgba(0, 0, 0, 0.22);
        }

    html body .app .workspace-recite-dock.workspace-reading-bottom-bar,
    html body .app .workspace-recite-dock--mobile.workspace-reading-bottom-bar,
    html body .madani-fullscreen-bar.madani-fullscreen-bar--mobile:not(.madani-fullscreen-bar--top),
    html body .madani-fullscreen-bar--mobile:not(.madani-fullscreen-bar--top) {
          --madani-fs-bar-inset-x: var(--mq-dock-inset-l);
          --madani-fs-bar-inset-bottom: 0px;
          position: fixed !important;
          top: auto !important;
          left: var(--mq-dock-inset-l) !important;
          right: var(--mq-dock-inset-r) !important;
          bottom: calc(var(--mq-dock-inset-b) + 0.45rem) !important;
          inset-inline-start: var(--mq-dock-inset-l) !important;
          inset-inline-end: var(--mq-dock-inset-r) !important;
          inset-block-end: calc(var(--mq-dock-inset-b) + 0.45rem) !important;
          width: auto !important;
          max-width: none !important;
          min-height: var(--mq-dock-height) !important;
          height: auto !important;
          margin: 0 !important;
          padding: 0 !important;
          border-radius: 999px !important;
          border: 1px solid var(--mq-bottom-bar-glass-border) !important;
          background: rgba(255, 255, 255, 0.025) !important;
          box-shadow: var(--mq-bottom-bar-glass-shadow) !important;
          -webkit-backdrop-filter: var(--mq-bottom-bar-glass-blur) !important;
          backdrop-filter: var(--mq-bottom-bar-glass-blur) !important;
          opacity: 1 !important;
          isolation: isolate !important;
          overflow: visible !important;
          transform: none !important;
          animation: none !important;
          filter: none !important;
          z-index: 1040 !important;
        }

        html body .app .workspace-recite-dock.workspace-reading-bottom-bar::before,
        html body .app .workspace-recite-dock--mobile.workspace-reading-bottom-bar::before,
        html body .madani-fullscreen-bar--mobile:not(.madani-fullscreen-bar--top)::before {
          content: none !important;
          display: none !important;
        }

        html body .app .workspace-reading-bottom-bar__shell,
        html body .madani-fullscreen-bar--mobile:not(.madani-fullscreen-bar--top) .madani-fullscreen-bar__shell {
          position: relative !important;
          z-index: 1 !important;
          background: transparent !important;
          border: 0 !important;
          border-radius: 999px !important;
          box-shadow: none !important;
          -webkit-backdrop-filter: none !important;
          backdrop-filter: none !important;
          padding: var(--mq-dock-pad-y) var(--mq-dock-pad-x) !important;
          min-height: var(--mq-dock-height) !important;
        }
      }
    </style>
    <style id="mutqin-button-colour-semantics">
      /* Semantic danger/success match resources/sass/app.scss — no route-local palette fork. */
      .app .mutqin-modal-btn--primary,
      .app .btn-primary,
      .app .tools-btn-primary,
      .app .tools-btn.btn-primary,
      .app .action-btn.primary,
      .app .action-btn.btn-primary,
      .app .session-primary-action.btn-primary,
      .app .session-resume-btn.btn-primary,
      .app .self-check-action-btn.btn-primary,
      .app .recitation-check-actions .btn-primary,
      .app .saved-session-row-btn-primary {
        color: #fff !important;
        background: linear-gradient(135deg, var(--accent), var(--accent-strong)) !important;
        border-color: color-mix(in srgb, var(--accent) 48%, transparent) !important;
      }
      /* Session Complete uses site bronze accent (same as onboarding / workspace) */
      .app .post-session-simple__btn--primary,
      .app .post-session-simple.post-session-simple--premium .post-session-simple__btn--primary {
        color: #fff !important;
        background: linear-gradient(135deg, var(--accent), var(--accent-strong)) !important;
        border-color: color-mix(in srgb, var(--accent) 48%, transparent) !important;
        box-shadow: 0 8px 18px color-mix(in srgb, var(--accent) 22%, transparent) !important;
      }
      .app .post-session-simple__btn--primary:hover:not(:disabled),
      .app .post-session-simple.post-session-simple--premium .post-session-simple__btn--primary:hover:not(:disabled) {
        filter: brightness(1.04) !important;
      }
      [data-theme="dark"] .app .mutqin-modal-btn--primary,
      [data-theme="dark"] .app .btn-primary,
      [data-theme="dark"] .app .tools-btn-primary,
      [data-theme="dark"] .app .action-btn.primary,
      [data-theme="dark"] .app .action-btn.btn-primary,
      [data-theme="dark"] .app .session-primary-action.btn-primary,
      [data-theme="dark"] .app .self-check-action-btn.btn-primary {
        color: #10211c !important;
        -webkit-text-fill-color: #10211c !important;
        background: #e7f2ec !important;
        background-image: none !important;
      }
      .app .mutqin-modal-btn--secondary {
        color: var(--text) !important;
        background: color-mix(in srgb, var(--surface) 96%, transparent) !important;
        border-color: color-mix(in srgb, var(--border) 82%, transparent) !important;
      }
      .app .post-session-simple__btn--secondary,
      .app .post-session-simple__btn--ghost {
        color: var(--text) !important;
        background: color-mix(in srgb, var(--surface) 96%, transparent) !important;
        border: 1px solid color-mix(in srgb, var(--border) 82%, transparent) !important;
        box-shadow: none !important;
      }
      .app .mutqin-modal-btn--success,
      .app .post-session-simple__btn--success {
        color: #fff !important;
        background: linear-gradient(135deg, var(--success), var(--success-strong)) !important;
        border-color: color-mix(in srgb, var(--success) 52%, transparent) !important;
      }
      .app .mutqin-modal-btn--danger,
      .app .mutqin-modal-btn--destructive,
      .app .session-exit-action-chip--end {
        color: #fff !important;
        background: var(--bs-danger) !important;
        border-color: var(--bs-danger) !important;
      }
      .app .action-btn-exit:not(.post-session-choice-custom),
      .app .action-btn.mutqin-btn--destructive,
      .app .workspace-shell-actions .action-btn-exit:not(.post-session-choice-custom) {
        color: #7a3b2e !important;
        -webkit-text-fill-color: #7a3b2e !important;
        background: #f4ebe7 !important;
        border: 1px solid #d7b2a7 !important;
        box-shadow: none !important;
        font-weight: 400 !important;
      }
      .app .action-btn-exit:not(.post-session-choice-custom):hover,
      .app .action-btn.mutqin-btn--destructive:hover,
      .app .workspace-shell-actions .action-btn-exit:not(.post-session-choice-custom):hover {
        color: #fff !important;
        -webkit-text-fill-color: #fff !important;
        background: #9a4f3d !important;
        border-color: #8a4535 !important;
        box-shadow: none !important;
      }
      .app .action-btn-exit:not(.post-session-choice-custom) span,
      .app .action-btn-exit:not(.post-session-choice-custom) i,
      .app .workspace-shell-actions .action-btn-exit:not(.post-session-choice-custom) span,
      .app .workspace-shell-actions .action-btn-exit:not(.post-session-choice-custom) i {
        color: inherit !important;
        -webkit-text-fill-color: inherit !important;
      }
      .app .action-btn-exit:not(.post-session-choice-custom):hover span,
      .app .action-btn-exit:not(.post-session-choice-custom):hover i,
      .app .workspace-shell-actions .action-btn-exit:not(.post-session-choice-custom):hover span,
      .app .workspace-shell-actions .action-btn-exit:not(.post-session-choice-custom):hover i {
        color: #fff !important;
        -webkit-text-fill-color: #fff !important;
      }
      [data-theme="dark"] .app .action-btn-exit:not(.post-session-choice-custom),
      [data-theme="dark"] .app .workspace-shell-actions .action-btn-exit:not(.post-session-choice-custom) {
        color: #f0d2c8 !important;
        -webkit-text-fill-color: #f0d2c8 !important;
        background: rgba(154, 79, 61, 0.22) !important;
        border-color: rgba(240, 210, 200, 0.28) !important;
      }
      [data-theme="dark"] .app .action-btn-exit:not(.post-session-choice-custom):hover,
      [data-theme="dark"] .app .workspace-shell-actions .action-btn-exit:not(.post-session-choice-custom):hover {
        color: #fff !important;
        -webkit-text-fill-color: #fff !important;
        background: #9a4f3d !important;
        border-color: #b56a56 !important;
      }
    </style>
    <style id="mutqin-memorisation-hotfix-v131">
      .amd-mic-dot { display: none !important; }
    </style>
    <style id="mutqin-memorisation-hotfix-v183">
      /* QPC mushaf: full-width phone page + no clipped desktop glyphs.
         Session-scroll is the phone reader — do not gate it on 768px (device
         toolbar / cached width can miss that breakpoint). */
      html body.memorisation-page .app .main.madani-qpc-mode-active:has(.qpc-madani-session-scroll),
      html body.memorisation-page .app .main.madani-qpc-mode-active:has(.qpc-madani-session-scroll) .content,
      html body.memorisation-page .app .main.madani-qpc-mode-active:has(.qpc-madani-session-scroll) .workspace,
      html body.memorisation-page .app .main.madani-qpc-mode-active:has(.qpc-madani-session-scroll) .workspace-main,
      html body.memorisation-page .app .main.madani-qpc-mode-active:has(.qpc-madani-session-scroll) .madani-qpc-workspace,
      html body.memorisation-page .app .main.madani-qpc-mode-active:has(.qpc-madani-session-scroll) .container,
      html body.memorisation-page .app .main.madani-qpc-mode-active:has(.qpc-madani-session-scroll) .mushaf-workspace__fluid,
      html body.memorisation-page .app .main.madani-qpc-mode-active:has(.qpc-madani-session-scroll) .container.mushaf-workspace__fluid,
      html body.memorisation-page .app .main.madani-qpc-mode-active:has(.qpc-madani-session-scroll) .mushaf-shell,
      html body.memorisation-page .app .main.madani-qpc-mode-active:has(.qpc-madani-session-scroll) .madani-qpc-shell,
      html body.memorisation-page .app .main.madani-qpc-mode-active:has(.qpc-madani-session-scroll) .madani-qpc-viewport,
      html body.memorisation-page .app .main.madani-qpc-mode-active:has(.qpc-madani-session-scroll) .madani-qpc-stage,
      html body.memorisation-page .app .main.madani-qpc-mode-active:has(.qpc-madani-session-scroll) .madani-qpc-stage__pages {
        --bs-gutter-x: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
        padding-inline: 0 !important;
        padding-left: 0 !important;
        padding-right: 0 !important;
        margin-inline: 0 !important;
      }
      html body.memorisation-page .app .qpc-madani-session-scroll,
      html body.memorisation-page .app .qpc-madani-session-scroll__page,
      html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page,
      html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page--single,
      html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page--borderless,
      html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page__ornament,
      html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page__sheet {
        width: 100% !important;
        max-width: none !important;
        min-width: 0 !important;
        margin-inline: 0 !important;
        box-sizing: border-box !important;
      }
      html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page,
      html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page--single,
      html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page__ornament {
        padding-inline: 0 !important;
      }
      html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page__sheet {
        padding-left: max(0.12rem, env(safe-area-inset-left, 0px)) !important;
        padding-right: max(0.12rem, env(safe-area-inset-right, 0px)) !important;
      }
      html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line,
      html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--ayah,
      html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--session-partial {
        width: 100% !important;
        max-width: 100% !important;
      }
      html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
      html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--session-partial:not(.qpc-madani-line--sparse) {
        justify-content: space-between !important;
      }
      html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--sparse {
        justify-content: center !important;
      }
      @media (min-width: 768px) {
        html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page,
        html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page__ornament,
        html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
        html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line,
        html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-spread,
        html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-spread__leaf {
          overflow: visible !important;
        }
        /* Do not shrink --qpc-word-size here: that invents gaps under space-between. */
      }
    </style>
    <style id="mutqin-memorisation-hotfix-v119">
      /* v119 — WBW interlinear: 6–8px gap between Arabic and English gloss */
      html body .app .verse-arabic.word-by-word-meanings word,
      html body .app .verse-arabic.word-by-word-meanings .wbw-word,
      html body .app .mushaf-ayah-text.word-by-word-meanings word,
      html body .app .mushaf-ayah-text.word-by-word-meanings .wbw-word {
        gap: 7px !important;
        margin: 0 0.1em 0.55em !important;
        padding: 0 0.42em !important;
        line-height: 1.1 !important;
      }
      html body .app .verse-arabic.word-by-word-meanings .word-arabic-text,
      html body .app .verse-arabic.tajweed-enabled.word-by-word-meanings .word-arabic-text,
      html body .app .mushaf-ayah-text.word-by-word-meanings .word-arabic-text {
        padding: 0 0.04em 0.06em !important;
        margin: 0 !important;
        line-height: 1.22 !important;
      }
      html body .app .verse-arabic.word-by-word-meanings .word-meaning,
      html body .app .mushaf-ayah-text.word-by-word-meanings .word-meaning {
        margin: 7px auto 0 !important;
        padding: 0 0.06em !important;
        line-height: 1.28 !important;
      }
      html body .app.is-rtl .workspace-layout-toggle .view-mode-btn {
        min-width: max-content !important;
        flex: 1 1 auto !important;
        padding-inline: 0.95rem !important;
      }
      html body .app.is-rtl .workspace-layout-toggle .view-mode-btn span {
        overflow: visible !important;
        text-overflow: clip !important;
      }
    </style>
    <style id="mutqin-memorisation-hotfix-v115">
      /* Network-first hotfix v113 — themed toolbar chrome + cream Mushaf paper + hide U+06DF circles + ayah markers */
      /* Blank font wins only for ornament codepoints (unicode-range); body text uses --quran-font. */
      @font-face {
        font-family: 'MutqinHideQuranCircles';
        src: url('{{ asset('fonts/MutqinHideQuranCircles.ttf') }}') format('truetype');
        unicode-range: U+06DD, U+06DE, U+06DF, U+06E0, U+06E3, U+06E9, U+25CC;
        font-display: swap;
      }
      html body .app .verse-arabic,
      html body .app .verse-arabic .wbw-word,
      html body .app .verse-arabic word,
      html body .app .verse-arabic .word-arabic-text,
      html body .app .verse-arabic .tajweed-mark,
      html body .app .verse-arabic .wbw-word [class*="tajweed-"],
      html body .app .verse-arabic .word-arabic-text [class*="tajweed-"],
      html body .app .mushaf-ayah-text,
      html body .app .amd-mushaf-stream,
      html body .app .self-check-modal-ayah,
      html body .app .memorisation-checker-ayah,
      html body .app .session-evaluation-ayah,
      html body .app .recitation-review-ayah {
        font-family: 'MutqinHideQuranCircles', var(--quran-font, 'UthmanicHafs', 'Amiri Quran', 'Amiri', 'Noto Naskh Arabic', serif) !important;
      }
      /* Do not let the circle-hide stack match .qpc-madani-word--tajweed-glyph.
         Those spans are QCF page codes; Uthmanic paints them as hex boxes. */
      html body .app .verse-arabic .qpc-madani-word[style*="--qpc-page-font"] {
        font-family: var(--qpc-page-font) !important;
      }
      /* WBW + tajweed: keep each Arabic chip on one horizontal line */
      html body .app .verse-arabic.word-by-word-meanings .word-arabic-text,
      html body .app .verse-arabic.tajweed-enabled.word-by-word-meanings .word-arabic-text {
        display: block !important;
        white-space: nowrap !important;
      }
      html body .app .verse-arabic.word-by-word-meanings .word-arabic-text [class*="tajweed"],
      html body .app .verse-arabic.word-by-word-meanings .word-arabic-text .tajweed-mark {
        display: inline !important;
        white-space: nowrap !important;
        unicode-bidi: normal !important;
      }
      #mutqin-ui-build-pill { display: none !important; }
      html body .app .main:not(.mushaf-mode-active) .verses-grid .verse-arabic .verse-ayah-end-number,
      html body .app .main:not(.mushaf-mode-active) .verses-grid .verse-arabic-with-end .verse-ayah-end-number,
      html body .app .main:not(.mushaf-mode-active) .verse-arabic .verse-ayah-end-number,
      html body .app .verses-grid .verse-arabic .verse-ayah-end-number,
      html body .app .verses-grid .verse-arabic-with-end .verse-ayah-end-number,
      html body .app .amd-mushaf-stream .verse-ayah-end-number,
      html body .app .amd-mushaf-ayah--premium .verse-ayah-end-number {
        display: inline-block !important;
        visibility: visible !important;
        opacity: 1 !important;
        width: 1.45em !important;
        height: 1.55em !important;
        max-width: none !important;
        max-height: none !important;
        margin-inline: 0.14em 0.08em !important;
        padding: 0 !important;
        border: 0 !important;
        overflow: hidden !important;
        pointer-events: none !important;
        font-size: 1em !important;
        line-height: 0 !important;
        vertical-align: -0.42em !important;
        background: transparent !important;
        background-image: none !important;
        box-shadow: none !important;
        filter: none !important;
        text-shadow: none !important;
        transform: translateY(0.12em) !important;
      }
      /* Only one theme image — never stack light+dark (dark was the ghost shadow).
         Include `.amd-overlay` — recitation modal is teleported outside `.app`. */
      html body .app .verse-ayah-end-number__img--light,
      html body .amd-overlay .verse-ayah-end-number__img--light {
        display: block !important;
        visibility: visible !important;
        opacity: 1 !important;
        width: 100% !important;
        height: 100% !important;
        object-fit: contain !important;
        object-position: center center !important;
        position: absolute !important;
        inset: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        filter: none !important;
        box-shadow: none !important;
      }
      html body .app .verse-ayah-end-number__img--dark,
      html body .app .verse-ayah-end-number__digit,
      html body .amd-overlay .verse-ayah-end-number__img--dark,
      html body .amd-overlay .verse-ayah-end-number__digit {
        display: none !important;
        visibility: hidden !important;
        opacity: 0 !important;
        width: 0 !important;
        height: 0 !important;
      }
      html[data-theme="dark"] body .app .verse-ayah-end-number__img--light,
      html[data-theme="dark"] body .amd-overlay .verse-ayah-end-number__img--light,
      html body .amd-overlay[data-theme="dark"] .verse-ayah-end-number__img--light {
        display: none !important;
        visibility: hidden !important;
        opacity: 0 !important;
        width: 0 !important;
        height: 0 !important;
      }
      html[data-theme="dark"] body .app .verse-ayah-end-number__img--dark,
      html[data-theme="dark"] body .amd-overlay .verse-ayah-end-number__img--dark,
      html body .amd-overlay[data-theme="dark"] .verse-ayah-end-number__img--dark {
        display: block !important;
        visibility: visible !important;
        opacity: 1 !important;
        width: 100% !important;
        height: 100% !important;
        object-fit: contain !important;
        object-position: center center !important;
        position: absolute !important;
        inset: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        filter: none !important;
        box-shadow: none !important;
      }
      /* Mushaf unicode/fallback end marks — LTR + slight downward nudge */
      html body .app .main.mushaf-mode-active .madani-word--end.madani-word--unicode,
      html body .app .main.mushaf-mode-active .madani-word--end.madani-word--fallback {
        display: inline !important;
        visibility: visible !important;
        opacity: 1 !important;
        direction: ltr !important;
        unicode-bidi: isolate;
        font-family: "Amiri Quran", "Amiri", "Scheherazade New", "Noto Naskh Arabic", serif !important;
        vertical-align: -0.22em !important;
        text-shadow: none !important;
        filter: none !important;
        box-shadow: none !important;
      }
      .amd-overlay {
        z-index: 20000 !important;
        pointer-events: auto !important;
      }
      .amd-overlay .mutqin-modal-dialog,
      .amd-overlay .amd-modal,
      .amd-overlay button {
        pointer-events: auto !important;
      }
      .app .verse-font-size-control,
      .app .verse-font-size-control--mobile,
      .app .verses-grid .verse-font-size-control {
        display: none !important;
      }
      .app .action-btn-exit:not(.post-session-choice-custom),
      .app .action-btn.mutqin-btn--destructive,
      .app .workspace-shell-actions .action-btn-exit:not(.post-session-choice-custom) {
        color: #7a3b2e !important;
        -webkit-text-fill-color: #7a3b2e !important;
        background: #f4ebe7 !important;
        border: 1px solid #d7b2a7 !important;
        box-shadow: none !important;
        font-weight: 400 !important;
      }
      .app .action-btn-exit:not(.post-session-choice-custom):hover,
      .app .workspace-shell-actions .action-btn-exit:not(.post-session-choice-custom):hover {
        color: #fff !important;
        -webkit-text-fill-color: #fff !important;
        background: #9a4f3d !important;
        border-color: #8a4535 !important;
        box-shadow: none !important;
      }
      .app .action-btn-exit:not(.post-session-choice-custom) span,
      .app .action-btn-exit:not(.post-session-choice-custom) i,
      .app .workspace-shell-actions .action-btn-exit:not(.post-session-choice-custom) span,
      .app .workspace-shell-actions .action-btn-exit:not(.post-session-choice-custom) i {
        color: inherit !important;
        -webkit-text-fill-color: inherit !important;
      }
      .app .action-btn-exit:not(.post-session-choice-custom):hover span,
      .app .action-btn-exit:not(.post-session-choice-custom):hover i,
      .app .workspace-shell-actions .action-btn-exit:not(.post-session-choice-custom):hover span,
      .app .workspace-shell-actions .action-btn-exit:not(.post-session-choice-custom):hover i {
        color: #fff !important;
        -webkit-text-fill-color: #fff !important;
      }

      /* Post-session: dashboard icon always visible */
      .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-dashboard-wrap,
      .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-dashboard-trigger {
        display: inline-flex !important;
        visibility: visible !important;
        opacity: 1 !important;
        pointer-events: auto !important;
      }
      /* Post-session choice — desktop ONLY: content-sized pills (like Start/End). */
      @media (min-width: 768px) {
        .app .workspace-shell--post-session-choice .workspace-shell-head {
          display: flex !important;
          flex-wrap: nowrap !important;
          align-items: center !important;
          gap: 0.55rem !important;
          width: 100% !important;
          max-width: 100% !important;
          min-width: 0 !important;
          overflow: visible !important;
        }
        .app .workspace-shell--post-session-choice .workspace-shell-copy {
          flex: 1 1 auto !important;
          min-width: 0 !important;
        }
        .app .workspace-shell--post-session-choice .workspace-shell-actions,
        .app .workspace-shell--post-session-choice .workspace-shell-actions .action-buttons-group {
          display: flex !important;
          flex-wrap: nowrap !important;
          align-items: center !important;
          gap: 0.4rem !important;
          width: auto !important;
          max-width: none !important;
          min-width: 0 !important;
          flex: 0 0 auto !important;
          overflow: visible !important;
        }
        .app .workspace-shell--post-session-choice .top-card-icon-controls {
          display: inline-flex !important;
          flex: 0 0 auto !important;
          margin: 0 !important;
          width: auto !important;
          min-width: 0 !important;
        }
        .app .workspace-shell--post-session-choice .post-session-choice-pair,
        .app .workspace-shell--post-session-choice .post-session-choice-pair.has-paired-actions {
          display: inline-flex !important;
          flex-wrap: nowrap !important;
          align-items: center !important;
          gap: 0.4rem !important;
          width: auto !important;
          max-width: none !important;
          min-width: 0 !important;
          flex: 0 0 auto !important;
          overflow: visible !important;
        }
        .app .workspace-shell--post-session-choice .post-session-choice-pair > .top-card-action-trigger,
        .app .workspace-shell--post-session-choice .post-session-choice-pair > .action-btn,
        .app .workspace-shell-actions .post-session-choice-pair > .session-primary-action,
        .app .workspace-shell-actions .post-session-choice-pair > .action-btn-exit,
        .app .workspace-shell-actions .post-session-choice-pair > .post-session-choice-custom {
          display: inline-flex !important;
          align-items: center !important;
          justify-content: center !important;
          gap: 0.35rem !important;
          width: auto !important;
          min-width: max-content !important;
          max-width: none !important;
          flex: 0 0 auto !important;
          height: 38px !important;
          min-height: 38px !important;
          max-height: 38px !important;
          padding: 0 0.9rem !important;
          border-radius: 11px !important;
          white-space: nowrap !important;
          overflow: visible !important;
          box-sizing: border-box !important;
          font-size: 0.8rem !important;
        }
        .app .workspace-shell--post-session-choice .post-session-choice-pair > .top-card-action-trigger span,
        .app .workspace-shell--post-session-choice .post-session-choice-pair > .action-btn span {
          display: inline !important;
          overflow: visible !important;
          text-overflow: clip !important;
          white-space: nowrap !important;
          color: inherit !important;
        }
      }
      .app .workspace-shell--post-session-choice .post-session-choice-pair > .post-session-choice-custom,
      .app .workspace-shell--post-session-choice .post-session-choice-pair > .action-btn-exit.post-session-choice-custom {
        color: #2b241c !important;
        -webkit-text-fill-color: #2b241c !important;
        background: #ffffff !important;
        border: 1px solid rgba(31, 24, 18, 0.16) !important;
        box-shadow: none !important;
      }
      .app .workspace-shell--post-session-choice .post-session-choice-pair > .post-session-choice-custom:hover,
      .app .workspace-shell--post-session-choice .post-session-choice-pair > .action-btn-exit.post-session-choice-custom:hover {
        color: #2b241c !important;
        -webkit-text-fill-color: #2b241c !important;
        background: #f7f3ec !important;
        border-color: rgba(31, 24, 18, 0.22) !important;
      }
      .app .workspace-shell--post-session-choice .post-session-choice-pair > .post-session-choice-custom i,
      .app .workspace-shell--post-session-choice .post-session-choice-pair > .post-session-choice-custom span,
      .app .workspace-shell--post-session-choice .post-session-choice-pair > .post-session-choice-custom:hover i,
      .app .workspace-shell--post-session-choice .post-session-choice-pair > .post-session-choice-custom:hover span {
        color: #2b241c !important;
        -webkit-text-fill-color: #2b241c !important;
      }
      .app .workspace-shell--post-session-choice .post-session-choice-pair > .session-primary-action:hover,
      .app .workspace-shell--post-session-choice .post-session-choice-pair > .session-primary-action:hover span,
      .app .workspace-shell--post-session-choice .post-session-choice-pair > .session-primary-action:hover i {
        color: #fff !important;
        -webkit-text-fill-color: #fff !important;
      }
      [data-theme="dark"] .app .workspace-shell--post-session-choice .post-session-choice-pair > .session-primary-action:hover,
      [data-theme="dark"] .app .workspace-shell--post-session-choice .post-session-choice-pair > .session-primary-action:hover span,
      [data-theme="dark"] .app .workspace-shell--post-session-choice .post-session-choice-pair > .session-primary-action:hover i {
        color: #10211c !important;
        -webkit-text-fill-color: #10211c !important;
      }
      [data-theme="dark"] .app .workspace-shell--post-session-choice .post-session-choice-pair > .post-session-choice-custom,
      [data-theme="dark"] .app .workspace-shell--post-session-choice .post-session-choice-pair > .post-session-choice-custom:hover {
        color: #f6efe6 !important;
        -webkit-text-fill-color: #f6efe6 !important;
        background: rgba(255, 255, 255, 0.08) !important;
        border-color: rgba(246, 239, 230, 0.22) !important;
      }
      [data-theme="dark"] .app .workspace-shell--post-session-choice .post-session-choice-pair > .post-session-choice-custom i,
      [data-theme="dark"] .app .workspace-shell--post-session-choice .post-session-choice-pair > .post-session-choice-custom span,
      [data-theme="dark"] .app .workspace-shell--post-session-choice .post-session-choice-pair > .post-session-choice-custom:hover i,
      [data-theme="dark"] .app .workspace-shell--post-session-choice .post-session-choice-pair > .post-session-choice-custom:hover span {
        color: #f6efe6 !important;
        -webkit-text-fill-color: #f6efe6 !important;
      }
      @media (max-width: 767.98px) {
        .app .workspace-shell--post-session-choice .workspace-shell-head {
          display: grid !important;
          grid-template-columns: minmax(0, 1fr) auto !important;
          grid-template-rows: auto auto auto !important;
          gap: 0.45rem !important;
          overflow: visible !important;
        }
        .app .workspace-shell--post-session-choice .workspace-shell-copy {
          grid-column: 1 !important;
          grid-row: 1 !important;
          min-width: 0 !important;
        }
        html body .app .workspace-shell--post-session-choice .workspace-shell-actions,
        html body .app .workspace-shell--post-session-choice .workspace-shell-actions .action-buttons-group {
          display: flex !important;
          flex-flow: row nowrap !important;
          align-items: stretch !important;
          grid-column: 1 / -1 !important;
          grid-row: 3 !important;
          width: 100% !important;
          max-width: 100% !important;
          min-width: 0 !important;
          flex: none !important;
          margin: 0 !important;
          padding: 0 !important;
          gap: 0 !important;
          box-sizing: border-box !important;
        }
        .app .workspace-shell--post-session-choice .top-card-icon-controls {
          display: flex !important;
          flex-flow: row nowrap !important;
          align-items: center !important;
          justify-content: flex-end !important;
          gap: 6px !important;
          grid-column: 2 !important;
          grid-row: 1 !important;
          justify-self: end !important;
          align-self: start !important;
          width: auto !important;
          min-width: 0 !important;
          height: auto !important;
          overflow: visible !important;
          pointer-events: auto !important;
          z-index: 90 !important;
        }
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-font-wrap {
          display: inline-flex !important;
          visibility: visible !important;
          opacity: 1 !important;
          pointer-events: auto !important;
        }
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-controls-wrap,
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-dashboard-wrap,
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-layout-icons,
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-font-wrap,
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-menu-wrap,
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-ellipsis,
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-dashboard-trigger,
        .app .workspace-shell--post-session-choice .top-card-icon-controls .view-mode-btn {
          display: inline-flex !important;
          visibility: visible !important;
          opacity: 1 !important;
          pointer-events: auto !important;
        }
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-dashboard-wrap {
          order: 0 !important;
        }
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-layout-icons {
          order: 1 !important;
        }
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-font-wrap {
          order: 2 !important;
        }
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-menu-wrap {
          order: 3 !important;
        }
        html body .app .workspace-shell--post-session-choice .post-session-choice-pair,
        html body .app .workspace-shell--post-session-choice .post-session-choice-pair.has-paired-actions,
        html body .app .workspace-shell-actions .top-card-session-actions.post-session-choice-pair,
        html body .app .workspace-shell-actions .top-card-session-actions.has-paired-actions.post-session-choice-pair {
          display: grid !important;
          grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
          width: 100% !important;
          max-width: 100% !important;
          min-width: 0 !important;
          flex: 1 1 100% !important;
          gap: 0.35rem !important;
          overflow: hidden !important;
          box-sizing: border-box !important;
        }
        html body .app .workspace-shell--post-session-choice .post-session-choice-pair:not(.has-paired-actions) {
          grid-template-columns: minmax(0, 1fr) !important;
        }
        html body .app .workspace-shell--post-session-choice .post-session-choice-pair > .top-card-action-trigger,
        html body .app .workspace-shell--post-session-choice .post-session-choice-pair > .action-btn,
        html body .app .workspace-shell-actions .post-session-choice-pair > .session-primary-action,
        html body .app .workspace-shell-actions .post-session-choice-pair > .action-btn-exit,
        html body .app .workspace-shell-actions .post-session-choice-pair > .post-session-choice-custom,
        html body .app .workspace-shell-actions .post-session-choice-pair .top-card-action-trigger {
          display: inline-flex !important;
          visibility: visible !important;
          opacity: 1 !important;
          width: 100% !important;
          min-width: 0 !important;
          max-width: 100% !important;
          flex: none !important;
          height: 36px !important;
          min-height: 36px !important;
          max-height: 36px !important;
          padding: 0 0.4rem !important;
          font-size: 0.7rem !important;
          overflow: hidden !important;
          justify-content: center !important;
          box-sizing: border-box !important;
        }
        html body .app .workspace-shell--post-session-choice .post-session-choice-pair > .top-card-action-trigger span,
        html body .app .workspace-shell--post-session-choice .post-session-choice-pair > .action-btn span {
          min-width: 0 !important;
          overflow: hidden !important;
          text-overflow: ellipsis !important;
          white-space: nowrap !important;
        }
      }
      .app .main.mushaf-mode-active {
        width: 100% !important;
        max-width: 1320px !important;
        margin-inline: auto !important;
      }
      .app .main.mushaf-mode-active .mushaf-workspace,
      .app .main.mushaf-mode-active .mushaf-workspace__fluid,
      .app .main.mushaf-mode-active .mushaf-shell {
        width: 100% !important;
        max-width: 100% !important;
        min-width: 0 !important;
        box-sizing: border-box !important;
      }
      .app .main.mushaf-mode-active .mushaf-shell__size-value,
      .app .verse-font-size-value {
        display: none !important;
      }
      .app .main.mushaf-mode-active .mushaf-translation-panel {
        display: none !important;
      }
      .live-practice-method,
      .live-practice-coach,
      .live-practice-guidance,
      .live-practice-guidance--mushaf {
        display: none !important;
      }
      /* Session metadata pills live in the workspace shell head on all viewports. */
      .app .workspace-shell-progress-pills {
        display: flex !important;
      }
      @media (max-width: 767.98px) {
        .app .workspace-shell-bottom,
        .app .workspace-shell-bottom-pills,
        .app .workspace-shell-reading-toggles,
        .app .workspace-shell-compact-meta {
          display: none !important;
          min-height: 0 !important;
          margin: 0 !important;
          padding: 0 !important;
        }
        .app .workspace-shell:not(.is-idle-card) {
          padding: 0.72rem 0.82rem 0.62rem !important;
        }
        .app .workspace-shell-head:not(.is-idle) {
          display: grid !important;
          grid-template-columns: minmax(0, 1fr) !important;
          grid-template-rows: auto auto !important;
          gap: 0.32rem !important;
          align-items: stretch !important;
        }
        .app .workspace-shell-head:not(.is-idle) > .workspace-shell-head-toolbar {
          grid-column: 1 / -1 !important;
          grid-row: 1 !important;
          display: grid !important;
          grid-template-columns: minmax(0, 1fr) auto !important;
          grid-template-rows: auto auto auto !important;
          align-items: center !important;
          column-gap: 0.5rem !important;
          row-gap: 0.4rem !important;
          width: 100% !important;
          min-width: 0 !important;
        }
        .app .workspace-shell-head-toolbar > .workspace-shell-copy {
          grid-column: 1 !important;
          grid-row: 1 !important;
          width: 100% !important;
          min-width: 0 !important;
        }
        .app .workspace-shell-head-utility-row {
          display: block !important;
        }
        .app .workspace-shell-head-utility-row > .top-card-session-hr {
          display: block !important;
          grid-column: 1 / -1 !important;
          grid-row: 2 !important;
          width: 100% !important;
          height: 2px !important;
          margin: 0.35rem 0 !important;
          border: 0 !important;
          background: color-mix(in srgb, var(--zone-divider, var(--border)) 72%, transparent) !important;
        }
        .app .workspace-shell-head-utility-row > .top-card-icon-controls {
          grid-column: 2 !important;
          grid-row: 1 !important;
          justify-self: end !important;
          align-self: center !important;
          position: relative !important;
          z-index: 8 !important;
        }
        .app .workspace-shell-head-utility-row > .workspace-shell-actions,
        .app .workspace-shell-head-utility-row > .workspace-shell-head-actions {
          grid-column: 1 / -1 !important;
          grid-row: 3 !important;
          width: 100% !important;
          max-width: 100% !important;
          position: relative !important;
          z-index: 2 !important;
        }
        .app .workspace-shell-head-utility-row > .top-card-icon-controls:has(.is-menu-open),
        .app .workspace-shell-head-utility-row > .top-card-icon-controls:has(.top-card-menu) {
          z-index: 220 !important;
        }
        .app .top-card-icon-controls .top-card-menu-wrap.is-menu-open,
        .app .top-card-icon-controls .top-card-menu {
          z-index: 230 !important;
        }
        /*
         * Mobile session overview stack:
         * 1 = title + icons, session CTAs · 2 = progress pills
         */
        .app .workspace-shell-head:not(.is-idle) > .workspace-shell-progress-pills {
          grid-column: 1 / -1 !important;
          grid-row: 2 !important;
          display: flex !important;
          flex-flow: row nowrap !important;
          align-items: center !important;
          align-content: center !important;
          gap: 0.3rem !important;
          width: 100% !important;
          max-width: 100% !important;
          min-width: 0 !important;
          margin: 0 !important;
          padding: 0.15rem 0 0 !important;
          overflow-x: auto !important;
          overflow-y: hidden !important;
        }
        .app .workspace-shell-head:not(.is-idle) > .workspace-shell-progress-pills::-webkit-scrollbar {
          display: none !important;
        }
        .app .workspace-shell-progress-pill {
          display: inline-flex !important;
          align-items: center !important;
          align-self: center !important;
          flex: 0 0 auto !important;
          max-width: none !important;
          min-width: 0 !important;
          min-height: 1.75rem !important;
          margin: 0 !important;
          padding: 0.22rem 0.55rem !important;
          border: 1px solid color-mix(in srgb, var(--border) 85%, transparent) !important;
          border-radius: 999px !important;
          background: color-mix(in srgb, var(--surface) 92%, var(--bg)) !important;
          color: color-mix(in srgb, var(--text) 72%, transparent) !important;
          font-size: 0.75rem !important;
          font-weight: 600 !important;
          line-height: 1.2 !important;
          white-space: nowrap !important;
          overflow: hidden !important;
          text-overflow: ellipsis !important;
          pointer-events: auto !important;
          user-select: none !important;
        }
        html body .app .workspace-shell-head:not(.is-idle) > .workspace-shell-actions {
          grid-column: 1 / -1 !important;
          grid-row: 3 !important;
          display: flex !important;
          flex-flow: row nowrap !important;
          align-items: center !important;
          width: 100% !important;
          max-width: 100% !important;
          min-width: 0 !important;
          margin: 0 !important;
          pointer-events: auto !important;
        }
        html body .app .workspace-shell-actions .action-buttons-group {
          display: flex !important;
          flex-flow: row nowrap !important;
          align-items: center !important;
          width: 100% !important;
          min-width: 0 !important;
          gap: 0.45rem !important;
        }
        html body .app .workspace-shell-head-toolbar .top-card-action-trigger.session-primary-action,
        html body .app .workspace-shell-head-toolbar .top-card-action-trigger.action-btn-exit {
          min-height: var(--primary-action-min-height, 2.45rem) !important;
          height: var(--primary-action-min-height, 2.45rem) !important;
          max-height: var(--primary-action-min-height, 2.45rem) !important;
          border-radius: var(--primary-action-radius, 999px) !important;
          box-sizing: border-box !important;
        }
        /* Post-session mobile: full-width 50/50 CTAs (avoid display:contents shrink-wrap). */
        html body .app .workspace-shell--post-session-choice .workspace-shell-actions,
        html body .app .workspace-shell--post-session-choice .workspace-shell-actions .action-buttons-group {
          display: flex !important;
          flex-flow: row nowrap !important;
          align-items: stretch !important;
          grid-column: 1 / -1 !important;
          grid-row: 3 !important;
          width: 100% !important;
          max-width: 100% !important;
          min-width: 0 !important;
          flex: none !important;
          margin: 0 !important;
          padding: 0 !important;
          gap: 0 !important;
          box-sizing: border-box !important;
        }
        .app .workspace-shell--post-session-choice .top-card-icon-controls {
          display: flex !important;
          flex-flow: row nowrap !important;
          align-items: center !important;
          justify-content: flex-end !important;
          gap: 6px !important;
          grid-column: 2 !important;
          grid-row: 1 !important;
          justify-self: end !important;
          align-self: start !important;
          width: auto !important;
          min-width: 0 !important;
          height: auto !important;
          overflow: visible !important;
          pointer-events: auto !important;
          z-index: 90 !important;
        }
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-font-wrap {
          display: inline-flex !important;
          visibility: visible !important;
          opacity: 1 !important;
          pointer-events: auto !important;
        }
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-controls-wrap,
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-dashboard-wrap,
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-layout-icons,
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-font-wrap,
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-menu-wrap,
        .app .workspace-shell--post-session-choice .top-card-icon-controls .view-mode-btn,
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-dashboard-trigger,
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-ellipsis {
          display: inline-flex !important;
          visibility: visible !important;
          opacity: 1 !important;
          pointer-events: auto !important;
        }
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-dashboard-wrap {
          order: 0 !important;
        }
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-layout-icons {
          order: 1 !important;
        }
        .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-menu-wrap {
          order: 2 !important;
        }
        html body .app .workspace-shell--post-session-choice .post-session-choice-pair,
        html body .app .workspace-shell--post-session-choice .post-session-choice-pair.has-paired-actions {
          display: grid !important;
          grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
          width: 100% !important;
          max-width: 100% !important;
          min-width: 0 !important;
          flex: 1 1 100% !important;
          gap: 0.35rem !important;
          box-sizing: border-box !important;
        }
        html body .app .workspace-shell--post-session-choice .post-session-choice-pair > .top-card-action-trigger,
        html body .app .workspace-shell--post-session-choice .post-session-choice-pair > .action-btn {
          width: 100% !important;
          min-width: 0 !important;
          max-width: 100% !important;
          flex: none !important;
        }
        .app .workspace-shell-copy {
          grid-column: 1 !important;
          grid-row: 1 !important;
          min-inline-size: 0 !important;
        }
        .app .workspace-shell-main-title {
          overflow: visible !important;
          text-overflow: clip !important;
          white-space: nowrap !important;
          line-height: 1.45 !important;
        }
        /* Mobile: sliders + ellipsis top-right; mushaf layout lives in the ellipsis menu. */
        .app .top-card-icon-controls {
          --mq-top-icon: 34px;
          --top-card-toolbar-icon: 34px;
          display: flex !important;
          flex-flow: row nowrap !important;
          align-items: center !important;
          justify-content: flex-end !important;
          gap: 4px !important;
          width: auto !important;
          min-width: 0 !important;
          max-width: none !important;
          flex-shrink: 0 !important;
          grid-column: 2 !important;
          grid-row: 1 !important;
          margin: 0 !important;
          justify-self: end !important;
          align-self: center !important;
          overflow: visible !important;
          z-index: 90 !important;
          pointer-events: auto !important;
        }
        .app .top-card-icon-controls .top-card-font-wrap {
          display: inline-flex !important;
          align-items: center !important;
          justify-content: center !important;
          width: var(--mq-top-icon, 34px) !important;
          min-width: var(--mq-top-icon, 34px) !important;
          height: var(--mq-top-icon, 34px) !important;
          overflow: visible !important;
          pointer-events: auto !important;
        }
        .app .workspace-shell-actions .top-card-session-actions:not(.has-paired-actions):not(.post-session-choice-pair) {
          display: flex !important;
          flex: 1 1 auto !important;
          flex-wrap: nowrap !important;
          align-items: center !important;
          gap: 0.35rem !important;
          min-width: 0 !important;
          /* Stay inside the row-3 actions box — do not re-grid onto the head */
          grid-column: auto !important;
          grid-row: auto !important;
        }
        .app .workspace-shell-actions .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) {
          display: grid !important;
          grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) !important;
          flex: 1 1 auto !important;
          gap: 0.3rem !important;
          width: 100% !important;
          min-width: 0 !important;
          grid-column: auto !important;
          grid-row: auto !important;
        }
        .app .workspace-shell-actions .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) > .session-primary-action {
          grid-column: 1 !important;
          grid-row: 1 !important;
          width: 100% !important;
          min-width: 0 !important;
        }
        .app .workspace-shell-actions .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) > .action-btn-exit {
          grid-column: 2 !important;
          grid-row: 1 !important;
          width: 100% !important;
          min-width: 0 !important;
        }
        /* Ready-to-resume: single primary CTA (no End companion row). */
        .app .workspace-shell.workspace-shell--mobile-resume-only .top-card-session-hr {
          margin-block: 0.35rem 0.25rem !important;
        }
        .app .workspace-shell.workspace-shell--mobile-resume-only .workspace-shell-actions .top-card-session-actions {
          grid-template-rows: auto !important;
          gap: 0 !important;
        }
        .app .top-card-icon-controls .top-card-controls-wrap,
        .app .top-card-icon-controls .top-card-layout-icons,
        .app .top-card-icon-controls .top-card-menu-wrap {
          position: relative !important;
          display: inline-flex !important;
          width: var(--mq-top-icon, 34px) !important;
          height: var(--mq-top-icon, 34px) !important;
          min-width: var(--mq-top-icon, 34px) !important;
          min-height: var(--mq-top-icon, 34px) !important;
          max-width: var(--mq-top-icon, 34px) !important;
          max-height: var(--mq-top-icon, 34px) !important;
          flex: 0 0 var(--mq-top-icon, 34px) !important;
          margin: 0 !important;
          padding: 0 !important;
          overflow: visible !important;
          box-sizing: border-box !important;
          pointer-events: auto !important;
        }
        /* In-session mobile: dashboard lives in the ellipsis menu only. */
        .app .workspace-shell:not(.workspace-shell--post-session-choice) .top-card-icon-controls .top-card-dashboard-wrap,
        .app .workspace-shell:not(.workspace-shell--post-session-choice) .top-card-icon-controls .top-card-dashboard-trigger {
          display: none !important;
          width: 0 !important;
          height: 0 !important;
          min-width: 0 !important;
          min-height: 0 !important;
          max-width: 0 !important;
          max-height: 0 !important;
          overflow: hidden !important;
          visibility: hidden !important;
          pointer-events: none !important;
        }
        .app .top-card-icon-controls .top-card-controls-wrap {
          order: 0 !important;
        }
        .app .top-card-icon-controls .top-card-layout-icons {
          order: 2 !important;
        }
        .app .top-card-icon-controls .top-card-menu-wrap {
          order: 3 !important;
        }
        .app .top-card-icon-controls .top-card-controls-trigger,
        .app .top-card-icon-controls .top-card-fullscreen-trigger,
        .app .top-card-icon-controls .top-card-search-trigger,
        .app .top-card-icon-controls .top-card-icon-control,
        .app .top-card-icon-controls .view-mode-btn,
        .app .top-card-icon-controls .workspace-layout-btn,
        .app .top-card-icon-controls .top-card-ellipsis,
        .app .workspace-shell-actions .top-card-icon-controls .top-card-ellipsis {
          position: relative !important;
          inset: auto !important;
          width: var(--mq-top-icon, 34px) !important;
          height: var(--mq-top-icon, 34px) !important;
          min-width: var(--mq-top-icon, 34px) !important;
          min-height: var(--mq-top-icon, 34px) !important;
          max-width: var(--mq-top-icon, 34px) !important;
          max-height: var(--mq-top-icon, 34px) !important;
          flex: 0 0 var(--mq-top-icon, 34px) !important;
          padding: 0 !important;
          margin: 0 !important;
          border-radius: 999px !important;
          box-sizing: border-box !important;
          display: inline-flex !important;
          align-items: center !important;
          justify-content: center !important;
          transform: none !important;
          grid-column: auto !important;
          grid-row: auto !important;
          font-size: 0.92rem !important;
        }
        html body .app .top-card-icon-controls .top-card-fullscreen-trigger.is-featured,
        html body .app .top-card-icon-controls .top-card-search-trigger.is-featured {
          width: var(--mq-top-icon, 34px) !important;
          height: var(--mq-top-icon, 34px) !important;
          min-width: var(--mq-top-icon, 34px) !important;
          min-height: var(--mq-top-icon, 34px) !important;
          max-width: var(--mq-top-icon, 34px) !important;
          max-height: var(--mq-top-icon, 34px) !important;
          flex: 0 0 var(--mq-top-icon, 34px) !important;
        }
        .app .top-card-icon-controls .top-card-icon-control i,
        .app .top-card-icon-controls .top-card-controls-trigger i,
        .app .top-card-icon-controls .top-card-fullscreen-trigger i,
        .app .top-card-icon-controls .top-card-ellipsis i,
        .app .top-card-icon-controls .view-mode-btn i {
          font-size: 0.92rem !important;
          line-height: 1 !important;
          width: 1em !important;
          height: 1em !important;
        }
        .app .top-card-icon-controls .top-card-search-trigger .top-card-search-glyph {
          width: 1rem !important;
          height: 1rem !important;
        }
        /* Mobile: mushaf/stacked lives in the ellipsis menu — hide the outside icon. */
        html body .app .top-card-icon-controls .top-card-layout-icons,
        html body .app .workspace-shell-head .top-card-icon-controls .top-card-layout-icons,
        html body .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-layout-icons {
          display: none !important;
          width: 0 !important;
          height: 0 !important;
          min-width: 0 !important;
          min-height: 0 !important;
          max-width: 0 !important;
          max-height: 0 !important;
          overflow: hidden !important;
          visibility: hidden !important;
          pointer-events: none !important;
        }
        .app .top-card-menu .top-card-menu-toggle--layout {
          display: flex !important;
        }
        html body .app .workspace-shell-actions .top-card-action-trigger.session-primary-action,
        html body .app .workspace-shell-actions .top-card-action-trigger.action-btn-exit {
          min-height: var(--primary-action-min-height, 2.45rem) !important;
          height: var(--primary-action-min-height, 2.45rem) !important;
          max-height: var(--primary-action-min-height, 2.45rem) !important;
          padding: 0 var(--primary-action-padding-x, 0.85rem) !important;
          font-size: var(--primary-action-font-size, 0.8rem) !important;
          font-weight: var(--primary-action-font-weight, 520) !important;
          border-radius: var(--primary-action-radius, 999px) !important;
          box-shadow: none !important;
          box-sizing: border-box !important;
          width: 100% !important;
          min-width: 0 !important;
          max-width: 100% !important;
          line-height: 1 !important;
        }
        .app .workspace-shell-actions .post-session-choice-pair .top-card-action-trigger {
          min-height: 32px !important;
          height: 32px !important;
          padding: 0 0.4rem !important;
          font-size: 0.68rem !important;
          font-weight: 400 !important;
          border-radius: 9px !important;
          box-shadow: none !important;
          width: 100% !important;
          min-width: 0 !important;
          max-width: 100% !important;
        }
        .app .workspace-shell-actions .post-session-choice-pair .top-card-action-trigger span {
          display: inline !important;
        }
        .app .workspace-shell-actions .post-session-choice-pair > .post-session-choice-custom.action-btn-exit {
          background: #ffffff !important;
          border: 1px solid rgba(31, 24, 18, 0.14) !important;
          color: #2b241c !important;
          font-weight: 400 !important;
        }
        [data-theme="dark"] .app .workspace-shell-actions .post-session-choice-pair > .post-session-choice-custom.action-btn-exit,
        [data-theme="dark"] .app .workspace-shell-actions .post-session-choice-pair > .post-session-choice-custom,
        [data-theme="dark"] .app .workspace-shell--post-session-choice .post-session-choice-pair > .post-session-choice-custom.action-btn-exit,
        [data-theme="dark"] .app .workspace-shell--post-session-choice .post-session-choice-pair > .post-session-choice-custom {
          background: rgba(255, 255, 255, 0.08) !important;
          border-color: rgba(246, 239, 230, 0.22) !important;
          color: #f6efe6 !important;
          -webkit-text-fill-color: #f6efe6 !important;
        }
        [data-theme="dark"] .app .workspace-shell-actions .post-session-choice-pair > .post-session-choice-custom.action-btn-exit i,
        [data-theme="dark"] .app .workspace-shell-actions .post-session-choice-pair > .post-session-choice-custom.action-btn-exit span,
        [data-theme="dark"] .app .workspace-shell-actions .post-session-choice-pair > .post-session-choice-custom i,
        [data-theme="dark"] .app .workspace-shell-actions .post-session-choice-pair > .post-session-choice-custom span,
        [data-theme="dark"] .app .workspace-shell--post-session-choice .post-session-choice-pair > .post-session-choice-custom i,
        [data-theme="dark"] .app .workspace-shell--post-session-choice .post-session-choice-pair > .post-session-choice-custom span {
          color: #f6efe6 !important;
          -webkit-text-fill-color: #f6efe6 !important;
        }
        .app .workspace-shell--post-session-choice .workspace-shell-head {
          display: grid !important;
          grid-template-columns: minmax(0, 1fr) auto !important;
        }
        .app .workspace-shell--post-session-choice .workspace-shell-copy {
          grid-column: 1 !important;
          grid-row: 1 !important;
        }
        .app .workspace-shell--post-session-choice .top-card-icon-controls {
          grid-column: 2 !important;
          grid-row: 1 !important;
        }
        .app .workspace-shell--post-session-choice .workspace-shell-actions,
        .app .workspace-shell--post-session-choice .action-buttons-group {
          display: block !important;
          grid-column: 1 / -1 !important;
          grid-row: 2 !important;
          width: 100% !important;
          max-width: 100% !important;
        }
        .app .workspace-shell--post-session-choice .post-session-choice-pair {
          display: grid !important;
          grid-template-columns: 1fr 1fr !important;
          width: 100% !important;
          max-width: 100% !important;
          min-width: 0 !important;
          gap: 0.35rem !important;
        }
        .app .workspace-shell--post-session-choice .post-session-choice-pair:not(.has-paired-actions) {
          grid-template-columns: minmax(0, 1fr) !important;
        }
        .app .workspace-shell--post-session-choice .post-session-choice-pair > .top-card-action-trigger {
          width: 100% !important;
          min-width: 0 !important;
          max-width: 100% !important;
        }
        .app .verses-grid .verse-ai-check-btn,
        .app .verses-grid .verse-ai-recite-btn {
          display: none !important;
        }
        .app .main.mushaf-mode-active {
          max-width: 100% !important;
          /* Mobile side breathing room (was forced to 0, which cancelled gutters) */
          padding-inline: clamp(16px, 4.8vw, 22px) !important;
        }
        .app .main.mushaf-mode-active .mushaf-shell {
          border-radius: 18px !important;
          border-inline: 1px solid var(--border, rgba(120, 78, 40, 0.18)) !important;
        }
        .app .main.mushaf-mode-active .mushaf-shell__page {
          display: block !important;
          justify-content: stretch !important;
          padding-inline: 0.35rem !important;
        }
        .app .main.mushaf-mode-active .mushaf-page--madani {
          padding: 0.55rem 0.85rem 1.1rem !important;
          width: 100% !important;
          max-width: 100% !important;
          margin-inline: 0 !important;
        }
        .app .main.mushaf-mode-active .madani-line--ayah,
        .app .main.mushaf-mode-active .madani-line--glyphs {
          display: contents !important;
        }
        .app .main.mushaf-mode-active .madani-page-sheet,
        .app .main.mushaf-mode-active .madani-page-sheet--unicode {
          display: block !important;
          flex-direction: unset !important;
          width: 100% !important;
          max-width: 100% !important;
          overflow-x: hidden !important;
          transform: none !important;
          margin-inline: 0 !important;
          padding-inline: max(0.35rem, env(safe-area-inset-left, 0px)) max(0.35rem, env(safe-area-inset-right, 0px)) !important;
          direction: rtl !important;
          gap: 0 !important;
          text-align: justify !important;
          text-align-last: justify !important;
          text-justify: inter-word !important;
          justify-content: unset !important;
          line-height: 1.85 !important;
        }
        .app .main.mushaf-mode-active .madani-line--surah_name {
          display: none !important;
        }
        .app .main.mushaf-mode-active .madani-line--basmala,
        .app .main.mushaf-mode-active .madani-line--basmala_ayah,
        .app .main.mushaf-mode-active .madani-line--basmala-ayah {
          display: block !important;
          justify-content: center !important;
          align-items: center !important;
          text-align: center !important;
          text-align-last: center !important;
          width: 100% !important;
          max-width: 100% !important;
          flex: 0 0 auto !important;
          float: none !important;
          clear: both !important;
          margin: 0.55rem 0 0.45rem !important;
          padding: 0.25rem 0.35rem !important;
          border: 0 !important;
          background: transparent !important;
          white-space: normal !important;
          box-sizing: border-box !important;
        }
        .app .main.mushaf-mode-active .madani-line--basmala_ayah .madani-word,
        .app .main.mushaf-mode-active .madani-line--basmala-ayah .madani-word {
          display: inline !important;
          white-space: normal !important;
        }
        .app .main.mushaf-mode-active .madani-basmala {
          display: block !important;
          width: 100% !important;
          max-width: 100% !important;
          margin: 0 auto !important;
          padding: 0 !important;
          text-align: center !important;
          white-space: normal !important;
          font-size: calc(clamp(1.58rem, 6.1vw, 2.18rem) * (var(--verse-font-percent, 120) * 0.01)) !important;
          line-height: 1.55 !important;
          color: var(--mushaf-reading-ink, var(--mushaf-text, #18181b)) !important;
          -webkit-text-fill-color: var(--mushaf-reading-ink, var(--mushaf-text, #18181b)) !important;
        }
        .app .main.mushaf-mode-active .madani-word,
        .app .main.mushaf-mode-active .madani-word--glyph,
        .app .main.mushaf-mode-active .madani-word--unicode,
        .app .main.mushaf-mode-active .madani-word--fallback {
          display: inline-block !important;
          flex: none !important;
          width: auto !important;
          max-width: 100% !important;
          white-space: nowrap !important;
          font-size: calc(clamp(1.58rem, 6.1vw, 2.18rem) * (var(--verse-font-percent, 120) * 0.01)) !important;
          line-height: 1.85 !important;
          margin: 0 !important;
          margin-inline: 0.1em 0.02em !important;
          padding: 0 !important;
          word-spacing: normal !important;
          letter-spacing: normal !important;
          vertical-align: baseline !important;
          box-sizing: border-box !important;
        }
        .app .main.mushaf-mode-active .madani-surah-name {
          display: inline-block !important;
          margin-inline: auto !important;
          font-size: calc(clamp(1.32rem, 5.1vw, 1.9rem) * (var(--verse-font-percent, 120) * 0.01)) !important;
          line-height: 1.2 !important;
          text-align: center !important;
        }
        [data-theme="dark"] .app .top-card-icon-controls .top-card-icon-control,
        [data-theme="dark"] .app .top-card-icon-controls .view-mode-btn,
        [data-theme="dark"] .app .top-card-icon-controls .font-dropdown-trigger,
        [data-theme="dark"] .app .top-card-icon-controls .top-card-controls-trigger,
        [data-theme="dark"] .app .top-card-icon-controls .top-card-dashboard-trigger,
        [data-theme="dark"] .app .top-card-icon-controls .top-card-ellipsis {
          background: var(--toolbar-control-bg, var(--surface-strong)) !important;
          border-color: var(--toolbar-control-border, rgba(245, 242, 234, 0.14)) !important;
          color: var(--toolbar-control-fg, var(--text)) !important;
        }
      }
      @media (min-width: 768px) {
        /* Desktop: keep analytics icon beside controls (same size as other top-card icons) */
        html body .app .workspace-shell-head > .top-card-icon-controls {
          display: inline-flex !important;
          flex-flow: row nowrap !important;
          align-items: center !important;
          justify-content: flex-end !important;
          width: auto !important;
          min-width: max-content !important;
          max-width: none !important;
          flex-shrink: 0 !important;
          overflow: visible !important;
          height: 2.25rem !important;
          gap: 0.35rem !important;
        }
        html body .app .workspace-shell-head > .top-card-icon-controls .top-card-font-wrap {
          order: 1 !important;
        }
        html body .app .workspace-shell-head > .top-card-icon-controls .top-card-controls-wrap {
          order: 2 !important;
        }
        html body .app .workspace-shell-head > .top-card-icon-controls .top-card-dashboard-wrap {
          order: 3 !important;
        }
        html body .app .workspace-shell-head > .top-card-icon-controls .top-card-menu-wrap {
          order: 4 !important;
        }
        html body .app .workspace-shell-head > .top-card-icon-controls .top-card-dashboard-wrap,
        html body .app .workspace-shell-head > .top-card-icon-controls .top-card-dashboard-trigger {
          display: inline-flex !important;
          visibility: visible !important;
          opacity: 1 !important;
          pointer-events: auto !important;
          position: relative !important;
          inset: auto !important;
          width: 2.25rem !important;
          height: 2.25rem !important;
          min-width: 2.25rem !important;
          min-height: 2.25rem !important;
          max-width: 2.25rem !important;
          max-height: 2.25rem !important;
          flex: 0 0 2.25rem !important;
          flex-shrink: 0 !important;
          margin: 0 !important;
          padding: 0 !important;
          overflow: visible !important;
          box-sizing: border-box !important;
        }
        html body .app .workspace-shell-head > .top-card-icon-controls .top-card-dashboard-trigger {
          align-items: center !important;
          justify-content: center !important;
          border-radius: 999px !important;
          background: var(--toolbar-control-bg, #ffffff) !important;
          border: 1px solid var(--toolbar-control-border, rgba(28, 25, 23, 0.1)) !important;
          color: var(--toolbar-control-fg, #1c1917) !important;
          box-shadow: none !important;
          transform: none !important;
          cursor: pointer !important;
        }
        html body .app .workspace-shell-head > .top-card-icon-controls .top-card-dashboard-trigger:hover,
        html body .app .workspace-shell-head > .top-card-icon-controls .top-card-dashboard-trigger:focus-visible {
          background: var(--toolbar-control-hover-bg, color-mix(in srgb, var(--surface-soft) 70%, var(--surface-strong))) !important;
          border-color: color-mix(in srgb, var(--toolbar-control-border, rgba(28, 25, 23, 0.1)) 55%, var(--accent)) !important;
          color: var(--toolbar-control-fg, var(--text)) !important;
          outline: none;
        }
        html body .app .workspace-shell-head > .top-card-icon-controls .top-card-dashboard-trigger i {
          display: block !important;
          font-size: 1rem !important;
          line-height: 1 !important;
          visibility: visible !important;
          opacity: 1 !important;
          color: inherit !important;
        }
        html[data-theme="dark"] body .app .workspace-shell-head > .top-card-icon-controls .top-card-dashboard-trigger,
        [data-theme="dark"] body .app .workspace-shell-head > .top-card-icon-controls .top-card-dashboard-trigger,
        body .app[data-theme="dark"] .workspace-shell-head > .top-card-icon-controls .top-card-dashboard-trigger {
          background: var(--toolbar-control-bg, var(--surface-strong)) !important;
          border: 1px solid var(--toolbar-control-border, rgba(245, 242, 234, 0.14)) !important;
          color: var(--toolbar-control-fg, var(--text)) !important;
        }
        .app .main.mushaf-mode-active .mushaf-workspace {
          margin: 0.55rem auto 1rem !important;
          padding-inline: clamp(1rem, 2.5vw, 2rem) !important;
          width: 100% !important;
          max-width: none !important;
          box-sizing: border-box !important;
        }
        /* Mushaf toolbar uses memorisation-page tokens from vue-styles — no global :root override. */
        .app .main.mushaf-mode-active .mushaf-shell,
        .app .main.mushaf-mode-active .mushaf-shell {
          background: var(--toolbar-header-bg) !important;
          background-color: var(--toolbar-header-bg-solid) !important;
          border: 1px solid var(--toolbar-header-border) !important;
          border-radius: 20px !important;
          box-shadow: 0 10px 28px rgba(63, 39, 18, 0.08) !important;
          overflow: visible !important;
          width: 100% !important;
          max-width: none !important;
          color: var(--toolbar-control-fg) !important;
        }
        .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__bar {
          background: var(--toolbar-header-bg) !important;
          background-color: var(--toolbar-header-bg-solid) !important;
          border-bottom: 1px solid var(--toolbar-header-border) !important;
          /* Match shell top corners (overflow stays visible for sticky zoom). */
          border-top-left-radius: inherit !important;
          border-top-right-radius: inherit !important;
          border-bottom-left-radius: 0 !important;
          border-bottom-right-radius: 0 !important;
          color: var(--toolbar-control-fg) !important;
        }
        .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__btn {
          background: var(--toolbar-control-bg) !important;
          border: 1px solid var(--toolbar-control-border) !important;
          color: var(--toolbar-control-fg) !important;
        }
        .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__btn:hover:not(:disabled),
        .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__btn:focus-visible {
          background: var(--toolbar-control-hover-bg) !important;
          border-color: color-mix(in srgb, var(--toolbar-control-border) 55%, var(--accent)) !important;
          color: var(--toolbar-control-fg) !important;
        }
        .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__btn.is-active {
          background: var(--toolbar-control-active-bg) !important;
          border-color: var(--toolbar-control-active-bg) !important;
          color: var(--toolbar-control-active-fg) !important;
        }
        .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__size,
        .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__pager {
          background: var(--toolbar-control-muted-bg) !important;
          border-color: var(--toolbar-control-border) !important;
        }
        .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__pager-label {
          color: var(--toolbar-control-fg) !important;
        }
        .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__page {
          /* Transparent so the shell's rounded background shows in the corners */
          background: transparent !important;
          border: 0 !important;
          box-shadow: none !important;
          border-radius: 0 !important;
          padding-inline: 0 !important;
          color: var(--mushaf-reading-ink) !important;
        }
        .app .main.mushaf-mode-active .mushaf-page--madani {
          /* Transparent: opaque page fill with radius 0 bleeds past the shell curve */
          background: transparent !important;
          border: 0 !important;
          border-radius: 0 !important;
          box-shadow: none !important;
          padding: 1rem clamp(1.25rem, 3.5vw, 2.75rem) 1.35rem !important;
          color: var(--mushaf-reading-ink) !important;
          --mushaf-bg: var(--mushaf-reading-surface);
          --mushaf-text: var(--mushaf-reading-ink);
          max-width: none !important;
          width: 100% !important;
          margin-inline: 0 !important;
          color-scheme: light;
        }
        .app .main.mushaf-mode-active .mushaf-page--madani::before,
        .app .main.mushaf-mode-active .mushaf-page--madani::after {
          display: none !important;
          content: none !important;
        }
        .app .main.mushaf-mode-active .madani-page-sheet,
        .app .main.mushaf-mode-active .madani-page-sheet--unicode {
          display: block !important;
          gap: 0 !important;
          overflow-x: hidden !important;
          width: 100% !important;
          max-width: none !important;
          margin-inline: 0 !important;
          padding-inline: max(0.35rem, env(safe-area-inset-left, 0px)) max(0.35rem, env(safe-area-inset-right, 0px)) !important;
          background: transparent !important;
          border-radius: 0 !important;
          text-align: justify !important;
          text-align-last: justify !important;
          text-justify: inter-word !important;
          justify-content: unset !important;
          line-height: 1.75 !important;
        }
        .app .main.mushaf-mode-active .madani-line--ayah,
        .app .main.mushaf-mode-active .madani-line--glyphs {
          display: contents !important;
        }
        .app .main.mushaf-mode-active .madani-word,
        .app .main.mushaf-mode-active .madani-word--unicode,
        .app .main.mushaf-mode-active .madani-word--fallback {
          display: inline-block !important;
          font-size: calc(clamp(1.45rem, 2.2vw, 2.1rem) * (var(--verse-font-percent, 120) * 0.01)) !important;
          margin-block: 0 !important;
          margin-inline: 0.12em 0.04em !important;
          padding-inline: 0 !important;
          letter-spacing: normal !important;
          line-height: 1.75 !important;
          white-space: nowrap !important;
          flex: none !important;
          width: auto !important;
          max-width: 100% !important;
          word-spacing: normal !important;
          vertical-align: baseline !important;
        }
        .app .main.mushaf-mode-active .madani-word--glyph {
          font-size: calc(clamp(1.5rem, 2.3vw, 2.2rem) * (var(--verse-font-percent, 120) * 0.01)) !important;
          margin-inline: 0.05em 0.02em !important;
          padding-inline: 0 !important;
          flex: none !important;
        }
        .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-word:not(.highlighted):not(.phrase-highlighted),
        .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-basmala,
        .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-surah-name,
        .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-word--glyph:not(.highlighted):not(.phrase-highlighted) {
          color: var(--mushaf-reading-ink, var(--text)) !important;
          -webkit-text-fill-color: var(--mushaf-reading-ink, var(--text)) !important;
        }
        .app .main.mushaf-mode-active .madani-word.highlighted,
        .app .main.mushaf-mode-active .madani-word.phrase-highlighted {
          color: #b45309 !important;
          -webkit-text-fill-color: #b45309 !important;
          background: transparent !important;
        }
        .app .main.mushaf-mode-active .madani-page-sheet--tajweed .madani-word.highlighted.madani-word--glyph,
        .app .main.mushaf-mode-active .madani-page-sheet--tajweed .madani-word.phrase-highlighted.madani-word--glyph {
          color: unset !important;
          -webkit-text-fill-color: unset !important;
          filter: sepia(1) saturate(6) hue-rotate(-18deg) brightness(0.82);
        }
        .app .main.mushaf-mode-active .madani-line--surah_name {
          display: none !important;
        }
        .app .main.mushaf-mode-active .madani-line--basmala,
        .app .main.mushaf-mode-active .madani-line--basmala_ayah,
        .app .main.mushaf-mode-active .madani-line--basmala-ayah {
          display: block !important;
          text-align: center !important;
          text-align-last: center !important;
          width: 100% !important;
          max-width: 100% !important;
          flex: 0 0 auto !important;
          float: none !important;
          clear: both !important;
          margin: 0.55rem 0 0.45rem !important;
          padding: 0.25rem 0.35rem !important;
          border: 0 !important;
          background: transparent !important;
          white-space: normal !important;
          box-sizing: border-box !important;
        }
        .app .main.mushaf-mode-active .madani-line--basmala_ayah .madani-word,
        .app .main.mushaf-mode-active .madani-line--basmala-ayah .madani-word {
          display: inline !important;
          white-space: normal !important;
        }
        .app .main.mushaf-mode-active .madani-basmala {
          display: block !important;
          width: 100% !important;
          margin: 0 auto !important;
          text-align: center !important;
          white-space: normal !important;
          line-height: 1.55 !important;
          color: var(--mushaf-reading-ink, var(--mushaf-text, #18181b)) !important;
          -webkit-text-fill-color: var(--mushaf-reading-ink, var(--mushaf-text, #18181b)) !important;
        }
        /* Light memorisation workspace — same tokens as Memorisation.css (HTML ships even when built vue-styles is stale). */
        html[data-theme="light"] body.memorisation-page {
          --zone-canvas: var(--bg);
          --zone-chrome-cream: var(--bg);
          --zone-chrome: var(--bg);
          --zone-panel: var(--bg);
          --mushaf-reading-surface: var(--surface-strong);
          --mushaf-reading-ink: var(--text);
        }

        html[data-theme="sepia"] body.memorisation-page {
          --zone-canvas: var(--bg);
          --zone-chrome-cream: var(--bg);
          --zone-chrome: var(--bg);
          --zone-panel: var(--bg);
          --zone-elevated: var(--surface-strong);
          --toolbar-control-bg: var(--surface-strong);
          --mushaf-reading-surface: var(--surface-strong);
          --mushaf-reading-ink: var(--text);
        }

        /* Dark memorisation workspace — same tokens as Memorisation.css (HTML ships even when built vue-styles is stale). */
        html[data-theme="dark"] body.memorisation-page {
          --zone-canvas: var(--bg);
          --zone-chrome-cream: var(--bg);
          --zone-chrome: var(--bg);
          --zone-reading: var(--surface);
          --zone-panel: var(--bg);
          --zone-elevated: var(--surface-strong);
          --zone-divider: var(--border);
          --workspace-card-surface-dark:
            radial-gradient(circle at top right, color-mix(in srgb, var(--accent) 10%, transparent), transparent 36%),
            linear-gradient(180deg, var(--bg), color-mix(in srgb, var(--bg) 88%, var(--surface) 12%));
          --workspace-card-surface: var(--workspace-card-surface-dark);
          --toolbar-header-bg: var(--workspace-card-surface);
          --toolbar-header-bg-solid: var(--bg);
          --toolbar-header-border: var(--border);
          --toolbar-control-bg: var(--surface-strong);
          --toolbar-control-hover-bg: color-mix(in srgb, var(--surface-strong) 80%, var(--accent) 20%);
          --toolbar-control-active-bg: var(--accent);
          --toolbar-control-active-fg: var(--text-on-accent);
          --toolbar-control-border: var(--border);
          --toolbar-control-fg: var(--text);
          --toolbar-control-muted-bg: color-mix(in srgb, var(--surface-strong) 65%, transparent);
          --mushaf-reading-surface: var(--surface);
          --mushaf-reading-ink: var(--text);
        }

        /* Session start countdown — teleported to body; theme on overlay + html. */
        body.memorisation-page > .countdown-overlay {
          position: fixed;
          inset: 0;
          z-index: 13000;
          display: flex;
          align-items: center;
          justify-content: center;
        }

        body.memorisation-page > .countdown-overlay {
          background: rgba(14, 20, 18, 0.9);
          backdrop-filter: blur(14px);
          -webkit-backdrop-filter: blur(14px);
        }

        body.memorisation-page > .countdown-overlay[data-theme="dark"],
        html[data-theme="dark"] body.memorisation-page > .countdown-overlay {
          background: rgba(6, 5, 4, 0.94);
          backdrop-filter: blur(16px);
          -webkit-backdrop-filter: blur(16px);
        }

        body.memorisation-page > .countdown-overlay .countdown-number,
        html[data-theme="dark"] body.memorisation-page > .countdown-overlay .countdown-number,
        body.memorisation-page > .countdown-overlay[data-theme="dark"] .countdown-number,
        html[data-theme="dark"] body.memorisation-page > .countdown-overlay[data-theme="dark"] .countdown-number {
          color: #fff;
          text-shadow: 0 0 40px rgba(255, 255, 255, 0.32), 0 4px 24px rgba(0, 0, 0, 0.45);
        }

        body.memorisation-page > .countdown-overlay .countdown-text,
        html[data-theme="dark"] body.memorisation-page > .countdown-overlay .countdown-text {
          color: rgba(244, 237, 228, 0.94);
        }

        body.memorisation-page > .countdown-overlay .countdown-play-now {
          border: 1px solid color-mix(in srgb, var(--accent) 38%, rgba(255, 255, 255, 0.22));
          background: color-mix(in srgb, var(--accent) 16%, rgba(255, 255, 255, 0.06));
          color: rgba(255, 252, 247, 0.96);
        }

        [data-theme="dark"] .app .main.mushaf-mode-active .mushaf-shell,
        [data-theme="dark"] .app .main.mushaf-mode-active .mushaf-shell,
        .app[data-theme="dark"] .main.mushaf-mode-active .mushaf-shell,
        .app[data-theme="dark"] .main.mushaf-mode-active .mushaf-shell {
          background: var(--toolbar-header-bg) !important;
          background-color: var(--toolbar-header-bg-solid) !important;
          border: 1px solid var(--toolbar-header-border) !important;
          border-radius: 20px !important;
          box-shadow: none !important;
          overflow: hidden !important;
          color: var(--toolbar-control-fg) !important;
        }
        [data-theme="dark"] .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__bar,
        .app[data-theme="dark"] .main.mushaf-mode-active .mushaf-shell .mushaf-shell__bar {
          background: var(--toolbar-header-bg) !important;
          background-color: var(--toolbar-header-bg-solid) !important;
          border: 0 !important;
          border-bottom: 1px solid var(--toolbar-header-border) !important;
          box-shadow: none !important;
          border-top-left-radius: inherit !important;
          border-top-right-radius: inherit !important;
          border-bottom-left-radius: 0 !important;
          border-bottom-right-radius: 0 !important;
          color: var(--toolbar-control-fg) !important;
        }
        [data-theme="dark"] .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__btn,
        .app[data-theme="dark"] .main.mushaf-mode-active .mushaf-shell .mushaf-shell__btn {
          background: var(--toolbar-control-bg) !important;
          border: 1px solid var(--toolbar-control-border) !important;
          color: var(--toolbar-control-fg) !important;
        }
        [data-theme="dark"] .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__btn i,
        .app[data-theme="dark"] .main.mushaf-mode-active .mushaf-shell .mushaf-shell__btn i {
          color: inherit !important;
        }
        [data-theme="dark"] .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__btn:hover:not(:disabled),
        [data-theme="dark"] .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__btn:focus-visible,
        .app[data-theme="dark"] .main.mushaf-mode-active .mushaf-shell .mushaf-shell__btn:hover:not(:disabled),
        .app[data-theme="dark"] .main.mushaf-mode-active .mushaf-shell .mushaf-shell__btn:focus-visible {
          background: var(--toolbar-control-hover-bg) !important;
          border-color: color-mix(in srgb, var(--toolbar-control-border) 55%, #d7ebe0) !important;
          color: var(--toolbar-control-fg) !important;
        }
        [data-theme="dark"] .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__btn.is-active,
        .app[data-theme="dark"] .main.mushaf-mode-active .mushaf-shell .mushaf-shell__btn.is-active {
          background: var(--toolbar-control-active-bg) !important;
          border-color: var(--toolbar-control-active-bg) !important;
          color: var(--toolbar-control-active-fg) !important;
        }
        [data-theme="dark"] .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__size,
        [data-theme="dark"] .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__pager,
        .app[data-theme="dark"] .main.mushaf-mode-active .mushaf-shell .mushaf-shell__size,
        .app[data-theme="dark"] .main.mushaf-mode-active .mushaf-shell .mushaf-shell__pager {
          background: var(--toolbar-control-muted-bg) !important;
          border-color: var(--toolbar-control-border) !important;
        }
        [data-theme="dark"] .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__pager-label,
        .app[data-theme="dark"] .main.mushaf-mode-active .mushaf-shell .mushaf-shell__pager-label {
          color: var(--toolbar-control-fg) !important;
        }
        [data-theme="dark"] .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__page,
        .app[data-theme="dark"] .main.mushaf-mode-active .mushaf-shell .mushaf-shell__page,
        [data-theme="dark"] .app .main.mushaf-mode-active .mushaf-page--madani,
        .app[data-theme="dark"] .main.mushaf-mode-active .mushaf-page--madani,
        [data-theme="dark"] .main.mushaf-mode-active .mushaf-page--madani {
          background: transparent !important;
          border: 0 !important;
          border-radius: 0 !important;
          box-shadow: none !important;
          color: var(--mushaf-reading-ink) !important;
          --mushaf-bg: var(--mushaf-reading-surface);
          --mushaf-text: var(--mushaf-reading-ink);
          --ayah-mark-ink: #f0e6d4;
          color-scheme: dark;
        }
        [data-theme="dark"] .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-word:not(.highlighted):not(.phrase-highlighted),
        [data-theme="dark"] .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-basmala,
        [data-theme="dark"] .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-surah-name,
        [data-theme="dark"] .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-word--glyph:not(.highlighted):not(.phrase-highlighted),
        .app[data-theme="dark"] .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-word:not(.highlighted):not(.phrase-highlighted),
        .app[data-theme="dark"] .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-basmala,
        .app[data-theme="dark"] .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-surah-name,
        .app[data-theme="dark"] .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-word--glyph:not(.highlighted):not(.phrase-highlighted),
        [data-theme="dark"] .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-word:not(.highlighted):not(.phrase-highlighted),
        [data-theme="dark"] .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-basmala,
        [data-theme="dark"] .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-surah-name,
        [data-theme="dark"] .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-word--glyph:not(.highlighted):not(.phrase-highlighted) {
          color: var(--mushaf-reading-ink) !important;
          -webkit-text-fill-color: var(--mushaf-reading-ink) !important;
        }
        [data-theme="dark"] .app .main.mushaf-mode-active .madani-page-sheet--tajweed,
        .app[data-theme="dark"] .main.mushaf-mode-active .madani-page-sheet--tajweed {
          /* COLR glyphs paint dark ink — invert so base ink reads light on dark paper */
          filter: invert(1) hue-rotate(180deg) !important;
        }
        [data-theme="dark"] .app .main.mushaf-mode-active .madani-word--end.madani-word--unicode,
        [data-theme="dark"] .app .main.mushaf-mode-active .madani-word--end.madani-word--fallback,
        .app[data-theme="dark"] .main.mushaf-mode-active .madani-word--end.madani-word--unicode,
        .app[data-theme="dark"] .main.mushaf-mode-active .madani-word--end.madani-word--fallback {
          --ayah-mark-ink: #f0e6d4;
          color: #f0e6d4 !important;
          -webkit-text-fill-color: #f0e6d4 !important;
        }
        [data-theme="dark"] .app .main.mushaf-mode-active .madani-word.highlighted,
        [data-theme="dark"] .app .main.mushaf-mode-active .madani-word.phrase-highlighted,
        .app[data-theme="dark"] .main.mushaf-mode-active .madani-word.highlighted,
        .app[data-theme="dark"] .main.mushaf-mode-active .madani-word.phrase-highlighted,
        [data-theme="dark"] .main.mushaf-mode-active .madani-word.highlighted,
        [data-theme="dark"] .main.mushaf-mode-active .madani-word.phrase-highlighted {
          color: inherit !important;
          -webkit-text-fill-color: inherit !important;
          background: color-mix(in srgb, #f0b35a 28%, transparent) !important;
          box-shadow: inset 0 -0.12em 0 color-mix(in srgb, #c47c1a 55%, transparent) !important;
        }
        /* FINAL: dark Mushaf must match workspace-shell (beat late Vue CSS) */
        html[data-theme="dark"] .app .main.mushaf-mode-active .mushaf-shell,
        html[data-theme="dark"] body .app .main.mushaf-mode-active .mushaf-shell {
          background: var(--workspace-card-surface) !important;
          background-color: var(--toolbar-header-bg-solid) !important;
          color: var(--mushaf-reading-ink, var(--text)) !important;
          --mushaf-reading-surface: var(--surface);
          --mushaf-reading-ink: var(--text);
          --mushaf-bg: var(--surface);
          --mushaf-text: var(--text);
        }
        html[data-theme="dark"] .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__page,
        html[data-theme="dark"] .app .main.mushaf-mode-active .mushaf-page--madani {
          background: transparent !important;
          color: var(--mushaf-reading-ink, var(--text)) !important;
          --mushaf-bg: var(--surface);
          --mushaf-text: var(--text);
        }
        html[data-theme="dark"] .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-word:not(.highlighted):not(.phrase-highlighted),
        html[data-theme="dark"] .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-basmala,
        html[data-theme="dark"] .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-word--glyph:not(.highlighted):not(.phrase-highlighted),
        html[data-theme="dark"] .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-word--unicode:not(.highlighted):not(.phrase-highlighted),
        html[data-theme="dark"] .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-word--fallback:not(.highlighted):not(.phrase-highlighted) {
          color: var(--mushaf-reading-ink, var(--text)) !important;
          -webkit-text-fill-color: var(--mushaf-reading-ink, var(--text)) !important;
        }
                [data-theme="dark"] .app .workspace-shell-metadata-pill,
        [data-theme="dark"] .app .workspace-shell-metadata-pill.is-readonly,
        [data-theme="dark"] .app .workspace-shell-metadata-pill.is-readonly strong,
        [data-theme="dark"] .app .workspace-shell-metadata-pill.is-readonly span,
        .app[data-theme="dark"] .workspace-shell-metadata-pill,
        .app[data-theme="dark"] .workspace-shell-metadata-pill.is-readonly,
        .app[data-theme="dark"] .workspace-shell-metadata-pill.is-readonly strong,
        .app[data-theme="dark"] .workspace-shell-metadata-pill.is-readonly span,
        [data-theme="dark"] .workspace-shell-metadata-pill,
        [data-theme="dark"] .workspace-shell-metadata-pill.is-readonly,
        [data-theme="dark"] .workspace-shell-metadata-pill.is-readonly strong,
        [data-theme="dark"] .workspace-shell-metadata-pill.is-readonly span {
          background: rgba(255, 255, 255, 0.08) !important;
          border-color: rgba(255, 255, 255, 0.16) !important;
          color: #ffffff !important;
        }
      }
      /* FINAL mobile: Bismillah stays on its own centred row (beats display:contents flow) */
      @media (max-width: 767.98px) {
        html body .app .main.mushaf-mode-active .madani-line--basmala,
        html body .app .main.mushaf-mode-active .madani-line--basmala_ayah,
        html body .app .main.mushaf-mode-active .madani-line--basmala-ayah,
        html body .main.mushaf-mode-active .madani-line--basmala,
        html body .main.mushaf-mode-active .madani-line--basmala_ayah,
        html body .main.mushaf-mode-active .madani-line--basmala-ayah {
          display: block !important;
          width: 100% !important;
          max-width: 100% !important;
          flex: 0 0 auto !important;
          float: none !important;
          clear: both !important;
          align-self: stretch !important;
          box-sizing: border-box !important;
          margin: 0.5rem 0 0.4rem !important;
          padding: 0.2rem 0.2rem !important;
          border: 0 !important;
          background: transparent !important;
          text-align: center !important;
          text-align-last: center !important;
          white-space: normal !important;
          line-height: 1.55 !important;
          overflow: visible !important;
        }
        html body .app .main.mushaf-mode-active .madani-line--basmala_ayah .madani-word,
        html body .app .main.mushaf-mode-active .madani-line--basmala-ayah .madani-word,
        html body .main.mushaf-mode-active .madani-line--basmala_ayah .madani-word,
        html body .main.mushaf-mode-active .madani-line--basmala-ayah .madani-word {
          display: inline !important;
          white-space: normal !important;
        }
        html body .app .main.mushaf-mode-active .madani-basmala,
        html body .main.mushaf-mode-active .madani-basmala {
          display: block !important;
          width: 100% !important;
          margin: 0 auto !important;
          text-align: center !important;
          white-space: normal !important;
          font-size: calc(clamp(1.58rem, 6.1vw, 2.18rem) * (var(--verse-font-percent, 120) * 0.01)) !important;
          line-height: 1.55 !important;
          color: var(--mushaf-reading-ink, var(--mushaf-text, #18181b)) !important;
          -webkit-text-fill-color: var(--mushaf-reading-ink, var(--mushaf-text, #18181b)) !important;
        }
        html body .app .verse-basmala,
        html body .verse-basmala {
          display: block !important;
          width: 100% !important;
          text-align: center !important;
          margin: 0 0 0.45rem !important;
          padding: 0.1rem 0.15rem 0.3rem !important;
          white-space: normal !important;
        }
      }
      /* FINAL mobile: post-session CTAs must span full card width 50/50 */
      @media (max-width: 767.98px) {
        html body .app .workspace-shell--post-session-choice .workspace-shell-head {
          display: grid !important;
          grid-template-columns: minmax(0, 1fr) auto !important;
          grid-template-rows: auto auto !important;
          width: 100% !important;
        }
        html body .app .workspace-shell--post-session-choice .workspace-shell-copy {
          grid-column: 1 !important;
          grid-row: 1 !important;
          min-width: 0 !important;
        }
        html body .app .workspace-shell--post-session-choice .top-card-icon-controls {
          grid-column: 2 !important;
          grid-row: 1 !important;
          display: inline-flex !important;
        }
        html body .app .workspace-shell--post-session-choice .workspace-shell-actions,
        html body .app .workspace-shell--post-session-choice .workspace-shell-actions .action-buttons-group {
          display: block !important;
          grid-column: 1 / -1 !important;
          grid-row: 2 !important;
          width: 100% !important;
          max-width: 100% !important;
          min-width: 0 !important;
          flex: none !important;
          margin: 0 !important;
          padding: 0 !important;
          box-sizing: border-box !important;
        }
        html body .app .workspace-shell--post-session-choice .post-session-choice-pair,
        html body .app .workspace-shell--post-session-choice .post-session-choice-pair.has-paired-actions,
        html body .app .workspace-shell-actions .top-card-session-actions.post-session-choice-pair {
          display: grid !important;
          grid-template-columns: 1fr 1fr !important;
          width: 100% !important;
          max-width: 100% !important;
          min-width: 0 !important;
          flex: none !important;
          gap: 0.35rem !important;
          box-sizing: border-box !important;
        }
        html body .app .workspace-shell--post-session-choice .post-session-choice-pair > .top-card-action-trigger,
        html body .app .workspace-shell--post-session-choice .post-session-choice-pair > .action-btn,
        html body .app .workspace-shell-actions .post-session-choice-pair > .top-card-action-trigger {
          width: 100% !important;
          min-width: 0 !important;
          max-width: 100% !important;
          flex: none !important;
          justify-content: center !important;
          overflow: hidden !important;
          box-sizing: border-box !important;
        }
        html body .app .workspace-shell--post-session-choice .post-session-choice-pair > .top-card-action-trigger span,
        html body .app .workspace-shell--post-session-choice .post-session-choice-pair > .action-btn span {
          min-width: 0 !important;
          overflow: hidden !important;
          text-overflow: ellipsis !important;
          white-space: nowrap !important;
        }
      }
    </style>
    <style id="mutqin-memorisation-hotfix-v167">
      /* No reserved empty band under ayahs — recite floats without padding gaps. */
      html body:has(.workspace-recite-dock__button) .app .main {
        --workspace-recite-size: 64px;
        --workspace-recite-gap: 0;
        --workspace-recite-clearance: 0px;
        --workspace-recite-inset: 0px;
      }

      html body:has(.workspace-recite-dock__button) .app .main.mushaf-mode-active .mushaf-shell,
      html body .app .main.mushaf-mode-active .mushaf-shell,
      html body .app .main.mushaf-mode-active .mushaf-shell__page,
      html body .app .main.mushaf-mode-active .mushaf-page,
      html body .app .main.mushaf-mode-active .mushaf-page--madani,
      html body .app .main.mushaf-mode-active .mushaf-viewport-scroll {
        min-height: 0 !important;
        min-block-size: 0 !important;
      }

      html body:has(.workspace-recite-dock__button) .app .main.mushaf-mode-active .mushaf-viewport-scroll,
      html body:has(.workspace-recite-dock__button) .app .main.mushaf-mode-active .mushaf-page--madani {
        padding-block-end: 0.35rem !important;
        scroll-padding-block-end: 0.35rem !important;
        box-sizing: border-box !important;
      }

      html body:has(.workspace-recite-dock__button) .app .workspace-main .verses-grid {
        position: relative !important;
        padding-block-end: 0.35rem !important;
        scroll-padding-block-end: 0.35rem !important;
      }

      html body .app .workspace-reading-surface {
        position: relative !important;
        --workspace-recite-size: 64px;
        --workspace-recite-inset: 0px;
      }

      html body .app .workspace-reading-surface--mushaf .mushaf-workspace {
        margin-bottom: 0 !important;
      }

      html body .app .workspace-reading-surface--mushaf .mushaf-shell,
      html body .app .workspace-reading-surface--stacked .verses-grid,
      html body .app .main.mushaf-mode-active .mushaf-shell,
      html body .app .workspace-main .verses-grid {
        position: relative !important;
        box-sizing: border-box !important;
        padding-bottom: 0.35rem !important;
        padding-block-end: 0.35rem !important;
      }

      html body .app .workspace-shell-actions .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair),
      html body .app .workspace-shell-head-utility-row .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair),
      html body .app .workspace-shell-head-utility-row .top-card-session-cluster.has-paired-actions > .top-card-session-actions,
      html body .app .workspace-shell-head-utility-row .top-card-session-cluster.has-paired-actions.w-100 > .top-card-session-actions,
      html body .app .workspace-shell-head-utility-row .top-card-session-cluster.has-paired-actions.w-100 > .top-card-session-actions.w-100 {
        display: grid !important;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) !important;
        grid-template-rows: auto !important;
        width: auto !important;
        max-width: 100% !important;
        min-width: 0 !important;
        gap: 0.45rem !important;
      }

      html body .app .workspace-shell-actions .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) > .session-primary-action,
      html body .app .workspace-shell-actions .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) > .action-btn-exit,
      html body .app .workspace-shell-head-utility-row .top-card-session-actions.has-paired-actions > .session-primary-action,
      html body .app .workspace-shell-head-utility-row .top-card-session-actions.has-paired-actions > .action-btn-exit {
        grid-column: auto !important;
        grid-row: 1 !important;
        width: auto !important;
        max-width: none !important;
        min-width: 0 !important;
      }

      @keyframes mutqin-recite-contrast {
        0%, 100% {
          box-shadow:
            0 16px 36px rgba(28, 16, 8, 0.42),
            0 0 0 7px rgba(255, 250, 244, 0.92),
            0 0 0 18px rgba(122, 72, 32, 0.28) !important;
        }
        50% {
          box-shadow:
            0 22px 48px rgba(28, 16, 8, 0.5),
            0 0 0 10px rgba(255, 250, 244, 0.96),
            0 0 0 32px rgba(122, 72, 32, 0.12) !important;
        }
      }

      html body .app .workspace-reading-surface > .workspace-recite-dock .workspace-recite-dock__button,
      html body .app .workspace-reading-surface > .workspace-recite-dock .workspace-recite-dock__button.is-animated,
      html body .app .workspace-reading-surface > .workspace-recite-dock .workspace-recite-dock__button:hover,
      html body .app .workspace-reading-surface > .workspace-recite-dock .workspace-recite-dock__button:active,
      html body .app .workspace-reading-surface > .workspace-recite-dock .workspace-recite-dock__button:focus-visible,
      html body .app .workspace-recite-dock .workspace-recite-dock__button,
      html body .app .workspace-ai-recite-cta.workspace-recite-dock__button {
        --ai-recite-bg: #8ce7b8 !important;
        --ai-recite-bg-deep: #55cf91 !important;
        --ai-recite-border: #39b979 !important;
        --ai-recite-text: #124d38 !important;
        --ai-recite-icon: #0d7b4f !important;
        --ai-recite-glow: rgba(63, 205, 137, 0.34) !important;
        --ai-recite-highlight: rgba(255, 255, 255, 0.72) !important;
        position: relative !important;
        top: auto !important;
        left: auto !important;
        right: auto !important;
        inset: auto !important;
        inset-inline-start: auto !important;
        inset-inline-end: auto !important;
        bottom: auto !important;
        inset-block-end: auto !important;
        z-index: 1 !important;
        width: var(--workspace-recite-size, 64px) !important;
        min-width: var(--workspace-recite-size, 64px) !important;
        max-width: var(--workspace-recite-size, 64px) !important;
        height: var(--workspace-recite-size, 64px) !important;
        min-height: var(--workspace-recite-size, 64px) !important;
        max-height: var(--workspace-recite-size, 64px) !important;
        border-radius: 50% !important;
        filter: none !important;
        transform: none !important;
        opacity: 1 !important;
        background:
          linear-gradient(180deg, var(--ai-recite-highlight), transparent 52%),
          linear-gradient(180deg, var(--ai-recite-bg), var(--ai-recite-bg-deep)) !important;
        background-color: var(--ai-recite-bg) !important;
        border: 1.5px solid var(--ai-recite-border) !important;
        color: var(--ai-recite-text) !important;
        box-shadow:
          inset 0 1px 0 rgba(255, 255, 255, 0.5),
          0 4px 14px rgba(42, 174, 111, 0.28),
          0 0 0 4px rgba(86, 222, 149, 0.1) !important;
        animation: none !important;
        overflow: hidden !important;
        margin: 0 !important;
      }

      html body .app .workspace-recite-dock .workspace-recite-dock__button i,
      html body .app .workspace-ai-recite-cta.workspace-recite-dock__button i {
        color: #0d7b4f !important;
        -webkit-text-fill-color: #0d7b4f !important;
      }

      @media (max-width: 767.98px) {
        html body .app .workspace-reading-surface {
          --workspace-recite-inset: 0px;
        }
      }

      /* Dashboard metadata stays on one scrolling row, clear of the card edge.
       * Progress pills are the white line under the title — hide them here. */
      html body .app .workspace-shell-bottom {
        min-width: 0 !important;
        padding-bottom: 0.85rem !important;
      }

      @media (max-width: 767.98px) {
        html body .app .workspace-shell-head:not(.is-idle) > .workspace-shell-progress-pills {
          display: flex !important;
          flex-flow: row nowrap !important;
          align-items: center !important;
          align-content: center !important;
          padding-bottom: 0.85rem !important;
        }

        html body .app .badge.workspace-shell-progress-pill,
        html body .app .workspace-shell-progress-pill {
          display: inline-flex !important;
          align-items: center !important;
          align-self: center !important;
          flex: 0 0 auto !important;
          vertical-align: middle !important;
        }

        html body .app .workspace-shell-progress-pill {
          color: #4a3c30 !important;
          -webkit-text-fill-color: #4a3c30 !important;
        }

        html[data-theme="dark"] body .app .badge.workspace-shell-progress-pill,
        html[data-theme="dark"] body .app .workspace-shell-progress-pill,
        html[data-theme="dark"] body .app .workspace-shell-progress-pill span,
        html[data-theme="dark"] body .app .badge.workspace-shell-metadata-pill,
        html[data-theme="dark"] body .app .workspace-shell-metadata-pill,
        html[data-theme="dark"] body .app .workspace-shell-metadata-pill span,
        html[data-theme="dark"] body .app .workspace-shell-metadata-pill strong,
        .app[data-theme="dark"] .badge.workspace-shell-progress-pill,
        .app[data-theme="dark"] .workspace-shell-progress-pill,
        .app[data-theme="dark"] .workspace-shell-progress-pill span,
        .app[data-theme="dark"] .badge.workspace-shell-metadata-pill,
        .app[data-theme="dark"] .workspace-shell-metadata-pill,
        .app[data-theme="dark"] .workspace-shell-metadata-pill span,
        .app[data-theme="dark"] .workspace-shell-metadata-pill strong {
          color: var(--text) !important;
          -webkit-text-fill-color: var(--text) !important;
          background: var(--toolbar-control-muted-bg, color-mix(in srgb, var(--surface-strong) 65%, transparent)) !important;
          border-color: var(--toolbar-control-border, var(--border)) !important;
        }
      }

      html body .app .workspace-shell-bottom-pills,
      html body .app .workspace-shell-metadata {
        display: flex !important;
        flex-flow: row nowrap !important;
        align-items: center !important;
        width: 100% !important;
        max-width: 100% !important;
        min-width: 0 !important;
        overflow-x: auto !important;
        overflow-y: hidden !important;
        scrollbar-width: none;
      }

      html body .app .workspace-shell-bottom-pills .workspace-shell-metadata {
        display: flex !important;
        flex-flow: row nowrap !important;
        width: 100% !important;
        min-width: 0 !important;
        max-width: 100% !important;
        overflow-x: auto !important;
        overflow-y: hidden !important;
      }

      html body:not([data-theme="dark"]) .app .workspace-shell-metadata-pill,
      html:not([data-theme="dark"]) body .app .workspace-shell-metadata-pill {
        flex: 0 0 auto !important;
        max-width: none !important;
        white-space: nowrap !important;
        color: #4a3c30 !important;
        -webkit-text-fill-color: #4a3c30 !important;
      }

      html body .app .workspace-shell-bottom-pills::-webkit-scrollbar,
      html body .app .workspace-shell-metadata::-webkit-scrollbar,
      html body .app .workspace-shell-progress-pills::-webkit-scrollbar {
        display: none !important;
      }

      /* Tajweed sheets invert the page. Counter-invert the Bismillah so the
       * visible ink is white. Plain Mushaf and stacked reading use white directly. */
      html[data-theme="dark"] body .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet.madani-page-sheet--tajweed .madani-basmala {
        color: #ffffff !important;
        -webkit-text-fill-color: #ffffff !important;
        filter: invert(1) hue-rotate(180deg) !important;
        opacity: 1 !important;
      }

      html[data-theme="dark"] body .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet:not(.madani-page-sheet--tajweed) .madani-basmala,
      html[data-theme="dark"] body .app .verse-basmala,
      html[data-theme="dark"] body .app .main:not(.mushaf-mode-active) .verse-card[data-verse-key="1:1"] .verse-arabic,
      html[data-theme="dark"] body .app .main:not(.mushaf-mode-active) .verse-card[data-verse-key="1:1"] .verse-arabic span,
      html[data-theme="dark"] body .amd-overlay .amd-basmala,
      .amd-overlay[data-theme="dark"] .amd-basmala,
      .amd-overlay[data-theme="dark"] .amd-mushaf-ayah--premium .amd-basmala {
        color: #ffffff !important;
        -webkit-text-fill-color: #ffffff !important;
        filter: none !important;
        opacity: 1 !important;
      }

      html body .amd-overlay .amd-mushaf-ayah--premium word,
      html body .amd-overlay .amd-mushaf-ayah--premium .wbw-word {
        display: inline !important;
        width: auto !important;
        margin: 0 0.14em 0 0 !important;
        padding: 0 !important;
        border: 0 !important;
        border-radius: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
      }

      html body .amd-overlay .amd-footer,
      html body .amd-overlay .amd-footer.amd-footer--sticky {
        position: static !important;
        margin: 0 0.9rem max(1.2rem, calc(0.7rem + env(safe-area-inset-bottom, 0px))) !important;
        padding: 0.15rem 0.75rem 0.85rem !important;
        border-top: 0 !important;
        border-radius: 0 0 1.15rem 1.15rem !important;
      }

      @media (max-width: 767.98px) {
        body.memorisation-page .amd-overlay.mutqin-modal-overlay {
          align-items: stretch !important;
          justify-content: flex-start !important;
          padding: 0 !important;
          overflow: hidden !important;
          block-size: 100dvh !important;
          max-block-size: 100dvh !important;
        }

        body.memorisation-page .amd-overlay.mutqin-modal-overlay > .mutqin-modal-dialog.amd-dialog,
        body.memorisation-page .amd-overlay.mutqin-modal-overlay > .amd-dialog.mutqin-modal-dialog--wide {
          width: 100% !important;
          max-width: 100% !important;
          height: 100% !important;
          min-height: 100% !important;
          max-height: none !important;
          max-block-size: none !important;
          margin: 0 !important;
          border-radius: 0 !important;
          flex: 1 1 auto !important;
        }

        body.memorisation-page .amd-overlay .amd-modal.amd-modal--premium.mutqin-modal-surface {
          height: 100% !important;
          max-height: none !important;
          max-block-size: none !important;
          min-height: 0 !important;
          border-radius: 0 !important;
        }

        html body .amd-overlay .amd-mushaf-shell--premium.amd-mushaf-shell--primary {
          border-end-start-radius: 1rem !important;
          border-end-end-radius: 1rem !important;
          border-bottom: 1px solid color-mix(in srgb, #d4c8b6 55%, transparent) !important;
        }

        html body .amd-overlay .amd-footer,
        html body .amd-overlay .amd-footer.amd-footer--sticky {
          width: auto !important;
          margin: 0 !important;
          padding: 0.85rem 1rem calc(1.15rem + env(safe-area-inset-bottom, 0px)) !important;
          border: 0 !important;
          border-top: 1px solid color-mix(in srgb, #c4a882 72%, transparent) !important;
          border-radius: 0 !important;
          background: color-mix(in srgb, #fffefb 88%, #f3eadc) !important;
          box-shadow: 0 -10px 28px rgba(28, 20, 12, 0.08) !important;
        }

        html body .amd-overlay .amd-footer .amd-record-btn--inline,
        html body .amd-overlay .amd-footer .amd-record-btn.amd-record-btn--inline,
        html body .amd-overlay .amd-footer .amd-footer-stop-btn {
          width: 100% !important;
          max-width: none !important;
          min-width: 0 !important;
          height: 3.25rem !important;
          min-height: 3.25rem !important;
        }
      }

      html body .amd-overlay .amd-record-btn--inline:hover,
      html body .amd-overlay .amd-record-btn:hover {
        transform: none !important;
        animation: none !important;
        filter: none !important;
      }

      /* AI recite modal header needs room above and below the title. */
      html body .amd-overlay .amd-modal .amd-header.amd-header--premium,
      html body .amd-overlay .amd-modal .amd-header.amd-header--compact,
      html body .amd-overlay .amd-modal .amd-header.amd-header--premium.amd-header--compact {
        padding: 1.7rem 1.55rem 1.4rem !important;
      }

      html body .amd-overlay .amd-header .amd-header-top {
        gap: 0.85rem !important;
      }

      html body .amd-overlay .amd-header .amd-range,
      html body .amd-overlay .amd-header .amd-range--premium {
        margin-top: 0.45rem !important;
      }

      @media (max-width: 767.98px) {
        html body .amd-overlay .amd-modal .amd-header.amd-header--premium,
        html body .amd-overlay .amd-modal .amd-header.amd-header--compact,
        html body .amd-overlay .amd-modal .amd-header.amd-header--premium.amd-header--compact {
          padding: 1.4rem 1.15rem 1.2rem !important;
        }

        html body .app .workspace-shell-head .workspace-shell-actions,
        html body .app .workspace-shell-head .action-buttons-group,
        html body .app .workspace-shell-head .action-buttons-group.w-100,
        html body .app .workspace-shell-head .top-card-session-cluster,
        html body .app .workspace-shell-head .top-card-session-cluster.w-100,
        html body .app .workspace-shell-head .top-card-session-actions,
        html body .app .workspace-shell-head .top-card-session-actions.w-100 {
          display: flex !important;
          flex-flow: column nowrap !important;
          align-items: stretch !important;
          width: 100% !important;
          max-width: 100% !important;
          min-width: 0 !important;
        }

        html body .app .workspace-shell-head .workspace-shell-actions .action-buttons-group.w-100,
        html body .app .workspace-shell-head .workspace-shell-actions .top-card-session-cluster.w-100,
        html body .app .workspace-shell-head .workspace-shell-actions .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair),
        html body .app .workspace-shell-head .workspace-shell-actions .top-card-session-actions:not(.has-paired-actions) {
          width: 100% !important;
          max-width: 100% !important;
          min-width: 0 !important;
        }

        html body .app .workspace-shell-head .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) {
          display: grid !important;
          grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) !important;
          width: 100% !important;
        }

        html body .app .workspace-shell-head .workspace-shell-actions .top-card-session-actions:not(.has-paired-actions) > .session-primary-action,
        html body .app .workspace-shell-head .workspace-shell-actions .top-card-session-actions:not(.has-paired-actions) > .session-primary-action[style],
        html body .app .workspace-shell-head .workspace-shell-actions .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) > .session-primary-action,
        html body .app .workspace-shell-head .workspace-shell-actions .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) > .session-primary-action[style],
        html body .app .workspace-shell-head .workspace-shell-actions .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) > .action-btn-exit {
          width: 100% !important;
          min-width: 0 !important;
          max-width: 100% !important;
          flex: 1 1 100% !important;
        }
      }

      @media (min-width: 768px) {
        html body .app .workspace-shell-head:not(.is-idle) > .workspace-shell-head-toolbar {
          display: grid !important;
          grid-template-columns: minmax(0, 1fr) max-content !important;
          align-items: center !important;
        }

        html body .app .workspace-shell-head-toolbar > .workspace-shell-copy {
          grid-column: 1 !important;
          grid-row: 1 !important;
        }

        html body .app .workspace-shell-head-toolbar > .workspace-shell-head-utility-row:not(:has(.top-card-session-actions.has-paired-actions)) {
          display: flex !important;
          grid-column: 2 !important;
          grid-row: 1 !important;
          flex-flow: row nowrap !important;
          align-items: center !important;
          justify-content: flex-end !important;
          gap: 0.45rem !important;
          width: max-content !important;
          flex: 0 0 auto !important;
        }

        html body .app .workspace-shell-head-utility-row:not(:has(.top-card-session-actions.has-paired-actions)) > .workspace-shell-actions,
        html body .app .workspace-shell-head-utility-row:not(:has(.top-card-session-actions.has-paired-actions)) .action-buttons-group,
        html body .app .workspace-shell-head-utility-row:not(:has(.top-card-session-actions.has-paired-actions)) .top-card-session-cluster,
        html body .app .workspace-shell-head-utility-row:not(:has(.top-card-session-actions.has-paired-actions)) .top-card-session-actions {
          display: flex !important;
          flex: 0 0 auto !important;
          width: max-content !important;
          max-width: none !important;
          margin: 0 !important;
        }
      }
    </style>
    <style id="mutqin-post-session-site-theme-v2">
      /* Network-first: Session Complete uses site bronze theme + clear section rhythm */
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 {
        --ps-cream: var(--bg, #f3eee6) !important;
        --ps-ink: var(--text, #1f1a17) !important;
        --ps-muted: color-mix(in srgb, var(--text, #1f1a17) 62%, transparent) !important;
        --ps-label: var(--text, #1f1a17) !important;
        --ps-accent: var(--accent) !important;
        --ps-card: color-mix(in srgb, var(--surface, #f6f7f6) 96%, #fff) !important;
        --ps-line: var(--border, rgba(78, 58, 38, 0.22)) !important;
        --ps-check-bg: color-mix(in srgb, var(--success, #2e7d64) 14%, #fff) !important;
        --ps-check-ink: var(--success, #2e7d64) !important;
        --ps-mint: var(--success, #2e7d64) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__dialog,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__dialog--lg {
        width: min(44rem, calc(100vw - 2rem)) !important;
        max-width: min(44rem, calc(100vw - 2rem)) !important;
        background: var(--ps-cream) !important;
        border: 1px solid var(--ps-line) !important;
        border-radius: 1.15rem !important;
        color: var(--ps-ink) !important;
        box-shadow: 0 1px 2px color-mix(in srgb, var(--accent) 8%, transparent), 0 18px 48px color-mix(in srgb, #14231c 12%, transparent) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__header {
        display: grid !important;
        grid-template-columns: auto minmax(0, 1fr) !important;
        gap: 0.9rem !important;
        padding: 1.35rem 1.45rem 1rem !important;
        border-bottom: 1px solid var(--ps-line) !important;
        background: transparent !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__check {
        width: 2.55rem !important;
        height: 2.55rem !important;
        border-radius: 999px !important;
        background: var(--ps-check-bg) !important;
        color: var(--ps-check-ink) !important;
        border: 1px solid color-mix(in srgb, var(--success, #2e7d64) 28%, transparent) !important;
        box-shadow: none !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__kicker {
        display: none !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__title {
        margin: 0 !important;
        font-size: clamp(1.28rem, 3vw, 1.55rem) !important;
        line-height: 1.22 !important;
        font-weight: 680 !important;
        color: var(--ps-ink) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__subtitle {
        margin: 0.4rem 0 0 !important;
        max-width: 46ch !important;
        font-size: 0.94rem !important;
        line-height: 1.5 !important;
        color: var(--ps-muted) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__body {
        display: grid !important;
        gap: 1.15rem !important;
        padding: 1.15rem 1.45rem 1.25rem !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__ai-review--guided,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .ps-rec-card,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__panel--hero {
        display: grid !important;
        gap: 0.95rem !important;
        padding: 1.05rem 1.1rem !important;
        border-radius: 1rem !important;
        border: 1px solid var(--ps-line) !important;
        background: var(--ps-card) !important;
        box-shadow: none !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__section-kicker {
        margin: 0 0 0.25rem !important;
        font-size: 0.68rem !important;
        font-weight: 650 !important;
        letter-spacing: 0.05em !important;
        text-transform: uppercase !important;
        color: color-mix(in srgb, var(--accent) 78%, var(--ps-muted)) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__section-kicker--step {
        display: flex !important;
        align-items: center !important;
        gap: 0.5rem !important;
        margin: 0 0 0.4rem !important;
        font-size: 0.82rem !important;
        font-weight: 650 !important;
        letter-spacing: 0.01em !important;
        text-transform: none !important;
        color: var(--ps-ink) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__step-num {
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        flex: 0 0 auto !important;
        width: 1.4rem !important;
        height: 1.4rem !important;
        border-radius: 999px !important;
        border: 1px solid color-mix(in srgb, var(--accent) 34%, transparent) !important;
        background: color-mix(in srgb, var(--accent) 12%, transparent) !important;
        color: var(--accent-strong, var(--accent)) !important;
        font-size: 0.74rem !important;
        font-weight: 700 !important;
        line-height: 1 !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__section-kicker--sub {
        margin: 0 0 0.3rem !important;
        font-size: 0.68rem !important;
        font-weight: 600 !important;
        letter-spacing: 0.06em !important;
        text-transform: uppercase !important;
        color: var(--ps-muted) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__support-block {
        margin-top: 0.5rem !important;
        padding-top: 0.8rem !important;
        border-top: 1px solid color-mix(in srgb, var(--ps-line) 70%, transparent) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__weak-spots-list--inline {
        display: flex !important;
        flex-wrap: wrap !important;
        gap: 0.4rem !important;
        margin: 0 !important;
        padding: 0 !important;
        list-style: none !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__weak-spots-list--inline > li {
        display: inline-flex !important;
        align-items: baseline !important;
        gap: 0.4rem !important;
        max-width: 100% !important;
        padding: 0.3rem 0.6rem !important;
        border-radius: 999px !important;
        border: 1px solid color-mix(in srgb, var(--ps-line) 85%, transparent) !important;
        background: color-mix(in srgb, #fff7f7 55%, var(--ps-card)) !important;
        font-size: 0.84rem !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__weak-spots-list--inline .post-session-simple__weak-spots-ayah {
        font-size: 0.8rem !important;
        white-space: nowrap !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__weak-spots-list--inline .post-session-simple__weak-spots-words {
        overflow: hidden !important;
        max-width: 22ch !important;
        font-size: 0.95rem !important;
        line-height: 1.4 !important;
        text-overflow: ellipsis !important;
        white-space: nowrap !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__why-block {
        margin: 0.15rem 0 0 !important;
        padding: 0 0 0 0.7rem !important;
        border-top: 0 !important;
        border-inline-start: 2px solid color-mix(in srgb, var(--accent) 30%, transparent) !important;
        font-size: 0.9rem !important;
        line-height: 1.5 !important;
        color: var(--ps-muted) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__outcome-title,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__action-label {
        margin: 0 !important;
        font-size: 1.12rem !important;
        font-weight: 650 !important;
        color: var(--ps-ink) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__scope-cards {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 0.65rem !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__scope-card {
        display: grid !important;
        gap: 0.3rem !important;
        padding: 0.85rem 0.9rem !important;
        border-radius: 0.9rem !important;
        border: 1px solid var(--ps-line) !important;
        background: color-mix(in srgb, var(--ps-card) 88%, var(--ps-cream)) !important;
        text-align: start !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__scope-card.is-selected {
        border-color: color-mix(in srgb, var(--accent) 42%, transparent) !important;
        background: color-mix(in srgb, var(--accent) 10%, #fff) !important;
        box-shadow: 0 0 0 1px color-mix(in srgb, var(--accent) 18%, transparent) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__btn--primary {
        background: linear-gradient(135deg, var(--accent), var(--accent-strong)) !important;
        border-color: color-mix(in srgb, var(--accent) 48%, transparent) !important;
        color: #fff !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__btn--secondary,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__btn--ghost {
        background: color-mix(in srgb, var(--surface) 96%, transparent) !important;
        border: 1px solid color-mix(in srgb, var(--border) 82%, transparent) !important;
        color: var(--text) !important;
      }
      @media (max-width: 720px) {
        .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__scope-cards {
          grid-template-columns: 1fr !important;
        }
        .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__actions--3 {
          grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
        }
      }

      /* Idle hero ("Your place") — network-first v117 (wins over chunk CSS) */
      html body .app .workspace-shell-idle--fresh .workspace-shell-idle-watermark {
        display: none !important;
      }
      html body .app .workspace-shell-idle-actions--fresh {
        flex-direction: column !important;
        align-items: stretch !important;
        gap: 0.75rem !important;
        width: 100% !important;
      }
      html body .app .workspace-shell-idle-actions--fresh .workspace-shell-idle-quickstart {
        width: 100% !important;
        max-width: none !important;
      }
      html body .app .workspace-shell-idle-actions--fresh .workspace-shell-idle-links {
        width: 100% !important;
        justify-content: flex-start !important;
      }
      html body .app .workspace-shell.is-idle-card {
        width: min(calc(100% - 2 * clamp(0.65rem, 2vw, 1rem)), 880px) !important;
        max-width: 880px !important;
        margin-inline: auto !important;
        padding: clamp(0.9rem, 1.8vw, 1.15rem) clamp(1rem, 2vw, 1.25rem) !important;
        border-radius: 20px !important;
        border: 1px solid color-mix(in srgb, var(--accent) 14%, var(--border)) !important;
        background: linear-gradient(
          165deg,
          color-mix(in srgb, var(--accent-light, var(--surface)) 22%, var(--workspace-card-surface, var(--surface))) 0%,
          var(--workspace-card-surface, var(--surface)) 42%,
          color-mix(in srgb, var(--surface) 98%, var(--accent-light, transparent) 2%) 100%
        ) !important;
        box-shadow:
          0 1px 0 color-mix(in srgb, white 50%, transparent) inset,
          0 1px 2px color-mix(in srgb, var(--text) 4%, transparent),
          0 10px 28px color-mix(in srgb, var(--accent) 6%, transparent) !important;
        overflow: visible !important;
      }
      html body .app .workspace-shell-head.is-idle {
        display: block !important;
        padding-block: 0 !important;
      }
      html body .app .workspace-shell-idle-inner {
        display: flex !important;
        flex-wrap: nowrap !important;
        align-items: center !important;
        justify-content: space-between !important;
        gap: clamp(0.85rem, 2vw, 1.35rem) !important;
        width: 100% !important;
        min-width: 0 !important;
      }
      html body .app .workspace-shell-idle-main {
        display: grid !important;
        flex: 1 1 auto !important;
        min-width: 0 !important;
        max-width: min(36rem, 100%) !important;
        gap: 0.85rem !important;
      }
      html body .app .workspace-shell-idle--fresh .workspace-shell-idle-main {
        max-width: 100% !important;
      }
      html body .app .workspace-shell-idle-aside {
        display: flex !important;
        flex-direction: column !important;
        align-items: center !important;
        flex: 0 0 auto !important;
        margin-inline-start: auto !important;
        gap: 0.35rem !important;
        padding-inline-start: clamp(0.85rem, 2vw, 1.15rem) !important;
        border-inline-start: 1px solid color-mix(in srgb, var(--border) 72%, transparent) !important;
      }
      html body .app .workspace-shell-idle-aside-cta {
        display: block !important;
        width: 100% !important;
        min-width: 8.5rem !important;
      }
      html body .app .workspace-shell-idle-actions__start--inline {
        display: none !important;
      }
      html body .app .workspace-shell-idle-quickstart {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 0.65rem !important;
        width: min(100%, 32rem) !important;
      }
      html body .app .workspace-shell-idle-choice {
        display: grid !important;
        grid-template-columns: auto minmax(0, 1fr) auto !important;
        align-items: center !important;
        gap: 0.65rem !important;
        padding: 0.78rem 0.85rem !important;
        border-radius: 14px !important;
        border: 1px solid color-mix(in srgb, var(--border) 86%, transparent) !important;
        background: color-mix(in srgb, var(--surface) 98%, transparent) !important;
        text-align: start !important;
      }
      html body .app .workspace-shell-idle-choice--primary {
        border-color: color-mix(in srgb, var(--accent) 26%, var(--border)) !important;
        background: linear-gradient(
          180deg,
          color-mix(in srgb, var(--accent-light, var(--surface)) 38%, var(--surface)),
          color-mix(in srgb, var(--surface) 98%, transparent)
        ) !important;
      }
      html body .app .workspace-shell-idle-choice__icon {
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        width: 2rem !important;
        height: 2rem !important;
        border-radius: 10px !important;
        background: color-mix(in srgb, var(--accent-light, var(--surface)) 40%, transparent) !important;
        color: var(--accent-strong) !important;
        flex-shrink: 0 !important;
      }
      html body .app .workspace-shell-idle-choice__body strong {
        display: block !important;
        font-size: 0.875rem !important;
        font-weight: 650 !important;
        line-height: 1.25 !important;
        color: var(--text) !important;
      }
      html body .app .workspace-shell-idle-choice__body span {
        display: block !important;
        font-size: 0.75rem !important;
        line-height: 1.35 !important;
        color: var(--text-muted) !important;
      }
      html body .app .workspace-shell-idle-ring {
        width: 4.25rem !important;
        height: 4.25rem !important;
      }
      html body .app .workspace-shell-idle-watermark {
        display: block !important;
        opacity: 0.07 !important;
      }
      @media (max-width: 767.98px) {
        html body .app .workspace-shell.is-idle-card {
          width: 100% !important;
          max-width: 100% !important;
          margin-inline: 0 !important;
          padding: 0.85rem 0.95rem !important;
        }
        html body .app .workspace-shell-idle--fresh .workspace-shell-idle-inner {
          flex-direction: column !important;
          align-items: stretch !important;
        }
        html body .app .workspace-shell-idle--continuing .workspace-shell-idle-inner {
          flex-direction: column !important;
          align-items: stretch !important;
          gap: 0.75rem !important;
        }
        html body .app .workspace-shell-idle--continuing .workspace-shell-idle-main {
          display: contents !important;
        }
        html body .app .workspace-shell-idle--continuing .workspace-shell-copy {
          order: 1 !important;
          width: 100% !important;
        }
        html body .app .workspace-shell-idle--continuing .workspace-shell-idle-aside {
          order: 2 !important;
          align-self: stretch !important;
          flex-direction: row !important;
          align-items: center !important;
          justify-content: flex-start !important;
          gap: 0.75rem !important;
          width: 100% !important;
          margin: 0 !important;
          padding: 0.68rem 0.78rem !important;
          border-radius: 14px !important;
          border: 1px solid color-mix(in srgb, var(--border) 80%, transparent) !important;
          background: color-mix(in srgb, var(--surface) 94%, var(--accent-light, transparent) 6%) !important;
        }
        html body .app .workspace-shell-idle--continuing .workspace-shell-idle-aside-meta {
          align-items: flex-start !important;
          flex: 1 1 auto !important;
          min-width: 0 !important;
        }
        html body .app .workspace-shell-idle--continuing .workspace-shell-idle-ring__label {
          max-width: none !important;
          text-align: start !important;
        }
        html body .app .workspace-shell-idle--continuing .workspace-shell-idle-actions {
          order: 3 !important;
          width: 100% !important;
        }
        html body .app .workspace-shell-idle-links--toolbar {
          display: grid !important;
          grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
          gap: 0 !important;
          width: 100% !important;
          border: 1px solid color-mix(in srgb, var(--border) 78%, transparent) !important;
          border-radius: 12px !important;
          overflow: hidden !important;
          background: color-mix(in srgb, var(--surface) 96%, transparent) !important;
        }
        html body .app .workspace-shell-idle-links--toolbar .workspace-shell-text-link-sep {
          display: none !important;
        }
        html body .app .workspace-shell-idle-links--toolbar .workspace-shell-text-link {
          display: inline-flex !important;
          align-items: center !important;
          justify-content: center !important;
          gap: 0.35rem !important;
          width: 100% !important;
          min-height: 2.5rem !important;
          padding: 0.55rem 0.65rem !important;
          border: none !important;
          border-radius: 0 !important;
          background: transparent !important;
        }
        html body .app .workspace-shell-idle-links--toolbar .workspace-shell-text-link-sep + .workspace-shell-text-link {
          border-inline-start: 1px solid color-mix(in srgb, var(--border) 78%, transparent) !important;
        }
        html body .app .workspace-shell-idle-aside {
          padding-inline-start: 0 !important;
          border-inline-start: 0 !important;
        }
        html body .app .workspace-shell-idle-aside-cta {
          display: none !important;
        }
        html body .app .workspace-shell-idle-actions__start--inline {
          display: block !important;
          width: 100% !important;
        }
        html body .app .workspace-shell-idle-actions__start--inline .session-idle-action {
          width: 100% !important;
          justify-content: center !important;
        }
        html body .app .workspace-shell-idle-quickstart {
          grid-template-columns: 1fr !important;
          width: 100% !important;
        }
        html body .app .workspace-shell-idle-watermark {
          display: none !important;
        }
        html body .app .workspace-shell-idle-ring {
          width: 3.75rem !important;
          height: 3.75rem !important;
        }
      }
      @media (min-width: 480px) and (max-width: 767.98px) {
        html body .app .workspace-shell-idle--fresh .workspace-shell-idle-quickstart {
          grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        }
      }
    </style>
    <style id="mutqin-practice-modal-premium-v1">
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 * {
        font-family: Amiri, Georgia, "Times New Roman", serif !important;
        letter-spacing: 0 !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 {
        --pm-ink: #2d2118;
        --pm-muted: #76695d;
        --pm-paper: #fbf4e8;
        --pm-panel: #fffaf1;
        --pm-line: rgba(92, 70, 47, 0.18);
        --pm-line-strong: rgba(92, 70, 47, 0.3);
        --pm-green: #1f7a4d;
        --pm-gold: #b9812d;
      }
      [data-theme="dark"] .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2[data-theme="dark"] {
        --pm-ink: #f7eadb;
        --pm-muted: rgba(247, 234, 219, 0.74);
        --pm-paper: #1f1a17;
        --pm-panel: #29231f;
        --pm-line: rgba(247, 234, 219, 0.14);
        --pm-line-strong: rgba(247, 234, 219, 0.24);
        --pm-green: #6ee7b7;
        --pm-gold: #f2bd6b;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__dialog,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__dialog--lg {
        width: min(58rem, calc(100vw - 2rem)) !important;
        max-width: min(58rem, calc(100vw - 2rem)) !important;
        max-height: min(91vh, 68rem) !important;
        border: 1px solid var(--pm-line-strong) !important;
        border-radius: 22px !important;
        background: linear-gradient(180deg, var(--pm-panel), var(--pm-paper)) !important;
        color: var(--pm-ink) !important;
        box-shadow: 0 30px 80px rgba(35, 28, 21, 0.22) !important;
        overflow: hidden !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__header {
        padding: clamp(1rem, 2.4vw, 1.45rem) clamp(1.1rem, 3vw, 1.8rem) !important;
        border-bottom: 1px solid var(--pm-line) !important;
        background: color-mix(in srgb, var(--pm-panel) 78%, transparent) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__check {
        width: 3rem !important;
        height: 3rem !important;
        background: color-mix(in srgb, var(--pm-green) 10%, transparent) !important;
        border-color: color-mix(in srgb, var(--pm-green) 30%, transparent) !important;
        color: var(--pm-green) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__title {
        font-size: clamp(2rem, 4vw, 3rem) !important;
        font-weight: 700 !important;
        line-height: 1.02 !important;
        color: var(--pm-ink) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__subtitle {
        font-size: clamp(1.05rem, 2.2vw, 1.35rem) !important;
        line-height: 1.35 !important;
        color: var(--pm-muted) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__body {
        gap: 0.82rem !important;
        padding: clamp(0.85rem, 2vw, 1.25rem) clamp(1.05rem, 2.8vw, 1.8rem) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__ai-review--guided,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .ps-rec-card,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__panel--hero {
        gap: 0.78rem !important;
        padding: clamp(0.9rem, 2vw, 1.2rem) !important;
        border: 1px solid var(--pm-line) !important;
        border-radius: 18px !important;
        background: color-mix(in srgb, var(--pm-panel) 90%, transparent) !important;
        box-shadow: none !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__outcome-title,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__kicker-title,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__why-heading,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__scope-card-label {
        font-size: clamp(1.35rem, 2.6vw, 2rem) !important;
        line-height: 1.12 !important;
        font-weight: 700 !important;
        color: var(--pm-ink) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__outcome-summary,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__next-lead,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__why-body,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__weak-spots-lead,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__scope-card-benefit,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__scope-card-meta {
        font-size: clamp(1rem, 1.8vw, 1.2rem) !important;
        line-height: 1.48 !important;
        color: var(--pm-muted) !important;
      }
      .post-session-simple.workspace-recite-result[data-theme="dark"] .post-session-simple__subtitle,
      .post-session-simple.workspace-recite-result[data-theme="dark"] .post-session-simple__outcome-summary,
      .post-session-simple.workspace-recite-result[data-theme="dark"] .post-session-simple__next-line,
      .post-session-simple.workspace-recite-result[data-theme="dark"] .post-session-simple__weak-spots-lead {
        color: rgba(247, 234, 219, 0.9) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__step-num,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__next-meta-icon,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__success-step-num,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__why-heading .bi {
        width: 2.05rem !important;
        height: 2.05rem !important;
        min-width: 2.05rem !important;
        min-height: 2.05rem !important;
        border: 1px solid color-mix(in srgb, var(--pm-gold) 24%, transparent) !important;
        background: color-mix(in srgb, var(--pm-gold) 9%, transparent) !important;
        color: var(--pm-gold) !important;
        font-size: 1rem !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__outcome-tools {
        gap: 0.55rem !important;
        margin: 0.85rem 0 0 !important;
        padding: 0.8rem 0 0 !important;
        border-top: 1px solid var(--pm-line) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__outcome-chip {
        padding: 0 !important;
        border: 0 !important;
        background: transparent !important;
        box-shadow: none !important;
        color: var(--pm-muted) !important;
        font-size: 1rem !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__support-block {
        margin-top: 0.85rem !important;
        padding-top: 0.85rem !important;
        border-top: 1px solid var(--pm-line) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__quran-focus,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__next-meta-row,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__why--plan,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__success-flow,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__scope-card {
        border: 1px solid var(--pm-line) !important;
        border-radius: 16px !important;
        background: color-mix(in srgb, var(--pm-panel) 76%, transparent) !important;
        box-shadow: none !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__quran-focus {
        padding: 0.78rem 0.95rem !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__quran-focus-text {
        display: block !important;
        flex-wrap: unset !important;
        font-size: clamp(1.6rem, 3vw, 2.15rem) !important;
        line-height: 1.8 !important;
        unicode-bidi: plaintext;
        font-family: "Noto Naskh Arabic", "Geeza Pro", "Arial", sans-serif;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__scope-card {
        padding: 0.92rem 1rem !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__footer {
        padding: 0.8rem clamp(1rem, 2.6vw, 1.85rem) !important;
        border-top: 1px solid var(--pm-line) !important;
        background: color-mix(in srgb, var(--pm-panel) 82%, transparent) !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__btn {
        min-height: 3.1rem !important;
        border-radius: 14px !important;
        font-size: clamp(1rem, 1.8vw, 1.2rem) !important;
        font-weight: 700 !important;
        box-shadow: none !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__btn--primary,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__btn--success {
        background: var(--pm-green) !important;
        border-color: var(--pm-green) !important;
        color: #fffaf1 !important;
      }
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__btn--secondary,
      .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__btn--ghost {
        background: transparent !important;
        border-color: var(--pm-line-strong) !important;
        color: var(--pm-ink) !important;
      }
      @media (max-width: 760px) {
        .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__dialog,
        .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__dialog--lg {
          width: calc(100vw - 0.75rem) !important;
          max-width: calc(100vw - 0.75rem) !important;
          max-height: calc(100dvh - 0.75rem) !important;
        }
        .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__scope-cards,
        .post-session-simple.post-session-simple--premium.post-session-simple--calm-v2 .post-session-simple__actions--3 {
          grid-template-columns: 1fr !important;
        }
      }
    </style>
    <style id="mutqin-recite-results-v3">
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh.post-session-simple--premium.post-session-simple--calm-v2,
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh.post-session-simple--premium.post-session-simple--calm-v2 *:not([lang="ar"]):not(.post-session-simple__quran-token-text):not(.wrr-weak__word) {
        font-family: var(--font-ui) !important;
        letter-spacing: -0.011em !important;
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .post-session-simple__dialog,
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .post-session-simple__dialog--lg {
        width: min(44rem, calc(100vw - 2rem)) !important;
        max-width: min(44rem, calc(100vw - 2rem)) !important;
        max-height: min(88dvh, 52rem) !important;
        border-radius: 22px !important;
        background: radial-gradient(80% 40% at 100% 0%, rgba(184, 146, 63, 0.14), transparent 55%), linear-gradient(180deg, #fffdf8 0%, #f6f0e6 100%) !important;
        color: #241c16 !important;
        box-shadow: 0 24px 70px rgba(36, 28, 22, 0.18) !important;
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .post-session-simple__title {
        font-size: 1.2rem !important;
        font-weight: 650 !important;
        line-height: 1.25 !important;
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .post-session-simple__subtitle,
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .post-session-simple__outcome-summary {
        font-size: 0.92rem !important;
        line-height: 1.5 !important;
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .post-session-simple__outcome-title {
        font-size: 1.45rem !important;
        line-height: 1.2 !important;
        font-weight: 650 !important;
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .wrr-hero__layout {
        display: flex !important;
        align-items: center !important;
        justify-content: space-between !important;
        gap: 1rem !important;
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .wrr-score {
        width: 4.75rem;
        height: 4.75rem;
        display: grid;
        place-items: center;
        border-radius: 50%;
        background: radial-gradient(circle at center, #fffdf8 58%, transparent 59%), conic-gradient(#16382f calc(var(--wrr-ring-p, 0) * 1%), rgba(36, 28, 22, 0.1) 0);
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .wrr-score strong {
        font-size: 0.95rem !important;
        font-weight: 700 !important;
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .post-session-simple__outcome-tools {
        display: grid !important;
        grid-template-columns: repeat(auto-fit, minmax(7.5rem, 1fr)) !important;
        gap: 0.5rem !important;
        margin: 0.75rem 0 0 !important;
        padding: 0 !important;
        border: 0 !important;
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .post-session-simple__outcome-chip {
        display: flex !important;
        flex-direction: column !important;
        align-items: flex-start !important;
        padding: 0.7rem 0.8rem !important;
        border-radius: 14px !important;
        border: 1px solid rgba(78, 58, 38, 0.14) !important;
        background: rgba(255, 253, 248, 0.86) !important;
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .wrr-weak {
        display: grid;
        gap: 0.85rem;
        padding: 1rem;
        border-radius: 18px;
        border: 1px solid rgba(78, 58, 38, 0.14);
        background: rgba(255, 253, 248, 0.72);
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .wrr-weak__kicker {
        margin: 0;
        font-size: 0.72rem !important;
        font-weight: 700 !important;
        letter-spacing: 0.12em !important;
        text-transform: uppercase;
        color: #6b6560 !important;
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .wrr-weak__lead {
        margin: 0.25rem 0 0;
        font-size: 0.9rem !important;
        color: #5c534c !important;
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .wrr-weak__list {
        display: grid;
        gap: 0.7rem;
        margin: 0;
        padding: 0;
        list-style: none;
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .wrr-weak__card {
        display: grid;
        gap: 0.65rem;
        padding: 0.85rem 0.9rem 0.95rem;
        border-radius: 16px;
        border: 1px solid rgba(78, 58, 38, 0.12);
        background: #fff;
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .wrr-weak__meta {
        display: flex;
        align-items: center;
        gap: 0.55rem;
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .wrr-weak__index {
        display: grid;
        place-items: center;
        width: 1.7rem;
        height: 1.7rem;
        border-radius: 999px;
        background: #f3eee6;
        color: #6b5344;
        font-size: 0.68rem !important;
        font-weight: 700 !important;
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .wrr-weak__verse {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.35rem 0.55rem;
        margin: 0;
        padding: 0.85rem 0.95rem;
        border-radius: 12px;
        background: #fbf6ee;
        direction: rtl;
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .wrr-weak__word {
        font-family: "Noto Naskh Arabic", "Amiri", "Geeza Pro", serif !important;
        font-size: 1.45rem !important;
        line-height: 1.8 !important;
        letter-spacing: 0 !important;
        color: #9f1239;
        text-decoration: underline;
        text-underline-offset: 0.16em;
        text-decoration-color: rgba(225, 29, 72, 0.45);
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .post-session-simple__btn {
        min-height: 2.6rem !important;
        border-radius: 12px !important;
        font-size: 0.92rem !important;
      }
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .post-session-simple__quran-focus-text,
      html body .post-session-simple.workspace-recite-result.workspace-recite-result--refresh .post-session-simple__quran-token-text {
        font-family: "Noto Naskh Arabic", "Amiri", "Geeza Pro", serif !important;
      }
    </style>
    <script>
      // Re-assert colour/hotfix lock after Vue injects chunk CSS (beats stale cached chunks).
      (function () {
        function pin() {
          ['mutqin-button-colour-semantics', 'mutqin-memorisation-hotfix-v131', 'mutqin-memorisation-hotfix-v117', 'mutqin-memorisation-hotfix-v116', 'mutqin-memorisation-hotfix-v115', 'mutqin-memorisation-hotfix-v167', 'mutqin-memorisation-hotfix-v168', 'mutqin-post-session-site-theme-v2', 'mutqin-practice-modal-premium-v1', 'mutqin-ui-lock-v180', 'mutqin-ui-lock-v181', 'mutqin-memorisation-hotfix-v231', 'mutqin-memorisation-hotfix-v232', 'mutqin-memorisation-session-chrome-final', 'mutqin-recite-results-v3'].forEach(function (id) {
            var el = document.getElementById(id);
            if (el && el.parentNode) el.parentNode.appendChild(el);
          });
        }
        window.addEventListener('load', function () {
          pin();
          setTimeout(pin, 0);
          setTimeout(pin, 500);
          setTimeout(pin, 2000);
          setTimeout(pin, 5000);
        });
        if (window.MutationObserver) {
          var pinning = false;
          var observer = new MutationObserver(function () {
            if (pinning) return;
            var lock = document.getElementById('mutqin-memorisation-session-chrome-final')
              || document.getElementById('mutqin-memorisation-hotfix-v232')
              || document.getElementById('mutqin-memorisation-hotfix-v231')
              || document.getElementById('mutqin-ui-lock-v181')
              || document.getElementById('mutqin-ui-lock-v180');
            if (!lock || lock === document.body.lastElementChild) return;
            pinning = true;
            pin();
            pinning = false;
          });
          observer.observe(document.documentElement, { childList: true, subtree: true });
        }
      })();
    </script>
    <script id="mutqin-strip-quran-circles">
      /**
       * Network-first DOM scrubber — survives stale memorisation.*.js chunks.
       * UthmanicHafs paints U+06DF as a solid disc + dashed ring (plain + tajweed).
       */
      (function () {
        var CIRCLE_RE = /[\u06DF\u06E0\u06E3\u06DD\u06DE\u06E9\u25CC]/g;
        var ROOT_SEL = [
          '.verse-arabic',
          '.mushaf-ayah-text',
          '.amd-mushaf-stream',
          '.self-check-modal-ayah',
          '.memorisation-checker-ayah',
          '.session-evaluation-ayah',
          '.recitation-review-ayah',
          '.verses-grid',
          '.quiz-prompt'
        ].join(',');
        var locking = false;
        var scheduled = false;

        function scrubRoot(root) {
          if (!root || root.nodeType !== 1) return;
          var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null);
          var node;
          while ((node = walker.nextNode())) {
            var value = node.nodeValue;
            if (!value || value.search(CIRCLE_RE) === -1) continue;
            CIRCLE_RE.lastIndex = 0;
            node.nodeValue = value.replace(CIRCLE_RE, '');
          }
        }

        function scrubAll() {
          if (locking || !document.body) return;
          locking = true;
          try {
            document.querySelectorAll(ROOT_SEL).forEach(scrubRoot);
          } finally {
            locking = false;
          }
        }

        function scheduleScrub() {
          if (scheduled) return;
          scheduled = true;
          requestAnimationFrame(function () {
            scheduled = false;
            scrubAll();
          });
        }

        function start() {
          scrubAll();
          if (!window.MutationObserver || !document.body) return;
          var obs = new MutationObserver(scheduleScrub);
          obs.observe(document.body, {
            childList: true,
            subtree: true,
            characterData: true
          });
          window.__mutqinStripQuranCircles = scrubAll;
          document.documentElement.dataset.mutqinCircleScrub = 'v109';
        }

        if (document.readyState === 'loading') {
          document.addEventListener('DOMContentLoaded', start);
        } else {
          start();
        }
        window.addEventListener('load', function () {
          scrubAll();
          setTimeout(scrubAll, 300);
          setTimeout(scrubAll, 1200);
          setTimeout(scrubAll, 3000);
          setTimeout(scrubAll, 6000);
        });
      })();
    </script>
    <script id="mutqin-session-only-mushaf-scrub">
      /**
       * Network-first: delete mushaf words outside the active session range.
       * Survives stale memorisation.js that still paints neighbouring-page ayahs
       * (e.g. Al-Alaq 13–15 before Bayyinah on page 598).
       *
       * Session is resolved from:
       *  1) documentElement / .main data-session-* attrs
       *  2) metadata pills ("Ayahs 1-6")
       *  3) majority chapter among in-range verse keys
       *
       * Chapter is preferred, but ayah-range alone is enough to drop markers
       * like ١٣–١٥ when the session is 1–6.
       */
      (function () {
        var scheduled = false;
        var locking = false;
        var EASTERN = {'٠':0,'١':1,'٢':2,'٣':3,'٤':4,'٥':5,'٦':6,'٧':7,'٨':8,'٩':9};

        function parseKey(verseKey) {
          var parts = String(verseKey || '').split(':');
          return {
            chapter: Number(parts[0]) || 0,
            ayah: Number(parts[1]) || 0
          };
        }

        function easternToNumber(text) {
          var raw = String(text || '').replace(/[^\u0660-\u0669]/g, '');
          if (!raw) return 0;
          var n = 0;
          for (var i = 0; i < raw.length; i += 1) {
            var d = EASTERN[raw.charAt(i)];
            if (d == null) return 0;
            n = (n * 10) + d;
          }
          return n;
        }

        function readSessionAttrs(el) {
          if (!el || !el.getAttribute) {
            return { chapter: 0, start: 0, end: 0 };
          }
          return {
            chapter: Number(el.getAttribute('data-session-chapter') || el.dataset && el.dataset.sessionChapter || 0) || 0,
            start: Number(el.getAttribute('data-session-start') || el.dataset && el.dataset.sessionStart || 0) || 0,
            end: Number(el.getAttribute('data-session-end') || el.dataset && el.dataset.sessionEnd || 0) || 0
          };
        }

        function resolveSession(root) {
          var fromHtml = readSessionAttrs(document.documentElement);
          var fromRoot = readSessionAttrs(root);
          var chapter = fromRoot.chapter || fromHtml.chapter || 0;
          var start = fromRoot.start || fromHtml.start || 0;
          var end = fromRoot.end || fromHtml.end || 0;

          if (!(chapter > 0)) {
            document.querySelectorAll('[data-session-chapter]').forEach(function (el) {
              var value = Number(el.getAttribute('data-session-chapter') || 0);
              if (value > 0) chapter = value;
            });
          }

          if (!(start > 0 && end >= start)) {
            document.querySelectorAll('.workspace-shell-metadata-pill, .workspace-shell-metadata, .session-meta, [data-ayah-range]').forEach(function (pill) {
              var text = String(pill.getAttribute('data-ayah-range') || pill.textContent || '');
              if (!/ayah|ayat|آية|آيات|range|\d+\s*[-–—]\s*\d+/i.test(text)) return;
              var m = text.match(/(\d+)\s*[-–—]\s*(\d+)/);
              if (!m) return;
              start = Number(m[1]) || start;
              end = Number(m[2]) || end;
            });
          }

          if (!(chapter > 0) && start > 0 && end >= start) {
            var counts = {};
            (root || document).querySelectorAll('.madani-word[data-verse-key]').forEach(function (el) {
              var parsed = parseKey(el.getAttribute('data-verse-key'));
              if (!parsed.chapter || parsed.ayah < start || parsed.ayah > end) return;
              counts[parsed.chapter] = (counts[parsed.chapter] || 0) + 1;
            });
            var best = 0;
            var bestCount = 0;
            Object.keys(counts).forEach(function (key) {
              if (counts[key] > bestCount) {
                best = Number(key);
                bestCount = counts[key];
              }
            });
            chapter = best;
          }

          return { chapter: chapter, start: start, end: end };
        }

        function shouldDrop(chapter, ayah, session) {
          if (!(session.start > 0 && session.end >= session.start)) return false;
          // Chapter is mandatory when present on the word — never keep another
          // surah's ayah just because its number falls inside the session range
          // (e.g. Bayyinah 6–7 on an Adiyat 1–11 page).
          if (session.chapter > 0 && chapter > 0 && chapter !== session.chapter) return true;
          if (session.chapter > 0 && chapter > 0 && ayah > 0) {
            return !(chapter === session.chapter && ayah >= session.start && ayah <= session.end);
          }
          // No chapter on the word: only drop clearly out-of-range end markers.
          if (ayah > 0 && (ayah < session.start || ayah > session.end)) return true;
          // With a known session chapter but unknown word chapter, drop unless
          // marked as a session word by the current app build.
          if (session.chapter > 0 && !chapter && ayah > 0) return true;
          return false;
        }

        function removeEl(el) {
          if (!el || !el.parentNode) return;
          try { el.parentNode.removeChild(el); } catch (e) {}
        }

        function scrub() {
          if (locking || !document.body) return;
          var root = document.querySelector('.main.mushaf-mode-active, .main.mushaf-mode-active')
            || document.querySelector('.madani-page-sheet, .mushaf-page--madani');
          if (!root) return;
          var session = resolveSession(root);
          // Chapter is required. Range-only incorrectly keeps prior-surah ayahs
          // whose numbers sit inside the session window (Bayyinah 6–7 on Adiyat 1–11).
          if (!(session.chapter > 0 && session.start > 0 && session.end >= session.start)) return;

          locking = true;
          try {
            var words = root.querySelectorAll('.madani-word');
            words.forEach(function (el) {
              var key = el.getAttribute('data-verse-key');
              var chapter = 0;
              var ayah = 0;
              if (key) {
                var parsed = parseKey(key);
                chapter = parsed.chapter;
                ayah = parsed.ayah;
              } else if (el.classList.contains('madani-word--end')) {
                ayah = easternToNumber(el.textContent || '');
              }

              if (shouldDrop(chapter, ayah, session)) {
                removeEl(el);
              }
            });

            root.querySelectorAll('.madani-line--ayah, .madani-line--basmala-ayah__line--ayah, .madani-line').forEach(function (line) {
              if (line.classList.contains('madani-line--basmala') || line.classList.contains('madani-line--surah_name')) return;
              var remaining = line.querySelectorAll('.madani-word');
              if (!remaining.length && (line.classList.contains('madani-line--ayah') || line.classList.contains('madani-line--basmala-ayah') || line.classList.contains('madani-line--glyphs'))) {
                removeEl(line);
              }
            });
          } finally {
            locking = false;
          }
        }

        function schedule() {
          if (scheduled) return;
          scheduled = true;
          requestAnimationFrame(function () {
            scheduled = false;
            scrub();
          });
        }

        function start() {
          scrub();
          if (!window.MutationObserver || !document.body) return;
          var obs = new MutationObserver(schedule);
          obs.observe(document.body, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: [
              'data-verse-key',
              'data-session-chapter',
              'data-session-start',
              'data-session-end',
              'class'
            ]
          });
          window.__mutqinSessionOnlyMushafScrub = scrub;
          document.documentElement.dataset.mutqinSessionOnlyMushaf = 'v4';
        }

        if (document.readyState === 'loading') {
          document.addEventListener('DOMContentLoaded', start);
        } else {
          start();
        }
        window.addEventListener('load', function () {
          scrub();
          setTimeout(scrub, 200);
          setTimeout(scrub, 800);
          setTimeout(scrub, 2000);
          setTimeout(scrub, 5000);
        });
      })();
    </script>
    @endif
    <style>
        /* Profile / marketing shell layout tokens — chroma lives in resources/sass/app.scss only. */
        :root {
            --nav-h: 64px;
            --shell-max: 1400px;
            --profile-max: 1080px;
            --gutter: clamp(14px, 3.6vw, 32px);
            --gutter-tight: clamp(12px, 3vw, 24px);
            --radius: clamp(12px, 1.4vw, 16px);
            --tap: 44px;
            --nav-icon: 40px;
            --text-base: clamp(14px, 0.95vw + 10px, 16px);
            --text-sm: clamp(12px, 0.65vw + 9px, 14px);
            --surface-elevated: var(--surface-strong);
            --surface-2: color-mix(in srgb, var(--surface-soft) 68%, var(--surface-strong));
            --text-subtle: color-mix(in srgb, var(--text-muted) 82%, var(--text));
            --field-bg: color-mix(in srgb, var(--surface-strong) 92%, var(--bg));
            --field-bg-strong: var(--surface-strong);
            --text-on-accent: #ffffff;
            --text-on-accent-muted: rgba(255, 255, 255, 0.82);
            --overlay: rgba(16, 36, 31, 0.4);
            --success-bg: rgba(45, 106, 79, 0.11);
            --success-text: var(--success, #2d6a4f);
            --danger-bg: rgba(181, 80, 65, 0.1);
            --danger-text: var(--danger-strong, #9a4336);
            --warning-bg: rgba(154, 98, 7, 0.14);
            --warning-text: var(--warning-strong, #7a4d05);
        }

        html[data-theme="dark"],
        [data-theme="dark"] {
            --surface-elevated: var(--surface-strong);
            --surface-2: color-mix(in srgb, var(--surface-soft) 58%, var(--surface-strong));
            --text-subtle: rgba(255, 255, 255, 0.72);
            --field-bg: color-mix(in srgb, var(--surface-strong) 88%, var(--bg));
            --field-bg-strong: var(--surface-strong);
            --btn-bg: #e7f2ec;
            --btn-ink: #10211c;
            --text-on-accent: #10211c;
            --text-on-accent-muted: rgba(16, 36, 31, 0.72);
            --overlay: rgba(8, 18, 16, 0.62);
            --success-bg: rgba(106, 171, 136, 0.18);
            --success-text: var(--success, #6aab88);
            --danger-bg: rgba(224, 138, 124, 0.18);
            --danger-text: var(--danger-strong, #f0a090);
            --warning-bg: rgba(224, 179, 90, 0.18);
            --warning-text: var(--warning-strong, #f0c56e);
        }

        html[data-theme="sepia"],
        [data-theme="sepia"] {
            --surface-elevated: var(--surface-strong);
            --field-bg: color-mix(in srgb, var(--surface-strong) 95%, var(--bg));
            --field-bg-strong: var(--surface-strong);
            --text-on-accent: #ffffff;
            --text-on-accent-muted: rgba(255, 255, 255, 0.82);
            --overlay: rgba(16, 36, 31, 0.34);
            --success-bg: rgba(45, 106, 79, 0.12);
            --success-text: var(--success, #2d6a4f);
            --danger-bg: rgba(181, 80, 65, 0.12);
            --danger-text: var(--danger-strong, #9a4336);
            --warning-bg: rgba(154, 98, 7, 0.12);
            --warning-text: var(--warning-strong, #7a4d05);
        }

        html[data-theme="light"],
        [data-theme="light"] {
            --surface-elevated: var(--surface-strong);
            --field-bg: color-mix(in srgb, var(--surface-strong) 92%, var(--bg));
            --field-bg-strong: var(--surface-strong);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: var(--font-ui);
            background: var(--bg);
            color: var(--text);
            transition: background 0.3s ease, color 0.3s ease;
            font-size: var(--text-base);
            text-rendering: geometricPrecision;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        body,
        .form-control,
        .form-select,
        .form-check-input,
        .accordion-button,
        .dropdown-menu,
        .offcanvas,
        .offcanvas-header,
        .offcanvas-body,
        .modal-content,
        .table,
        .card,
        .alert {
            color: var(--text);
        }

        a {
            color: inherit;
        }

        .form-control,
        .form-select,
        textarea.form-control,
        input.form-control {
            background: var(--field-bg);
            border-color: color-mix(in srgb, var(--border) 92%, transparent);
            color: var(--text);
        }

        .form-control::placeholder,
        .form-select::placeholder,
        textarea.form-control::placeholder,
        input.form-control::placeholder {
            color: color-mix(in srgb, var(--text-muted) 86%, transparent);
        }

        .form-control:focus,
        .form-select:focus,
        .form-check-input:focus {
            background: var(--field-bg-strong);
            border-color: color-mix(in srgb, var(--accent) 58%, var(--border));
            color: var(--text);
            box-shadow: none !important;
        }

        .form-check-input {
            background-color: var(--field-bg);
            border-color: color-mix(in srgb, var(--border) 90%, transparent);
        }

        .form-check-input:checked {
            background-color: var(--accent);
            border-color: var(--accent);
        }

        .btn-close {
            filter: none;
        }

        html[data-theme="dark"] .btn-close,
        [data-theme="dark"] .btn-close {
            --bs-btn-close-filter: invert(1) grayscale(100%) brightness(200%);
            filter: invert(1) grayscale(100%) brightness(200%);
            opacity: 0.85;
        }

        /* Keep the mobile menu X visible on the solid-black drawer */
        html[data-theme="dark"] #primaryNavbar .btn-close,
        [data-theme="dark"] #primaryNavbar .btn-close {
            width: 1.25rem;
            height: 1.25rem;
            padding: 0.65rem;
            box-sizing: content-box;
            margin: 0;
            opacity: 0.9 !important;
            --bs-btn-close-filter: invert(1) grayscale(100%) brightness(200%);
            filter: invert(1) grayscale(100%) brightness(200%) !important;
            background-color: transparent !important;
            background-image: var(--bs-btn-close-bg) !important;
            background-position: center !important;
            background-repeat: no-repeat !important;
            background-size: 1em auto !important;
        }

        .modal-content,
        .offcanvas,
        .card,
        .accordion-item,
        .table,
        .table-responsive,
        .list-group-item {
            background: var(--surface-strong);
            border-color: var(--border);
        }

        .modal-header,
        .modal-footer,
        .offcanvas-header,
        .accordion-button,
        .table > :not(caption) > * > * {
            border-color: var(--border);
        }

        .offcanvas {
            color: var(--text);
        }

        .accordion-button,
        .accordion-button:not(.collapsed) {
            background: var(--surface-strong);
            color: var(--text);
            box-shadow: none !important;
        }

        .accordion-button:not(.collapsed) {
            background: color-mix(in srgb, var(--accent-light) 84%, var(--surface-strong));
            color: var(--accent-strong);
        }

        .dropdown-item:active,
        .list-group-item {
            background: transparent;
            color: var(--text);
        }

        .table {
            --bs-table-bg: transparent;
            --bs-table-color: var(--text);
            --bs-table-border-color: var(--border);
            --bs-table-striped-bg: color-mix(in srgb, var(--surface-soft) 72%, transparent);
            --bs-table-striped-color: var(--text);
            --bs-table-hover-bg: color-mix(in srgb, var(--accent-light) 55%, transparent);
            --bs-table-hover-color: var(--text);
        }

        .alert-success {
            background: var(--success-bg);
            border-color: color-mix(in srgb, var(--success-text) 22%, var(--border));
            color: var(--success-text);
        }

        .alert-danger {
            background: var(--danger-bg);
            border-color: color-mix(in srgb, var(--danger-text) 20%, var(--border));
            color: var(--danger-text);
        }

        html[dir="rtl"] body {
            text-align: right;
        }

        /* App Navbar - NO SHADOWS */
        .app-navbar {
            background: var(--bg);
            border-bottom: 1px solid var(--border);
            padding: 0;
            position: sticky;
            top: 0;
            z-index: 1000;
            /* Push content below Dynamic Island / notch, not just flush under status icons */
            padding-top: max(0.55rem, calc(env(safe-area-inset-top, 0px) + 0.35rem));
            padding-inline: max(0.55rem, env(safe-area-inset-left, 0px)) max(0.55rem, env(safe-area-inset-right, 0px));
            box-shadow: none !important;
            backdrop-filter: none !important;
            -webkit-backdrop-filter: none !important;
        }

        [data-theme="dark"] .app-navbar {
            background: var(--bg);
        }

        [data-theme="sepia"] .app-navbar {
            background: var(--bg);
            background-color: var(--bg);
            backdrop-filter: none !important;
            -webkit-backdrop-filter: none !important;
        }

        .navbar-shell {
            max-width: var(--shell-max);
            margin: 0 auto;
            padding: 8px max(var(--gutter), 14px);
            min-height: var(--nav-h);
            gap: 10px;
            align-items: center;
        }

        .navbar-brand {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            min-width: 0;
            padding: 0;
            margin-inline-end: 0;
            line-height: 0;
        }

        .app-navbar-logo {
            height: 46px;
            width: auto;
            filter: none !important;
            mix-blend-mode: normal;
            opacity: 0.98;
            image-rendering: auto;
            object-fit: contain;
        }

        .app-navbar-logo--dark {
            display: none;
        }

        html[data-theme="dark"] .app-navbar-logo--light {
            display: none;
        }

        html[data-theme="dark"] .app-navbar-logo--dark {
            display: inline;
        }

        .app-navbar-logo--mark {
            display: none;
            width: auto;
            height: 36px;
            max-width: 36px;
            max-height: 36px;
            object-fit: contain;
        }

        .navbar-quick-actions {
            margin-inline-start: auto;
            align-items: center;
            gap: 4px !important;
        }

        /* Lang + theme stay immediately before login/register (physical left in LTR). */
        .navbar-inline-tools {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            flex: 0 0 auto;
            direction: ltr;
        }

        .app-navbar .nav-link-admin--bar {
            align-items: center;
            gap: 0.35rem;
            padding: 8px 12px;
            white-space: nowrap;
            font-weight: 600;
            font-size: var(--text-sm);
            color: var(--text-muted);
            border-radius: 10px;
        }

        .app-navbar .nav-link-admin--bar .nav-link-icon {
            font-size: 1rem;
        }

        .app-navbar .nav-link-admin--bar:hover,
        .app-navbar .nav-link-admin--bar:focus-visible,
        .app-navbar .nav-link-admin--bar.active {
            color: var(--accent-strong);
            background: color-mix(in srgb, var(--accent-strong) 10%, transparent);
        }

        .app-auth-links--bar {
            display: inline-flex;
            align-items: center;
            gap: 2px;
            margin-inline-start: 2px;
        }

        /* Keep Login/Register out of the top bar below lg; they live in the hamburger drawer. */
        @media (max-width: 991.98px) {
            .navbar-quick-actions .app-auth-links--bar {
                display: none !important;
            }
        }

        .app-auth-links--bar .app-auth-link {
            padding: 8px 12px;
            white-space: nowrap;
            font-weight: 600;
            font-size: var(--text-sm);
            color: var(--text-muted);
            border-radius: 10px;
        }

        .app-auth-links--bar .app-auth-link:hover,
        .app-auth-links--bar .app-auth-link:focus-visible {
            color: var(--accent);
            background: color-mix(in srgb, var(--accent) 10%, transparent);
        }

        .app-auth-links--bar .app-auth-link:focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 2px;
        }

        .app-auth-links--bar .app-auth-link--register {
            background: var(--accent);
            color: var(--text-on-accent);
            font-weight: 700;
        }

        .app-auth-links--bar .app-auth-link--register:hover,
        .app-auth-links--bar .app-auth-link--register:focus-visible {
            background: var(--accent-strong, var(--accent));
            color: var(--text-on-accent);
        }

        .app-auth-links--bar .app-auth-link::after {
            display: none;
        }

        /* Reset UA/Bootstrap chrome. A filled + isolated rounded <button> paints
           black wedges at the corners in Safari (compositor clears to black). */
        .app-navbar .navbar-toggler {
            all: unset;
            box-sizing: border-box;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: var(--nav-icon);
            height: var(--nav-icon);
            min-width: var(--tap);
            min-height: var(--tap);
            padding: 0;
            margin: 0;
            border: 1px solid var(--border);
            border-radius: 10px;
            background: transparent;
            background-color: transparent;
            background-image: none;
            color: var(--text);
            cursor: pointer;
            -webkit-appearance: none;
            appearance: none;
            color-scheme: inherit;
            box-shadow: none;
            font: inherit;
            line-height: 0;
        }

        .app-navbar .navbar-toggler:hover,
        .app-navbar .navbar-toggler:focus,
        .app-navbar .navbar-toggler:focus-visible,
        .app-navbar .navbar-toggler:active {
            background: transparent;
            background-color: transparent;
            box-shadow: none !important;
            outline: none;
        }

        .app-navbar .navbar-toggler:hover {
            border-color: var(--accent);
            color: var(--accent);
        }

        .app-navbar .navbar-toggler:focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 2px;
        }

        .navbar-toggler i {
            display: block;
            width: 1.35rem;
            height: 1.35rem;
            font-size: 1.35rem;
            line-height: 1.35rem;
            text-align: center;
            -webkit-text-stroke: 0.6px currentColor;
            paint-order: stroke fill;
        }

        /* Custom toggler resets override Bootstrap’s expand-lg hide — keep mobile-only. */
        @media (min-width: 992px) {
            .app-navbar .navbar-toggler {
                display: none !important;
            }
        }

        .nav-links-desktop {
            display: flex;
            gap: 12px;
            align-items: center;
        }

        .navbar-nav-shell {
            flex: 1 1 auto;
            min-width: 0;
            box-shadow: none !important;
        }

        .app-navbar .offcanvas-lg {
            flex: 1 1 auto;
            border-color: var(--border);
            background: var(--surface-strong);
            --bs-offcanvas-width: min(360px, 100%);
        }

        .app-navbar .offcanvas-header {
            border-bottom: 1px solid var(--border);
        }

        .app-auth-links {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .nav-link {
            padding: 9px 16px;
            border-radius: 0;
            font-weight: 500;
            font-size: var(--text-sm);
            color: var(--text-muted);
            transition: all 0.2s ease;
            text-decoration: none;
            background: transparent;
            position: relative;
        }

        .nav-link:hover {
            color: var(--accent);
            background: transparent;
        }

        .nav-link.active {
            color: var(--accent);
            background: transparent;
            font-weight: 600;
        }

        .nav-link.active::after,
        .nav-link:hover::after {
            content: '';
            position: absolute;
            left: 20px;
            right: 20px;
            bottom: 4px;
            height: 2px;
            background: var(--accent);
            border-radius: 999px;
            opacity: 0.7;
        }

        /* Dark navigation stays on the same green canvas as page chrome. */
        html[data-theme="dark"] body nav.navbar.app-navbar,
        html[data-theme="dark"] body nav.navbar.app-navbar .navbar-shell,
        html[data-theme="dark"] body nav.navbar.app-navbar #primaryNavbar,
        html[data-theme="dark"] body nav.navbar.app-navbar #primaryNavbar .offcanvas-header,
        html[data-theme="dark"] body nav.navbar.app-navbar #primaryNavbar .offcanvas-body {
            background-color: var(--bg) !important;
            color: var(--text);
        }

        html[data-theme="dark"] body nav.navbar.app-navbar .nav-link,
        html[data-theme="dark"] body nav.navbar.app-navbar .app-auth-link,
        html[data-theme="dark"] body nav.navbar.app-navbar .navbar-toggler,
        html[data-theme="dark"] body nav.navbar.app-navbar .offcanvas-title,
        html[data-theme="dark"] body nav.navbar.app-navbar .btn-close {
            color: var(--text-muted) !important;
        }

        html[data-theme="dark"] body nav.navbar.app-navbar .nav-link:hover,
        html[data-theme="dark"] body nav.navbar.app-navbar .nav-link:focus-visible,
        html[data-theme="dark"] body nav.navbar.app-navbar .nav-link.active,
        html[data-theme="dark"] body nav.navbar.app-navbar .app-auth-link:hover,
        html[data-theme="dark"] body nav.navbar.app-navbar .app-auth-link:focus-visible,
        html[data-theme="dark"] body nav.navbar.app-navbar .navbar-toggler:hover,
        html[data-theme="dark"] body nav.navbar.app-navbar .navbar-toggler:focus-visible {
            color: var(--text) !important;
        }

        html[data-theme="dark"] body nav.navbar.app-navbar .app-auth-link--register,
        html[data-theme="dark"] body nav.navbar.app-navbar .app-auth-link--register:hover,
        html[data-theme="dark"] body nav.navbar.app-navbar .app-auth-link--register:focus-visible {
            color: var(--text-on-accent) !important;
        }

        html[data-theme="dark"] body nav.navbar.app-navbar .nav-link.active::after,
        html[data-theme="dark"] body nav.navbar.app-navbar .nav-link:hover::after {
            background: var(--accent);
            opacity: 1;
        }

        html[data-theme="dark"] body nav.navbar.app-navbar .app-auth-link:hover,
        html[data-theme="dark"] body nav.navbar.app-navbar .app-auth-link:focus-visible {
            background: var(--accent-light);
        }

        .navbar,
        .app-navbar,
        .navbar-shell,
        .app-navbar::before,
        .app-navbar::after,
        .navbar-shell::before,
        .navbar-shell::after {
            box-shadow: none !important;
            filter: none !important;
        }

        /* Keep the global navigation visually flat on every page. Some page
           styles use a more specific navbar selector, so this intentionally
           matches the rendered element rather than relying on .navbar alone. */
        html body nav.navbar.app-navbar,
        html body nav.navbar.app-navbar .navbar-shell,
        html body nav.navbar.app-navbar::before,
        html body nav.navbar.app-navbar::after {
            box-shadow: none !important;
            filter: none !important;
        }

        /* On desktop the offcanvas becomes part of the navbar, not a card. */
        @media (min-width: 992px) {
            html body nav.navbar.app-navbar #primaryNavbar.offcanvas-lg,
            html body nav.navbar.app-navbar #primaryNavbar.offcanvas-lg .offcanvas-body {
                background: transparent !important;
                border: 0 !important;
                box-shadow: none !important;
                filter: none !important;
            }
        }

        body.mutqin-early-access-nav .global-lang-switcher,
        body.mutqin-waiting-list-public .global-lang-switcher {
            display: none !important;
        }

        @media (min-width: 992px) {
            body.mutqin-early-access-nav .app-navbar .navbar-shell,
            body.mutqin-waiting-list-public .waiting-list-public-nav .navbar-shell {
                display: grid !important;
                grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
                align-items: center;
                gap: 0.75rem 1rem;
            }

            body.mutqin-early-access-nav .app-navbar .navbar-brand,
            body.mutqin-waiting-list-public .waiting-list-public-nav .navbar-brand {
                grid-column: 1;
                justify-self: start;
                max-width: min(58vw, 11rem);
            }

            body.mutqin-early-access-nav .waiting-list-early-access-bar,
            body.mutqin-waiting-list-public .waiting-list-early-access-bar {
                grid-column: 2;
                justify-self: center;
                display: flex;
                align-items: center;
                justify-content: center;
                width: auto;
                min-width: 0;
            }
        }

        @media (max-width: 991.98px) {
            body.mutqin-early-access-nav .app-navbar .navbar-shell,
            body.mutqin-waiting-list-public .waiting-list-public-nav .navbar-shell {
                display: flex !important;
                grid-template-columns: none !important;
                align-items: center;
                justify-content: space-between;
                gap: 0.65rem;
                min-height: 56px;
                padding-block: 6px;
            }

            body.mutqin-early-access-nav .app-navbar .navbar-brand,
            body.mutqin-waiting-list-public .waiting-list-public-nav .navbar-brand {
                flex-shrink: 0;
                max-width: min(58vw, 11rem);
            }

            body.mutqin-early-access-nav .waiting-list-early-access-bar,
            body.mutqin-waiting-list-public .waiting-list-early-access-bar {
                flex: 0 0 auto;
                width: auto;
                margin-inline-start: auto;
                justify-content: flex-end;
            }

            body.mutqin-early-access-nav .waiting-list-minimal-nav--desktop,
            body.mutqin-waiting-list-public .waiting-list-minimal-nav--desktop {
                display: none !important;
            }
        }

        html[data-theme="dark"] body.mutqin-early-access-nav,
        html[data-theme="dark"] body.mutqin-waiting-list-public,
        body.mutqin-early-access-nav,
        body.mutqin-waiting-list-public {
            background: var(--bg) !important;
            color-scheme: dark;
        }

        .app-navbar .nav-link-home,
        .app-navbar .nav-link-home:hover,
        .app-navbar .nav-link-home:focus,
        .app-navbar .nav-link-home:focus-visible,
        .app-navbar .nav-link-home.active,
        .app-navbar .nav-link-dashboard,
        .app-navbar .nav-link-dashboard:hover,
        .app-navbar .nav-link-dashboard:focus,
        .app-navbar .nav-link-dashboard:focus-visible,
        .app-navbar .nav-link-dashboard.active,
        .app-navbar .nav-link-memorisation,
        .app-navbar .nav-link-memorisation:hover,
        .app-navbar .nav-link-memorisation:focus,
        .app-navbar .nav-link-memorisation:focus-visible,
        .app-navbar .nav-link-memorisation.active,
        .app-navbar .nav-link-about,
        .app-navbar .nav-link-about:hover,
        .app-navbar .nav-link-about:focus,
        .app-navbar .nav-link-about:focus-visible,
        .app-navbar .nav-link-about.active,
        .app-navbar .nav-link-donate,
        .app-navbar .nav-link-donate:hover,
        .app-navbar .nav-link-donate:focus,
        .app-navbar .nav-link-donate:focus-visible,
        .app-navbar .nav-link-donate.active,
        .app-navbar .nav-link-guides,
        .app-navbar .nav-link-guides:hover,
        .app-navbar .nav-link-guides:focus,
        .app-navbar .nav-link-guides:focus-visible,
        .app-navbar .nav-link-guides.active,
        .app-navbar .nav-link-features,
        .app-navbar .nav-link-features:hover,
        .app-navbar .nav-link-features:focus,
        .app-navbar .nav-link-features:focus-visible,
        .app-navbar .nav-link-features.active,
        .app-navbar .nav-link-pricing,
        .app-navbar .nav-link-pricing:hover,
        .app-navbar .nav-link-pricing:focus,
        .app-navbar .nav-link-pricing:focus-visible,
        .app-navbar .nav-link-pricing.active {
            box-shadow: none !important;
        }

        .global-theme-switcher {
            position: relative;
            flex: 0 0 auto;
        }

        .app-theme-toggle.btn,
        .app-theme-toggle {
            width: var(--nav-icon);
            height: var(--nav-icon);
            border-radius: 10px;
            background: var(--surface);
            border: 1px solid var(--border);
            color: var(--text);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background 0.2s ease, color 0.2s ease;
            min-width: var(--tap);
            min-height: var(--tap);
            padding: 0;
            line-height: 0;
            font-size: inherit;
        }

        .app-theme-toggle .app-theme-toggle-icon,
        .app-theme-toggle > .bi {
            display: block;
            width: 1.2rem;
            height: 1.2rem;
            font-size: 1.2rem;
            line-height: 1.2rem;
            text-align: center;
            -webkit-text-stroke: 0.6px currentColor;
            paint-order: stroke fill;
        }

        .app-theme-toggle:hover,
        .app-theme-toggle[aria-expanded="true"] {
            background: var(--accent-light);
            color: var(--accent);
        }

        .app-theme-toggle:focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 2px;
        }

        .app-theme-menu {
            margin-top: 12px !important;
            min-width: 12.75rem;
            width: max-content;
            max-width: min(18rem, calc(100vw - 1.5rem));
            padding: 8px;
            border: 1px solid var(--border);
            border-radius: 16px;
            background: var(--surface-strong);
            color: var(--text);
            z-index: 5200;
        }

        .app-theme-menu .theme-btn {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            width: 100%;
            min-height: var(--tap);
            border-radius: 12px;
            padding: 0.55rem 0.7rem;
        }

        .app-theme-menu .theme-btn-swatch {
            width: 0.9rem;
            height: 0.9rem;
            border-radius: 999px;
            border: 1px solid var(--border-strong);
            flex-shrink: 0;
            box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--text) 8%, transparent);
        }

        .app-theme-menu .theme-btn-label {
            flex: 1 1 auto;
            text-align: start;
            font-size: 0.88rem;
            font-weight: 600;
        }

        .app-theme-menu .theme-btn-check {
            margin-inline-start: auto;
            font-size: 1rem;
            opacity: 0;
            color: var(--accent);
        }

        .app-theme-menu .theme-btn.active .theme-btn-check,
        .app-theme-menu .theme-btn[aria-checked="true"] .theme-btn-check {
            opacity: 1;
        }

        .app-theme-menu .theme-btn.active,
        .app-theme-menu .theme-btn[aria-checked="true"],
        .app-theme-menu .theme-btn:hover,
        .app-theme-menu .theme-btn:focus-visible {
            background: var(--accent-light) !important;
            color: var(--accent) !important;
        }

        .app-theme-menu .theme-btn:focus-visible {
            outline: 2px solid var(--accent) !important;
            outline-offset: 1px;
        }

        @media (max-width: 991.98px) {
            .navbar-quick-actions .global-theme-switcher .dropdown-menu {
                position: fixed !important;
                inset: auto 12px auto auto !important;
                transform: none !important;
                margin-top: 8px;
                max-height: min(60vh, 360px);
                overflow-y: auto;
                -webkit-overflow-scrolling: touch;
            }

            html[dir="rtl"] .navbar-quick-actions .global-theme-switcher .dropdown-menu {
                inset: auto auto auto 12px !important;
            }
        }

        .global-lang-switcher {
            min-width: 0;
            max-width: 100%;
        }

        .app-lang-toggle {
            min-height: var(--tap);
            height: var(--nav-icon);
            max-width: 100%;
            border-radius: 10px;
            background: var(--surface);
            border: 1px solid var(--border);
            color: var(--text);
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0 0.55rem 0 0.45rem;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .app-lang-flag,
        .lang-btn-flag {
            font-size: 1.05rem;
            line-height: 1;
            flex-shrink: 0;
        }

        .app-lang-label,
        .lang-btn-label {
            font-size: 0.82rem;
            font-weight: 600;
            line-height: 1.1;
            min-width: 0;
        }

        .app-lang-label {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .lang-btn-label {
            flex: 1 1 auto;
            text-align: start;
        }

        .app-lang-chevron {
            display: block;
            font-size: 0.72rem;
            line-height: 1;
            opacity: 0.8;
            flex-shrink: 0;
        }

        .app-user-toggle > .bi-chevron-down {
            display: block;
            font-size: 0.72rem;
            line-height: 1;
            opacity: 0.8;
        }

        .app-lang-toggle:hover,
        .global-lang-switcher .lang-btn.active {
            background: var(--accent-light);
            color: var(--accent);
        }

        .app-lang-menu .lang-btn {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            width: 100%;
        }

        html[dir="rtl"] .navbar-shell,
        html[dir="rtl"] .offcanvas-body,
        html[dir="rtl"] .app-auth-links {
            text-align: right;
        }

        html[dir="rtl"] .navbar-quick-actions {
            flex-direction: row-reverse;
        }

        html[dir="rtl"] .dropdown-menu-end {
            right: auto;
            left: 0;
        }

        html[dir="rtl"] .app-user-menu,
        html[dir="rtl"] .app-lang-menu,
        html[dir="rtl"] .app-theme-menu {
            text-align: right;
        }

        .app-lang-menu {
            margin-top: 12px !important;
            min-width: 188px;
            padding: 8px;
            border: 1px solid var(--border);
            border-radius: 16px;
            background: var(--surface-strong);
            z-index: 5200;
        }

        .app-lang-menu .lang-btn.active {
            background: var(--accent-light);
            color: var(--accent);
            font-weight: 600;
        }

        @media (max-width: 991.98px) {
            .navbar-quick-actions > .global-lang-switcher {
                width: auto !important;
                min-width: 0;
                max-width: min(42vw, 10.5rem);
            }

            .navbar-quick-actions .global-lang-switcher .app-lang-toggle {
                width: 100%;
                min-width: 0;
                padding-inline: 0.4rem;
                gap: 0.3rem;
            }

            .navbar-quick-actions .global-lang-switcher .dropdown-menu {
                position: fixed !important;
                inset: auto 12px auto auto !important;
                transform: none !important;
                margin-top: 8px;
                max-height: min(60vh, 360px);
                overflow-y: auto;
                -webkit-overflow-scrolling: touch;
            }

            html[dir="rtl"] .navbar-quick-actions .global-lang-switcher .dropdown-menu {
                inset: auto auto auto 12px !important;
            }
        }

        /* Dropdown Styles - NO SHADOWS */
        .dropdown {
            position: relative;
            display: inline-block;
        }

        .app-user-toggle {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 4px 12px 4px 6px;
            min-height: var(--tap);
            border-radius: 48px;
            background: var(--surface);
            border: 1px solid var(--border);
            color: var(--text);
            font-weight: 500;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.2s ease;
            max-width: 100%;
        }

        .app-user-toggle--overflow {
            justify-content: center;
            gap: 0;
            padding: 0;
            width: var(--nav-icon);
            min-width: var(--tap);
            height: var(--nav-icon);
            min-height: var(--tap);
            border-radius: 10px;
        }

        .app-user-toggle--overflow .bi-three-dots-vertical {
            font-size: 1.15rem;
            line-height: 1;
        }

        .app-user-toggle:hover {
            border-color: var(--accent);
            background: var(--accent-light);
        }

        .app-account-menu .dropdown-header.app-user-menu-identity {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 14px 8px;
            white-space: normal;
        }

        .app-user-menu-identity__copy {
            display: grid;
            gap: 4px;
            min-width: 0;
        }

        .app-user-menu-identity__copy strong {
            font-size: 0.92rem;
            font-weight: 650;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .app-user-menu-email {
            display: block;
            font-size: 0.75rem;
            font-weight: 500;
            color: var(--text-muted, var(--muted));
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .mobile-nav-header-actions {
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .app-overflow-toggle {
            display: grid;
            place-items: center;
            width: 44px;
            height: 44px;
            padding: 0;
            border: 1px solid var(--border);
            border-radius: 10px;
            background: var(--surface);
            color: var(--text);
        }

        .app-overflow-toggle:hover,
        .app-overflow-toggle:focus-visible {
            border-color: var(--accent);
            background: var(--accent-light);
        }

        .app-user-avatar--nav {
            width: 30px;
            height: 30px;
            flex: 0 0 30px;
            border-radius: 999px;
            box-shadow: 0 0 0 2px var(--surface), 0 0 0 3px color-mix(in srgb, var(--border) 70%, var(--text));
        }

        .upgrade-modal {
            position: fixed;
            inset: 0;
            z-index: 13010;
            display: grid;
            place-items: center;
            padding: 1rem;
            background: color-mix(in srgb, #10241f 58%, transparent);
            backdrop-filter: blur(10px);
        }

        .upgrade-modal[hidden] {
            display: none;
        }

        .upgrade-modal__panel {
            width: min(28rem, 100%);
            margin-bottom: env(safe-area-inset-bottom, 0px);
            padding: 1.25rem 1.25rem 1.1rem;
            border-radius: 1rem;
            background: var(--surface-strong, var(--surface));
            color: var(--text);
            box-shadow: 0 24px 48px -28px color-mix(in srgb, var(--text) 45%, transparent);
        }

        .upgrade-modal__panel h2 {
            margin: 0 0 0.4rem;
            font-size: 1.15rem;
        }

        .upgrade-modal__panel p {
            margin: 0 0 1rem;
            color: var(--text-muted, var(--text));
        }

        .upgrade-modal__actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.6rem;
        }

        .app-user-toggle__name {
            max-width: 10rem;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-weight: 600;
        }

        html[dir="rtl"] .dropdown-menu {
            text-align: right;
        }

        .app-user-avatar {
            position: relative;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: inline-block;
            font-weight: 600;
            font-size: 13px;
            overflow: hidden;
            flex: 0 0 auto;
            vertical-align: middle;
        }
        .app-user-avatar--media {
            background: #eae7e1;
        }
        .app-user-avatar--initials {
            background: #8d6543;
            color: #fff;
        }
        .app-user-avatar__img,
        .app-user-avatar__initials {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
        }
        .app-user-avatar__img {
            object-fit: cover;
            display: block;
        }
        .app-user-avatar__initials {
            display: grid;
            place-items: center;
            line-height: 1;
        }
        .app-user-avatar__initials[hidden],
        .app-user-avatar__img[hidden] {
            display: none !important;
        }

        .dropdown-menu {
            position: absolute;
            top: calc(100% + 12px);
            inset-inline-end: 0;
            background: var(--surface-strong);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 8px;
            min-width: 220px;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: all 0.2s ease;
            z-index: 1050;
            max-width: min(92vw, 340px);
        }

        .dropdown-menu.show {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }

        .dropdown-menu form {
            margin: 0;
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 12px;
            width: 100%;
            border-radius: 12px;
            padding: 12px 16px;
            color: var(--text);
            text-decoration: none;
            transition: all 0.2s ease;
            cursor: pointer;
            background: none;
            border: none;
            font-family: inherit;
            font-size: 14px;
            font-weight: 500;
            line-height: 1.25;
            text-align: start;
        }

        .dropdown-item i {
            font-size: 18px;
            width: 20px;
            flex-shrink: 0;
            line-height: 1;
        }

        .dropdown-item:hover {
            background: var(--accent-light);
            color: var(--accent);
        }

        button.dropdown-item:hover {
            background: var(--accent-light);
            color: var(--accent);
        }

        .dropdown-item--feedback,
        .dropdown-item--feedback:hover,
        .dropdown-item--feedback:focus,
        .dropdown-item--feedback:focus-visible,
        .dropdown-item--feedback:active,
        .dropdown-item--feedback.active {
            background: transparent !important;
            box-shadow: none !important;
            outline: none;
            -webkit-tap-highlight-color: transparent;
            color: var(--text);
        }

        .dropdown-item--feedback:hover,
        .dropdown-item--feedback:focus-visible {
            color: var(--accent);
        }

        button.dropdown-item,
        button.dropdown-item:hover,
        button.dropdown-item:focus,
        button.dropdown-item:focus-visible,
        button.dropdown-item:active {
            background: transparent;
            color: var(--text);
            box-shadow: none;
            outline: none;
            -webkit-tap-highlight-color: transparent;
        }

        button.dropdown-item:hover {
            background: var(--accent-light);
            color: var(--accent);
        }

        .app-navbar .offcanvas-body .nav-link--upgrade {
            border: 1px solid color-mix(in srgb, var(--accent) 24%, transparent);
            border-radius: 12px;
            background: color-mix(in srgb, var(--accent-light) 55%, var(--surface));
            color: var(--accent-strong, var(--accent));
        }

        .app-navbar .offcanvas-body .nav-link--upgrade .nav-link-icon {
            color: var(--accent-strong, var(--accent));
        }

        .app-navbar .offcanvas-body .mobile-nav-feedback {
            grid-template-columns: 44px minmax(0, 1fr);
            width: 100%;
            border: 0;
            background: transparent;
            color: inherit;
            text-align: start;
            -webkit-tap-highlight-color: transparent;
        }

        .app-navbar .offcanvas-body .mobile-nav-feedback:active,
        .app-navbar .offcanvas-body .mobile-nav-feedback:focus,
        .app-navbar .offcanvas-body .mobile-nav-feedback:focus-visible {
            background: color-mix(in srgb, var(--accent-light) 72%, transparent);
            box-shadow: none;
            outline: none;
        }

        .dropdown-divider {
            height: 1px;
            margin: 8px 0;
            background: var(--border);
        }

        .shell {
            max-width: var(--shell-max);
            margin: 0 auto;
            padding: 0 var(--gutter);
        }

        main.shell {
            bottom: 0px;
            right: 0px;
            left: 0px;
        }

        @media (max-width: 1024px) {
            :root {
                --shell-max: 100%;
            }

            .navbar-shell {
                padding: 7px var(--gutter-tight);
            }

            .app-navbar-logo {
                height: 46px;
            }
        }

        @media (max-width: 768px) {
            :root {
                --nav-h: 64px;
            }

            .navbar-shell {
                gap: 8px;
            }

            .app-navbar-logo {
                height: 46px;
                max-width: min(42vw, 10rem);
                flex-shrink: 1;
            }
        }

        @media (max-width: 480px) {
            .nav-link {
                padding: 10px 14px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                scroll-behavior: auto !important;
                transition-duration: 0.01ms !important;
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                box-shadow: none !important;
            }
        }

        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .landing-page {
            animation: fadeIn 0.4s ease-out;
        }

        /* Auth page styles live in resources/sass/app.scss (.auth-page) */

        @media (max-width: 767.98px) {
            .navbar-shell {
                min-height: var(--nav-h);
                /* Physical insets so the trailing hamburger is never flush/clipped */
                padding-block: 8px;
                padding-left: max(0.85rem, env(safe-area-inset-left, 0px));
                padding-right: max(0.85rem, env(safe-area-inset-right, 0px));
                gap: 8px;
                flex-wrap: nowrap;
                align-items: center;
                width: 100%;
                max-width: 100%;
                min-width: 0;
                box-sizing: border-box;
                overflow-x: clip;
            }

            .navbar-brand {
                flex: 1 1 auto;
                min-width: 0;
                max-width: 60%;
            }

            .app-navbar-logo {
                height: 40px;
                width: auto;
                max-width: 100%;
                object-fit: contain;
                flex-shrink: 1;
            }

            .app-navbar-logo--full.app-navbar-logo--light {
                display: block;
            }

            .app-navbar-logo--full.app-navbar-logo--dark {
                display: none;
            }

            html[data-theme="dark"] .app-navbar-logo--full.app-navbar-logo--light {
                display: none;
            }

            html[data-theme="dark"] .app-navbar-logo--full.app-navbar-logo--dark {
                display: block;
            }

            .app-navbar-logo--mark {
                display: none;
            }

            .navbar-quick-actions {
                flex: 0 0 auto;
                min-width: 0;
                gap: 2px !important;
                align-items: center;
            }

            .app-theme-toggle,
            .navbar-toggler,
            .app-user-toggle {
                width: var(--nav-icon);
                min-width: var(--tap);
                height: var(--nav-icon);
                min-height: var(--tap);
                padding: 0;
                border-radius: 10px;
                justify-content: center;
            }

            .navbar-inline-tools > .global-lang-switcher,
            .navbar-quick-actions > .global-lang-switcher {
                flex: 0 0 auto;
                width: var(--tap);
                min-width: var(--tap);
                max-width: var(--tap);
            }

            .navbar-quick-actions .app-lang-toggle {
                width: var(--tap);
                min-width: var(--tap);
                max-width: var(--tap);
                padding-inline: 0;
                justify-content: center;
            }

            @media (min-width: 400px) and (max-width: 767.98px) {
                .navbar-inline-tools > .global-lang-switcher,
                .navbar-quick-actions > .global-lang-switcher {
                    width: auto !important;
                    min-width: var(--tap);
                    max-width: min(38vw, 10rem);
                }

                .navbar-quick-actions .app-lang-toggle {
                    width: auto;
                    min-width: var(--tap);
                    max-width: 100%;
                    padding-inline: 0.5rem 0.65rem;
                    gap: 0.35rem;
                    justify-content: flex-start;
                }

                .navbar-quick-actions .app-lang-label {
                    display: inline;
                    max-width: 4.25rem;
                    font-size: 0.78rem;
                }

                .navbar-quick-actions .app-lang-chevron {
                    display: inline-flex;
                }
            }

            @media (max-width: 399.98px) {
                .navbar-quick-actions .app-lang-label,
                .navbar-quick-actions .app-lang-chevron {
                    display: none;
                }
            }

            .app-user-toggle--overflow {
                gap: 0;
                width: var(--tap);
                min-width: var(--tap);
                height: var(--tap);
                min-height: var(--tap);
                padding: 0;
                border-radius: 10px;
                justify-content: center;
            }

            .app-navbar .offcanvas-lg {
                --bs-offcanvas-width: 100%;
            }

            .app-navbar .offcanvas-header {
                padding: calc(env(safe-area-inset-top, 0px) + 12px) 16px 12px;
            }

            .app-navbar .offcanvas-body {
                padding: 12px 16px calc(env(safe-area-inset-bottom, 0px) + 20px);
                overflow-y: auto;
            }

            .nav-links-desktop,
            .app-auth-links {
                width: 100%;
                align-items: stretch;
            }

            .nav-link {
                display: flex;
                align-items: center;
                min-height: 44px;
                padding: 12px 14px;
                border-radius: 14px;
                white-space: normal;
            }

            .nav-link.active::after,
            .nav-link:hover::after {
                left: 14px;
                right: 14px;
            }
        }

        .billing-page {
            padding-block: 42px 64px;
        }

        .profile-page,
        .admin-page {
            padding-block: calc(var(--nav-h) + 8px) 20px;
        }

        .profile-page {
            background: transparent;
        }

        .profile-page [hidden] {
            display: none !important;
        }

        .profile-page h1,
        .profile-page h2,
        .profile-page .form-label,
        .profile-page .profile-submit-btn,
        .profile-page .profile-danger-item strong {
            letter-spacing: 0;
            word-spacing: normal;
        }

        .shell.profile-page,
        .profile-page.shell {
            max-width: var(--profile-max);
        }

        .profile-stage {
            display: grid;
            gap: 12px;
            width: min(100%, 40rem);
            margin-inline: auto;
        }

        .profile-layout,
        .profile-account,
        .profile-grid {
            display: grid;
            gap: 12px;
            width: 100%;
            min-width: 0;
        }

        .profile-hero-identity {
            display: flex;
            gap: 14px;
            align-items: center;
        }

        .profile-avatar-wrap {
            position: relative;
            flex: 0 0 auto;
        }

        .profile-hero-intro {
            display: grid;
            gap: 2px;
            min-width: 0;
        }

        .profile-hero-greeting {
            margin: 0;
            color: var(--text);
            font-size: clamp(1.05rem, 2.4vw, 1.28rem);
            font-weight: 750;
            letter-spacing: -0.02em;
            line-height: 1.25;
            overflow-wrap: anywhere;
        }

        .profile-hero-stat {
            margin: 0.35rem 0 0;
            color: var(--accent-strong);
            font-size: 0.82rem;
            font-weight: 650;
            line-height: 1.35;
        }

        .profile-hero-stat--muted {
            color: var(--text-muted);
            font-weight: 500;
        }

        .profile-hero-prefs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
        }

        .profile-avatar {
            flex: 0 0 auto;
            width: 52px;
            height: 52px;
            border-radius: 14px;
            object-fit: cover;
            background: var(--accent-light);
            border: 1px solid color-mix(in srgb, var(--accent) 18%, var(--border));
        }

        .profile-avatar--initials {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: var(--accent-strong);
            font-weight: 800;
            letter-spacing: 0.02em;
        }

        .profile-field-label-row {
            display: flex;
            flex-wrap: wrap;
            gap: 8px 12px;
            align-items: center;
            justify-content: space-between;
        }

        .profile-badge {
            display: inline-flex;
            align-items: center;
            min-height: 28px;
            padding: 0 10px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 750;
            letter-spacing: 0.03em;
            text-transform: uppercase;
        }

        .profile-badge--verified {
            background: var(--success-bg);
            color: var(--success-text);
        }

        .profile-badge--unverified,
        .profile-badge--pending {
            background: var(--warning-bg);
            color: var(--warning-text);
        }

        .profile-inline-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px 14px;
            margin-top: 12px;
        }

        .profile-inline-actions form {
            margin: 0;
        }

        .profile-text-btn {
            min-height: 44px;
            padding: 0 4px;
            border: 0;
            background: transparent;
            color: var(--accent-strong);
            font-size: 0.88rem;
            font-weight: 650;
            text-decoration: underline;
            text-underline-offset: 3px;
            cursor: pointer;
        }

        .profile-text-btn:hover,
        .profile-text-btn:focus-visible {
            color: var(--text);
            outline: none;
        }

        .profile-text-btn:focus-visible {
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 28%, transparent);
            border-radius: 8px;
        }

        .profile-pref-stack,
        .profile-pref-grid {
            display: grid;
            gap: 20px;
        }

        .profile-pref-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .profile-pref-block {
            display: grid;
            gap: 10px;
            align-content: start;
        }

        .profile-pref-title {
            margin: 0;
            font-size: 0.95rem;
            font-weight: 750;
            letter-spacing: -0.01em;
        }

        .profile-pref-value {
            margin: 0;
            font-size: 1.05rem;
            font-weight: 650;
            letter-spacing: -0.02em;
            line-height: 1.4;
        }

        .profile-empty {
            display: grid;
            gap: 12px;
            padding: 14px 16px;
            border-radius: 16px;
            background: color-mix(in srgb, var(--surface-elevated) 80%, transparent);
            border: 1px dashed color-mix(in srgb, var(--border) 85%, transparent);
        }

        .profile-empty p {
            margin: 0;
            color: var(--text-muted);
            font-size: 0.9rem;
            line-height: 1.55;
        }

        .profile-choice-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(7.5rem, 1fr));
            gap: 8px;
        }

        .profile-choice-grid--wrap {
            grid-template-columns: repeat(auto-fit, minmax(8.5rem, 1fr));
        }

        .profile-choice {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            min-height: 44px;
            padding: 8px 12px;
            border-radius: 14px;
            border: 1px solid color-mix(in srgb, var(--border) 90%, transparent);
            background: var(--field-bg);
            color: var(--text);
            font-size: 0.88rem;
            font-weight: 650;
            cursor: pointer;
            transition:
                background 160ms ease,
                border-color 160ms ease,
                color 160ms ease,
                box-shadow 160ms ease;
        }

        .profile-choice:hover {
            border-color: color-mix(in srgb, var(--accent) 35%, var(--border));
        }

        .profile-choice:focus-visible,
        .profile-form .form-control:focus-visible,
        .profile-password-toggle:focus-visible,
        .profile-submit-btn:focus-visible,
        .profile-action-btn:focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 2px;
        }

        .profile-choice[aria-pressed="true"],
        .profile-choice[aria-checked="true"],
        .profile-choice.is-selected {
            border-color: var(--accent);
            background: var(--accent);
            color: var(--text-on-accent);
            box-shadow: none;
        }

        .profile-choice[aria-pressed="true"]:hover,
        .profile-choice[aria-checked="true"]:hover,
        .profile-choice.is-selected:hover {
            border-color: var(--accent-strong);
            background: var(--accent-strong);
            color: var(--text-on-accent);
        }

        .profile-choice:disabled {
            opacity: 0.55;
            cursor: wait;
        }

        .profile-security {
            display: flex;
            flex-wrap: nowrap;
            gap: 16px 32px;
            align-items: start;
        }

        .profile-link-google {
            color: var(--accent-strong);
            font-weight: 650;
            text-underline-offset: 3px;
        }

        .profile-link-google:focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 2px;
            border-radius: 4px;
        }

        .profile-account {
            display: grid;
            gap: 12px;
        }

        .profile-kicker-row {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
        }

        .profile-kicker--admin {
            background: color-mix(in srgb, var(--text) 10%, var(--surface-elevated));
            color: var(--text);
            border: 1px solid color-mix(in srgb, var(--border) 85%, transparent);
        }

        .profile-field-note {
            margin: 0;
            font-size: 0.8rem;
            color: var(--text-muted);
            line-height: 1.5;
        }

        .profile-signin-methods {
            margin: 0;
            padding: 2px 0 0;
            flex: 0 1 17.5rem;
            min-width: 0;
        }

        .profile-signin-methods__title {
            margin: 0 0 8px;
            font-size: 0.8rem;
            font-weight: 700;
            letter-spacing: -0.01em;
        }

        .profile-signin-methods__list {
            list-style: none;
            margin: 0;
            padding: 0;
            display: grid;
            gap: 8px;
        }

        .profile-signin-methods__list li {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
            color: var(--text-muted);
            font-size: 0.82rem;
            line-height: 1.4;
        }

        .profile-signin-methods__list i {
            flex: 0 0 auto;
            color: var(--text);
            font-size: 0.9rem;
        }

        .profile-signin-methods__list span {
            flex: 1 1 8rem;
            min-width: 0;
        }

        .profile-signin-methods .profile-link-google {
            margin-inline-start: 0;
            font-size: 0.82rem;
        }

        .profile-danger {
            border: 1px dashed color-mix(in srgb, var(--border) 80%, #a35a4a 20%);
            background: color-mix(in srgb, var(--surface-strong) 94%, #a35a4a 3%);
        }

        .profile-danger-grid {
            display: grid;
            gap: 12px;
        }

        .profile-danger-item {
            display: flex;
            flex-wrap: wrap;
            gap: 12px 16px;
            align-items: center;
            justify-content: space-between;
            padding: 0;
        }

        .profile-danger-item__copy {
            flex: 1 1 14rem;
            min-width: 0;
        }

        .profile-danger-item strong {
            display: block;
            margin-bottom: 4px;
            font-size: 0.98rem;
        }

        .profile-danger-item p {
            margin: 0;
            color: var(--text-muted);
            font-size: 0.86rem;
            line-height: 1.55;
            max-width: 48ch;
        }

        .profile-danger-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 36px;
            padding: 0 14px;
            border-radius: 10px;
            border: 1px solid color-mix(in srgb, var(--border) 90%, transparent);
            background: transparent;
            color: var(--text-muted);
            font-size: 0.86rem;
            font-weight: 650;
            cursor: pointer;
            white-space: nowrap;
            flex: 0 0 auto;
        }

        .profile-danger-btn:hover,
        .profile-danger-btn:focus-visible {
            color: var(--text);
            border-color: color-mix(in srgb, var(--border) 70%, var(--text-muted));
            outline: none;
        }

        .profile-danger-btn--delete {
            border-color: color-mix(in srgb, #a35a4a 35%, var(--border));
            color: #8b4a3c;
        }

        .profile-danger-btn--delete:hover,
        .profile-danger-btn--delete:focus-visible {
            border-color: color-mix(in srgb, #a35a4a 55%, var(--border));
            color: #7a3f34;
            background: color-mix(in srgb, #a35a4a 8%, transparent);
        }

        .profile-danger-btn:disabled {
            opacity: 0.45;
            cursor: not-allowed;
        }

        .profile-dialog {
            width: min(100% - 2rem, 420px);
            max-width: calc(100vw - 2rem);
            margin: auto;
            padding: 0;
            border: 1px solid color-mix(in srgb, var(--border) 90%, transparent);
            border-radius: 20px;
            background: var(--surface-strong);
            color: var(--text);
            box-shadow: 0 24px 60px color-mix(in srgb, var(--text) 18%, transparent);
        }

        .profile-dialog::backdrop {
            background: color-mix(in srgb, var(--text) 35%, transparent);
        }

        .profile-dialog__panel {
            display: grid;
            gap: 14px;
            padding: 22px;
        }

        .profile-dialog__panel h2 {
            margin: 0;
            font-size: 1.25rem;
            letter-spacing: -0.02em;
        }

        .profile-dialog__panel > p {
            margin: 0;
            color: var(--text-muted);
            line-height: 1.6;
        }

        .profile-dialog__actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 4px;
        }

        .profile-dialog__actions .profile-danger-btn {
            flex: 1 1 auto;
            min-width: min(100%, 8.5rem);
        }

            @media (max-width: 767.98px) {
            .profile-switch-row {
                grid-template-columns: minmax(0, 1fr) auto;
            }

            .profile-danger-item {
                flex-direction: column;
                align-items: stretch;
                justify-content: flex-start;
            }

            /* Row flex-basis (14rem) becomes height in column mode — collapse it. */
            .profile-danger-item__copy {
                flex: 0 0 auto;
            }

            .profile-danger-btn,
            .profile-danger-btn--delete {
                width: 100%;
                margin-top: 0;
            }

            .profile-dialog__actions {
                flex-direction: column-reverse;
            }

            .profile-dialog__actions .profile-danger-btn {
                width: 100%;
            }
        }

        .profile-hero-card {
            display: grid;
            gap: 12px;
            align-items: start;
            position: relative;
            grid-template-columns: minmax(0, 1fr);
            padding: 0;
            border-radius: 0;
            overflow: visible;
            background: transparent;
            border: 0;
        }

        .admin-page-head {
            display: flex;
            gap: 18px;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 24px;
        }

        .profile-hero-card::after {
            display: none;
        }

        .profile-hero-copy,
        .profile-hero-summary {
            position: relative;
            z-index: 1;
        }

        .profile-hero-copy {
            display: grid;
            gap: 12px;
            align-content: start;
        }

        .profile-hero-summary {
            display: grid;
            gap: 12px;
            align-content: start;
            justify-items: stretch;
            padding: 14px 16px;
            border-radius: 18px;
            background: color-mix(in srgb, var(--surface-elevated) 82%, transparent);
            border: 1px solid color-mix(in srgb, var(--border) 90%, transparent);
            backdrop-filter: blur(14px);
        }

        .profile-kicker {
            display: inline-flex;
            align-items: center;
            width: fit-content;
            padding: 3px 8px;
            border-radius: 999px;
            background: var(--accent-light);
            color: var(--accent-strong);
            font-size: 0.68rem;
            font-weight: 750;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }

        .admin-page-head h1 {
            margin: 0;
            font-size: clamp(28px, 3.2vw, 40px);
            line-height: 1.05;
            letter-spacing: -0.04em;
        }

        .profile-hero-copy h1 {
            margin: 0;
            font-size: 1.2rem;
            line-height: 1.2;
            letter-spacing: -0.02em;
            font-weight: 750;
        }

        .admin-page-head p {
            max-width: 52ch;
            margin-bottom: 0;
            color: var(--text-muted);
            line-height: 1.55;
            font-size: 0.95rem;
        }

        .profile-hero-name {
            margin: 0;
            color: var(--text);
            font-size: 1.2rem;
            font-weight: 750;
            letter-spacing: -0.02em;
            word-spacing: normal;
            overflow-wrap: anywhere;
        }

        .profile-hero-email {
            margin: 0.1rem 0 0;
            color: var(--text-muted);
            font-size: 0.84rem;
            letter-spacing: 0;
            word-spacing: normal;
            overflow-wrap: anywhere;
        }

        .profile-page-head h1 {
            margin: 0;
            font-size: 1.35rem;
            line-height: 1.2;
            font-weight: 750;
            letter-spacing: -0.03em;
        }

        .profile-page-head p {
            margin: 0.12rem 0 0;
            color: var(--text-muted);
            font-size: 0.88rem;
            overflow-wrap: anywhere;
        }

        .profile-summary-label,
        .profile-inline-badge {
            display: inline-flex;
            align-items: center;
            width: fit-content;
            min-height: 34px;
            padding: 0 12px;
            border-radius: 999px;
            background: var(--accent-light);
            color: var(--accent-strong);
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        .profile-summary-copy {
            display: grid;
            gap: 10px;
            align-content: start;
        }

        .profile-summary-plan {
            font-size: clamp(20px, 2vw, 28px);
            line-height: 1.1;
            letter-spacing: -0.03em;
            color: var(--text);
        }

        .profile-summary-meta {
            margin: 0;
            color: var(--text-muted);
            line-height: 1.55;
            font-size: 0.88rem;
        }

        .profile-hero-actions,
        .profile-subscription-actions,
        .admin-filter-tabs,
        .admin-message-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .profile-hero-actions {
            justify-content: flex-end;
            align-items: center;
            margin-top: 4px;
        }

        .profile-hero-actions .billing-primary-btn,
        .profile-hero-actions .billing-secondary-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
        }

        .profile-hero-actions form,
        .profile-subscription-actions form,
        .admin-message-actions form {
            margin: 0;
        }

        .profile-action-btn,
        .profile-submit-btn {
            width: auto;
            min-width: 170px;
            padding-inline: 18px;
        }

        .profile-hero-actions .profile-upgrade-btn,
        .profile-hero-actions .billing-primary-btn.profile-action-btn {
            width: auto;
            min-width: 0;
            flex: 0 0 auto;
            white-space: nowrap;
        }

        .profile-hero-actions .billing-secondary-btn.profile-action-btn {
            width: auto;
            min-width: 0;
            flex: 0 0 auto;
        }

        .profile-grid {
            grid-template-columns: minmax(0, 1fr);
            align-items: start;
            max-width: none;
        }

        .profile-card {
            padding: 0;
            border: 0;
            border-radius: 0;
            background: transparent;
        }

        .profile-pane {
            padding: 16px 18px;
            border-radius: 14px;
            background: color-mix(in srgb, var(--surface-strong) 94%, var(--surface-elevated));
            border: 1px solid color-mix(in srgb, var(--border) 80%, transparent);
        }

        .profile-grid > .profile-pane {
            display: flex;
            flex-direction: column;
            height: auto;
            min-height: 0;
        }

        .profile-card--details .profile-form,
        .profile-card--password .profile-form {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .profile-card--details .profile-submit-btn--save,
        .profile-card--password .profile-submit-btn {
            margin-top: 4px;
            align-self: start;
            width: auto;
            min-width: 7.5rem;
        }

        .profile-submit-btn[disabled]:not(.is-loading):not(.is-success) {
            display: none;
        }

        .profile-card--password,
        .profile-card-wide {
            width: 100%;
            max-width: none;
            justify-self: stretch;
        }

        .profile-method-list {
            list-style: none;
            margin: 0;
            padding: 0;
            display: grid;
        }

        .profile-method {
            display: flex;
            align-items: center;
            gap: 10px;
            color: var(--text);
            font-size: 0.88rem;
            line-height: 1.4;
            padding: 10px 0;
            border-bottom: 1px solid color-mix(in srgb, var(--border) 72%, transparent);
        }

        .profile-method:first-child {
            padding-top: 0;
        }

        .profile-method:last-child {
            padding-bottom: 0;
            border-bottom: 0;
        }

        .profile-method--action {
            flex-wrap: wrap;
        }

        .profile-method--action span {
            flex: 1 1 8rem;
            min-width: 0;
        }

        .profile-card-actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: flex-end;
            gap: 8px;
            margin-top: 14px;
            padding-top: 12px;
            border-top: 1px solid color-mix(in srgb, var(--border) 72%, transparent);
        }

        .profile-card-actions form {
            margin: 0;
        }

        .profile-mini-btn,
        a.profile-mini-btn,
        button.profile-mini-btn {
            width: auto;
            min-width: 0;
            min-height: 36px;
            padding: 0 14px;
            font-size: 0.82rem;
            font-weight: 700;
            text-decoration: none;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
        }

        .profile-method i {
            flex: 0 0 auto;
            margin-top: 0;
            width: 1.1rem;
            text-align: center;
            color: var(--text-muted);
        }

        .profile-place {
            display: grid;
            gap: 4px;
        }

        .profile-place__label,
        .profile-chip-row .profile-pref-title {
            margin: 0;
            font-size: 0.78rem;
            font-weight: 700;
            color: var(--text-muted);
        }

        .profile-place__value {
            margin: 0;
            font-size: 0.98rem;
            font-weight: 700;
            color: var(--text);
            overflow-wrap: anywhere;
        }

        .profile-place__meta {
            margin: 0;
            color: var(--text-muted);
            font-size: 0.82rem;
        }

        .profile-ai-block + .profile-ai-block {
            margin-top: 18px;
            padding-top: 16px;
            border-top: 1px solid color-mix(in srgb, var(--border) 90%, transparent);
        }

        .profile-card-head--nested {
            margin-bottom: 12px;
            padding-bottom: 0;
            border-bottom: 0;
        }

        .profile-card-head--nested h3 {
            margin: 0 0 4px;
            font-size: 1.02rem;
            letter-spacing: 0;
        }

        .profile-switch-row {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 8px 16px;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px solid color-mix(in srgb, var(--border) 70%, transparent);
        }

        .profile-switch-row:first-of-type {
            padding-top: 0;
        }

        .profile-switch-row .profile-pref-title {
            margin: 0;
            font-size: 0.9rem;
            font-weight: 650;
            color: var(--text);
        }

        .profile-switch {
            position: relative;
            width: 42px;
            height: 24px;
            padding: 0;
            border: 0;
            border-radius: 999px;
            background: color-mix(in srgb, var(--border) 88%, var(--text-muted));
            cursor: pointer;
            flex: 0 0 auto;
            transition: background 160ms ease;
        }

        .profile-switch::after {
            content: "";
            position: absolute;
            inset-block-start: 3px;
            inset-inline-start: 3px;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            background: #fff;
            box-shadow: 0 1px 3px color-mix(in srgb, var(--text) 18%, transparent);
            transition: transform 160ms ease;
        }

        .profile-switch[aria-pressed="true"] {
            background: var(--accent);
        }

        .profile-switch[aria-pressed="true"]::after {
            transform: translateX(18px);
        }

        html[dir="rtl"] .profile-switch[aria-pressed="true"]::after {
            transform: translateX(-18px);
        }

        .profile-switch:focus-visible,
        .profile-chip:focus-visible,
        .profile-text-link:focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 2px;
        }

        .profile-switch:disabled,
        .profile-chip:disabled {
            opacity: 0.55;
            cursor: wait;
        }

        .profile-chip-row {
            display: grid;
            gap: 8px;
            padding-top: 12px;
        }

        .profile-chip-group {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }

        .profile-chip {
            min-height: 32px;
            padding: 0 10px;
            border-radius: 999px;
            border: 1px solid color-mix(in srgb, var(--border) 90%, transparent);
            background: var(--field-bg);
            color: var(--text-muted);
            font-size: 0.78rem;
            font-weight: 650;
            cursor: pointer;
        }

        .profile-chip.is-selected,
        .profile-chip[aria-pressed="true"] {
            border-color: var(--accent);
            background: var(--accent);
            color: var(--text-on-accent);
        }

        .profile-facts {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px 20px;
            margin: 0;
        }

        .profile-facts > div {
            min-width: 0;
        }

        .profile-facts dt {
            margin: 0 0 2px;
            color: var(--text-muted);
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        .profile-facts dd {
            margin: 0;
            font-size: 0.92rem;
            font-weight: 650;
            overflow-wrap: anywhere;
        }

        .profile-text-link {
            display: inline;
            padding: 0;
            border: 0;
            background: transparent;
            color: var(--accent-strong);
            font-size: 0.84rem;
            font-weight: 650;
            text-decoration: underline;
            text-underline-offset: 3px;
            cursor: pointer;
        }

        .profile-text-link:hover {
            color: var(--text);
        }

        .profile-switch-row--stack {
            grid-template-columns: minmax(0, 1fr);
        }

        .profile-choice-grid--compact {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .profile-link-google.profile-action-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
            width: 100%;
            min-height: 44px;
            text-decoration: none;
        }

        .profile-pane > .profile-action-btn,
        .profile-pane > .billing-primary-btn,
        .profile-pane > .billing-secondary-btn {
            width: 100%;
            min-height: 44px;
            justify-content: center;
        }

        @media (min-width: 900px) {
            .profile-stage {
                width: min(100%, 52rem);
            }

            .profile-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                align-items: start;
            }

            .profile-facts {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }

            .profile-card-wide {
                grid-column: 1 / -1;
            }
        }

        .profile-card-head {
            margin-bottom: 12px;
            padding-bottom: 0;
            border-bottom: 0;
        }

        .profile-card-head--inline {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            justify-content: space-between;
            gap: 6px 12px;
        }

        .profile-card-head--inline h2 {
            margin-bottom: 0;
        }

        .profile-card-head--inline .profile-inline-actions,
        .profile-card-head--inline .profile-subscription-actions,
        .profile-card-head--inline .profile-card-actions {
            margin: 0;
            padding: 0;
            border: 0;
            width: auto;
            gap: 8px 12px;
        }

        .profile-card-head-split {
            display: flex;
            gap: 14px;
            align-items: flex-start;
            justify-content: space-between;
        }

        .profile-card-head h2,
        .admin-message-title-row h2 {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            margin-bottom: 0;
            font-size: 1rem;
            letter-spacing: -0.02em;
        }

        .profile-card-head h2 i,
        .admin-message-title-row h2 i {
            flex: 0 0 auto;
            color: var(--accent-strong);
            font-size: 1rem;
        }

        .profile-card-head p,
        .admin-message-head p {
            margin: 0;
            color: var(--text-muted);
            line-height: 1.55;
            font-size: 0.9rem;
        }

        .profile-form {
            display: grid;
            gap: 10px;
        }

        .profile-form .form-label {
            color: var(--text-muted);
            font-size: 0.8rem;
            font-weight: 600;
        }

        .profile-form .form-control {
            min-height: 42px;
            border-radius: 10px;
            border: 1px solid color-mix(in srgb, var(--border) 90%, transparent);
            background: var(--field-bg);
            color: var(--text);
            padding-inline: 15px;
            box-shadow: none;
        }

        .profile-form .form-control:hover {
            border-color: color-mix(in srgb, var(--border) 70%, var(--text-muted));
            background: color-mix(in srgb, var(--field-bg) 88%, var(--surface-elevated));
        }

        .profile-form .form-control:focus {
            border-color: var(--accent);
            background: var(--field-bg-strong);
            box-shadow: 0 0 0 0.2rem color-mix(in srgb, var(--accent) 18%, transparent);
            outline: none;
        }

        .profile-form .form-control.is-invalid {
            border-color: color-mix(in srgb, var(--danger-text) 55%, var(--border));
        }

        .profile-field {
            display: grid;
            gap: 0.45rem;
        }

        .profile-password-wrap {
            position: relative;
            display: grid;
        }

        .profile-password-input,
        .profile-form .profile-password-input.form-control {
            border: 1px solid color-mix(in srgb, var(--border) 90%, transparent);
            background: var(--field-bg);
            color: var(--text);
            padding-inline-end: 2.85rem;
            box-shadow: none;
        }

        .profile-password-input:hover,
        .profile-form .profile-password-input.form-control:hover {
            border-color: color-mix(in srgb, var(--border) 70%, var(--text-muted));
            background: color-mix(in srgb, var(--field-bg) 88%, var(--surface-elevated));
        }

        .profile-password-input:focus,
        .profile-form .profile-password-input.form-control:focus {
            border-color: var(--accent);
            background: var(--field-bg-strong);
            box-shadow: 0 0 0 0.2rem color-mix(in srgb, var(--accent) 18%, transparent);
            outline: none;
        }

        .profile-password-input.is-invalid,
        .profile-form .profile-password-input.form-control.is-invalid {
            border-color: color-mix(in srgb, var(--danger-text) 55%, var(--border));
        }

        .profile-submit-btn--save {
            justify-self: start;
            align-self: start;
        }

        .profile-password-toggle {
            position: absolute;
            inset-inline-end: 0.2rem;
            top: 50%;
            transform: translateY(-50%);
            width: 40px;
            height: 40px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 0;
            background: transparent;
            color: var(--text-muted);
            border-radius: 10px;
            cursor: pointer;
        }

        .profile-password-toggle:hover,
        .profile-password-toggle:focus-visible {
            color: var(--text);
            outline: none;
            background: color-mix(in srgb, var(--surface) 70%, transparent);
        }

        .profile-password-strength {
            display: grid;
            gap: 0.35rem;
            margin-top: 0.15rem;
        }

        .profile-password-strength__track {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.35rem;
        }

        .profile-password-strength__track span {
            height: 4px;
            border-radius: 999px;
            background: #e5e0db;
        }

        html[data-theme="dark"] .profile-password-strength__track span {
            background: color-mix(in srgb, var(--border) 80%, transparent);
        }

        html[data-theme="dark"] .profile-subscription-item,
        html[data-theme="sepia"] .profile-subscription-item {
            background: color-mix(in srgb, var(--surface-elevated) 88%, var(--surface-strong));
            border-color: color-mix(in srgb, var(--border) 80%, var(--accent) 12%);
        }

        html[data-theme="dark"] .profile-empty {
            background: color-mix(in srgb, var(--surface-elevated) 70%, transparent);
            border-color: color-mix(in srgb, var(--border) 70%, transparent);
        }

        html[data-theme="dark"] .profile-method,
        html[data-theme="dark"] .profile-place__value,
        html[data-theme="dark"] .profile-pref-value {
            color: var(--text);
        }

        html[data-theme="light"] .profile-pane,
        html[data-theme="sepia"] .profile-pane {
            background: var(--surface-strong);
            border-color: color-mix(in srgb, var(--border) 88%, var(--text) 6%);
            box-shadow: 0 1px 2px color-mix(in srgb, var(--text) 4%, transparent);
        }

        html[data-theme="light"] .profile-form .form-control,
        html[data-theme="sepia"] .profile-form .form-control,
        html[data-theme="light"] .profile-password-input,
        html[data-theme="sepia"] .profile-password-input {
            background: var(--field-bg);
            border-color: color-mix(in srgb, var(--border) 80%, var(--text) 8%);
        }

        html[data-theme="light"] .profile-method,
        html[data-theme="sepia"] .profile-method {
            color: var(--text);
        }

        .profile-password-strength[data-level="weak"] .profile-password-strength__track span:nth-child(1) {
            background: #c47a6a;
        }

        .profile-password-strength[data-level="fair"] .profile-password-strength__track span:nth-child(-n+2) {
            background: #c4a35a;
        }

        .profile-password-strength[data-level="strong"] .profile-password-strength__track span {
            background: #5f7d5a;
        }

        .profile-password-strength__label {
            margin: 0;
            font-size: 0.78rem;
            font-weight: 650;
            color: var(--text-muted);
        }

        .profile-password-strength[data-level="weak"] .profile-password-strength__label { color: var(--danger, #b55041); }
        .profile-password-strength[data-level="fair"] .profile-password-strength__label { color: #9a7a2f; }
        .profile-password-strength[data-level="strong"] .profile-password-strength__label { color: #4f6d4c; }

        .profile-field-error {
            min-height: 1.1em;
            margin: 0;
            font-size: 0.8rem;
            color: var(--danger, #b55041);
        }

        .profile-field-error:empty {
            display: none;
        }

        .profile-submit-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
            transition:
                opacity 200ms ease,
                filter 200ms ease,
                transform 200ms ease,
                background 200ms ease,
                border-color 200ms ease,
                box-shadow 200ms ease;
        }

        .profile-page .profile-submit-btn[hidden],
        .profile-page .profile-submit-btn[disabled]:not(.is-loading):not(.is-success) {
            display: none !important;
        }

        .profile-submit-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none;
            filter: grayscale(0.15);
            box-shadow: none;
        }

        .profile-submit-btn:not(:disabled) {
            opacity: 1;
            filter: none;
        }

        .profile-submit-btn.is-loading,
        .profile-submit-btn.is-success {
            opacity: 1;
            cursor: wait;
        }

        .profile-submit-btn.is-success {
            cursor: default;
            border-color: color-mix(in srgb, #5f7d5a 55%, var(--accent));
            background: color-mix(in srgb, #5f7d5a 88%, var(--accent));
        }

        .profile-submit-btn__state {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
        }

        .profile-submit-btn__spinner {
            display: inline-block;
            animation: profile-spin 0.8s linear infinite;
        }

        @keyframes profile-spin {
            to { transform: rotate(360deg); }
        }

        .profile-toast {
            position: sticky;
            top: calc(var(--nav-h, 64px) + 12px);
            z-index: 20;
            width: fit-content;
            max-width: min(100%, 28rem);
            margin-inline: auto;
            padding: 0.75rem 1rem;
            border-radius: 14px;
            border: 1px solid color-mix(in srgb, #5f7d5a 28%, var(--border));
            background: color-mix(in srgb, #5f7d5a 14%, var(--surface-strong));
            color: var(--text);
            font-size: 0.9rem;
            font-weight: 600;
            box-shadow: 0 8px 24px rgba(60, 53, 48, 0.08);
            opacity: 0;
            transform: translateY(-6px);
            transition: opacity 180ms ease, transform 180ms ease;
            pointer-events: none;
        }

        .profile-toast.is-visible {
            opacity: 1;
            transform: translateY(0);
        }

        .profile-subscription-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }

        .profile-subscription-item {
            padding: 16px;
            border-radius: 1rem;
            background: var(--surface, #fff);
            border: 1px solid color-mix(in srgb, var(--border) 82%, transparent);
            box-shadow: none;
        }

        .profile-subscription-item span {
            display: block;
            margin-bottom: 8px;
            color: var(--text-muted);
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .profile-subscription-item strong {
            font-size: 18px;
            line-height: 1.35;
            font-weight: 650;
        }

        .profile-subscription-placeholder {
            color: var(--text-muted);
            font-size: 15px;
            font-weight: 500;
        }

        .profile-subscription-note {
            margin: 16px 0 0;
            padding: 12px 14px;
            border-radius: 16px;
            background: var(--accent-light);
            border: 1px solid color-mix(in srgb, var(--accent) 18%, var(--border));
            color: var(--accent-strong);
        }

        .profile-subscription-actions {
            margin-top: 0;
        }

        .admin-message-list {
            display: grid;
            gap: 16px;
        }

        .admin-message-card {
            display: grid;
            gap: 18px;
        }

        .admin-message-head {
            display: flex;
            gap: 14px;
            justify-content: space-between;
            align-items: flex-start;
        }

        .admin-message-title-row {
            display: flex;
            gap: 12px;
            align-items: center;
            flex-wrap: wrap;
        }

        .admin-message-status {
            padding: 6px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 800;
            text-transform: uppercase;
        }

        .admin-message-status-pending {
            background: var(--warning-bg);
            color: var(--warning-text);
        }

        .admin-message-status-resolved {
            background: var(--success-bg);
            color: var(--success-text);
        }

        .admin-message-body {
            padding: 18px;
            border-radius: 16px;
            background: var(--surface);
            border: 1px solid var(--border);
            line-height: 1.7;
            white-space: pre-wrap;
        }

        .admin-filter-active {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-light);
        }

        .admin-pagination {
            margin-top: 20px;
        }

        .billing-debug {
            display: grid;
            gap: 6px;
            margin-bottom: 18px;
            padding: 14px 16px;
            border-radius: 8px;
            border: 1px dashed var(--border);
            background: color-mix(in srgb, var(--surface-elevated) 84%, transparent);
            color: var(--text-muted);
            font-size: 12px;
        }

        .billing-debug strong {
            color: var(--text);
            font-size: 13px;
        }

        .billing-hero {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(260px, 360px);
            gap: 24px;
            align-items: stretch;
            margin-bottom: 28px;
        }

        .billing-kicker {
            display: inline-flex;
            margin-bottom: 12px;
            color: var(--accent);
            font-weight: 700;
            font-size: 13px;
            text-transform: uppercase;
        }

        .billing-hero h1 {
            max-width: 760px;
            font-size: clamp(32px, 4vw, 56px);
            line-height: 1.02;
            margin-bottom: 14px;
            letter-spacing: 0;
        }

        .billing-hero p,
        .billing-status-panel small,
        .billing-card small {
            color: var(--text-muted);
        }

        .billing-status-panel,
        .billing-card {
            background: var(--surface-strong);
            border: 1px solid var(--border);
            border-radius: 8px;
        }

        .billing-status-panel {
            padding: 22px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .billing-status-panel span {
            color: var(--text-muted);
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .billing-status-panel strong {
            font-size: 30px;
            line-height: 1;
        }

        .billing-alert {
            border-radius: 8px;
            padding: 14px 16px;
            margin-bottom: 18px;
            font-weight: 600;
        }

        .billing-confirmation {
            display: flex;
            gap: 18px;
            align-items: center;
            justify-content: space-between;
            border-radius: 8px;
            padding: 20px 22px;
            margin-bottom: 18px;
            background: var(--success-bg);
            color: var(--success-text);
            border: 1px solid color-mix(in srgb, var(--success-text) 22%, var(--border));
        }

        .billing-confirmation h2 {
            margin: 4px 0 8px;
            font-size: 22px;
            color: inherit;
        }

        .billing-confirmation p {
            margin: 0;
            color: inherit;
            opacity: 0.85;
        }

        .billing-confirmation-kicker {
            display: inline-flex;
            font-size: 12px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }

        .billing-confirmation-actions {
            display: grid;
            gap: 10px;
            min-width: 240px;
        }

        .billing-confirmation-actions form {
            margin: 0;
        }

        .billing-alert-success {
            background: var(--success-bg);
            color: var(--success-text);
            border: 1px solid color-mix(in srgb, var(--success-text) 22%, var(--border));
        }

        .billing-alert-error {
            background: var(--danger-bg);
            color: var(--danger-text);
            border: 1px solid color-mix(in srgb, var(--danger-text) 20%, var(--border));
        }

        .billing-alert-info {
            background: var(--accent-light);
            color: var(--accent-strong);
            border: 1px solid color-mix(in srgb, var(--accent) 20%, var(--border));
        }

        .billing-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
        }

        .billing-card {
            position: relative;
            padding: 24px;
            display: flex;
            flex-direction: column;
            min-height: 430px;
            min-width: 0;
        }

        .billing-card-featured {
            border-color: var(--accent);
        }

        .billing-card-selected {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-light);
        }

        .billing-pill {
            align-self: flex-start;
            border-radius: 999px;
            background: var(--accent-light);
            color: var(--accent-strong);
            padding: 6px 10px;
            font-size: 12px;
            font-weight: 800;
            margin-bottom: 14px;
        }

        .billing-card-head i {
            color: var(--accent);
            font-size: 28px;
        }

        .billing-card h2 {
            margin: 12px 0 8px;
            font-size: 24px;
        }

        .billing-price {
            color: var(--accent);
            font-size: 34px;
            font-weight: 800;
            line-height: 1;
        }

        .billing-price span {
            color: var(--text-muted);
            font-size: 15px;
            font-weight: 600;
        }

        .billing-card ul {
            list-style: none;
            padding: 0;
            margin: 22px 0;
            display: grid;
            gap: 12px;
        }

        .billing-card li {
            display: flex;
            gap: 10px;
            color: var(--text-muted);
            line-height: 1.35;
        }

        .billing-card li i {
            color: var(--accent);
            flex: 0 0 auto;
        }

        .billing-actions {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            margin-top: auto;
        }

        .billing-actions form {
            min-width: 0;
        }

        .billing-primary-btn,
        .billing-secondary-btn,
        .billing-link-btn {
            min-height: 44px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-weight: 800;
            text-decoration: none;
            width: 100%;
            cursor: pointer;
        }

        .billing-primary-btn {
            border: 1px solid var(--accent);
            background: var(--accent);
            color: var(--text-on-accent);
        }

        .billing-secondary-btn,
        .billing-link-btn {
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text);
        }

        .billing-link-btn {
            margin-top: 8px;
        }

        .profile-page .profile-subscription-actions {
            display: flex;
            flex-direction: column;
            align-items: stretch;
            gap: 0.6rem;
            width: 100%;
            margin-top: 0.85rem;
        }

        .profile-page .profile-subscription-actions form,
        .profile-page .profile-subscription-actions .profile-action-btn {
            width: 100%;
            min-width: 0;
        }

        .billing-plan-selected-action {
            box-shadow: 0 0 0 3px var(--accent-light);
        }

        /* Mobile drawer affordances stay inert outside the collapsed-nav breakpoint. */
        .nav-links-desktop .nav-link-icon,
        .nav-links-desktop .nav-link-chevron,
        .nav-links-desktop .nav-link-copy small,
        .mobile-nav-only {
            display: none !important;
        }

        .nav-links-desktop .nav-link-copy,
        .nav-links-desktop .nav-link-copy strong,
        .nav-links-desktop .nav-link-copy .nav-link-label {
            display: inline;
            font: inherit;
            color: inherit;
        }

        @media (max-width: 767.98px) {
            .app-navbar {
                /* Shell owns horizontal inset — avoid double padding that squeezes actions */
                padding-inline: 0;
                z-index: var(--bs-offcanvas-zindex, 1045);
                max-width: 100%;
                overflow-x: clip;
            }

            html[data-theme="dark"] .app-navbar,
            [data-theme="dark"] .app-navbar {
                background: var(--bg) !important;
                background-color: var(--bg) !important;
                background-image: none !important;
            }

            .navbar-shell {
                box-sizing: border-box;
                width: 100%;
                max-width: 100%;
                margin: 0;
                overflow-x: clip;
            }

            .navbar-quick-actions {
                overflow: visible;
                background: transparent;
                /* Keep the hamburger fully inside the cell */
                padding-inline-end: 0.1rem;
            }

            .navbar-toggler {
                box-sizing: border-box;
                flex-shrink: 0;
            }

            .app-navbar-logo {
                height: 40px;
                max-width: min(42vw, 10rem);
            }

            .app-navbar-logo--mark {
                max-width: 32px;
            }

            .app-navbar .offcanvas-lg {
                --bs-offcanvas-width: 100%;
                width: 100% !important;
                max-width: 100% !important;
                z-index: var(--bs-offcanvas-zindex, 1045) !important;
            }

            html[dir="rtl"] .app-navbar .offcanvas-lg.offcanvas-end {
                right: auto;
                left: 0;
                transform: translateX(-100%);
                border-right: 0;
                border-left: var(--bs-offcanvas-border-width) solid var(--bs-offcanvas-border-color);
            }

            html[dir="rtl"] .app-navbar .offcanvas-lg.offcanvas-end.show,
            html[dir="rtl"] .app-navbar .offcanvas-lg.offcanvas-end.showing {
                transform: none;
            }

            #mainContent,
            .profile-page,
            .admin-page,
            .billing-page,
            .profile-stage,
            .profile-hero-card,
            .profile-hero-copy,
            .profile-hero-summary,
            .profile-grid,
            .profile-pane,
            .profile-subscription-grid,
            .billing-hero,
            .billing-status-panel,
            .billing-confirmation,
            .billing-grid,
            .billing-card {
                box-sizing: border-box;
                width: 100%;
                max-width: 100%;
                min-width: 0;
            }

            .profile-page,
            .admin-page,
            .billing-page {
                padding-block: 16px 20px;
            }

            .profile-stage {
                gap: 12px;
            }

            .profile-account {
                gap: 12px;
            }

            .profile-account__header {
                display: grid;
                gap: 4px;
                padding-inline: 2px;
            }

            .profile-account__header h2 {
                font-size: 1.35rem;
                letter-spacing: -0.03em;
            }

            .profile-account .profile-card-head h2 {
                font-size: 1.15rem;
            }

            .profile-hero-card,
            .profile-grid,
            .profile-pref-grid,
            .billing-hero,
            .billing-grid {
                grid-template-columns: minmax(0, 1fr);
            }

            .profile-security {
                flex-wrap: wrap;
                flex-direction: column;
                gap: 16px;
            }

            .profile-card--password .profile-password-form,
            .profile-signin-methods {
                flex: 1 1 auto;
                max-width: none;
                width: 100%;
            }

            .profile-hero-card {
                gap: 12px;
                padding: 0;
                border-radius: 0;
                background: transparent;
                border: 0;
            }

            .profile-hero-card::after {
                right: 0;
                bottom: 0;
                width: min(54vw, 180px);
                height: min(54vw, 180px);
            }

            .admin-page-head h1,
            .billing-hero h1 {
                font-size: clamp(1.65rem, 7vw, 2.1rem);
                line-height: 1.08;
                overflow-wrap: break-word;
            }

            .profile-hero-copy h1 {
                font-size: 1.15rem;
                line-height: 1.2;
                overflow-wrap: break-word;
            }

            .profile-hero-copy p,
            .profile-summary-meta,
            .profile-card-head p,
            .admin-page-head p,
            .billing-hero p,
            .billing-card li,
            .billing-card small {
                overflow-wrap: break-word;
            }

            .profile-hero-summary,
            .profile-pane,
            .billing-status-panel,
            .billing-card {
                padding: 14px;
                border-radius: 16px;
            }

            .profile-grid {
                gap: 12px;
            }

            .profile-card-head-split,
            .admin-page-head,
            .admin-message-head,
            .billing-confirmation {
                align-items: stretch;
                flex-direction: column;
            }

            .profile-hero-summary {
                display: flex;
                flex-direction: column;
                gap: 16px;
                align-items: stretch;
            }

            .profile-hero-actions,
            .profile-subscription-actions,
            .admin-message-actions,
            .billing-confirmation-actions {
                display: flex;
                flex-direction: column;
                gap: 12px;
                width: 100%;
                min-width: 0;
            }

            .profile-hero-actions form,
            .profile-subscription-actions form,
            .admin-message-actions form,
            .profile-action-btn,
            .billing-confirmation-actions,
            .billing-confirmation-actions form {
                width: 100%;
                min-width: 0;
                justify-self: stretch;
            }

            .profile-submit-btn:not([disabled]),
            .profile-submit-btn.is-loading,
            .profile-submit-btn.is-success {
                width: 100%;
                min-width: 0;
                justify-self: stretch;
            }

            .profile-hero-actions .profile-action-btn,
            .profile-hero-actions .profile-upgrade-btn {
                width: 100%;
                min-width: 0;
                min-height: 44px;
            }

            .profile-card--details {
                padding-bottom: calc(16px + env(safe-area-inset-bottom, 0px));
            }

            .profile-submit-btn--save:not([disabled]),
            .profile-submit-btn--save.is-loading,
            .profile-submit-btn--save.is-success {
                position: sticky;
                bottom: max(12px, env(safe-area-inset-bottom, 0px));
                z-index: 30;
                width: 100%;
                min-height: 48px;
                justify-self: stretch;
                box-shadow:
                    0 0 0 1px color-mix(in srgb, var(--accent) 18%, transparent),
                    0 10px 28px color-mix(in srgb, var(--text) 16%, transparent);
            }

            .profile-subscription-grid {
                grid-template-columns: 1fr;
                gap: 10px;
            }

            .profile-subscription-item {
                min-width: 0;
                padding: 13px;
                border-radius: 16px;
            }

            .profile-subscription-item strong {
                font-size: 17px;
                overflow-wrap: break-word;
            }

            .admin-page-head,
            .billing-hero {
                gap: 14px;
                margin-bottom: 18px;
            }

            .admin-message-body {
                padding: 14px;
                overflow-wrap: anywhere;
            }

            .billing-confirmation {
                gap: 14px;
                padding: 16px;
            }

            .billing-confirmation-actions {
                min-width: 0;
            }

            .billing-grid {
                gap: 14px;
            }

            .billing-card {
                min-height: 0;
            }

            .billing-actions {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            /* Canonical four-column phone grid for the shared application shell. */
            .navbar-shell {
                --app-mobile-grid: repeat(4, minmax(0, 1fr));
                --app-mobile-gap: clamp(8px, 2.4vw, 12px);
                display: grid !important;
                grid-template-columns: var(--app-mobile-grid);
                gap: var(--app-mobile-gap) !important;
                align-items: center;
            }

            body.mutqin-early-access-nav .app-navbar .navbar-shell {
                display: flex !important;
                grid-template-columns: none !important;
                justify-content: space-between;
                gap: 0.65rem;
                min-height: 56px;
                padding-block: 6px;
            }

            body.mutqin-early-access-nav .waiting-list-minimal-nav--desktop {
                display: none !important;
            }

            .app-navbar #earlyAccessNavbar.early-access-mobile-offcanvas {
                display: grid;
                grid-template-rows: auto minmax(0, 1fr);
                --bs-offcanvas-width: 100%;
                --bs-offcanvas-bg: var(--surface-strong);
                width: 100% !important;
                max-width: 100% !important;
                background: var(--surface-strong);
                background-image: none;
                border-inline-start: 0;
                box-shadow: none;
                z-index: var(--bs-offcanvas-zindex, 1045) !important;
            }

            .navbar-brand {
                grid-column: 1 / span 2;
                min-width: 0;
                justify-self: start;
            }

            .navbar-quick-actions {
                grid-column: 3 / -1;
                display: flex !important;
                flex-wrap: nowrap;
                align-items: center;
                justify-content: flex-end;
                gap: clamp(4px, 1.6vw, 8px) !important;
                min-width: 0;
                max-width: 100%;
                overflow: visible;
                background: transparent;
            }

            .navbar-quick-actions > .dropdown:not(.global-lang-switcher):not(.global-theme-switcher),
            .navbar-quick-actions > button:not(.app-lang-toggle) {
                flex: 0 0 auto;
                width: var(--tap);
                min-width: var(--tap);
                max-width: var(--tap);
                box-sizing: border-box;
            }

            .navbar-inline-tools > .global-theme-switcher,
            .navbar-quick-actions > .global-theme-switcher {
                flex: 0 0 auto;
                width: var(--tap);
                min-width: var(--tap);
                max-width: var(--tap);
                overflow: visible;
            }

            .navbar-inline-tools > .global-lang-switcher,
            .navbar-quick-actions > .global-lang-switcher {
                flex: 0 0 auto;
                width: var(--tap) !important;
                min-width: var(--tap);
                max-width: var(--tap);
            }

            /* Large phones (Pixel 9 Pro, Pixel 7, Galaxy S24): show language label again. */
            @media (min-width: 400px) and (max-width: 767.98px) {
                .navbar-inline-tools > .global-lang-switcher,
                .navbar-quick-actions > .global-lang-switcher {
                    width: auto !important;
                    min-width: var(--tap);
                    max-width: min(38vw, 10rem);
                }

                .navbar-quick-actions .app-lang-toggle {
                    width: auto;
                    min-width: var(--tap);
                    max-width: 100%;
                    padding-inline: 0.5rem 0.65rem;
                    gap: 0.35rem;
                    justify-content: flex-start;
                }

                .navbar-quick-actions .app-lang-label {
                    display: inline;
                    max-width: 4.25rem;
                    font-size: 0.78rem;
                }

                .navbar-quick-actions .app-lang-chevron {
                    display: inline-flex;
                }
            }

            /* Compact phones: flag-only language control to prevent navbar overflow. */
            @media (max-width: 399.98px) {
                .navbar-quick-actions .app-lang-label,
                .navbar-quick-actions .app-lang-chevron {
                    display: none;
                }
            }

            .app-navbar .offcanvas-lg {
                display: grid;
                grid-template-rows: auto minmax(0, 1fr);
                --bs-offcanvas-width: 100%;
                --bs-offcanvas-bg: var(--surface-strong);
                width: 100% !important;
                max-width: 100% !important;
                background: var(--surface-strong);
                background-image: none;
                border-inline-start: 0;
                box-shadow: none;
            }

            /* Opaque menu panel — translucent --surface was showing mushaf through */
            html[data-theme="dark"] .app-navbar .offcanvas-lg,
            [data-theme="dark"] .app-navbar .offcanvas-lg,
            html[data-theme="dark"] .app-navbar .offcanvas-lg.show,
            [data-theme="dark"] .app-navbar .offcanvas-lg.show,
            html[data-theme="dark"] .app-navbar .offcanvas-lg .offcanvas-header,
            [data-theme="dark"] .app-navbar .offcanvas-lg .offcanvas-header,
            html[data-theme="dark"] .app-navbar .offcanvas-lg .offcanvas-body,
            [data-theme="dark"] .app-navbar .offcanvas-lg .offcanvas-body,
            html[data-theme="dark"] #primaryNavbar,
            [data-theme="dark"] #primaryNavbar,
            html[data-theme="dark"] #primaryNavbar .offcanvas-header,
            [data-theme="dark"] #primaryNavbar .offcanvas-header,
            html[data-theme="dark"] #primaryNavbar .offcanvas-body,
            [data-theme="dark"] #primaryNavbar .offcanvas-body,
            html[data-theme="dark"] #earlyAccessNavbar,
            [data-theme="dark"] #earlyAccessNavbar,
            html[data-theme="dark"] #earlyAccessNavbar .offcanvas-header,
            [data-theme="dark"] #earlyAccessNavbar .offcanvas-header,
            html[data-theme="dark"] #earlyAccessNavbar .offcanvas-body,
            [data-theme="dark"] #earlyAccessNavbar .offcanvas-body {
                --bs-offcanvas-bg: var(--bg);
                background: var(--bg) !important;
                background-color: var(--bg) !important;
                background-image: none !important;
                opacity: 1 !important;
            }

            .app-navbar             .offcanvas-header {
                display: grid;
                grid-template-columns: minmax(0, 1fr) auto;
                gap: 10px;
                align-items: center;
                min-height: 56px;
                padding: max(12px, env(safe-area-inset-top)) 16px 12px;
                border-bottom: 1px solid var(--border);
            }

            .offcanvas-header:has(.mobile-nav-header-actions) {
                grid-template-columns: minmax(0, 1fr) auto;
            }

            .mobile-nav-identity {
                display: flex;
                align-items: center;
                gap: 12px;
                min-width: 0;
            }

            .mobile-nav-identity-avatar {
                flex: 0 0 auto;
                width: 40px;
                height: 40px;
                font-size: 0.95rem;
            }

            .mobile-nav-identity-copy {
                min-width: 0;
            }

            .mobile-nav-identity .offcanvas-title {
                margin: 0;
                color: var(--text);
                font-size: 1.05rem;
                font-weight: 650;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }

            .mobile-nav-identity-meta {
                color: var(--text-subtle);
                font-size: 0.74rem;
                line-height: 1.3;
            }

            /* Single menu trigger on phone: hide the separate profile control. */
            .navbar-quick-actions > #userDropdown {
                display: none !important;
            }

            .app-navbar .offcanvas-body {
                display: grid !important;
                grid-template-columns: var(--app-mobile-grid);
                grid-auto-rows: max-content;
                align-content: start;
                gap: 16px;
                padding: 16px 14px calc(20px + env(safe-area-inset-bottom)) !important;
                overflow-x: hidden;
                overflow-y: auto;
                overscroll-behavior: contain;
            }

            .app-navbar .offcanvas-body > * {
                grid-column: 1 / -1;
                min-width: 0;
            }

            .nav-links-desktop,
            .app-auth-links--drawer {
                display: grid !important;
                grid-template-columns: minmax(0, 1fr);
                gap: 8px !important;
                width: 100%;
            }

            .navbar-nav-shell {
                width: 100%;
                min-width: 0;
            }

            .app-navbar .offcanvas-body .nav-link {
                display: grid;
                grid-template-columns: 44px minmax(0, 1fr) 20px;
                gap: 10px;
                align-items: center;
                width: 100%;
                min-width: 0;
                min-height: 60px;
                padding: 8px 10px;
                color: var(--text);
                font-family: inherit;
                font-weight: 500;
                line-height: 1.2;
                text-align: start;
                border: 1px solid transparent;
                border-radius: 14px;
            }

            .app-navbar .offcanvas-body .nav-link:hover,
            .app-navbar .offcanvas-body .nav-link:focus-visible {
                color: var(--text);
                background: var(--surface-2);
                border-color: var(--border);
            }

            .app-navbar .offcanvas-body .app-auth-link--register {
                background: var(--accent);
                color: var(--text-on-accent) !important;
                border-color: transparent;
                font-weight: 700;
            }

            .app-navbar .offcanvas-body .app-auth-link--register:hover,
            .app-navbar .offcanvas-body .app-auth-link--register:focus-visible {
                background: var(--accent-strong, var(--accent));
                color: var(--text-on-accent) !important;
            }

            .app-navbar .offcanvas-body .nav-link.active {
                color: var(--text);
                background: color-mix(in srgb, var(--accent) 10%, var(--surface-soft));
                border-color: color-mix(in srgb, var(--accent) 32%, var(--border-strong));
                box-shadow: inset 3px 0 0 var(--accent-strong);
            }

            html[dir="rtl"] .app-navbar .offcanvas-body .nav-link.active {
                box-shadow: inset -3px 0 0 var(--accent-strong);
            }

            .app-navbar .offcanvas-body .nav-link-icon {
                display: grid !important;
                grid-column: 1;
                place-items: center;
                width: 44px;
                height: 44px;
                border-radius: 12px;
                background: var(--surface-soft);
                border: 1px solid color-mix(in srgb, var(--border) 88%, transparent);
                color: var(--accent-strong);
                font-size: 1.1rem;
            }

            .app-navbar .offcanvas-body .nav-link-copy {
                display: grid !important;
                grid-column: 2;
                gap: 2px;
                width: 100%;
                min-width: 0;
            }

            .app-navbar .offcanvas-body .nav-link-copy strong,
            .app-navbar .offcanvas-body .nav-link-copy .nav-link-label {
                display: block;
                color: inherit;
                font-size: 0.96rem;
                line-height: 1.2;
                white-space: normal;
                word-break: normal;
                overflow-wrap: break-word;
            }

            .app-navbar .offcanvas-body .nav-link-copy small {
                display: block !important;
                color: var(--text-subtle);
                font-size: 0.74rem;
                line-height: 1.3;
                white-space: normal;
                word-break: normal;
                overflow-wrap: break-word;
            }

            .app-navbar .offcanvas-body .nav-link-chevron {
                display: block !important;
                grid-column: 3;
                justify-self: end;
                color: var(--text-subtle);
            }

            .app-navbar .offcanvas-body .nav-link > span:not(.nav-link-copy) {
                grid-column: 2 / -1;
                min-width: 0;
                white-space: normal;
                word-break: normal;
            }

            html[dir="rtl"] .app-navbar .offcanvas-body .nav-link-chevron {
                transform: scaleX(-1);
            }

            .mobile-nav-only {
                display: grid !important;
            }

            .mobile-nav-account {
                display: grid;
                gap: 8px;
                padding-top: 12px;
                border-top: 1px solid var(--border);
            }

            .mobile-nav-section-label {
                color: var(--text-subtle);
                font-size: 0.72rem;
                font-weight: 800;
                letter-spacing: 0.1em;
                text-transform: uppercase;
            }

            .mobile-nav-account form {
                margin: 0;
                min-width: 0;
            }

            .app-navbar .offcanvas-body .mobile-nav-logout {
                grid-template-columns: 44px minmax(0, 1fr);
                width: 100%;
                border: 0;
                background: transparent;
            }

            .profile-stage,
            .profile-hero-card,
            .profile-grid,
            .profile-subscription-grid,
            .profile-hero-actions,
            .profile-subscription-actions,
            .admin-page-head,
            .admin-message-head,
            .admin-message-actions,
            .billing-hero,
            .billing-confirmation,
            .billing-confirmation-actions,
            .billing-grid,
            .billing-actions {
                display: grid !important;
                grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
                gap: clamp(8px, 2.4vw, 12px) !important;
                min-width: 0;
            }

            .profile-stage > *,
            .profile-grid > *,
            .billing-grid > * {
                grid-column: 1 / -1;
                min-width: 0;
            }

            .profile-hero-copy {
                grid-column: 1 / span 2;
            }

            .profile-hero-summary {
                grid-column: 3 / -1;
            }

            .admin-page-head h1,
            .billing-hero h1 {
                font-size: clamp(1.5rem, 7.8vw, 2.35rem);
                line-height: 1.02;
            }

            .profile-page .profile-hero-copy h1 {
                font-size: 1.15rem;
                line-height: 1.2;
            }

            .profile-hero-actions > *,
            .profile-subscription-actions > *,
            .admin-message-actions > * {
                grid-column: span 2;
                width: 100%;
                min-width: 0;
            }

            .profile-action-btn,
            .profile-submit-btn {
                width: 100%;
                min-width: 0;
                justify-self: stretch;
            }

            .profile-card-head-split {
                display: grid;
                grid-template-columns: minmax(0, 1fr) auto;
                gap: 10px;
                align-items: start;
            }

            .profile-subscription-grid > * {
                grid-column: 1 / -1;
            }

            .admin-page-head > :first-child,
            .admin-message-head > :first-child,
            .billing-confirmation > :first-child {
                grid-column: 1 / span 3;
            }

            .admin-page-head > :last-child,
            .admin-message-head > :last-child,
            .billing-confirmation > :last-child {
                grid-column: 4 / -1;
            }

            .billing-hero > :first-child {
                grid-column: 1 / span 2;
            }

            .billing-hero > .billing-status-panel {
                grid-column: 3 / -1;
            }

            .billing-confirmation-actions > *,
            .billing-actions > * {
                grid-column: span 2;
                min-width: 0;
            }

            .billing-card {
                display: grid;
                grid-template-columns: repeat(4, minmax(0, 1fr));
                gap: 10px;
            }

            .billing-card > * {
                grid-column: 1 / -1;
                min-width: 0;
            }

            .billing-card ul {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
            }

            .billing-card li {
                min-width: 0;
            }

            /* Profile: override phone 4-col shell so plan CTA and sections stack cleanly */
            .profile-stage {
                display: flex !important;
                flex-direction: column !important;
                gap: 12px !important;
                grid-template-columns: unset !important;
            }

            .profile-account {
                display: flex !important;
                flex-direction: column !important;
                gap: 12px !important;
                grid-column: 1 / -1;
                min-width: 0;
            }

            .profile-hero-card {
                display: flex !important;
                flex-direction: column !important;
                gap: 12px !important;
                grid-template-columns: unset !important;
                padding: 0 !important;
                background: transparent !important;
                border: 0 !important;
            }

            .profile-hero-copy,
            .profile-hero-summary {
                grid-column: auto !important;
                width: 100%;
            }

            .profile-hero-summary {
                display: flex !important;
                flex-direction: column !important;
                gap: 16px !important;
                grid-template-columns: unset !important;
            }

            .profile-summary-copy {
                width: 100%;
            }

            .profile-hero-actions {
                display: flex !important;
                flex-direction: column !important;
                gap: 12px !important;
                width: 100%;
                margin-top: 0;
                grid-template-columns: unset !important;
            }

            .profile-hero-actions > * {
                grid-column: auto !important;
                width: 100%;
            }

            .profile-grid {
                display: flex !important;
                flex-direction: column !important;
                gap: 12px !important;
                grid-template-columns: unset !important;
            }

            .profile-card-head--inline {
                display: flex !important;
                flex-direction: row !important;
                flex-wrap: wrap;
                align-items: center;
            }

            .profile-page .profile-subscription-actions,
            .profile-page .profile-card-actions {
                display: flex !important;
                flex-direction: column !important;
                flex-wrap: nowrap;
                gap: 8px !important;
                width: 100%;
                margin-top: 12px !important;
                grid-template-columns: unset !important;
            }

            .profile-page .profile-card-head--inline .profile-subscription-actions,
            .profile-page .profile-card-head--inline .profile-card-actions {
                width: auto !important;
                margin-top: 0 !important;
            }

            .profile-page .profile-subscription-actions > *,
            .profile-page .profile-card-actions > *,
            .profile-page .profile-subscription-actions .profile-action-btn {
                grid-column: auto !important;
                width: 100%;
                min-width: 0;
            }

            .profile-page .profile-mini-btn {
                width: auto;
                min-width: 0;
            }

            .profile-facts {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .profile-pref-grid {
                display: grid !important;
                grid-template-columns: minmax(0, 1fr) !important;
                gap: 16px !important;
            }

            .profile-security {
                flex-wrap: wrap;
                flex-direction: column;
                gap: 16px;
            }

            .profile-hero-identity {
                align-items: center;
            }

            .profile-grid > * {
                grid-column: auto !important;
                width: 100%;
            }

            .profile-card-wide {
                margin-top: 0;
            }
        }

        @media (max-width: 479.98px) {
            .profile-hero-copy,
            .profile-hero-summary {
                grid-column: 1 / -1;
            }

            .profile-hero-summary {
                display: flex !important;
                flex-direction: column !important;
                gap: 16px;
                align-items: stretch;
            }

            .profile-summary-copy {
                grid-column: 1 / -1;
            }

            .profile-hero-summary > .profile-hero-actions {
                grid-column: 1 / -1;
                display: flex !important;
                flex-direction: column !important;
                justify-content: stretch;
                width: 100%;
            }

            .profile-hero-summary .profile-action-btn,
            .profile-hero-summary .profile-upgrade-btn {
                width: 100%;
                min-width: 0;
                min-height: 44px;
            }
        }

        @media (max-width: 349.98px) {
            .profile-subscription-grid,
            .billing-actions {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }

            .profile-hero-copy,
            .profile-hero-summary,
            .billing-hero > :first-child,
            .billing-hero > .billing-status-panel,
            .admin-page-head > :first-child,
            .admin-page-head > :last-child,
            .admin-message-head > :first-child,
            .admin-message-head > :last-child,
            .billing-confirmation > :first-child,
            .billing-confirmation > :last-child {
                grid-column: 1 / -1;
            }

            .profile-subscription-grid > *,
            .billing-actions > * {
                grid-column: 1 / -1;
            }
        }
    </style>
    <style id="mutqin-mobile-fullbleed-nav-notes">
      /* Force full-bleed mobile menu + notes modal (last-wins over Bootstrap / inset chrome). */
      @media (max-width: 991.98px) {
        #primaryNavbar.offcanvas,
        #primaryNavbar.offcanvas-lg,
        .app-navbar #primaryNavbar {
          --bs-offcanvas-width: 100% !important;
          --bs-offcanvas-border-width: 0 !important;
          position: fixed !important;
          inset: 0 !important;
          width: 100% !important;
          max-width: 100% !important;
          height: 100% !important;
          max-height: 100% !important;
          border: 0 !important;
          transform: translateX(100%);
        }

        #primaryNavbar.offcanvas:not(.show):not(.showing),
        #primaryNavbar.offcanvas-lg:not(.show):not(.showing),
        .offcanvas-backdrop:not(.show) {
          pointer-events: none !important;
          visibility: hidden !important;
        }

        html[dir="rtl"] #primaryNavbar.offcanvas-end {
          transform: translateX(-100%);
        }

        #primaryNavbar.offcanvas.show,
        #primaryNavbar.offcanvas.showing,
        #primaryNavbar.offcanvas-lg.show,
        #primaryNavbar.offcanvas-lg.showing,
        html[dir="rtl"] #primaryNavbar.offcanvas-end.show,
        html[dir="rtl"] #primaryNavbar.offcanvas-end.showing {
          transform: none !important;
        }

        html[data-theme="dark"] #primaryNavbar,
        html[data-theme="dark"] #primaryNavbar .offcanvas-header,
        html[data-theme="dark"] #primaryNavbar .offcanvas-body,
        [data-theme="dark"] #primaryNavbar,
        [data-theme="dark"] #primaryNavbar .offcanvas-header,
        [data-theme="dark"] #primaryNavbar .offcanvas-body {
          --bs-offcanvas-bg: var(--bg) !important;
          background: var(--bg) !important;
          background-color: var(--bg) !important;
          background-image: none !important;
        }

        .ayah-notes-modal-overlay.modal-overlay.mutqin-modal-overlay {
          padding: 0 !important;
          place-items: stretch !important;
          align-items: stretch !important;
          justify-items: stretch !important;
        }

        .ayah-notes-modal-overlay > .ayah-notes-dialog.mutqin-modal-dialog,
        .ayah-notes-dialog.mutqin-modal-dialog,
        .ayah-notes-dialog {
          width: 100% !important;
          max-width: 100% !important;
          min-width: 0 !important;
          inline-size: 100% !important;
          max-inline-size: 100% !important;
          height: 100% !important;
          max-height: 100dvh !important;
          margin: 0 !important;
          border-radius: 0 !important;
        }

        .mutqin-modal-surface.ayah-notes-modal {
          width: 100% !important;
          max-width: 100% !important;
          height: 100% !important;
          max-height: 100dvh !important;
          border-radius: 0 !important;
          border: 0 !important;
        }

        .ayah-notes-modal .ayah-notes-header,
        .mutqin-modal-surface.ayah-notes-modal > .ayah-notes-header.modal-header {
          padding-top: max(1rem, env(safe-area-inset-top, 0px)) !important;
        }

        .ayah-notes-modal-body,
        .mutqin-modal-surface.ayah-notes-modal .ayah-notes-modal-body {
          padding-bottom: max(1rem, env(safe-area-inset-bottom, 0px)) !important;
        }
      }

      /* Tablet portrait: full-width offcanvas header — identity left, close right. */
      @media (min-width: 768px) and (max-width: 1024px) and (orientation: portrait) {
        #primaryNavbar .offcanvas-header,
        #earlyAccessNavbar .offcanvas-header,
        .app-navbar .offcanvas-lg .offcanvas-header {
          display: grid !important;
          grid-template-columns: minmax(0, 1fr) 44px !important;
          gap: 10px !important;
          align-items: center !important;
          width: 100% !important;
          max-width: 100% !important;
          box-sizing: border-box !important;
          padding: max(12px, env(safe-area-inset-top)) 16px 12px !important;
        }

        #primaryNavbar .mobile-nav-identity,
        #earlyAccessNavbar .mobile-nav-identity,
        .app-navbar .offcanvas-lg .mobile-nav-identity {
          display: flex !important;
          align-items: center !important;
          gap: 12px !important;
          min-width: 0 !important;
          width: 100% !important;
          max-width: 100% !important;
        }

        #primaryNavbar .offcanvas-header .btn-close,
        #earlyAccessNavbar .offcanvas-header .btn-close,
        .app-navbar .offcanvas-lg .offcanvas-header .btn-close {
          grid-column: 2 !important;
          justify-self: end !important;
          align-self: center !important;
          margin: 0 !important;
          flex-shrink: 0 !important;
        }
      }
    </style>
    <style id="mutqin-marketing-home-header">
        /* The marketing home needs one calm, uninterrupted header rather than
           a second, boxed desktop off-canvas panel. */
        body.marketing-home .app-navbar {
            background: var(--bg) !important;
            border-bottom: 1px solid var(--border) !important;
            box-shadow: none !important;
            backdrop-filter: none !important;
            -webkit-backdrop-filter: none !important;
        }

        @media (min-width: 992px) {
            body.marketing-home .app-navbar .navbar-shell {
                display: grid !important;
                grid-template-columns: auto minmax(0, 1fr) auto;
                gap: 0;
                align-items: stretch;
                width: 100%;
                max-width: none;
            }

            body.marketing-home .app-navbar #primaryNavbar.offcanvas-lg,
            body.marketing-home .app-navbar #primaryNavbar.offcanvas-lg .offcanvas-body {
                position: static !important;
                display: flex !important;
                visibility: visible !important;
                width: auto !important;
                height: auto !important;
                min-width: 0 !important;
                padding: 0 !important;
                margin: 0 !important;
                overflow: visible !important;
                background: transparent !important;
                border: 0 !important;
                box-shadow: none !important;
                transform: none !important;
            }

            body.marketing-home .app-navbar #primaryNavbar.offcanvas-lg {
                flex: 1 1 auto;
            }

            body.marketing-home .app-navbar #primaryNavbar .navbar-nav-shell {
                display: flex;
                justify-content: center;
                width: 100%;
            }

            body.marketing-home .app-navbar .nav-links-desktop {
                width: 100%;
                justify-content: space-evenly;
            }
        }
    </style>
    <style id="mutqin-app-navbar-desktop-layout">
        /* Desktop: three equal-weight columns so link clusters are not floating in dead space. */
        @media (min-width: 992px) {
            body:not(.mutqin-early-access-nav):not(.mutqin-waiting-list-public) .app-navbar .navbar-shell {
                display: grid !important;
                grid-template-columns: auto minmax(0, 1fr) auto;
                align-items: stretch;
                gap: 0;
                width: 100%;
                max-width: none;
            }

            body:not(.mutqin-early-access-nav):not(.mutqin-waiting-list-public) .app-navbar .navbar-brand {
                grid-column: 1;
                justify-self: stretch;
                display: flex;
                align-items: center;
                padding-inline: clamp(0.35rem, 1.2vw, 1rem);
                padding-block: 6px;
            }

            body:not(.mutqin-early-access-nav):not(.mutqin-waiting-list-public) .app-navbar #primaryNavbar.offcanvas-lg,
            body:not(.mutqin-early-access-nav):not(.mutqin-waiting-list-public) .app-navbar #primaryNavbar.offcanvas-lg .offcanvas-body {
                position: static !important;
                display: flex !important;
                visibility: visible !important;
                width: 100% !important;
                height: auto !important;
                min-width: 0 !important;
                padding: 0 !important;
                margin: 0 !important;
                overflow: visible !important;
                background: transparent !important;
                border: 0 !important;
                box-shadow: none !important;
                transform: none !important;
            }

            body:not(.mutqin-early-access-nav):not(.mutqin-waiting-list-public) .app-navbar #primaryNavbar.offcanvas-lg {
                grid-column: 2;
                flex: none !important;
                display: flex !important;
                align-items: stretch;
                padding-inline: clamp(0.35rem, 1.2vw, 1rem);
                padding-block: 6px;
            }

            body:not(.mutqin-early-access-nav):not(.mutqin-waiting-list-public) .app-navbar #primaryNavbar .offcanvas-body {
                flex: 1 1 auto;
                width: 100%;
                min-width: 0;
            }

            body:not(.mutqin-early-access-nav):not(.mutqin-waiting-list-public) .app-navbar .navbar-nav-shell {
                flex: 1 1 auto;
                width: 100%;
                min-width: 0;
            }

            body:not(.mutqin-early-access-nav):not(.mutqin-waiting-list-public) .app-navbar .nav-links-desktop {
                width: 100%;
                max-width: 100%;
                justify-content: space-evenly;
                gap: clamp(0.25rem, 0.8vw, 0.75rem);
                flex-wrap: wrap;
                row-gap: 0.2rem;
            }

            body:not(.mutqin-early-access-nav):not(.mutqin-waiting-list-public) .app-navbar .nav-links-desktop .nav-link {
                padding-inline: clamp(0.2rem, 0.55vw, 0.55rem);
            }

            body:not(.mutqin-early-access-nav):not(.mutqin-waiting-list-public) .app-navbar .nav-links-desktop .nav-link-copy strong {
                font-size: clamp(0.78rem, 0.72rem + 0.18vw, 0.94rem);
            }

            body:not(.mutqin-early-access-nav):not(.mutqin-waiting-list-public) .app-navbar .navbar-quick-actions {
                grid-column: 3;
                justify-self: stretch;
                justify-content: flex-end;
                align-items: center;
                padding-inline: clamp(0.35rem, 1.2vw, 1rem);
                padding-block: 6px;
                margin-inline-start: 0 !important;
                flex-shrink: 0;
            }
        }
    </style>
    <style id="mutqin-remove-practice-stage">
        html body .practice-stage,
        html body .practice-stage__list,
        html body .practice-stage__step,
        html body .practice-stage__next,
        html body nav.practice-stage {
            display: none !important;
            visibility: hidden !important;
            height: 0 !important;
            max-height: 0 !important;
            margin: 0 !important;
            padding: 0 !important;
            overflow: hidden !important;
            pointer-events: none !important;
        }

        html body .app .qpc-madani-basmallah {
            display: inline-block !important;
            font-family: "Amiri Quran", "Amiri", "Noto Naskh Arabic", "Scheherazade New", serif !important;
            font-size: var(--qpc-word-size, 22px) !important;
            line-height: 1.8 !important;
            white-space: nowrap !important;
            word-spacing: normal !important;
            letter-spacing: normal !important;
        }
    </style>
</head>
<body dir="{{ $appDirection }}" class="{{ $teacherBetaEnforced ? 'mutqin-teacher-beta ' : '' }}{{ \App\Support\MutqinDomains::usesEarlyAccessNav(request()) ? 'mutqin-early-access-nav ' : '' }}{{ request()->routeIs('teacher.dashboard', 'teacher.onboarding') ? 'teacher-page ' : '' }}{{ $onParentWorkspace ? 'parent-page ' : '' }}{{ request()->routeIs('home') ? 'marketing-home ' : '' }}{{ request()->routeIs('preview.home') ? 'm20-page ' : '' }}{{ request()->routeIs('memorisation', 'memorisation.demo') ? 'memorisation-page ' : '' }}">
    @php
        $usesEarlyAccessNav = \App\Support\MutqinDomains::usesEarlyAccessNav(request());
    @endphp
    <nav class="navbar navbar-expand-lg app-navbar" aria-label="{{ __('ui.primary_navigation') }}">
        <div class="container-fluid shell navbar-shell">
            @if ($usesEarlyAccessNav)
                <a class="navbar-brand" href="{{ route('home') }}" aria-label="{{ __('ui.mutqin_brand') }}">
                    <img
                        src="/images/logo.png"
                        alt=""
                        width="115"
                        height="46"
                        decoding="async"
                        class="app-navbar-logo app-navbar-logo--full app-navbar-logo--light"
                    >
                    <img
                        src="/images/dark_logo.png"
                        alt=""
                        width="115"
                        height="46"
                        decoding="async"
                        class="app-navbar-logo app-navbar-logo--full app-navbar-logo--dark"
                    >
                </a>
                @include('partials.waiting-list-minimal-nav')
            @else
            <a class="navbar-brand" href="{{ url('/') }}" aria-label="{{ __('ui.mutqin_brand') }}">
                <img
                    src="/images/logo.png"
                    alt=""
                    width="115"
                    height="46"
                    decoding="async"
                    class="app-navbar-logo app-navbar-logo--full app-navbar-logo--light"
                >
                <img
                    src="/images/dark_logo.png"
                    alt=""
                    width="115"
                    height="46"
                    decoding="async"
                    class="app-navbar-logo app-navbar-logo--full app-navbar-logo--dark"
                >
                <img
                    id="appNavbarLogoMark"
                    src="/images/logo_main.png"
                    alt=""
                    width="34"
                    height="36"
                    decoding="async"
                    class="app-navbar-logo app-navbar-logo--mark"
                >
            </a>

            <div class="offcanvas offcanvas-end offcanvas-lg" tabindex="-1" id="primaryNavbar" aria-labelledby="primaryNavbarLabel">
                <div class="offcanvas-header">
                    <div class="mobile-nav-identity">
                        @auth
                            @if ($authAwaitingVerification)
                                <div class="mobile-nav-identity-copy">
                                    <h2 class="offcanvas-title h5 mb-0" id="primaryNavbarLabel">{{ __('ui.verify_title') }}</h2>
                                    <p class="mobile-nav-identity-meta mb-0">{{ __('ui.verify_kicker') }}</p>
                                </div>
                            @else
                                <div class="mobile-nav-identity-copy">
                                    <h2 class="offcanvas-title h5 mb-0" id="primaryNavbarLabel">{{ Auth::user()->name ?? __('ui.user') }}</h2>
                                    <p class="mobile-nav-identity-meta mb-0">{{ __('ui.menu') }}</p>
                                </div>
                            @endif
                        @else
                            <h2 class="offcanvas-title h5 mb-0" id="primaryNavbarLabel">{{ __('ui.menu') }}</h2>
                        @endauth
                    </div>
                    <div class="mobile-nav-header-actions">
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#primaryNavbar" aria-label="{{ __('ui.close_navigation') }}"></button>
                    </div>
                </div>
                <div class="offcanvas-body d-flex flex-column flex-lg-row align-items-lg-center gap-3 pt-3 pt-lg-0">
                    <div class="navbar-nav-shell d-flex justify-content-lg-center">
                        <div class="navbar-nav nav-links-desktop gap-2 gap-lg-3 justify-content-lg-center">
                            @auth
                            @unless ($authAwaitingVerification)
                            @if (\App\Support\TeacherBeta::canViewAdminAnalytics(Auth::user()))
                            <a class="nav-link nav-link-dashboard nav-link-admin {{ request()->routeIs('admin.*') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}" data-tour="nav-admin-dashboard" @if(request()->routeIs('admin.*')) aria-current="page" @endif>
                                <i class="bi bi-shield-check nav-link-icon" aria-hidden="true"></i>
                                <span class="nav-link-copy"><strong>{{ __('ui.admin_dashboard') }}</strong><small class="d-lg-none">{{ __('ui.nav_admin_dashboard_sub') }}</small></span>
                                <i class="bi bi-chevron-right nav-link-chevron d-lg-none" aria-hidden="true"></i>
                            </a>
                            @endif
                            @if (Auth::user()->isTeacher() && ! $onParentWorkspace)
                            <a class="nav-link nav-link-dashboard {{ request()->routeIs('teacher.dashboard', 'teacher.onboarding') ? 'active' : '' }}" href="{{ route('teacher.dashboard') }}" data-tour="nav-dashboard">
                                <i class="bi bi-speedometer2 nav-link-icon" aria-hidden="true"></i>
                                <span class="nav-link-copy"><strong>{{ $teacherBetaEnforced ? __('ui.teacher_beta_workspace_nav') : __('admin.dashboard') }}</strong><small class="d-lg-none">{{ __('ui.nav_dashboard_sub') }}</small></span>
                                <i class="bi bi-chevron-right nav-link-chevron d-lg-none" aria-hidden="true"></i>
                            </a>
                            @endif
                            @if (Auth::user()->isStudent() && ! $onParentWorkspace)
                            <a class="nav-link nav-link-dashboard {{ request()->routeIs('dashboard', 'progress.dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}" data-tour="nav-student-dashboard" @if(request()->routeIs('dashboard', 'progress.dashboard')) aria-current="page" @endif>
                                <i class="bi bi-speedometer2 nav-link-icon" aria-hidden="true"></i>
                                <span class="nav-link-copy"><strong>{{ __('admin.dashboard') }}</strong><small class="d-lg-none">{{ __('ui.nav_dashboard_sub') }}</small></span>
                                <i class="bi bi-chevron-right nav-link-chevron d-lg-none" aria-hidden="true"></i>
                            </a>
                            @endif
                            @if (! $teacherBetaEnforced && \App\Support\ParentFeatures::enabled() && Auth::user()->isParent())
                            <a class="nav-link nav-link-dashboard {{ request()->routeIs('parent.dashboard') ? 'active' : '' }}" href="{{ route('parent.dashboard') }}" data-tour="nav-parent-dashboard">
                                <i class="bi bi-people nav-link-icon" aria-hidden="true"></i>
                                <span class="nav-link-copy"><strong>{{ __('ui.parent_dashboard') }}</strong><small class="d-lg-none">{{ __('parent.nav_children') }}</small></span>
                                <i class="bi bi-chevron-right nav-link-chevron d-lg-none" aria-hidden="true"></i>
                            </a>
                            @endif
                            @endunless
                            @endauth
                            @php
                                $globalNavUsesWorkspaceHomeLabel = ! $teacherBetaEnforced && request()->routeIs('dashboard', 'progress.dashboard', 'teacher.dashboard', 'parent.dashboard');
                            @endphp
                            @unless ($teacherBetaEnforced)
                            <a class="nav-link nav-link-home {{ request()->routeIs('home') ? 'active' : '' }}" href="{{ route('home') }}">
                                <i class="bi bi-house-door nav-link-icon" aria-hidden="true"></i>
                                <span class="nav-link-copy"><strong data-i18n="home">{{ $globalNavUsesWorkspaceHomeLabel ? __('ui.mutqin_brand') : __('ui.home') }}</strong><small class="d-lg-none">{{ $globalNavUsesWorkspaceHomeLabel ? __('ui.nav_mutqin_site_sub') : __('ui.nav_home_sub') }}</small></span>
                                <i class="bi bi-chevron-right nav-link-chevron d-lg-none" aria-hidden="true"></i>
                            </a>
                            <a class="nav-link nav-link-memorisation {{ request()->routeIs('memorisation') ? 'active' : '' }}" href="{{ route('memorisation') }}">
                                <i class="bi bi-journal-bookmark nav-link-icon" aria-hidden="true"></i>
                                <span class="nav-link-copy"><strong data-i18n="memorisation">{{ __('ui.memorisation') }}</strong><small class="d-lg-none">{{ __('ui.nav_memorisation_sub') }}</small></span>
                                <i class="bi bi-chevron-right nav-link-chevron d-lg-none" aria-hidden="true"></i>
                            </a>
                            @endunless
                            @if (\App\Support\HowItWorksVisibility::enabled())
                            <a class="nav-link nav-link-features {{ request()->routeIs('seo.launch.features', 'seo.launch.features.*') ? 'active' : '' }}" href="{{ route('seo.launch.features') }}" @if (request()->routeIs('seo.launch.features', 'seo.launch.features.*')) aria-current="page" @endif>
                                <i class="bi bi-play-circle nav-link-icon" aria-hidden="true"></i>
                                <span class="nav-link-copy"><strong data-i18n="features">{{ __('ui.features') }}</strong><small class="d-lg-none">{{ __('ui.nav_features_sub') }}</small></span>
                                <i class="bi bi-chevron-right nav-link-chevron d-lg-none" aria-hidden="true"></i>
                            </a>
                            @endif
                            @unless ($teacherBetaEnforced)
                            <a class="nav-link nav-link-pricing {{ request()->routeIs('pricing') ? 'active' : '' }}" href="{{ route('pricing') }}" @if (request()->routeIs('pricing')) aria-current="page" @endif>
                                <i class="bi bi-tag nav-link-icon" aria-hidden="true"></i>
                                <span class="nav-link-copy"><strong data-i18n="pricings">{{ __('ui.pricings') }}</strong><small class="d-lg-none">{{ __('ui.nav_pricing_sub') }}</small></span>
                                <i class="bi bi-chevron-right nav-link-chevron d-lg-none" aria-hidden="true"></i>
                            </a>
                            @endunless
                        </div>
                    </div>

                    @guest
                        {{-- Mobile menu only; desktop auth links sit in navbar-quick-actions after lang/theme. --}}
                        <div class="app-auth-links app-auth-links--drawer d-flex d-lg-none flex-column align-items-stretch gap-2">
                            <a class="nav-link" href="{{ route('login') }}"><i class="bi bi-box-arrow-in-right nav-link-icon" aria-hidden="true"></i><span data-i18n="login">{{ __('ui.login') }}</span></a>
                            <a class="nav-link app-auth-link--register" href="{{ route('register', [], false) }}" @unless(\App\Support\TeacherBeta::enforced()) data-public-register="1" @endunless><i class="bi bi-person-plus nav-link-icon" aria-hidden="true"></i><span data-i18n="register">{{ __('ui.register') }}</span></a>
                        </div>
                    @endguest
                    @auth
                        @unless ($authAwaitingVerification)
                        <div class="mobile-nav-account mobile-nav-only" aria-label="{{ __('ui.account') }}">
                            <span class="mobile-nav-section-label">{{ __('ui.account') }}</span>
                            @include('partials.app-mobile-account-nav')
                        </div>
                        @endunless
                    @endauth
                </div>
            </div>

            <div class="d-flex align-items-center gap-2 navbar-quick-actions">
                <div class="navbar-inline-tools">
                @auth
                    @unless ($authAwaitingVerification)
                    @if (\App\Support\TeacherBeta::canViewAdminAnalytics(Auth::user()))
                    <a class="nav-link nav-link-admin nav-link-admin--bar d-none d-lg-inline-flex {{ request()->routeIs('admin.*') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}" data-tour="nav-admin-bar" aria-label="{{ __('ui.admin_dashboard') }}" @if(request()->routeIs('admin.*')) aria-current="page" @endif>
                        <i class="bi bi-shield-check nav-link-icon" aria-hidden="true"></i>
                        <span class="nav-link-copy"><strong>{{ __('ui.admin_dashboard') }}</strong></span>
                    </a>
                    @endif
                    @endunless
                @endauth
                <div class="global-lang-switcher dropdown" aria-label="{{ __('ui.language_switcher') }}">
                    <button class="btn app-lang-toggle lang-btn-group" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ $activeLocaleOption['label'] }}">
                        <span class="app-lang-flag" aria-hidden="true">{{ $activeLocaleOption['flag'] }}</span>
                        <span class="app-lang-label">{{ $activeLocaleOption['label'] }}</span>
                        <i class="bi bi-chevron-down app-lang-chevron" aria-hidden="true"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end app-lang-menu">
                        @foreach ($appLocaleOptions as $localeCode => $localeOption)
                        <li>
                            <button
                                type="button"
                                class="dropdown-item lang-btn"
                                data-locale="{{ $localeCode }}"
                                data-flag="{{ $localeOption['flag'] }}"
                                data-label="{{ $localeOption['label'] }}"
                            >
                                <span class="lang-btn-flag" aria-hidden="true">{{ $localeOption['flag'] }}</span>
                                <span class="lang-btn-label">{{ $localeOption['label'] }}</span>
                            </button>
                        </li>
                        @endforeach
                    </ul>
                </div>

                <div class="global-theme-switcher dropdown" id="globalThemeSwitcher">
                    <button
                        id="globalThemeToggle"
                        class="btn app-theme-toggle"
                        type="button"
                        data-bs-toggle="dropdown"
                        data-bs-offset="0,8"
                        aria-expanded="false"
                        aria-haspopup="menu"
                        aria-controls="globalThemeMenu"
                        aria-label="{{ __('ui.theme_switcher') }}: {{ __('ui.'.$activeThemeMode['label_key']) }}"
                    >
                        <i class="bi {{ $activeThemeMode['icon'] }} app-theme-toggle-icon" aria-hidden="true"></i>
                        <span class="visually-hidden" data-theme-current-label>{{ __('ui.'.$activeThemeMode['label_key']) }}</span>
                    </button>
                    <ul
                        class="dropdown-menu dropdown-menu-end app-theme-menu"
                        id="globalThemeMenu"
                        role="menu"
                        aria-label="{{ __('ui.theme_switcher') }}"
                    >
                        @foreach ($appThemeModes as $mode)
                        <li role="none">
                            <button
                                type="button"
                                class="dropdown-item theme-btn{{ $mode['id'] === $appTheme ? ' active' : '' }}"
                                role="menuitemradio"
                                aria-checked="{{ $mode['id'] === $appTheme ? 'true' : 'false' }}"
                                data-theme-id="{{ $mode['id'] }}"
                            >
                                <span class="theme-btn-swatch" style="background: {{ $mode['background_color'] }}" aria-hidden="true"></span>
                                <i class="bi {{ $mode['icon'] }}" aria-hidden="true"></i>
                                <span class="theme-btn-label" data-i18n="{{ $mode['label_key'] }}">{{ __('ui.'.$mode['label_key']) }}</span>
                                <i class="bi bi-check2 theme-btn-check" aria-hidden="true"></i>
                            </button>
                        </li>
                        @endforeach
                    </ul>
                </div>

                @guest
                    <div class="app-auth-links app-auth-links--bar d-none d-lg-flex align-items-center gap-1">
                        <a class="nav-link app-auth-link" href="{{ route('login') }}"><span data-i18n="login">{{ __('ui.login') }}</span></a>
                        <a class="nav-link app-auth-link app-auth-link--register" href="{{ route('register', [], false) }}" @unless(\App\Support\TeacherBeta::enforced()) data-public-register="1" @endunless><span data-i18n="register">{{ __('ui.register') }}</span></a>
                    </div>
                @endguest
                </div>{{-- /.navbar-inline-tools: lang + theme sit left of login/register --}}

                @auth
                    @unless ($authAwaitingVerification)
                    @if ($teacherBetaEnforced)
                    <div class="app-auth-links app-auth-links--bar d-none d-md-flex align-items-center gap-2">
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="nav-link app-auth-link" style="background:none;border:0;">{{ __('ui.logout') }}</button>
                        </form>
                    </div>
                    @else
                    {{-- Desktop/tablet account overflow menu; phone uses the drawer header menu. --}}
                    <div class="dropdown d-none d-md-block" id="userDropdown">
                        @php
                            $navFirstName = \Illuminate\Support\Str::of((string) ($navUser->name ?: __('ui.user')))
                                ->squish()
                                ->before(' ')
                                ->toString();
                        @endphp
                        <button
                            class="btn app-user-toggle"
                            type="button"
                            id="dropdownToggle"
                            aria-expanded="false"
                            aria-haspopup="menu"
                            aria-controls="dropdownMenu"
                            aria-label="{{ __('ui.account_menu') }}"
                        >
                            <span
                                class="app-user-avatar app-user-avatar--nav app-user-avatar--{{ $navAvatarUrl ? 'media' : 'initials' }}@if (in_array($navAvatarKind, ['preset', 'external'], true)) app-user-avatar--{{ $navAvatarKind }}@endif"
                                data-app-user-avatar-wrap
                                aria-hidden="true"
                            >
                                @if ($navAvatarUrl)
                                    <img class="app-user-avatar__img" data-app-user-avatar-img src="{{ $navAvatarUrl }}" alt="" width="30" height="30" decoding="async" loading="eager" fetchpriority="high"@if ($navAvatarSrcset) srcset="{{ $navAvatarSrcset }}" sizes="30px"@endif>
                                @endif
                                <span class="app-user-avatar__initials" data-app-user-avatar-fallback @if ($navAvatarUrl) hidden @endif>{{ $navAvatarInitials }}</span>
                            </span>
                            <span class="app-user-toggle__name">{{ $navFirstName }}</span>
                            <i class="bi bi-chevron-down" aria-hidden="true"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end app-account-menu" id="dropdownMenu" role="menu" aria-label="{{ __('ui.account_menu') }}">
                            <li class="dropdown-header app-user-menu-identity" role="presentation">
                                <span class="app-user-avatar app-user-avatar--{{ $navAvatarUrl ? 'media' : 'initials' }}@if (in_array($navAvatarKind, ['preset', 'external'], true)) app-user-avatar--{{ $navAvatarKind }}@endif" data-app-user-avatar-wrap aria-hidden="true">
                                    @if ($navAvatarUrl)
                                        <img class="app-user-avatar__img" data-app-user-avatar-img src="{{ $navAvatarUrl }}" alt="" width="30" height="30" decoding="async" loading="eager" fetchpriority="high"@if ($navAvatarSrcset) srcset="{{ $navAvatarSrcset }}" sizes="30px"@endif>
                                    @endif
                                    <span class="app-user-avatar__initials" data-app-user-avatar-fallback @if ($navAvatarUrl) hidden @endif>{{ $navAvatarInitials }}</span>
                                </span>
                                <span class="app-user-menu-identity__copy">
                                    <strong>{{ Auth::user()->name ?? __('ui.user') }}</strong>
                                    <span class="app-user-menu-email">{{ Auth::user()->email }}</span>
                                </span>
                            </li>
                            <li role="separator"><hr class="dropdown-divider"></li>
                            @include('partials.app-account-menu-items')
                        </ul>
                    </div>
                    @endif
                    @endunless
                @endauth

                <button
                    class="navbar-toggler d-lg-none"
                    type="button"
                    data-bs-toggle="offcanvas"
                    data-bs-target="#primaryNavbar"
                    aria-controls="primaryNavbar"
                    aria-expanded="false"
                    aria-label="{{ __('ui.open_navigation') }}"
                >
                    <i class="bi bi-list" aria-hidden="true"></i>
                </button>
            </div>
            @endif
        </div>
        @stack('early-access-offcanvas')
    </nav>

    <div id="app">
        <a class="skip-link" href="#mainContent">{{ __('ui.skip_main') }}</a>
        <network-status-banner></network-status-banner>
        <app-toast-host></app-toast-host>
        <main id="mainContent" tabindex="-1">
            @yield('content')
        </main>
    </div>

    @auth
    <script>
        window.mutqinFeedbackPendingOpen = false;
        window.mutqinRequestFeedback = function (options) {
            if (typeof window.mutqinOpenFeedback === 'function') {
                window.mutqinOpenFeedback(options || {});
                return;
            }
            window.mutqinFeedbackPendingOpen = options || true;
        };
        document.addEventListener('click', function (event) {
            var trigger = event.target && event.target.closest
                ? event.target.closest('[data-feedback-trigger]')
                : null;
            if (!trigger) return;
            event.preventDefault();
            event.stopPropagation();
            if (window.bootstrap && window.bootstrap.Dropdown) {
                var dropdown = trigger.closest('.dropdown');
                if (dropdown) {
                    var toggle = dropdown.querySelector('[data-bs-toggle="dropdown"]');
                    if (toggle) {
                        var instance = window.bootstrap.Dropdown.getInstance(toggle)
                            || window.bootstrap.Dropdown.getOrCreateInstance(toggle);
                        if (instance && typeof instance.hide === 'function') instance.hide();
                    }
                }
                var offcanvas = trigger.closest('.offcanvas');
                if (offcanvas) {
                    var offInstance = window.bootstrap.Offcanvas.getInstance(offcanvas);
                    if (offInstance && typeof offInstance.hide === 'function') offInstance.hide();
                }
            }
            window.mutqinRequestFeedback();
        }, true);
        window.addEventListener('mutqin:feedback-ready', function () {
            if (!window.mutqinFeedbackPendingOpen) return;
            var pending = window.mutqinFeedbackPendingOpen;
            window.mutqinFeedbackPendingOpen = false;
            if (typeof window.mutqinOpenFeedback === 'function') {
                window.mutqinOpenFeedback(typeof pending === 'object' ? pending : {});
            }
        });
    </script>
    @endauth

    @if ($mutqinPosthogEnabled)
    <script>
        window.mutqinPosthog = @json(['key' => $mutqinPosthogKey, 'host' => $mutqinPosthogHost, 'environment' => $mutqinPosthogEnvironment]);
    </script>
    @endif
    <script src="{{ $appScriptUrl }}" defer></script>

    @if (request()->is('waiting-list'))
    <script>
        window.mutqinMinimalPublicPage = true;
        window.mutqinWaitingListEndpoint = @json(\App\Support\MutqinDomains::waitingListStoreUrl(request()));
    </script>
    @endif
    
    <script>
        window.mutqinInitialLocale = @json($appLocale);
        window.mutqinLanguageEndonyms = @json($languageEndonyms);
        window.mutqinInitialDirection = @json($appDirection);
        window.mutqinForceInitialLocale = @json($usesEarlyAccessNav || request()->query('lang') ? true : false);
        window.mutqinAuthCheck = @json(Auth::check());
        window.mutqinAppEnv = @json(app()->environment());
        {{-- /memorisation consumes the session flag for onboarding, so retain its view value for conversion tracking. --}}
        window.mutqinJustRegisteredFlash = @json(!empty($justRegistered) || (bool) session('mutqin_just_registered', false));
        window.mutqinRegisterMethod = @json((string) session('mutqin_register_method', 'email'));
        {{-- Read, do not pull: Welcome Back still consumes mutqin_just_logged_in on /memorisation. --}}
        window.mutqinJustLoggedInFlash = @json(!empty($justLoggedIn) || (bool) session('mutqin_just_logged_in', false));
        window.mutqinLoginEventId = @json((string) session('mutqin_login_event_id', ''));
        window.mutqinLoginMethod = @json((string) session('mutqin_login_method', ''));
        window.mutqinStartFirstSession = @json(!empty($startFirstSession));
        window.mutqinRestrictMarketingHost = @json(\App\Support\MutqinDomains::restrictMarketingHost(request()));
        window.mutqinShowArticles = @json(\App\Support\ArticlesVisibility::enabled());
        window.mutqinShowDonate = @json(\App\Support\DonationVisibility::enabled());
        window.mutqinShowHowItWorks = @json(\App\Support\HowItWorksVisibility::enabled());
        window.mutqinAppUrl = @json(\App\Support\MutqinDomains::hostRoutingEnabled() ? \App\Support\MutqinDomains::appOrigin() : '');
        window.mutqinUserId = @json(Auth::id());
        window.mutqinHasPaidAccess = @json($navUser?->hasPaidAccess() ?? false);
        window.mutqinUnrestrictedSubscription = @json((bool) config('mutqin.unrestricted_subscription'));
        window.mutqinCanManageBilling = @json($navUser !== null && $navUser->hasBillableStripeCustomer());
        window.mutqinSubscriptionTier = @json($navUser?->billingSubscriptionTier() ?? 'free');
        window.mutqinBilling = @json($mutqinBillingDisplay);
        window.mutqinEntitlements = @json($mutqinEntitlements ?? null);
        window.mutqinSubscription = @json($mutqinSubscription ?? null);
        window.mutqinUiLabels = {
            @foreach (array_values(array_unique(array_merge($switcherLocales, [$appLocale, 'en']))) as $uiLocale)
            {{ $uiLocale }}: @json(trans('ui', [], $uiLocale)),
            @endforeach
        };
        window.mutqinInitialThemePreference = @json($appThemePreference);
        window.mutqinInitialTheme = @json($appTheme);
        window.mutqinAccountTheme = @json(
            Auth::check() && is_string($navUser?->theme) && $navUser->theme !== ''
                ? \App\Support\Theme::toDataTheme($navUser->theme)
                : null
        );
        window.mutqinThemeModes = @json(\App\Support\Theme::clientCatalog());
        window.mutqinDefaultTheme = @json(\App\Support\Theme::DEFAULT);
        window.mutqinAudioPrivacy = @json(\App\Support\AudioPrivacy::clientConfig());
        window.mutqinAiAudioConsent = @json(
            Auth::check()
                ? app(\App\Services\Auth\AiAudioConsentService::class)->snapshot(Auth::user())
                : null
        );
        window.mutqinAiSessionSettings = @json(
            Auth::check()
                ? app(\App\Services\Auth\AiSessionSettingsService::class)->snapshot(Auth::user())
                : null
        );

        function runWhenReady(fn) {
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', fn);
                return;
            }
            fn();
        }

        // Theme management. Vue workspace uses resources/js/utils/theme.js;
        // keep this inline script in sync with App\Support\Theme / THEME_MODES.
        (function() {
            const THEME_STORAGE_PREFIX = 'mutqin:theme';
            function safeRemove(key) {
                try { localStorage.removeItem(key); } catch (e) {}
            }
            function safeSet(key, value) {
                try { localStorage.setItem(key, value); return true; } catch (e) { return false; }
            }
            function safeGet(key) {
                try { return localStorage.getItem(key); } catch (e) { return null; }
            }
            function clearThemeDeviceCache() {
                safeRemove('mutqin-theme');
                safeRemove('mutqin-theme-preference');
                try {
                    const stale = [];
                    for (let i = 0; i < localStorage.length; i += 1) {
                        const key = localStorage.key(i);
                        if (!key) continue;
                        if (key.startsWith('mutqin-theme.') || key.startsWith('mutqin-theme-preference.')) {
                            stale.push(key);
                        }
                    }
                    stale.forEach(safeRemove);
                } catch (e) {}
            }
            const themeModes = Array.isArray(window.mutqinThemeModes) ? window.mutqinThemeModes : [];
            const defaultTheme = window.mutqinDefaultTheme || 'light';
            let themeSyncTimer = null;
            let themeSyncRetryTimer = null;

            function themeStorageKey(ownerId) {
                const id = ownerId != null && String(ownerId).trim() !== '' ? String(ownerId) : 'guest';
                return `${THEME_STORAGE_PREFIX}:${id}`;
            }

            function findThemeMode(value) {
                const raw = String(value || '').toLowerCase();
                if (raw === 'dark' || raw === 'dark-mode') {
                    return themeModes.find((mode) => mode.id === 'dark') || { id: 'dark', preference: 'dark', icon: 'bi-moon-stars', labelKey: 'theme_dark', themeColor: '#10241f', colorScheme: 'dark' };
                }
                if (raw === 'sepia' || raw === 'sepia-mode') {
                    return themeModes.find((mode) => mode.id === 'sepia') || { id: 'sepia', preference: 'sepia', icon: 'bi-sunset', labelKey: 'theme_sepia', themeColor: '#16382f', backgroundColor: '#f4f1ea', colorScheme: 'light' };
                }
                if (raw === 'light' || raw === 'light-mode') {
                    return themeModes.find((mode) => mode.id === 'light') || { id: 'light', preference: 'light', icon: 'bi-sun', labelKey: 'theme_light', themeColor: '#16382f', colorScheme: 'light' };
                }
                return themeModes.find((mode) => mode.id === raw || mode.preference === raw)
                    || themeModes.find((mode) => mode.id === defaultTheme)
                    || themeModes[0]
                    || { id: defaultTheme, preference: defaultTheme, icon: 'bi-sun', labelKey: 'theme_light', themeColor: '#16382f', colorScheme: 'light' };
            }

            function resolveThemeForLoad() {
                const guestKey = themeStorageKey('guest');
                if (window.mutqinAuthCheck) {
                    if (window.mutqinAccountTheme) {
                        return findThemeMode(window.mutqinAccountTheme).id;
                    }
                    const ownerKey = themeStorageKey(themeOwnerId());
                    return findThemeMode(safeGet(ownerKey)).id
                        || findThemeMode(safeGet(guestKey)).id
                        || defaultTheme;
                }
                return findThemeMode(safeGet(guestKey)).id || defaultTheme;
            }

            function currentLocale() {
                return document.documentElement.getAttribute('lang') || window.mutqinInitialLocale || 'en';
            }

            function uiLabel(key, fallback) {
                const pack = (window.mutqinUiLabels && (window.mutqinUiLabels[currentLocale()] || window.mutqinUiLabels.en)) || {};
                return pack[key] || fallback || key;
            }

            function themeOwnerId() {
                if (!window.mutqinAuthCheck) return 'guest';
                if (window.mutqinUserId != null && String(window.mutqinUserId).trim() !== '') {
                    return String(window.mutqinUserId);
                }
                return 'guest';
            }

            function themeCsrfHeaders() {
                const headers = {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                };
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
                if (csrf) headers['X-CSRF-TOKEN'] = csrf;
                const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
                if (match && match[1]) {
                    try { headers['X-XSRF-TOKEN'] = decodeURIComponent(match[1]); }
                    catch (e) { headers['X-XSRF-TOKEN'] = match[1]; }
                }
                return headers;
            }

            function persistThemeToServer(themePreference) {
                if (!window.mutqinAuthCheck) return;
                const send = function () {
                    return fetch('/api/profile/theme', {
                        method: 'PATCH',
                        headers: themeCsrfHeaders(),
                        credentials: 'same-origin',
                        keepalive: true,
                        body: JSON.stringify({ theme: themePreference }),
                    });
                };
                send().then(function (response) {
                    if (response.status !== 419) return response;
                    return fetch('/sanctum/csrf-cookie', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                        .then(function () { return send(); });
                }).then(function (response) {
                    if (!response || !response.ok) {
                        themeSyncRetryTimer = window.setTimeout(function () {
                            persistThemeToServer(themePreference);
                        }, 5000);
                        return null;
                    }
                    return response.json().catch(function () { return null; });
                }).then(function (payload) {
                    if (payload && payload.theme) {
                        const mode = findThemeMode(payload.theme);
                        window.mutqinInitialTheme = mode.id;
                        window.mutqinInitialThemePreference = payload.theme;
                        window.mutqinAccountTheme = mode.id;
                    }
                }).catch(function () {
                    themeSyncRetryTimer = window.setTimeout(function () {
                        persistThemeToServer(themePreference);
                    }, 5000);
                });
            }

            function schedulePersistThemeToServer(themePreference) {
                if (themeSyncTimer) window.clearTimeout(themeSyncTimer);
                themeSyncTimer = window.setTimeout(function () {
                    themeSyncTimer = null;
                    persistThemeToServer(themePreference);
                }, 300);
            }

            function syncThemeDropdown(theme) {
                const mode = findThemeMode(theme);
                const switcherLabel = uiLabel('theme_switcher', 'Colour mode');
                const modeLabel = uiLabel(mode.labelKey, mode.id);
                const button = document.getElementById('globalThemeToggle');
                if (button) {
                    const icon = button.querySelector('.app-theme-toggle-icon') || button.querySelector('i');
                    if (icon) icon.className = `bi ${mode.icon || 'bi-sun'} app-theme-toggle-icon`;
                    button.setAttribute('aria-label', `${switcherLabel}: ${modeLabel}`);
                    const currentLabel = button.querySelector('[data-theme-current-label]');
                    if (currentLabel) currentLabel.textContent = modeLabel;
                }
                document.querySelectorAll('#globalThemeMenu .theme-btn[data-theme-id]').forEach((item) => {
                    const selected = item.getAttribute('data-theme-id') === mode.id;
                    item.classList.toggle('active', selected);
                    item.setAttribute('aria-checked', selected ? 'true' : 'false');
                });
            }

            function setTheme(theme, options) {
                const persist = !options || options.persist !== false;
                const mode = findThemeMode(theme);
                const normalizedTheme = mode.id;
                const themePreference = mode.preference;
                const ownerId = themeOwnerId();

                document.documentElement.setAttribute('data-theme', normalizedTheme);
                document.documentElement.classList.toggle('dark-mode', normalizedTheme === 'dark');
                if (document.body) document.body.classList.toggle('dark-mode', normalizedTheme === 'dark');
                document.documentElement.style.colorScheme = mode.colorScheme || 'light';
                clearThemeDeviceCache();
                if (persist) {
                    safeSet(themeStorageKey(ownerId), normalizedTheme);
                }
                document.cookie = `mutqin_theme=${themePreference};path=/;max-age=31536000;samesite=lax`;
                if (persist) {
                    document.cookie = `mutqin_theme_set=1;path=/;max-age=31536000;samesite=lax`;
                }
                if (window.mutqinAuthCheck) {
                    window.mutqinInitialTheme = normalizedTheme;
                    window.mutqinInitialThemePreference = themePreference;
                    window.mutqinAccountTheme = normalizedTheme;
                }
                var themeColorMeta = document.querySelector('meta[name="theme-color"]');
                if (themeColorMeta) {
                    themeColorMeta.setAttribute('content', mode.themeColor || '#16382f');
                    themeColorMeta.removeAttribute('media');
                }
                var colorSchemeMeta = document.querySelector('meta[name="color-scheme"]');
                if (colorSchemeMeta) {
                    colorSchemeMeta.setAttribute('content', mode.colorScheme || 'light');
                }
                syncThemeDropdown(normalizedTheme);
                if (persist) {
                    schedulePersistThemeToServer(themePreference);
                }
                window.dispatchEvent(new CustomEvent('mutqin:theme-change', {
                    detail: { theme: normalizedTheme, ownerId: ownerId },
                }));

                const faviconHref = normalizedTheme === 'dark'
                    ? (window.mutqinFaviconDark || @json(\App\Support\BrandIcons::url('favicon-32x32-dark.png')))
                    : (window.mutqinFaviconLight || @json(\App\Support\BrandIcons::url('favicon-32x32.png')));
                const favicon = document.getElementById('appThemeFavicon');
                if (favicon && faviconHref) {
                    favicon.setAttribute('href', faviconHref);
                }

                return normalizedTheme;
            }

            window.mutqinSetTheme = setTheme;

            // Signed-in accounts use users.theme from SSR/localStorage. Guests use mutqin:theme:guest.
            const earlyAccessShell = document.body.classList.contains('mutqin-early-access-nav')
                || document.body.classList.contains('mutqin-waiting-list-public');
            if (earlyAccessShell) {
                setTheme('dark', { persist: false });
            } else {
                setTheme(resolveThemeForLoad(), { persist: false });
            }

            window.addEventListener('storage', function (event) {
                if (!event || event.key !== themeStorageKey(themeOwnerId())) return;
                if (event.newValue == null) return;
                setTheme(event.newValue, { persist: false });
            });

            function bindThemeDropdown() {
                const toggle = document.getElementById('globalThemeToggle');
                if (!toggle) return false;
                if (!window.bootstrap?.Dropdown) return false;
                window.bootstrap.Dropdown.getOrCreateInstance(toggle);
                document.querySelectorAll('#globalThemeMenu .theme-btn[data-theme-id]').forEach((btn) => {
                    if (btn.dataset.themeBound) return;
                    btn.dataset.themeBound = '1';
                    btn.addEventListener('click', function (event) {
                        event.preventDefault();
                        event.stopPropagation();
                        setTheme(btn.getAttribute('data-theme-id'));
                        window.bootstrap.Dropdown.getOrCreateInstance(toggle).hide();
                    });
                });
                return true;
            }

            function initThemeDropdown() {
                document.querySelectorAll('#globalThemeMenu .theme-btn[data-theme-id]').forEach((btn) => {
                    if (btn.dataset.themeBound) return;
                    btn.dataset.themeBound = '1';
                    btn.addEventListener('click', function (event) {
                        event.preventDefault();
                        event.stopPropagation();
                        setTheme(btn.getAttribute('data-theme-id'));
                        const toggle = document.getElementById('globalThemeToggle');
                        if (toggle && window.bootstrap?.Dropdown) {
                            window.bootstrap.Dropdown.getOrCreateInstance(toggle).hide();
                        }
                    });
                });
                if (!bindThemeDropdown()) {
                    window.addEventListener('load', bindThemeDropdown, { once: true });
                }
            }

            runWhenReady(initThemeDropdown);
            window.addEventListener('mutqin:theme-change', function (event) {
                const next = event?.detail?.theme || document.documentElement.getAttribute('data-theme');
                if (next) syncThemeDropdown(next);
            });
            window.addEventListener('mutqin:locale-change', function () {
                syncThemeDropdown(document.documentElement.getAttribute('data-theme') || defaultTheme);
            });
        })();

        // Auth / profile password visibility toggles.
        // Delegate so listeners survive Vue remounting #app.
        (function() {
            document.addEventListener('click', function(event) {
                const button = event.target && event.target.closest
                    ? event.target.closest('[data-password-toggle]')
                    : null;
                if (!button) return;
                event.preventDefault();
                const inputId = button.getAttribute('data-password-toggle');
                const input = inputId ? document.getElementById(inputId) : null;
                if (!input) return;
                const showing = input.type === 'text';
                input.type = showing ? 'password' : 'text';
                const icon = button.querySelector('i');
                if (icon) {
                    icon.className = showing ? 'bi bi-eye' : 'bi bi-eye-slash';
                }
                button.setAttribute(
                    'aria-label',
                    showing ? @json(__('ui.show_password')) : @json(__('ui.hide_password'))
                );
            });

            runWhenReady(function() {
                document.querySelectorAll('[data-auth-fill-test-account]').forEach(function(button) {
                    button.addEventListener('click', function() {
                        const emailInput = document.getElementById('email');
                        const passwordInput = document.getElementById('password');
                        if (!emailInput || !passwordInput) return;

                        emailInput.value = button.getAttribute('data-test-email') || '';
                        passwordInput.value = button.getAttribute('data-test-password') || '';
                        emailInput.dispatchEvent(new Event('input', { bubbles: true }));
                        passwordInput.dispatchEvent(new Event('input', { bubbles: true }));

                        if (button.hasAttribute('data-auth-submit-after-fill')) {
                            const form = emailInput.closest('form');
                            if (form) {
                                if (typeof form.requestSubmit === 'function') {
                                    form.requestSubmit();
                                } else {
                                    form.submit();
                                }
                                return;
                            }
                        }

                        emailInput.focus();

                        const defaultLabel = button.getAttribute('data-default-label') || @json(__('ui.auth_demo_use'));
                        button.classList.add('is-filled');
                        button.textContent = @json(__('ui.auth_demo_ready'));
                        window.setTimeout(function() {
                            button.classList.remove('is-filled');
                            button.textContent = defaultLabel;
                        }, 1800);
                    });
                });
            });
        })();

        // Custom dropdown functionality (desktop/tablet account menu)
        (function() {
            runWhenReady(function() {
                const dropdown = document.getElementById('userDropdown');
                const toggle = document.getElementById('dropdownToggle');
                const menu = document.getElementById('dropdownMenu');
                
                if (!dropdown || !toggle || !menu) return;
                
                function closeDropdown() {
                    menu.classList.remove('show');
                    toggle.setAttribute('aria-expanded', 'false');
                }
                
                function openDropdown() {
                    menu.classList.add('show');
                    toggle.setAttribute('aria-expanded', 'true');
                }
                
                function isDropdownOpen() {
                    return menu.classList.contains('show');
                }

                window.mutqinCloseUserDropdown = closeDropdown;
                
                toggle.addEventListener('click', function(e) {
                    e.stopPropagation();
                    if (isDropdownOpen()) {
                        closeDropdown();
                    } else {
                        openDropdown();
                    }
                });
                
                document.addEventListener('click', function(e) {
                    if (!dropdown.contains(e.target)) {
                        closeDropdown();
                    }
                });
                
                document.addEventListener('keydown', function(e) {
                    if (e.key === 'Escape' && isDropdownOpen()) {
                        closeDropdown();
                        toggle.focus();
                    }
                });
                
                menu.addEventListener('click', function(e) {
                    e.stopPropagation();
                });

                menu.querySelectorAll('a[href]').forEach((link) => {
                    link.addEventListener('click', closeDropdown);
                });
            });
        })();

        (function() {
            runWhenReady(function() {
                const panel = document.getElementById('primaryNavbar');
                const toggler = document.querySelector('.navbar-toggler[data-bs-target="#primaryNavbar"]');
                if (!panel || !window.bootstrap?.Offcanvas) return;

                // One shared Offcanvas instance for this panel.
                const offcanvas = window.bootstrap.Offcanvas.getOrCreateInstance(panel);

                function hidePrimaryNav() {
                    if (!panel.classList.contains('show')) return;
                    offcanvas.hide();
                }

                panel.addEventListener('show.bs.offcanvas', function() {
                    if (typeof window.mutqinCloseUserDropdown === 'function') {
                        window.mutqinCloseUserDropdown();
                    }
                    if (toggler) {
                        toggler.setAttribute('aria-expanded', 'true');
                    }
                });

                panel.addEventListener('hidden.bs.offcanvas', function() {
                    if (toggler) {
                        toggler.setAttribute('aria-expanded', 'false');
                        if (document.activeElement === document.body || panel.contains(document.activeElement)) {
                            toggler.focus();
                        }
                    }
                });

                panel.querySelectorAll('a[href]').forEach((link) => {
                    link.addEventListener('click', hidePrimaryNav);
                });

                panel.querySelectorAll('form.mobile-nav-logout-form').forEach((form) => {
                    form.addEventListener('submit', hidePrimaryNav);
                });

                if (toggler && !toggler.hasAttribute('aria-expanded')) {
                    toggler.setAttribute('aria-expanded', 'false');
                }
            });
        })();
        
        // Global language switcher for all pages
        (function() {
            const supported = @json($supportedDocumentLocales);
            const labels = window.mutqinUiLabels || { en: {}, fr: {}, ar: {}, id: {}, tr: {}, es: {}, ur: {} };

            function safeGet(key) {
                try { return localStorage.getItem(key); } catch (e) { return null; }
            }
            function safeSet(key, value) {
                try { localStorage.setItem(key, value); } catch (e) {}
            }

            function normalize(locale) {
                return supported.includes(locale) ? locale : 'en';
            }

            function toSnake(key) {
                return String(key).replace(/([A-Z])/g, '_$1').toLowerCase().replace(/^_/, '');
            }

            function getLabel(locale, key) {
                const pack = labels[locale] || {};
                return pack[key] || pack[toSnake(key)] || null;
            }

            function updateLangToggles(locale) {
                const next = normalize(locale);
                const endonyms = window.mutqinLanguageEndonyms || {};
                document.querySelectorAll('.global-lang-switcher').forEach((wrap) => {
                    const activeBtn = wrap.querySelector(`.lang-btn[data-locale="${next}"]`);
                    const toggle = wrap.querySelector('.app-lang-toggle');
                    if (!toggle) return;
                    const flag = activeBtn?.dataset.flag || activeBtn?.querySelector('.lang-btn-flag')?.textContent || '';
                    const label = activeBtn?.dataset.label || activeBtn?.querySelector('.lang-btn-label')?.textContent || String(next).toUpperCase();
                    const a11yLabel = endonyms[next] || label;
                    const flagEl = toggle.querySelector('.app-lang-flag');
                    const labelEl = toggle.querySelector('.app-lang-label');
                    if (flagEl) flagEl.textContent = flag;
                    if (labelEl) labelEl.textContent = label;
                    toggle.setAttribute('aria-label', a11yLabel);
                });
            }

            function setDocumentLocale(locale) {
                const next = normalize(locale);
                const rtl = next === 'ar' || next === 'ur';
                document.documentElement.setAttribute('lang', next);
                document.documentElement.setAttribute('dir', rtl ? 'rtl' : 'ltr');
                if (document.body) document.body.setAttribute('dir', rtl ? 'rtl' : 'ltr');
                safeSet('mutqin.locale', next);
                document.cookie = `mutqin_locale=${next};path=/;max-age=31536000;samesite=lax`;
                document.querySelectorAll('.global-lang-switcher .lang-btn').forEach((btn) => {
                    btn.classList.toggle('active', btn.dataset.locale === next);
                });
                updateLangToggles(next);
                document.querySelectorAll('[data-i18n]').forEach((el) => {
                    const key = el.getAttribute('data-i18n');
                    const text = getLabel(next, key);
                    if (text) el.textContent = text;
                });
                window.dispatchEvent(new CustomEvent('mutqin:locale-change', { detail: { locale: next } }));
                return next;
            }

            async function applyLocale(locale) {
                const next = normalize(locale);
                if (window.mutqinSetLocale) {
                    await window.mutqinSetLocale(next);
                }
                setDocumentLocale(next);
            }

            function bindLangDropdowns() {
                if (!window.bootstrap?.Dropdown) return false;
                document.querySelectorAll('.global-lang-switcher').forEach((wrap) => {
                    const toggle = wrap.querySelector('.app-lang-toggle');
                    if (!toggle || toggle.dataset.langDropdownBound) return;
                    toggle.dataset.langDropdownBound = '1';
                    window.bootstrap.Dropdown.getOrCreateInstance(toggle);
                });
                return true;
            }

            function bindLangButtons() {
                document.querySelectorAll('.global-lang-switcher .lang-btn[data-locale]').forEach((btn) => {
                    if (btn.dataset.langBound) return;
                    btn.dataset.langBound = '1';
                    btn.addEventListener('click', async (event) => {
                        event.preventDefault();
                        event.stopPropagation();
                        const locale = btn.dataset.locale;
                        if (!locale) return;
                        await applyLocale(locale);
                        const wrap = btn.closest('.global-lang-switcher');
                        const toggle = wrap?.querySelector('.app-lang-toggle');
                        if (toggle && window.bootstrap?.Dropdown) {
                            window.bootstrap.Dropdown.getOrCreateInstance(toggle).hide();
                        }
                        const panel = document.getElementById('primaryNavbar');
                        if (panel?.classList.contains('show') && window.bootstrap?.Offcanvas) {
                            window.bootstrap.Offcanvas.getOrCreateInstance(panel).hide();
                        }
                        // Blade auth pages need a reload so __('ui.*') strings re-render.
                        if (document.querySelector('.auth-page')) {
                            window.location.reload();
                        }
                    });
                });
            }

            function initLangSwitcher() {
                bindLangButtons();
                if (!bindLangDropdowns()) {
                    window.addEventListener('load', () => {
                        bindLangDropdowns();
                    }, { once: true });
                }
                const saved = window.mutqinForceInitialLocale
                    ? window.mutqinInitialLocale
                    : (safeGet('mutqin.locale') || window.mutqinInitialLocale || 'en');
                setDocumentLocale(saved);
                if (window.mutqinSetLocale && window.mutqinGetLocale?.() !== normalize(saved)) {
                    window.mutqinSetLocale(normalize(saved));
                }
            }

            runWhenReady(initLangSwitcher);
            window.addEventListener('mutqin:i18n-ready', () => {
                const current = window.mutqinGetLocale?.() || safeGet('mutqin.locale') || 'en';
                setDocumentLocale(current);
            });
        })();
    </script>
    <style id="sa-session-overview-css">
.sa-session-overview-backdrop {
  z-index: 11990;
  background: rgba(22, 16, 12, 0.46);
}

#sa-session-overview.session-analysis-modal-root.modal {
  z-index: 12000;
}

html.session-analysis-modal-open,
body.session-analysis-modal-open {
  overflow: hidden;
}

#sa-session-overview.session-analysis-modal-root .modal-dialog {
  max-width: 38rem;
  margin: 1.15rem auto;
}

#sa-session-overview.session-analysis-modal-root .modal-content {
  display: flex !important;
  flex-direction: column !important;
  overflow: hidden;
  border: 1px solid #e4d8c6;
  border-radius: 1.25rem;
  background:
    radial-gradient(80% 50% at 100% 0%, rgba(184, 146, 63, 0.14), transparent 56%),
    linear-gradient(180deg, #fffdf8 0%, #f7f0e4 100%);
  box-shadow: 0 18px 48px rgba(28, 20, 14, 0.18);
  color: #241c16;
  font-family: var(--font-ui, "Avenir Next", "Segoe UI", sans-serif);
}

#sa-session-overview.session-analysis-modal-root .sa-ui-header {
  display: flex !important;
  flex-direction: row !important;
  align-items: flex-start !important;
  justify-content: space-between;
  gap: 1rem;
  padding: 1.15rem 1.3rem 1rem;
  border-bottom: 1px solid rgba(80, 64, 48, 0.1);
  background: rgba(255, 253, 248, 0.86);
}

#sa-session-overview.session-analysis-modal-root .sa-ui-header .modal-title {
  margin: 0;
  font-size: 1.15rem;
  font-weight: 650;
  letter-spacing: -0.02em;
  line-height: 1.2;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__session {
  display: flex !important;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.45rem 0.65rem;
  margin-top: 0.5rem;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__chip {
  display: inline-flex;
  align-items: center;
  padding: 0.22rem 0.6rem;
  border-radius: 999px;
  background: rgba(22, 56, 47, 0.1);
  color: #6d4d33;
  font-size: 0.75rem;
  font-weight: 650;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__when {
  color: #6f655b;
  font-size: 0.78rem;
}

#sa-session-overview.session-analysis-modal-root .sa-ui-header .btn-close {
  margin-top: 0.1rem;
  opacity: 0.55;
}

#sa-session-overview.session-analysis-modal-root .sa-ui-body {
  padding: 1.1rem 1.3rem 1.35rem;
}

#sa-session-overview.session-analysis-modal-root .sa-ov {
  display: flex !important;
  flex-direction: column !important;
  gap: 1rem;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__hero {
  display: flex !important;
  flex-direction: column !important;
  gap: 0.95rem;
  padding: 1.05rem 1.05rem 1rem;
  border: 1px solid rgba(61, 107, 86, 0.14);
  border-radius: 1.05rem;
  background:
    radial-gradient(90% 120% at 0% 0%, rgba(61, 107, 86, 0.12), transparent 46%),
    linear-gradient(165deg, #ffffff, #f4efe6);
  box-shadow: 0 1px 0 rgba(255, 255, 255, 0.8) inset, 0 8px 20px rgba(36, 28, 22, 0.04);
}

#sa-session-overview.session-analysis-modal-root .sa-ov__hero.is-mixed {
  border-color: rgba(184, 146, 63, 0.22);
  background:
    radial-gradient(90% 120% at 0% 0%, rgba(184, 146, 63, 0.16), transparent 46%),
    linear-gradient(165deg, #ffffff, #f6f0e4);
}

#sa-session-overview.session-analysis-modal-root .sa-ov__hero.is-weak {
  border-color: rgba(180, 85, 85, 0.2);
  background:
    radial-gradient(90% 120% at 0% 0%, rgba(180, 85, 85, 0.12), transparent 46%),
    linear-gradient(165deg, #ffffff, #f7eee8);
}

#sa-session-overview.session-analysis-modal-root .sa-ov__hero-main {
  display: flex !important;
  flex-direction: row !important;
  align-items: center !important;
  gap: 0.95rem;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__ring {
  position: relative;
  flex: 0 0 4.6rem;
  width: 4.6rem;
  height: 4.6rem;
  color: #2f4f42;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__hero.is-mixed .sa-ov__ring { color: #8a6230; }
#sa-session-overview.session-analysis-modal-root .sa-ov__hero.is-weak .sa-ov__ring { color: #8b3d3d; }

#sa-session-overview.session-analysis-modal-root .sa-ov__ring svg {
  display: block;
  width: 100%;
  height: 100%;
  transform: rotate(-90deg);
}

#sa-session-overview.session-analysis-modal-root .sa-ov__ring-track,
#sa-session-overview.session-analysis-modal-root .sa-ov__ring-fill {
  fill: none;
  stroke-width: 2.35;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__ring-track {
  stroke: rgba(80, 64, 48, 0.12);
}

#sa-session-overview.session-analysis-modal-root .sa-ov__ring-fill {
  stroke: currentColor;
  stroke-linecap: round;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__ring strong {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  font-family: "Amiri", "Noto Naskh Arabic", Georgia, serif;
  font-size: 1.35rem;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  line-height: 1;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__hero-copy {
  display: flex !important;
  flex-direction: column !important;
  gap: 0.28rem;
  min-width: 0;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__hero-label {
  margin: 0;
  color: #6f655b;
  font-size: 0.72rem;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__hero-status {
  margin: 0;
  font-size: 1.2rem;
  font-weight: 650;
  letter-spacing: -0.02em;
  line-height: 1.2;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__facts {
  display: grid !important;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 0.55rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__facts li {
  min-width: 0;
  padding: 0.7rem 0.7rem 0.65rem;
  border-radius: 0.8rem;
  background: rgba(255, 255, 255, 0.78);
  box-shadow: inset 0 0 0 1px rgba(80, 64, 48, 0.08);
}

#sa-session-overview.session-analysis-modal-root .sa-ov__facts span {
  display: block;
  color: #7a6252;
  font-size: 0.68rem;
  line-height: 1.3;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__facts strong {
  display: block;
  margin-top: 0.28rem;
  font-size: 0.95rem;
  font-weight: 650;
  font-variant-numeric: tabular-nums;
  line-height: 1.25;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem 0.9rem;
  margin: 0;
  color: #6f655b;
  font-size: 0.8rem;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__panel {
  padding: 0.95rem 1rem 0.85rem;
  border: 1px solid rgba(80, 64, 48, 0.1);
  border-radius: 1.05rem;
  background: rgba(255, 255, 255, 0.78);
}

#sa-session-overview.session-analysis-modal-root .sa-ov__panel--soft {
  background: rgba(247, 240, 228, 0.7);
}

#sa-session-overview.session-analysis-modal-root .sa-ov__panel h3 {
  margin: 0 0 0.75rem;
  color: #6d5340;
  font-size: 0.74rem;
  font-weight: 700;
  letter-spacing: 0.04em;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__ayah {
  display: block !important;
  padding: 0;
  border: 0;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__ayah + .sa-ov__ayah {
  margin-top: 0.55rem;
  padding-top: 0.7rem;
  border-top: 1px solid rgba(80, 64, 48, 0.1);
}

#sa-session-overview.session-analysis-modal-root .sa-ov__ayah-ar {
  display: block !important;
  margin: 0;
  padding: 0.4em 0.05em 0.55em;
  overflow: visible;
  text-align: right;
  color: #2a2621;
  font-family: var(--quran-font, "KFGQPC Uthmanic Script HAFS", "UthmanicHafs", "Noto Naskh Arabic", serif);
  font-size: 1.42rem;
  line-height: 2.55;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__word {
  display: inline !important;
  margin: 0;
  padding: 0;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__word.is-weak,
#sa-session-overview.session-analysis-modal-root .sa-ov__word.is-incorrect {
  padding: 0 0.12em;
  border-radius: 0.22rem;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__ayah-no {
  display: inline !important;
  width: auto;
  height: auto;
  margin-inline-start: 0.4em;
  padding: 0 0.32em;
  border: 1px solid rgba(45, 106, 79, 0.2);
  border-radius: 999px;
  background: rgba(45, 106, 79, 0.08);
  color: #2d6a4f;
  font-family: var(--font-ui, "Avenir Next", "Segoe UI", sans-serif);
  font-size: 0.62em;
  font-weight: 700;
  font-style: normal;
  letter-spacing: 0;
  line-height: 1.6;
  text-align: center;
  unicode-bidi: isolate;
  vertical-align: middle;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__word.is-correct { color: #2d6a4f; }
#sa-session-overview.session-analysis-modal-root .sa-ov__word.is-weak {
  color: #8a6412;
  background: rgba(201, 162, 39, 0.18);
}
#sa-session-overview.session-analysis-modal-root .sa-ov__word.is-incorrect {
  color: #9b2c2c;
  background: rgba(180, 60, 60, 0.12);
}
#sa-session-overview.session-analysis-modal-root .sa-ov__word.is-omitted {
  color: #5c534b;
  text-decoration: underline dotted;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__note {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0.25rem 0.5rem;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__note strong {
  font-weight: 650;
}

#sa-session-overview.session-analysis-modal-root .sa-ov__note span {
  color: #5c534b;
  font-size: 0.86rem;
}

[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .modal-content {
  background:
    radial-gradient(80% 50% at 100% 0%, rgba(184, 146, 63, 0.12), transparent 56%),
    linear-gradient(180deg, #221e1a, #1b1815);
  color: #f3eee7;
  border-color: rgba(255, 236, 216, 0.1);
}

[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .sa-ui-header {
  background: rgba(28, 25, 22, 0.9);
  border-bottom-color: rgba(255, 236, 216, 0.08);
}

[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .sa-ov__chip {
  background: rgba(212, 165, 116, 0.14);
  color: #e7c8a4;
}

[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .sa-ov__when,
[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .sa-ov__hero-label,
[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .sa-ov__facts span,
[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .sa-ov__meta,
[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .sa-ov__panel h3,
[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .sa-ov__note span {
  color: #c9b8a8;
}

[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .sa-ov__hero {
  background:
    radial-gradient(90% 120% at 0% 0%, rgba(61, 107, 86, 0.18), transparent 46%),
    rgba(255, 255, 255, 0.04);
  border-color: rgba(255, 236, 216, 0.1);
  box-shadow: none;
}

[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .sa-ov__ring { color: #d7efe4; }
[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .sa-ov__hero.is-mixed .sa-ov__ring { color: #efd3a0; }
[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .sa-ov__hero.is-weak .sa-ov__ring { color: #f0b4b4; }

[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .sa-ov__facts li,
[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .sa-ov__panel {
  background: rgba(255, 255, 255, 0.04);
  box-shadow: inset 0 0 0 1px rgba(255, 236, 216, 0.08);
  border-color: rgba(255, 236, 216, 0.1);
}

[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .sa-ov__ayah + .sa-ov__ayah {
  border-top-color: rgba(255, 236, 216, 0.1);
}

[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .sa-ov__ayah-no {
  background: rgba(45, 106, 79, 0.2);
  border-color: rgba(167, 214, 188, 0.22);
  color: #b7ddc8;
}

[data-theme="dark"] #sa-session-overview.session-analysis-modal-root .sa-ov__ayah-ar {
  color: #f3eee7;
}

@media (max-width: 575.98px) {
  #sa-session-overview.session-analysis-modal-root .modal-dialog {
    margin: 0.7rem;
  }

  #sa-session-overview.session-analysis-modal-root .sa-ui-header,
  #sa-session-overview.session-analysis-modal-root .sa-ui-body {
    padding-inline: 1.05rem;
  }

  #sa-session-overview.session-analysis-modal-root .sa-ov__facts {
    grid-template-columns: 1fr;
  }
}
    </style>
    @stack('page-scripts')
@if(request()->routeIs('memorisation', 'memorisation.demo'))
<style id="mutqin-ui-lock-v181">
  /* Desktop: Recite+FAB stack on container right. Mobile: original in-workspace sticky. */
  html body .app {
    transform: none !important;
    filter: none !important;
    perspective: none !important;
    contain: none !important;
  }

  html body .app .main.mushaf-mode-active .mushaf-shell,
  html body .app .main.mushaf-mode-active .mushaf-shell.row {
    position: relative !important;
    overflow: visible !important;
    max-height: none !important;
    height: auto !important;
    flex-flow: row nowrap !important;
    align-items: flex-start !important;
    padding-block-end: 0.35rem !important;
    box-sizing: border-box !important;
    /* Shell paint follows radius; children stay transparent at corners. */
    background-clip: padding-box !important;
  }

  html body .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__bar {
    border-top-left-radius: inherit !important;
    border-top-right-radius: inherit !important;
    border-bottom-left-radius: 0 !important;
    border-bottom-right-radius: 0 !important;
  }

  html body .app .main.mushaf-mode-active .mushaf-shell .mushaf-shell__page,
  html body .app .main.mushaf-mode-active .mushaf-page--madani {
    background: transparent !important;
  }

  html body .app .main.mushaf-mode-active .mushaf-shell:has(> .mushaf-font-zoom) > .mushaf-viewport-scroll {
    /* End-side radii so any viewport paint fits the shell curve (LTR: right). */
    border-start-end-radius: inherit !important;
    border-end-end-radius: inherit !important;
  }

  html body .app .verses-grid {
    position: relative !important;
    overflow: visible !important;
    max-height: none !important;
    padding-block-end: 0.35rem !important;
  }

  html body .app .main.mushaf-mode-active .mushaf-viewport-scroll,
  html body .app .main.mushaf-mode-active .mushaf-page--madani,
  html body .app .main.mushaf-mode-active .madani-page-sheet {
    overflow: visible !important;
    max-height: none !important;
    height: auto !important;
    max-width: 100% !important;
    scrollbar-width: none !important;
    -ms-overflow-style: none !important;
  }

  html body .app .main.mushaf-mode-active .mushaf-viewport-scroll::-webkit-scrollbar,
  html body .app .main.mushaf-mode-active .mushaf-page--madani::-webkit-scrollbar,
  html body .app .main.mushaf-mode-active .madani-page-sheet::-webkit-scrollbar {
    display: none !important;
    width: 0 !important;
    height: 0 !important;
  }

  html body .app .main.mushaf-mode-active .mushaf-font-zoom {
    position: sticky !important;
    top: calc(0.75rem + env(safe-area-inset-top, 0px)) !important;
    align-self: flex-start !important;
    z-index: 8 !important;
    height: auto !important;
  }

  @media (min-width: 768px) {
    html body .app .main.mushaf-mode-active .mushaf-font-zoom.col-md-1 {
      flex: 0 0 8.33333333% !important;
      width: 8.33333333% !important;
      max-width: 8.33333333% !important;
    }

    html body .app .main.mushaf-mode-active .mushaf-viewport-scroll.col-md-11 {
      flex: 0 0 91.66666667% !important;
      width: 91.66666667% !important;
      max-width: 91.66666667% !important;
    }
  }

  /*
   * Desktop (≥768): fixed rail on physical right — Recite above FAB.
   * Mobile (≤767.98): hide float-rail; use original in-workspace sticky dock.
   */
  @media (min-width: 768px) {
    html body .workspace-recite-dock--mobile,
    html body .app .workspace-recite-dock--mobile {
      display: none !important;
    }

    html body .workspace-float-rail,
    html body .workspace-float-rail--desktop,
    body > .workspace-float-rail {
      --back-to-top-content-max: 1320px;
      --back-to-top-rail: max(12px, calc((100vw - min(100vw, var(--back-to-top-content-max))) / 2 + 12px));
      --workspace-recite-size: 56px;
      position: fixed !important;
      top: auto !important;
      bottom: calc(1.35rem + env(safe-area-inset-bottom, 0px) + var(--fixed-player-height, 0px)) !important;
      left: auto !important;
      right: var(--back-to-top-rail) !important;
      display: flex !important;
      flex-direction: column !important;
      align-items: center !important;
      justify-content: flex-end !important;
      gap: 12px !important;
      width: auto !important;
      min-width: 52px !important;
      height: auto !important;
      margin: 0 !important;
      padding: 0 !important;
      overflow: visible !important;
      pointer-events: none !important;
      z-index: 1056 !important;
      transform: none !important;
      filter: none !important;
    }

    html body .workspace-float-rail::after,
    body > .workspace-float-rail::after {
      content: none !important;
      display: none !important;
    }

    html body .workspace-float-rail .workspace-recite-dock,
    body > .workspace-float-rail .workspace-recite-dock {
      position: relative !important;
      inset: auto !important;
      top: auto !important;
      bottom: auto !important;
      left: auto !important;
      right: auto !important;
      display: flex !important;
      width: auto !important;
      height: auto !important;
      margin: 0 !important;
      padding: 0 !important;
      pointer-events: none !important;
      z-index: 2 !important;
      transform: none !important;
    }

    html body .workspace-float-rail .workspace-recite-dock__button,
    html body .workspace-float-rail .workspace-ai-recite-cta.workspace-recite-dock__button,
    body > .workspace-float-rail .workspace-recite-dock__button {
      position: relative !important;
      inset: auto !important;
      margin: 0 !important;
      pointer-events: auto !important;
      width: var(--workspace-recite-size, 56px) !important;
      min-width: var(--workspace-recite-size, 56px) !important;
      max-width: var(--workspace-recite-size, 56px) !important;
      height: var(--workspace-recite-size, 56px) !important;
      min-height: var(--workspace-recite-size, 56px) !important;
      max-height: var(--workspace-recite-size, 56px) !important;
    }

    html body .workspace-float-rail .back-to-top-fab,
    body > .workspace-float-rail .back-to-top-fab,
    html body .workspace-float-rail .back-to-top-fab.fab-btn {
      position: relative !important;
      inset: auto !important;
      inset-inline: auto !important;
      top: auto !important;
      bottom: auto !important;
      left: auto !important;
      right: auto !important;
      margin: 0 !important;
      pointer-events: auto !important;
      transform: none !important;
      z-index: 1 !important;
    }

    html body .workspace-float-rail .back-to-top-fab.is-rail-placeholder,
    body > .workspace-float-rail .back-to-top-fab.is-rail-placeholder {
      visibility: hidden !important;
      pointer-events: none !important;
      opacity: 0 !important;
    }

    /* Mushaf desktop: Recite lives in the left font rail, same size as +/−. */
    html body .app .main.mushaf-mode-active .mushaf-font-zoom .mushaf-font-zoom__recite.workspace-recite-dock__button,
    html body .app .main.mushaf-mode-active .mushaf-font-zoom .mushaf-font-zoom__recite.workspace-ai-recite-cta.workspace-recite-dock__button,
    html body .main.mushaf-mode-active .mushaf-font-zoom .mushaf-font-zoom__recite.workspace-recite-dock__button,
    html body .app .main.mushaf-mode-active .mushaf-font-zoom .mushaf-font-zoom__recite.workspace-recite-dock__button.is-animated,
    html body .app .main.mushaf-mode-active .mushaf-font-zoom .mushaf-font-zoom__recite.workspace-recite-dock__button:hover,
    html body .app .main.mushaf-mode-active .mushaf-font-zoom .mushaf-font-zoom__recite.workspace-recite-dock__button:focus-visible,
    html body .app .main.mushaf-mode-active .mushaf-font-zoom .mushaf-font-zoom__recite.workspace-recite-dock__button:active {
      display: inline-flex !important;
      position: relative !important;
      inset: auto !important;
      top: auto !important;
      right: auto !important;
      bottom: auto !important;
      left: auto !important;
      flex: 0 0 auto !important;
      width: 3.35rem !important;
      min-width: 3.35rem !important;
      max-width: 3.35rem !important;
      height: 3.35rem !important;
      min-height: 3.35rem !important;
      max-height: 3.35rem !important;
      margin: 0 !important;
      aspect-ratio: 1 !important;
      pointer-events: auto !important;
      transform: none !important;
    }

    html body .app .main.mushaf-mode-active .mushaf-font-zoom .mushaf-font-zoom__recite.workspace-recite-dock__button i,
    html body .main.mushaf-mode-active .mushaf-font-zoom .mushaf-font-zoom__recite.workspace-recite-dock__button i {
      font-size: 1.45rem !important;
    }

    html.is-app-fullscreen:has(.madani-fullscreen-bar) body .workspace-float-rail,
    html.is-app-fullscreen:has(.madani-fullscreen-bar) body .workspace-float-rail--desktop,
    html.is-app-fullscreen:has(.madani-fullscreen-bar) body > .workspace-float-rail {
      bottom: calc(var(--madani-fs-bar-offset, 4.6rem) + 0.75rem) !important;
    }
  }

  @media (min-width: 768px) and (max-width: 1399.98px) {
    html body .workspace-float-rail,
    body > .workspace-float-rail {
      --back-to-top-content-max: 1140px;
    }
  }

  @media (min-width: 768px) and (max-width: 1199.98px) {
    html body .workspace-float-rail,
    body > .workspace-float-rail {
      --back-to-top-content-max: 960px;
    }
  }

  @media (min-width: 768px) and (max-width: 991.98px) {
    html body .workspace-float-rail,
    body > .workspace-float-rail {
      --back-to-top-rail: 12px;
    }
  }

  @media (max-width: 767.98px) {
    /* Hide desktop float-rail entirely on phones. */
    html body .workspace-float-rail,
    html body .workspace-float-rail--desktop,
    body > .workspace-float-rail {
      display: none !important;
    }

    html.is-app-fullscreen:has(.madani-fullscreen-bar)
      body .app .workspace-recite-dock--mobile,
    html.is-app-fullscreen:has(.madani-fullscreen-bar)
      body .workspace-recite-dock--mobile,
    html.is-app-fullscreen:has(.madani-fullscreen-bar)
      body .app .main.madani-qpc-mode-active .workspace-recite-dock--mobile {
      display: none !important;
    }

    /* Original mobile: sticky centered recite inside the workspace (not immersive full-screen). */
    html:not(.is-app-fullscreen) body .app .workspace-recite-dock--mobile,
    html:not(.is-app-fullscreen) body .workspace-recite-dock--mobile {
      display: flex !important;
      position: sticky !important;
      top: var(--workspace-recite-sticky-top, calc(100dvh - 5.5rem)) !important;
      inset-inline: 0 !important;
      inset-block-end: auto !important;
      right: auto !important;
      left: auto !important;
      bottom: auto !important;
      justify-content: center !important;
      align-items: flex-start !important;
      width: 100% !important;
      max-width: none !important;
      height: 0 !important;
      margin: 0 !important;
      padding: 0 !important;
      overflow: visible !important;
      pointer-events: none !important;
      z-index: 40 !important;
      transform: none !important;
      filter: none !important;
      box-shadow: none !important;
    }

    html:not(.is-app-fullscreen) body .app .workspace-recite-dock--mobile .workspace-recite-dock__button,
    html:not(.is-app-fullscreen) body .workspace-recite-dock--mobile .workspace-recite-dock__button {
      margin: 0 auto !important;
      pointer-events: auto !important;
    }

    html.is-app-fullscreen:has(.madani-fullscreen-bar)
      body .app .workspace-recite-dock--mobile,
    html.is-app-fullscreen:has(.madani-fullscreen-bar)
      body .workspace-recite-dock--mobile,
    html.is-app-fullscreen:has(.madani-fullscreen-bar)
      body .app .main.madani-qpc-mode-active .workspace-recite-dock--mobile {
      display: none !important;
    }
  }

  html body .app .workspace-recite-dock .workspace-recite-dock__button,
  html body .app .workspace-recite-dock .workspace-recite-dock__button.is-animated,
  html body .app .workspace-recite-dock .workspace-recite-dock__button:hover,
  html body .app .workspace-recite-dock .workspace-recite-dock__button:active,
  html body .app .workspace-recite-dock .workspace-recite-dock__button:focus-visible,
  html body .app .workspace-ai-recite-cta.workspace-recite-dock__button,
  html body .app .workspace-ai-recite-cta.workspace-recite-dock__button.is-animated,
  html body .app .workspace-ai-recite-cta.workspace-recite-dock__button:hover,
  html body .app .workspace-ai-recite-cta.workspace-recite-dock__button:active,
  html body .app .workspace-ai-recite-cta.workspace-recite-dock__button:focus-visible,
  body > .workspace-recite-dock .workspace-recite-dock__button,
  body > .workspace-float-rail .workspace-recite-dock__button,
  body > .workspace-float-rail .workspace-ai-recite-cta.workspace-recite-dock__button,
  html body .workspace-float-rail .workspace-recite-dock__button,
  html body .workspace-float-rail .workspace-ai-recite-cta.workspace-recite-dock__button,
  html body .app[data-theme="light"] .workspace-ai-recite-cta.workspace-recite-dock__button,
  html body .app[data-theme="sepia"] .workspace-ai-recite-cta.workspace-recite-dock__button,
  html[data-theme="light"] body .app .workspace-ai-recite-cta.workspace-recite-dock__button,
  html[data-theme="sepia"] body .app .workspace-ai-recite-cta.workspace-recite-dock__button {
    --ai-recite-bg: #8ce7b8 !important;
    --ai-recite-bg-deep: #55cf91 !important;
    --ai-recite-border: #39b979 !important;
    --ai-recite-text: #124d38 !important;
    --ai-recite-icon: #0d7b4f !important;
    --ai-recite-glow: rgba(63, 205, 137, 0.34) !important;
    --ai-recite-highlight: rgba(255, 255, 255, 0.72) !important;
    position: relative !important;
    inset: auto !important;
    top: auto !important;
    left: auto !important;
    right: auto !important;
    bottom: auto !important;
    transform: none !important;
    margin: 0 !important;
    pointer-events: auto !important;
    animation: none !important;
    filter: none !important;
    opacity: 1 !important;
    mix-blend-mode: normal !important;
    backdrop-filter: none !important;
    -webkit-backdrop-filter: none !important;
    background:
      linear-gradient(180deg, var(--ai-recite-highlight), transparent 52%),
      linear-gradient(180deg, var(--ai-recite-bg), var(--ai-recite-bg-deep)) !important;
    background-color: var(--ai-recite-bg) !important;
    border: 1.5px solid var(--ai-recite-border) !important;
    color: var(--ai-recite-text) !important;
    box-shadow:
      inset 0 1px 0 rgba(255, 255, 255, 0.5),
      0 4px 14px rgba(42, 174, 111, 0.28),
      0 0 0 4px rgba(86, 222, 149, 0.1) !important;
  }

  html body .app .workspace-recite-dock .workspace-recite-dock__button i,
  html body .app .workspace-ai-recite-cta.workspace-recite-dock__button i {
    color: #0d7b4f !important;
    -webkit-text-fill-color: #0d7b4f !important;
    opacity: 1 !important;
  }

  body:has(.workspace-recite-dock__button) .app .main {
    --workspace-recite-size: 64px;
    --workspace-recite-clearance: 0px;
    --workspace-recite-sticky-top: calc(
      100dvh
      - var(--workspace-recite-size)
      - 1.25rem
      - env(safe-area-inset-bottom, 0px)
    );
    padding-block-end: var(--player-dock-offset, 0px) !important;
    scroll-padding-block-end: var(--player-dock-offset, 0px);
  }

  body:has(.player-dock):has(.workspace-recite-dock__button) .app .main {
    --workspace-recite-sticky-top: calc(
      100dvh
      - var(--workspace-recite-size)
      - 96px
      - 1.5rem
      - env(safe-area-inset-bottom, 0px)
    );
  }

  html body .workspace-recite-dock__button::before,
  html body .workspace-recite-dock__button::after,
  html body .workspace-ai-recite-cta.workspace-recite-dock__button::before,
  html body .workspace-ai-recite-cta.workspace-recite-dock__button::after {
    content: none !important;
    display: none !important;
    animation: none !important;
    box-shadow: none !important;
    filter: none !important;
  }

  html body .amd-overlay .amd-header.amd-header--premium.amd-header--compact.amd-header--sticky,
  html body .amd-overlay .amd-modal .amd-header.amd-header--premium.amd-header--compact {
    padding: 1.9rem 1.65rem 1.55rem !important;
  }

  html body .amd-overlay .amd-header .amd-range--premium {
    margin-top: 0.6rem !important;
  }

  @media (max-width: 767.98px) {
    html body .amd-overlay .amd-header.amd-header--premium.amd-header--compact.amd-header--sticky,
    html body .amd-overlay .amd-modal .amd-header.amd-header--premium.amd-header--compact {
      padding: 1.5rem 1.15rem 1.3rem !important;
    }

    html body .app .workspace-shell .workspace-shell-head .workspace-shell-actions,
    html body .app .workspace-shell .workspace-shell-head .action-buttons-group,
    html body .app .workspace-shell .workspace-shell-head .top-card-session-cluster,
    html body .app .workspace-shell .workspace-shell-head .top-card-session-actions,
    html body .app .workspace-shell .workspace-shell-head .top-card-session-actions.w-100 {
      width: 100% !important;
      max-width: 100% !important;
      min-width: 0 !important;
      align-self: stretch !important;
      justify-self: stretch !important;
    }

    html body .app .workspace-shell .workspace-shell-head .top-card-session-actions:not(.has-paired-actions) {
      display: flex !important;
      flex-flow: column nowrap !important;
    }

    html body .app .workspace-shell .workspace-shell-head .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) {
      display: grid !important;
      grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) !important;
      width: 100% !important;
    }

    html body .app .workspace-shell .workspace-shell-head .workspace-shell-head-toolbar .workspace-shell-head-utility-row .workspace-shell-actions .action-buttons-group .top-card-session-cluster .top-card-session-actions > .session-primary-action,
    html body .app .workspace-shell .workspace-shell-head .workspace-shell-head-toolbar .workspace-shell-head-utility-row .workspace-shell-actions .action-buttons-group .top-card-session-cluster .top-card-session-actions > .session-primary-action[style],
    html body .app .workspace-shell .workspace-shell-head .workspace-shell-head-toolbar .workspace-shell-head-utility-row .workspace-shell-actions .action-buttons-group .top-card-session-cluster .top-card-session-actions > .action-btn-exit {
      width: 100% !important;
      min-width: 0 !important;
      max-width: 100% !important;
      flex: 1 1 auto !important;
      align-self: stretch !important;
    }

    html[data-theme="dark"] .workspace-shell-progress-pill,
    html[data-theme="dark"] .workspace-shell-progress-pill span,
    html[data-theme="dark"] .workspace-shell-metadata-pill,
    html[data-theme="dark"] .workspace-shell-metadata-pill span,
    html[data-theme="dark"] .workspace-shell-metadata-pill strong,
    .app[data-theme="dark"] .workspace-shell-progress-pill,
    .app[data-theme="dark"] .workspace-shell-progress-pill span,
    .app[data-theme="dark"] .workspace-shell-metadata-pill,
    .app[data-theme="dark"] .workspace-shell-metadata-pill span,
    .app[data-theme="dark"] .workspace-shell-metadata-pill strong {
      color: var(--text) !important;
      -webkit-text-fill-color: var(--text) !important;
      background: var(--toolbar-control-muted-bg, color-mix(in srgb, var(--surface-strong) 65%, transparent)) !important;
      border-color: var(--toolbar-control-border, var(--border)) !important;
    }
  }

  @media (min-width: 768px) {
    html body .app .workspace-shell .workspace-shell-head:not(.is-idle) > .workspace-shell-head-toolbar {
      display: grid !important;
      grid-template-columns: minmax(0, 1fr) max-content !important;
      grid-template-rows: auto !important;
      align-items: center !important;
    }

    html body .app .workspace-shell .workspace-shell-head-toolbar > .workspace-shell-copy {
      grid-column: 1 !important;
      grid-row: 1 !important;
    }

    html body .app .workspace-shell .workspace-shell-head-toolbar > .workspace-shell-head-utility-row:not(:has(.has-paired-actions)) {
      display: flex !important;
      grid-column: 2 !important;
      grid-row: 1 !important;
      flex-flow: row nowrap !important;
      align-items: center !important;
      justify-content: flex-end !important;
      gap: 0.4rem !important;
      width: max-content !important;
      max-width: none !important;
    }

    html body .app .workspace-shell .workspace-shell-head-utility-row:not(:has(.has-paired-actions)) .workspace-shell-actions,
    html body .app .workspace-shell .workspace-shell-head-utility-row:not(:has(.has-paired-actions)) .action-buttons-group,
    html body .app .workspace-shell .workspace-shell-head-utility-row:not(:has(.has-paired-actions)) .top-card-session-cluster,
    html body .app .workspace-shell .workspace-shell-head-utility-row:not(:has(.has-paired-actions)) .top-card-session-actions,
    html body .app .workspace-shell .workspace-shell-head-utility-row:not(:has(.has-paired-actions)) .session-primary-action {
      width: max-content !important;
      max-width: none !important;
      min-width: 0 !important;
      flex: 0 0 auto !important;
      margin: 0 !important;
    }
  }

  html[data-theme="dark"] body .app .workspace-shell-metadata-pill,
  html[data-theme="dark"] body .app .workspace-shell-metadata-pill.is-readonly,
  html[data-theme="dark"] body .app .badge.workspace-shell-metadata-pill,
  html[data-theme="dark"] body .app .workspace-shell-metadata-pill strong,
  html[data-theme="dark"] body .app .workspace-shell-metadata-pill span,
  html[data-theme="dark"] body .app .workspace-shell-progress-pill,
  html[data-theme="dark"] body .app .badge.workspace-shell-progress-pill,
  html[data-theme="dark"] body .app .workspace-shell-progress-pill span,
  .app[data-theme="dark"] .workspace-shell-metadata-pill,
  .app[data-theme="dark"] .workspace-shell-metadata-pill.is-readonly,
  .app[data-theme="dark"] .badge.workspace-shell-metadata-pill,
  .app[data-theme="dark"] .workspace-shell-metadata-pill strong,
  .app[data-theme="dark"] .workspace-shell-metadata-pill span,
  .app[data-theme="dark"] .workspace-shell-progress-pill,
  .app[data-theme="dark"] .badge.workspace-shell-progress-pill,
  .app[data-theme="dark"] .workspace-shell-progress-pill span {
    color: var(--text) !important;
    -webkit-text-fill-color: var(--text) !important;
    background: var(--toolbar-control-muted-bg, color-mix(in srgb, var(--surface-strong) 65%, transparent)) !important;
    border-color: var(--toolbar-control-border, var(--border)) !important;
    opacity: 1 !important;
  }

  @media (min-width: 768px) {
    html:has(.main.mushaf-mode-active),
    body:has(.main.mushaf-mode-active) {
      height: 100dvh;
      overflow: hidden;
    }

    html body .app .main.mushaf-mode-active {
      height: calc(100dvh - var(--navbar-height, 4.75rem)) !important;
      max-height: calc(100dvh - var(--navbar-height, 4.75rem)) !important;
      overflow: hidden !important;
      display: flex !important;
      flex-direction: column !important;
      box-sizing: border-box !important;
    }

    html body .app .main.mushaf-mode-active > .content,
    html body .app .main.mushaf-mode-active .workspace {
      flex: 1 1 auto !important;
      min-height: 0 !important;
      display: flex !important;
      flex-direction: column !important;
      overflow: hidden !important;
    }

    html body .app .main.mushaf-mode-active .workspace-shell,
    html body .app .main.mushaf-mode-active .session-progress-rail {
      flex: 0 0 auto !important;
    }

    html body .app .main.mushaf-mode-active .workspace-main {
      flex: 1 1 auto !important;
      min-height: 0 !important;
      overflow: hidden !important;
      display: flex !important;
      flex-direction: column !important;
    }

    html body .app .main.mushaf-mode-active .workspace-reading-surface--mushaf,
    html body .app .main.mushaf-mode-active .mushaf-workspace,
    html body .app .main.mushaf-mode-active .mushaf-workspace__fluid,
    html body .app .main.mushaf-mode-active .mushaf-shell,
    html body .app .main.mushaf-mode-active .mushaf-shell.row {
      flex: 1 1 auto !important;
      min-height: 0 !important;
      height: 100% !important;
      max-height: 100% !important;
      overflow: hidden !important;
      align-items: stretch !important;
    }

    html body .app .main.mushaf-mode-active .mushaf-font-zoom,
    html body .app .main.mushaf-mode-active .mushaf-font-zoom.col-md-1 {
      position: sticky !important;
      top: 0.75rem !important;
      align-self: flex-start !important;
      flex: 0 0 auto !important;
      width: auto !important;
      min-width: 4.4rem !important;
      max-width: none !important;
      height: auto !important;
      overflow: visible !important;
      z-index: 12 !important;
    }

    html body .app .main.mushaf-mode-active .mushaf-viewport-scroll,
    html body .app .main.mushaf-mode-active .mushaf-viewport-scroll.col-md-11 {
      flex: 1 1 auto !important;
      align-self: stretch !important;
      width: auto !important;
      min-width: 0 !important;
      max-width: none !important;
      min-height: 0 !important;
      height: auto !important;
      max-height: 100% !important;
      overflow-x: hidden !important;
      overflow-y: auto !important;
      overscroll-behavior: contain !important;
      scroll-behavior: auto !important;
      -webkit-overflow-scrolling: touch !important;
      scrollbar-width: thin !important;
      padding: 0.85rem 0.45rem 1.1rem !important;
    }

    html body .app .main.mushaf-mode-active .mushaf-session-stack {
      display: block !important;
      gap: 0 !important;
    }

    html body .app .main.mushaf-mode-active .mushaf-session-stack .mushaf-page--madani,
    html body .app .main.mushaf-mode-active .mushaf-session-stack .mushaf-page--madani + .mushaf-page--madani,
    html body .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet,
    html body .app .main.mushaf-mode-active .mushaf-page--madani .mushaf-page-body {
      margin: 0 !important;
      padding: 0 !important;
      border: 0 !important;
      min-height: 0 !important;
      height: auto !important;
      max-height: none !important;
    }

    html body .app .main.mushaf-mode-active .madani-line--empty,
    html body .app .main.mushaf-mode-active .madani-line--ayah:not(:has(.madani-word)),
    html body .app .main.mushaf-mode-active .madani-line--glyphs:not(:has(.madani-word)),
    html body .app .main.mushaf-mode-active .madani-line--basmala-ayah:not(:has(.madani-word)):not(:has(.madani-basmala)) {
      display: none !important;
      height: 0 !important;
      margin: 0 !important;
      padding: 0 !important;
      border: 0 !important;
    }
  }

  @media (min-width: 768px) {
    html body .app .main .workspace {
      display: flex !important;
      flex-direction: column !important;
    }

    html body .app .main .workspace > .workspace-shell {
      order: 1 !important;
      margin-top: 0 !important;
    }

    html body .app .main .workspace > .session-progress-rail {
      order: 2 !important;
      position: relative !important;
      top: auto !important;
      inset: auto !important;
      width: 100% !important;
      max-width: none !important;
      margin: 0.4rem 0 0 !important;
      z-index: 2 !important;
    }

    html body .app .main .workspace > .workspace-main,
    html body .app .main .workspace > .loading-spinner,
    html body .app .main .workspace > .practice-turn-callout {
      order: 3 !important;
    }

    html body .app .main > .content,
    html body .app .main .workspace {
      margin-top: 0 !important;
      padding-top: 0 !important;
    }

    html body .app .main.container,
    html body .app .main.container-fluid {
      margin-top: 0 !important;
    }

    html body.memorisation-page .app .main.container,
    html body.memorisation-page .app .main.container-fluid {
      padding-top: clamp(14px, 1.25vw, 22px) !important;
    }
  }

  html body .app .main.mushaf-mode-active .mushaf-session-stack,
  html body .app .main.mushaf-mode-active .mushaf-page--madani,
  html body .app .main.mushaf-mode-active .mushaf-page-body,
  html body .app .main.mushaf-mode-active .madani-page-sheet,
  html body .app .main.mushaf-mode-active .madani-page-sheet--unicode,
  html body .app .main.mushaf-mode-active .madani-line--ayah,
  html body .app .main.mushaf-mode-active .madani-line--glyphs,
  html body .app .main.mushaf-mode-active .madani-page-sheet--unicode .madani-line--ayah {
    display: contents !important;
    margin: 0 !important;
    padding: 0 !important;
    border: 0 !important;
    min-height: 0 !important;
    height: auto !important;
    gap: 0 !important;
  }

  html body .app .main.mushaf-mode-active .madani-line--empty,
  html body .app .main.mushaf-mode-active .madani-line--surah_name,
  html body .app .main.mushaf-mode-active .madani-line:not(:has(.madani-word)):not(:has(.madani-basmala)) {
    display: none !important;
    margin: 0 !important;
    padding: 0 !important;
    height: 0 !important;
  }

  html body .app .main.mushaf-mode-active .mushaf-viewport-scroll,
  html body .app .main.mushaf-mode-active .madani-word,
  html body .app .main.mushaf-mode-active .madani-word--glyph,
  html body .app .main.mushaf-mode-active .madani-word--unicode,
  html body .app .main.mushaf-mode-active .madani-word--fallback,
  html body .app .main.mushaf-mode-active .madani-basmala {
    line-height: 1.42 !important;
  }

  html body .app .main.mushaf-mode-active .madani-line--basmala,
  html body .app .main.mushaf-mode-active .madani-line--basmala_ayah,
  html body .app .main.mushaf-mode-active .madani-line--basmala-ayah {
    margin: 0.15rem 0 !important;
    padding: 0 !important;
  }

  @media (max-width: 767.98px) {
    html body .app .main.mushaf-mode-active .madani-word,
    html body .app .main.mushaf-mode-active .madani-word--glyph,
    html body .app .main.mushaf-mode-active .madani-word--unicode,
    html body .app .main.mushaf-mode-active .madani-word--fallback,
    html body .app .main.mushaf-mode-active .madani-basmala {
      font-size: calc(clamp(1.46rem, 5.6vw, 1.96rem) * (var(--verse-font-percent, 120) * 0.01)) !important;
      line-height: 1.42 !important;
    }
  }

</style>
<style id="mutqin-quran-ui-isolation-v1">
  /* Last-wins: Quran faces stay on ayahs; Latin chrome keeps real spaces. */
  html body .app .session-progress-rail,
  html body .app .session-progress-rail__title,
  html body .app .session-progress-rail__meta,
  html body .app .session-progress-rail__hint,
  html body .app .session-progress-rail__value,
  html body .app .session-progress-rail__sep,
  html body .app .top-card-menu,
  html body .app .top-card-menu button,
  html body .app .top-card-menu button span,
  html body .app .top-card-menu .top-card-menu-label,
  html body .app .top-card-menu .top-card-menu-link {
    font-family: var(--font-ui, "Avenir Next", "Segoe UI", sans-serif) !important;
  }

  html body .app .workspace-shell-surah-en,
  html body .app .workspace-shell-idle-title-en,
  html body .app .workspace-shell-main-title.mutqin-surah-bilingual,
  html body .app .workspace-shell-overview-toggle .workspace-shell-surah-en {
    font-family: var(--font-surah-latin, "Source Serif 4", "Iowan Old Style", "Palatino Linotype", Palatino, "Noto Serif", ui-serif, Georgia, serif) !important;
    font-weight: 500 !important;
    letter-spacing: 0.015em !important;
    text-rendering: optimizeLegibility;
  }

  html body .app .session-progress-rail {
    z-index: 8 !important;
  }

  html body .app .workspace:has(.top-card-menu-wrap.is-menu-open) .workspace-shell,
  html body .app .workspace-shell:has(.top-card-menu-wrap.is-menu-open) {
    position: relative;
    z-index: 130 !important;
    overflow: visible !important;
  }

  html body .app .workspace-shell:has(.top-card-menu-wrap.is-menu-open) .top-card-menu {
    z-index: 130 !important;
  }

  /* Qur'anic font picker lives in the ellipsis menu only. */
  html body .app .top-card-icon-controls .top-card-font-wrap,
  html body .app .top-card-icon-controls > .font-dropdown.workspace-font-dropdown,
  html body .app .workspace-shell-head > .top-card-icon-controls .top-card-font-wrap,
  html body .app .workspace-shell--post-session-choice .top-card-icon-controls .top-card-font-wrap {
    display: none !important;
    width: 0 !important;
    height: 0 !important;
    min-width: 0 !important;
    min-height: 0 !important;
    max-width: 0 !important;
    max-height: 0 !important;
    margin: 0 !important;
    padding: 0 !important;
    overflow: hidden !important;
    visibility: hidden !important;
    pointer-events: none !important;
  }
</style>
@endif
@if(request()->routeIs('memorisation', 'memorisation.demo'))
<style id="mutqin-memorisation-hotfix-v169">
  /* Session flow + clip (network-first). Do not force min font-size — fitLines owns width. */
  @media (max-width: 767.98px) {
    html body .app .main.madani-qpc-mode-active .madani-qpc-viewport {
      max-width: 100% !important;
      overflow-x: clip !important;
      box-sizing: border-box !important;
    }

    html body .app .main.madani-qpc-mode-active .madani-qpc-viewport .qpc-madani-page,
    html body .app .main.madani-qpc-mode-active .madani-qpc-viewport .qpc-madani-page__sheet {
      max-width: 100% !important;
      overflow-x: visible !important;
      overflow-y: visible !important;
      box-sizing: border-box !important;
    }

    html body .app .main.madani-qpc-mode-active .madani-qpc-viewport .qpc-madani-session-scroll__page + .qpc-madani-session-scroll__page {
      margin-top: 0 !important;
    }

    html body .app .main.madani-qpc-mode-active .madani-qpc-viewport .qpc-madani-session-scroll .qpc-madani-line--ayah {
      min-height: calc(var(--qpc-word-size, 22px) * var(--qpc-line-min-height, 1.62)) !important;
    }
    html body .app .main.madani-qpc-mode-active .madani-qpc-viewport .qpc-madani-session-scroll .qpc-madani-line--ayah:not(.qpc-madani-line--sparse) {
      justify-content: space-between !important;
    }
    html body .app .main.madani-qpc-mode-active .madani-qpc-viewport .qpc-madani-session-scroll .qpc-madani-line--ayah.qpc-madani-line--sparse {
      justify-content: center !important;
    }

    html body .app .main.mushaf-mode-active .mushaf-session-stack {
      gap: 0 !important;
    }

    html body .app .main.mushaf-mode-active .mushaf-session-stack .mushaf-page--madani + .mushaf-page--madani {
      border-top: 0 !important;
      padding-top: 0 !important;
      margin-top: 0 !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v185">
  /* v185 — last-wins. Talqin radio had a unique start margin; ayah padding used inline-end (left in RTL). */
  html body .app .main.container,
  html body .app .main.container-fluid {
    width: 100% !important;
    max-width: 100% !important;
    margin-inline: 0 !important;
  }

  html body .app .workspace-shell,
  html body .app .workspace-shell:not(.is-idle-card),
  html body .app .workspace-shell.is-idle-card,
  html body .app .main.mushaf-mode-active .workspace-shell:not(.is-idle-card) {
    width: 100% !important;
    max-width: 100% !important;
    margin-inline: 0 !important;
  }

  html body .app #talqin-mode-toggle,
  html body .app .tools-body .sheet-toggle .mode-radio {
    margin: 0 !important;
    margin-inline: 0 !important;
  }

  html body .app .tools-body .sheet-toggle {
    --sheet-control-radio: 32px;
    --sheet-control-chev: 28px;
  }

  html body .app .tools-body .sheet-toggle .st-right-group {
    display: grid !important;
    grid-auto-flow: column !important;
    grid-template-columns: var(--sheet-control-radio) var(--sheet-control-chev) !important;
    column-gap: 8px !important;
    align-items: center !important;
    justify-content: end !important;
    flex: 0 0 auto !important;
    width: calc(var(--sheet-control-radio) + var(--sheet-control-chev) + 8px) !important;
    min-width: calc(var(--sheet-control-radio) + var(--sheet-control-chev) + 8px) !important;
    max-width: calc(var(--sheet-control-radio) + var(--sheet-control-chev) + 8px) !important;
    overflow: visible !important;
  }

  html body .app .tools-body .sheet-toggle .st-right-group .mode-radio-group,
  html body .app .tools-body .sheet-toggle .st-right-group .mode-radio {
    grid-column: 1 !important;
    justify-self: center !important;
  }

  html body .app .tools-body .sheet-toggle .st-right-group .st-chev {
    grid-column: 2 !important;
    justify-self: center !important;
  }

  html body .app .workspace-shell-head-toolbar > .workspace-shell-copy {
    width: 100% !important;
    min-width: 0 !important;
  }

  html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-copy h1.workspace-shell-main-title,
  html body .app .workspace-shell-head:not(.is-idle) h1.mutqin-surah-bilingual {
    width: 100% !important;
    max-width: 100% !important;
  }

  html body .app .mushaf-workspace__fluid,
  html body .app .container.mushaf-workspace__fluid,
  html body .app .container-fluid.mushaf-workspace__fluid {
    width: 100% !important;
    max-width: 100% !important;
    margin-inline: 0 !important;
    padding-inline: 0 !important;
  }

  html body .app .main.mushaf-mode-active .madani-page-sheet,
  html body .app .main.mushaf-mode-active .madani-page-sheet--unicode,
  html body .app .main.mushaf-mode-active .mushaf-page-body,
  html body .app .main.mushaf-mode-active .mushaf-ayah-text {
    display: block !important;
    width: 100% !important;
    max-width: 100% !important;
    text-align: center !important;
    text-align-last: center !important;
    padding-left: max(0.35rem, env(safe-area-inset-left, 0px)) !important;
    padding-right: max(0.35rem, env(safe-area-inset-right, 0px)) !important;
    padding-inline: max(0.35rem, env(safe-area-inset-left, 0px)) max(0.35rem, env(safe-area-inset-right, 0px)) !important;
  }

  html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah,
  html body .app .qpc-madani-session-scroll .qpc-madani-line--ayah,
  html body .app .main.madani-qpc-mode-active .madani-qpc-viewport .qpc-madani-session-scroll .qpc-madani-line--ayah {
    width: 100% !important;
    max-width: 100% !important;
    justify-content: center !important;
  }

  html body .app .workspace-tour__dashboard-shell.container-fluid.user-dashboard__shell,
  html body .user-dashboard__shell.container-fluid {
    width: 100% !important;
    max-width: 100% !important;
    margin-inline: 0 !important;
    box-sizing: border-box !important;
  }
</style>
<style id="mutqin-memorisation-hotfix-v186">
  @media (max-width: 767.98px) {
    html body .app {
      --mq-session-dashboard-gutter: clamp(12px, 3.6vw, 18px);
    }

    html body .app .workspace-shell:not(.is-idle-card) {
      margin-inline: var(--mq-session-dashboard-gutter) !important;
      width: auto !important;
      max-width: none !important;
      box-sizing: border-box !important;
    }

    html body .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed:not(.is-idle-card) .workspace-shell-head-utility-row > .workspace-shell-actions,
    html body .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed:not(.is-idle-card) .workspace-shell-head-utility-row > .workspace-shell-head-actions,
    html body .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed:not(.is-idle-card) .workspace-shell-head-utility-row > .top-card-session-hr,
    html body .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed:not(.is-idle-card) .workspace-shell-head:not(.is-idle) > .workspace-shell-progress-pills {
      display: none !important;
    }

    html body .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed:not(.is-idle-card) .workspace-shell-head:not(.is-idle) > .workspace-shell-head-toolbar {
      grid-template-rows: auto !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v187">
  @media (max-width: 767.98px) {
    html body.memorisation-page .app .main.madani-qpc-mode-active :is(
      .madani-qpc-viewport,
      .qpc-madani-session-scroll,
      .qpc-madani-session-scroll__page,
      .qpc-madani-page,
      .qpc-madani-page__ornament,
      .qpc-madani-page__sheet,
      .qpc-madani-line,
      .qpc-madani-line--ayah,
      .qpc-madani-line--basmala,
      .qpc-madani-line--basmallah
    ) {
      overflow: visible !important;
    }

    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page__sheet,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-page__sheet {
      padding:
        max(0.55rem, calc(env(safe-area-inset-top, 0px) + 0.35rem))
        max(0.72rem, calc(env(safe-area-inset-right, 0px) + 0.42rem))
        max(0.75rem, calc(env(safe-area-inset-bottom, 0px) + 0.35rem))
        max(0.72rem, calc(env(safe-area-inset-left, 0px) + 0.42rem))
        !important;
    }

    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--basmala,
    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--basmallah {
      padding-top: calc(var(--qpc-word-size, 22px) * 0.14) !important;
    }

    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--ayah {
      padding-inline: 0.08rem !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v188">
  @media (max-width: 767.98px) {
    html body .app .main.mushaf-mode-active .madani-page-sheet,
    html body .app .main.mushaf-mode-active .madani-page-sheet--unicode,
    html body .app .main.mushaf-mode-active .mushaf-page-body,
    html body .app .main.mushaf-mode-active .mushaf-ayah-text {
      text-align: center !important;
      text-align-last: center !important;
      padding-left: max(0.35rem, env(safe-area-inset-left, 0px)) !important;
      padding-right: max(0.35rem, env(safe-area-inset-right, 0px)) !important;
      padding-inline: max(0.35rem, env(safe-area-inset-left, 0px)) max(0.35rem, env(safe-area-inset-right, 0px)) !important;
    }

    html body .app .main.mushaf-mode-active .madani-line--ayah,
    html body .app .main.mushaf-mode-active .madani-line--glyphs,
    html body .app .main.mushaf-mode-active .madani-page-sheet--unicode .madani-line--ayah {
      display: block !important;
      width: 100% !important;
      text-align: center !important;
      text-align-last: center !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v189">
  @media (max-width: 767.98px) {
    html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah,
    html body .app .main.madani-qpc-mode-active .qpc-madani-line--session-partial,
    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-line--ayah,
    html body .app .main.madani-qpc-mode-active .madani-qpc-viewport .qpc-madani-session-scroll .qpc-madani-line--ayah {
      justify-content: center !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__sheet {
      align-items: center !important;
    }

    html body .app .main.mushaf-mode-active .madani-page-sheet--unicode,
    html body .app .main.mushaf-mode-active .madani-page-sheet--unicode .madani-line--ayah {
      text-align: center !important;
      text-align-last: center !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v190">
  /* Force every mushaf/QPC ayah line into the middle — all viewports. */
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line,
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--ayah,
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--session-partial,
  html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line,
  html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--ayah,
  html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--session-partial {
    justify-content: center !important;
    margin-inline: auto !important;
  }

  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
  html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page__sheet {
    align-items: center !important;
  }

  html body.memorisation-page .app .main.mushaf-mode-active .madani-page-sheet,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-page-sheet--unicode,
  html body.memorisation-page .app .main.mushaf-mode-active .mushaf-page-body,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-line--ayah,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-line--glyphs {
    text-align: center !important;
    text-align-last: center !important;
  }
</style>
<style id="mutqin-madani-fs-bar-v195">
  /* Network-first immersive Madani toolbar — survives stale memorisation chunks. */
  @media (min-width: 768px) {
    .madani-fullscreen-bar {
      display: none !important;
      visibility: hidden !important;
      pointer-events: none !important;
    }

    html.has-madani-fullscreen-bar,
    html.is-app-fullscreen.has-madani-fullscreen-bar {
      --madani-fs-bar-offset: 0px;
      --madani-fs-recite-clearance: 0px;
    }
  }

  @media (max-width: 767.98px) {
    html.is-app-fullscreen:has(.madani-fullscreen-bar),
    html.is-app-fullscreen.has-madani-fullscreen-bar {
      --madani-fs-bar-icon: 2.55rem;
      --madani-fs-bar-recite: 56px;
      --madani-fs-bar-shell-pad-y: 0.45rem;
      --madani-fs-bar-height: 4.55rem;
      --madani-fs-bar-row: max(var(--madani-fs-bar-icon), var(--madani-fs-bar-recite));
    }

    .madani-fullscreen-bar--mobile:not(.madani-fullscreen-bar--top) {
      /* Layout + glass paint owned by mutqin-mobile-bottom-glass-v199. */
      overflow: visible !important;
      pointer-events: none !important;
    }

    .madani-fullscreen-bar--mobile:not(.madani-fullscreen-bar--top) .madani-fullscreen-bar__shell {
      display: grid !important;
      width: 100% !important;
      min-height: 3.7rem !important;
      border: 0 !important;
      border-radius: 999px !important;
      padding: 0.4rem 0.85rem !important;
      background: transparent !important;
      box-shadow: none !important;
      -webkit-backdrop-filter: none !important;
      backdrop-filter: none !important;
      pointer-events: auto !important;
      overflow: visible !important;
    }

  .madani-fullscreen-bar--mobile .madani-fullscreen-bar__inner {
    display: grid !important;
    grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr) !important;
    align-items: center !important;
    justify-content: stretch !important;
    gap: 0.15rem !important;
    min-height: 3.7rem !important;
    position: relative !important;
    width: 100% !important;
  }

    .madani-fullscreen-bar--mobile .madani-fullscreen-bar__cluster--leading {
      display: inline-flex !important;
      align-items: center !important;
      justify-content: flex-start !important;
      justify-self: start !important;
      grid-column: 1 !important;
      gap: 0.1rem !important;
      position: relative !important;
      transform: none !important;
      left: auto !important;
      flex: none !important;
    }

    .madani-fullscreen-bar--mobile .madani-fullscreen-bar__cluster--transport {
      display: inline-flex !important;
      align-items: center !important;
      justify-content: center !important;
      justify-self: center !important;
      grid-column: 2 !important;
      gap: 0.05rem !important;
      position: relative !important;
      left: auto !important;
      inset-inline-start: auto !important;
      transform: none !important;
      max-width: none !important;
      flex: none !important;
      z-index: 2 !important;
    }

    .madani-fullscreen-bar--mobile .madani-fullscreen-bar__spacer {
      display: none !important;
    }

    .madani-fullscreen-bar--mobile .madani-fullscreen-bar__recite {
      display: inline-flex !important;
      align-items: center !important;
      justify-content: flex-end !important;
      justify-self: end !important;
      grid-column: 3 !important;
      position: relative !important;
      transform: none !important;
      flex: none !important;
    }

    .madani-fullscreen-bar--mobile .madani-fullscreen-bar__icon {
      width: 2.55rem !important;
      height: 2.55rem !important;
      min-width: 2.55rem !important;
      background: transparent !important;
      box-shadow: none !important;
      border-radius: 0 !important;
    }

    .madani-fullscreen-bar--mobile .madani-fullscreen-bar__icon i {
      font-size: 1.38rem !important;
    }

    .madani-fullscreen-bar--mobile .madani-fullscreen-bar__icon--play i {
      font-size: 1.5rem !important;
    }

    .madani-fullscreen-bar--mobile .madani-fullscreen-bar__recite {
      display: inline-flex !important;
      visibility: visible !important;
      opacity: 1 !important;
      justify-self: end !important;
      position: relative !important;
      inset: auto !important;
      overflow: visible !important;
      isolation: isolate !important;
      width: 56px !important;
      height: 56px !important;
      min-width: 56px !important;
      min-height: 56px !important;
      max-width: 56px !important;
      max-height: 56px !important;
      margin: 0 !important;
      padding: 0 !important;
      border: 1.5px solid #39b979 !important;
      border-radius: 50% !important;
      background:
        linear-gradient(180deg, rgba(255, 255, 255, 0.72), transparent 52%),
        linear-gradient(180deg, #8ce7b8, #55cf91) !important;
      color: #124d38 !important;
      box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, 0.5),
        0 4px 14px rgba(42, 174, 111, 0.28) !important;
      pointer-events: auto !important;
      z-index: 2 !important;
    }

    .madani-fullscreen-bar--mobile .madani-fullscreen-bar__recite i {
      position: relative !important;
      z-index: 1 !important;
      font-size: 1.45rem !important;
      color: #0d7b4f !important;
      opacity: 1 !important;
    }

    .madani-fullscreen-bar--mobile .madani-fullscreen-bar__recite-ring {
      position: absolute !important;
      inset: -4px !important;
      border-radius: 50% !important;
      border: 2px solid color-mix(in srgb, #39b979 75%, transparent) !important;
      opacity: 0 !important;
      pointer-events: none !important;
      z-index: 0 !important;
    }

    .madani-fullscreen-bar--mobile .madani-fullscreen-bar__reciter--mobile-icon {
      display: inline-flex !important;
      align-items: center !important;
      justify-content: center !important;
      width: 2.55rem !important;
      height: 2.55rem !important;
      min-width: 2.55rem !important;
      border-radius: 0 !important;
      background: transparent !important;
      position: relative !important;
    }

    .madani-fullscreen-bar--mobile .madani-fullscreen-bar__reciter--mobile-icon .madani-fullscreen-bar__reciter-glyph {
      display: inline-block !important;
      font-size: 1.38rem !important;
      line-height: 1 !important;
      opacity: 1 !important;
      color: #1b140d !important;
      -webkit-text-fill-color: currentColor !important;
    }

    .madani-fullscreen-bar--mobile[data-theme="dark"] .madani-fullscreen-bar__reciter--mobile-icon .madani-fullscreen-bar__reciter-glyph {
      color: #f6eadc !important;
    }

    .madani-fullscreen-bar--mobile[data-theme="light"] .madani-fullscreen-bar__icon,
    .madani-fullscreen-bar--mobile[data-theme="light"] .madani-fullscreen-bar__reciter--mobile-icon .madani-fullscreen-bar__reciter-glyph {
      color: #1b140d !important;
    }
  }

  /* Shell-owned desktop fallback. This remains available when a long-lived
     client boots an older memorisation chunk that predates the Vue dock. */
  .workspace-desktop-recite-dock {
    display: none;
  }

  @media (min-width: 768px) {
    html body > .workspace-desktop-recite-dock {
      position: fixed !important;
      left: 50% !important;
      right: auto !important;
      bottom: max(1.15rem, env(safe-area-inset-bottom, 0px)) !important;
      z-index: 1040 !important;
      display: grid !important;
      place-items: center !important;
      width: 58px !important;
      height: 58px !important;
      transform: translateX(-50%) !important;
      pointer-events: none !important;
    }

    html body > .workspace-desktop-recite-dock .workspace-desktop-recite {
      --desktop-recite-bg: #8ce7b8;
      --desktop-recite-bg-deep: #55cf91;
      --desktop-recite-border: #39b979;
      --desktop-recite-icon: #0d6f48;
      position: relative !important;
      isolation: isolate !important;
      display: inline-grid !important;
      place-items: center !important;
      width: 58px !important;
      min-width: 58px !important;
      max-width: 58px !important;
      height: 58px !important;
      min-height: 58px !important;
      max-height: 58px !important;
      margin: 0 !important;
      padding: 0 !important;
      border: 1.5px solid var(--desktop-recite-border) !important;
      border-radius: 50% !important;
      background:
        linear-gradient(180deg, rgba(255, 255, 255, 0.72), transparent 52%),
        linear-gradient(180deg, var(--desktop-recite-bg), var(--desktop-recite-bg-deep)) !important;
      color: var(--desktop-recite-icon) !important;
      box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, 0.52),
        0 5px 18px rgba(42, 174, 111, 0.3) !important;
      overflow: visible !important;
      pointer-events: auto !important;
      cursor: pointer !important;
    }

    html body > .workspace-desktop-recite-dock[data-theme="dark"] .workspace-desktop-recite {
      --desktop-recite-bg: #5ebd8b;
      --desktop-recite-bg-deep: #338b64;
      --desktop-recite-border: #8de4b5;
      --desktop-recite-icon: #073e2a;
    }

    html body > .workspace-desktop-recite-dock .workspace-desktop-recite > i {
      position: relative !important;
      z-index: 2 !important;
      font-size: 1.45rem !important;
      line-height: 1 !important;
      color: var(--desktop-recite-icon) !important;
    }

    html body > .workspace-desktop-recite-dock .workspace-desktop-recite__ring {
      position: absolute !important;
      inset: -5px !important;
      z-index: 0 !important;
      display: block !important;
      border: 2px solid color-mix(in srgb, var(--desktop-recite-border) 78%, transparent) !important;
      border-radius: 50% !important;
      opacity: 0;
      pointer-events: none !important;
    }

    html body > .workspace-desktop-recite-dock .workspace-desktop-recite:focus-visible {
      outline: 3px solid color-mix(in srgb, var(--desktop-recite-border) 50%, transparent) !important;
      outline-offset: 4px !important;
    }

    @media (prefers-reduced-motion: no-preference) {
      html body > .workspace-desktop-recite-dock .workspace-desktop-recite__ring {
        animation: mutqin-shell-desktop-recite-ring 2.1s cubic-bezier(0.18, 0.72, 0.24, 1) infinite;
      }

      html body > .workspace-desktop-recite-dock .workspace-desktop-recite__ring--mid {
        animation-delay: 0.7s;
      }

      html body > .workspace-desktop-recite-dock .workspace-desktop-recite__ring--delayed {
        animation-delay: 1.4s;
      }
    }
  }

  @keyframes mutqin-shell-desktop-recite-ring {
    0% { opacity: 0.7; transform: scale(0.9); }
    48% { opacity: 0.24; transform: scale(1.18); }
    100% { opacity: 0; transform: scale(1.42); }
  }
</style>
<style id="mutqin-reading-bottom-bar-glass-v2">
  /* Recite rings only — frosted pill owned by mutqin-mobile-bottom-glass-v199. */
  @media (max-width: 767.98px) {
    html body .app .workspace-reading-bottom-bar__recite-btn .workspace-reading-bottom-bar__recite-ring,
    html body .app .workspace-reading-bottom-bar__recite-btn.is-animated .workspace-reading-bottom-bar__recite-ring {
      animation: mutqin-reading-recite-ring-v2 2.1s cubic-bezier(0.18, 0.72, 0.24, 1) infinite !important;
    }

    html body .app .workspace-reading-bottom-bar__recite-btn .workspace-reading-bottom-bar__recite-ring--mid {
      animation-delay: 0.7s !important;
    }

    html body .app .workspace-reading-bottom-bar__recite-btn .workspace-reading-bottom-bar__recite-ring--delayed {
      animation-delay: 1.4s !important;
    }
  }

  @keyframes mutqin-reading-recite-ring-v2 {
    0% {
      opacity: 0.7;
      transform: scale(0.9);
      border-color: color-mix(in srgb, #2f9f68 85%, transparent);
    }
    45% {
      opacity: 0.28;
      transform: scale(1.18);
      border-color: color-mix(in srgb, #56de95 65%, transparent);
    }
    100% {
      opacity: 0;
      transform: scale(1.4);
      border-color: transparent;
    }
  }
</style>
<style id="mutqin-ui-polish-v1">
  @media (max-width: 767.98px) {
    /* Keep the dock compact while preserving the green recite pulse. */
    html body .app .workspace-reading-bottom-bar__recite-btn,
    html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__recite {
      width: 46px !important;
      height: 46px !important;
      min-width: 46px !important;
      min-height: 46px !important;
      max-width: 46px !important;
      max-height: 46px !important;
    }
    html body .madani-fullscreen-bar--mobile:not(.madani-fullscreen-bar--top) .madani-fullscreen-bar__shell,
    html body .madani-fullscreen-bar--mobile:not(.madani-fullscreen-bar--top) .madani-fullscreen-bar__inner {
      min-height: 3rem !important;
      padding-block: 0.25rem !important;
    }

    /* Theme-aware fullscreen close control: the top X and bottom exit icon
       share the same readable treatment in every reading theme. */
    html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__icon--exit,
    html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__icon--exit i,
    html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__exit,
    html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__exit i {
      opacity: 1 !important;
      text-shadow: none !important;
    }

    html body .madani-fullscreen-bar--mobile[data-theme="light"] .madani-fullscreen-bar__icon--exit,
    html body .madani-fullscreen-bar--mobile[data-theme="light"] .madani-fullscreen-bar__exit {
      color: #211a15 !important;
      background: transparent !important;
      border-color: transparent !important;
    }

    html body .madani-fullscreen-bar--mobile[data-theme="light"] .madani-fullscreen-bar__icon--exit i,
    html body .madani-fullscreen-bar--mobile[data-theme="light"] .madani-fullscreen-bar__exit i {
      color: #211a15 !important;
      -webkit-text-fill-color: #211a15 !important;
    }

    html body .madani-fullscreen-bar--mobile[data-theme="sepia"] .madani-fullscreen-bar__icon--exit,
    html body .madani-fullscreen-bar--mobile[data-theme="sepia"] .madani-fullscreen-bar__exit {
      color: #4b3321 !important;
      background: transparent !important;
      border-color: transparent !important;
    }

    html body .madani-fullscreen-bar--mobile[data-theme="sepia"] .madani-fullscreen-bar__icon--exit i,
    html body .madani-fullscreen-bar--mobile[data-theme="sepia"] .madani-fullscreen-bar__exit i {
      color: #4b3321 !important;
      -webkit-text-fill-color: #4b3321 !important;
    }

    html body .madani-fullscreen-bar--mobile[data-theme="dark"] .madani-fullscreen-bar__icon--exit,
    html body .madani-fullscreen-bar--mobile[data-theme="dark"] .madani-fullscreen-bar__exit {
      color: var(--text) !important;
      background: transparent !important;
      border-color: transparent !important;
    }

    html body .madani-fullscreen-bar--mobile[data-theme="dark"] .madani-fullscreen-bar__icon--exit i,
    html body .madani-fullscreen-bar--mobile[data-theme="dark"] .madani-fullscreen-bar__exit i {
      color: var(--text) !important;
      -webkit-text-fill-color: var(--text) !important;
    }

    html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__icon--exit:hover,
    html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__exit:hover,
    html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__icon--exit:focus-visible,
    html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__exit:focus-visible {
      outline: 2px solid color-mix(in srgb, var(--accent, #3b8f6b) 70%, transparent) !important;
      outline-offset: 2px !important;
    }

    /* Keep stacked reading content inside the card frame. */
    html body .app .workspace-reading-surface--stacked .verse-card {
      padding-inline: max(1rem, var(--mq-mushaf-inline-start, 0px)) max(1rem, var(--mq-mushaf-inline-end, 0px)) !important;
    }

    /* Always show the green recite pulse; it should not depend on state timing. */
    html body .app .workspace-reading-bottom-bar__recite-btn .workspace-reading-bottom-bar__recite-ring {
      position: absolute !important;
      inset: -5px !important;
      display: block !important;
      border: 2px solid rgba(56, 190, 123, 0.75) !important;
      border-radius: 50% !important;
      pointer-events: none !important;
      opacity: 0 !important;
      animation: mutqin-reading-recite-ring-v2 2.1s cubic-bezier(0.18, 0.72, 0.24, 1) infinite !important;
    }
    html body .app .workspace-reading-bottom-bar__recite-btn .workspace-reading-bottom-bar__recite-ring--mid { animation-delay: .7s !important; }
    html body .app .workspace-reading-bottom-bar__recite-btn .workspace-reading-bottom-bar__recite-ring--delayed { animation-delay: 1.4s !important; }
  }
</style>
<script id="mutqin-madani-fs-bar-v195">
  (function () {
    var syncing = false;
    var reciteLabel = 'Recite';
    var reciteHint = 'Test your memorisation anytime';

    function immersiveBarHasOpenReciterPicker() {
      if (window.__mutqinReciterPickerOpen) return true;
      var active = document.activeElement;
      return active instanceof HTMLSelectElement
        && active.classList.contains('madani-fullscreen-bar__reciter-select');
    }

    function addRing(button, className) {
      var ring = document.createElement('span');
      ring.className = className;
      ring.setAttribute('aria-hidden', 'true');
      button.appendChild(ring);
    }

    function createReciteButton(kind) {
      var button = document.createElement('button');
      button.type = 'button';
      button.setAttribute('data-mutqin-recite-fallback', kind);
      button.title = reciteLabel;
      button.setAttribute('aria-label', reciteLabel + (reciteHint ? '. ' + reciteHint : ''));

      if (kind === 'fullscreen') {
        button.className = 'madani-fullscreen-bar__recite is-animated';
        button.setAttribute('data-testid', 'madani-fullscreen-recite');
        addRing(button, 'madani-fullscreen-bar__recite-ring');
        addRing(button, 'madani-fullscreen-bar__recite-ring madani-fullscreen-bar__recite-ring--mid');
        addRing(button, 'madani-fullscreen-bar__recite-ring madani-fullscreen-bar__recite-ring--delayed');
      } else if (kind === 'mobile') {
        button.className = 'action-btn workspace-ai-recite-cta workspace-recite-dock__button workspace-reading-bottom-bar__recite-btn is-animated';
        button.setAttribute('data-testid', 'workspace-ai-recite-mobile');
        addRing(button, 'workspace-reading-bottom-bar__recite-ring');
        addRing(button, 'workspace-reading-bottom-bar__recite-ring workspace-reading-bottom-bar__recite-ring--mid');
        addRing(button, 'workspace-reading-bottom-bar__recite-ring workspace-reading-bottom-bar__recite-ring--delayed');
      } else {
        button.className = 'workspace-desktop-recite is-animated';
        button.setAttribute('data-testid', 'workspace-ai-recite-desktop');
        addRing(button, 'workspace-desktop-recite__ring');
        addRing(button, 'workspace-desktop-recite__ring workspace-desktop-recite__ring--mid');
        addRing(button, 'workspace-desktop-recite__ring workspace-desktop-recite__ring--delayed');
      }

      var icon = document.createElement('i');
      icon.className = 'bi bi-mic-fill';
      icon.setAttribute('aria-hidden', 'true');
      button.appendChild(icon);

      var srLabel = document.createElement('span');
      srLabel.className = 'sr-only';
      srLabel.textContent = reciteLabel;
      button.appendChild(srLabel);
      return button;
    }

    function findMemorisationProxy() {
      var mount = document.getElementById('app');
      var vueApp = mount && mount.__vue_app__;
      var queue = vueApp && vueApp._instance ? [vueApp._instance] : [];
      var seen = [];

      function enqueueVNode(vnode) {
        if (!vnode || typeof vnode !== 'object') return;
        if (Array.isArray(vnode)) {
          vnode.forEach(enqueueVNode);
          return;
        }
        if (vnode.component) queue.push(vnode.component);
        if (Array.isArray(vnode.children)) vnode.children.forEach(enqueueVNode);
        if (Array.isArray(vnode.dynamicChildren)) vnode.dynamicChildren.forEach(enqueueVNode);
      }

      while (queue.length && seen.length < 160) {
        var instance = queue.shift();
        if (!instance || seen.indexOf(instance) !== -1) continue;
        seen.push(instance);
        if (instance.proxy && typeof instance.proxy.openWorkspaceAiRecite === 'function') {
          return instance.proxy;
        }
        if (instance.subTree) enqueueVNode(instance.subTree);
      }
      return null;
    }

    function requestWorkspaceAiRecite(event) {
      if (event) {
        if (event.__mutqinReciteHandled) return;
        event.__mutqinReciteHandled = true;
        event.preventDefault();
        event.stopImmediatePropagation();
      }
      if (typeof window.__mutqinOpenWorkspaceAiRecite === 'function') {
        window.__mutqinOpenWorkspaceAiRecite();
        return;
      }

      var proxy = findMemorisationProxy();
      if (proxy) {
        proxy.openWorkspaceAiRecite();
        return;
      }

      var nativeButton = document.querySelector(
        '[data-testid="workspace-ai-recite-mobile"]:not([data-mutqin-recite-fallback]), ' +
        '[data-testid="workspace-ai-recite-desktop"]:not([data-mutqin-recite-fallback]), ' +
        '.workspace-ai-recite-cta:not([data-mutqin-recite-fallback])'
      );
      if (nativeButton instanceof HTMLElement) {
        nativeButton.click();
        return;
      }

      window.dispatchEvent(new CustomEvent('mutqin:open-workspace-ai-recite'));
    }

    // Register before the deferred Vue bundle mounts. Some older workspace
    // chunks install document-capture handlers that stop late target clicks;
    // this shell-owned capture bridge keeps the forced fallback actionable.
    document.addEventListener('click', function (event) {
      var target = event.target && event.target.closest
        ? event.target.closest('[data-mutqin-recite-fallback]')
        : null;
      if (!(target instanceof HTMLButtonElement)) return;
      requestWorkspaceAiRecite(event);
    }, true);

    function ensureMobileDockRecite() {
      if (window.innerWidth >= 768) return;
      document.querySelectorAll('.workspace-reading-bottom-bar').forEach(function (dock) {
        if (!(dock instanceof HTMLElement)) return;
        var shell = dock.querySelector('.workspace-reading-bottom-bar__shell');
        if (!shell) return;
        var nativeButton = shell.querySelector('.workspace-reading-bottom-bar__recite-btn:not([data-mutqin-recite-fallback])');
        var fallbackButton = shell.querySelector('.workspace-reading-bottom-bar__recite-btn[data-mutqin-recite-fallback="mobile"]');
        if (nativeButton) {
          if (fallbackButton) fallbackButton.remove();
          return;
        }
        if (fallbackButton) return;
        var cluster = shell.querySelector('.workspace-reading-bottom-bar__recite');
        if (!cluster) {
          cluster = document.createElement('div');
          cluster.className = 'workspace-reading-bottom-bar__cluster workspace-reading-bottom-bar__recite';
          shell.appendChild(cluster);
        }
        cluster.appendChild(createReciteButton('mobile'));
      });
    }

    function ensureDesktopRecite() {
      var fallback = document.querySelector('.workspace-desktop-recite-dock[data-mutqin-recite-fallback="desktop"]');
      var nativeDock = document.querySelector('.workspace-desktop-recite-dock:not([data-mutqin-recite-fallback])');
      var readingSurface = document.querySelector('.workspace-reading-surface');
      var shouldShow = window.innerWidth >= 768 && readingSurface && readingSurface.getClientRects().length > 0;

      if (!shouldShow || nativeDock) {
        if (fallback) fallback.remove();
        return;
      }
      if (!fallback) {
        fallback = document.createElement('div');
        fallback.className = 'workspace-desktop-recite-dock';
        fallback.setAttribute('data-mutqin-recite-fallback', 'desktop');
        fallback.appendChild(createReciteButton('desktop'));
        document.body.appendChild(fallback);
      }
      fallback.setAttribute('data-theme', document.documentElement.getAttribute('data-theme') || 'light');
      fallback.dir = document.documentElement.dir || 'ltr';
    }

    function fixReciterToolbarIcon() {
      document.querySelectorAll('.madani-fullscreen-bar__reciter-glyph').forEach(function (el) {
        if (!(el instanceof HTMLElement)) return;
        el.classList.remove('bi-person-voice');
        if (!el.classList.contains('bi-headphones') && !el.classList.contains('bi-mic') && !el.classList.contains('bi-mic-fill')) {
          el.classList.add('bi-headphones');
        }
      });
    }

    function hideBarOnWideViewports() {
      var bar = document.querySelector('.madani-fullscreen-bar--mobile:not(.madani-fullscreen-bar--top), .madani-fullscreen-bar');
      if (!bar) return;
      var wide = window.innerWidth >= 768;
      bar.hidden = wide;
      bar.style.display = wide ? 'none' : '';
      bar.setAttribute('aria-hidden', wide ? 'true' : 'false');
      document.documentElement.classList.toggle('has-madani-fullscreen-bar', !wide && !!bar && !bar.hidden);
    }

    /** Network-first layout: [headphones + exit] | centered transport | recite */
    function fixImmersiveBarLayout() {
      if (immersiveBarHasOpenReciterPicker()) return;
      var bar = document.querySelector('.madani-fullscreen-bar--mobile:not(.madani-fullscreen-bar--top)');
      if (!bar || bar.hidden) return;
      var inner = bar.querySelector('.madani-fullscreen-bar__inner');
      if (!inner) return;

      inner.classList.remove('madani-fullscreen-bar__inner--no-recite');
      var nativeRecite = inner.querySelector('.madani-fullscreen-bar__recite:not([data-mutqin-recite-fallback])');
      var fallbackRecite = inner.querySelector('.madani-fullscreen-bar__recite[data-mutqin-recite-fallback="fullscreen"]');
      if (nativeRecite && fallbackRecite) {
        fallbackRecite.remove();
      } else if (!nativeRecite && !fallbackRecite) {
        inner.appendChild(createReciteButton('fullscreen'));
      }

      var leading = inner.querySelector(':scope > .madani-fullscreen-bar__cluster--leading');
      var transport = inner.querySelector(':scope > .madani-fullscreen-bar__cluster--transport')
        || inner.querySelector('.madani-fullscreen-bar__cluster--transport');
      var recite = inner.querySelector(':scope > .madani-fullscreen-bar__recite')
        || inner.querySelector('.madani-fullscreen-bar__recite');
      var spacerEl = inner.querySelector(':scope > .madani-fullscreen-bar__spacer');
      if (spacerEl) spacerEl.remove();

      if (leading && transport && recite) {
        var reciter = leading.querySelector('.madani-fullscreen-bar__reciter')
          || inner.querySelector('.madani-fullscreen-bar__reciter');
        var exitBtn = leading.querySelector('.madani-fullscreen-bar__icon--exit')
          || transport.querySelector('.madani-fullscreen-bar__icon--exit')
          || inner.querySelector('.madani-fullscreen-bar__icon--exit');
        var sep = transport.querySelector('.madani-fullscreen-bar__sep');
        if (sep) sep.remove();

        if (immersiveBarHasOpenReciterPicker()) return;
        var nestedTransport = leading.querySelector('.madani-fullscreen-bar__cluster--transport');
        if (nestedTransport) {
          // Keep transport as a sibling of leading (centered column).
          transport = nestedTransport;
        }

        var orderOk =
          leading.previousElementSibling === null
          && transport.previousElementSibling === leading
          && recite.previousElementSibling === transport
          && inner.lastElementChild === recite
          && !leading.contains(transport)
          && inner.getAttribute('data-mutqin-fs-layout') === '2';
        if (orderOk) return;

        inner.appendChild(leading);
        inner.appendChild(transport);
        inner.appendChild(recite);
        inner.setAttribute('data-mutqin-fs-layout', '2');
        return;
      }

      var reciter = inner.querySelector('.madani-fullscreen-bar__reciter');
      transport = inner.querySelector('.madani-fullscreen-bar__cluster--transport');
      recite = inner.querySelector('.madani-fullscreen-bar__recite');
      if (!reciter || !transport || !recite) return;

      var exitBtn = transport.querySelector('.madani-fullscreen-bar__icon--exit')
        || inner.querySelector('.madani-fullscreen-bar__icon--exit');
      var sep = transport.querySelector('.madani-fullscreen-bar__sep');
      if (sep) sep.remove();

      leading = document.createElement('div');
      leading.className = 'madani-fullscreen-bar__cluster madani-fullscreen-bar__cluster--leading';
      leading.appendChild(reciter);
      if (exitBtn) leading.appendChild(exitBtn);

      while (inner.firstChild) inner.removeChild(inner.firstChild);
      inner.appendChild(leading);
      inner.appendChild(transport);
      inner.appendChild(recite);
      inner.setAttribute('data-mutqin-fs-layout', '2');
    }

    window.__mutqinFixImmersiveBarLayout = fixImmersiveBarLayout;

    function syncMadaniToolbarChrome() {
      if (syncing || immersiveBarHasOpenReciterPicker()) return;
      syncing = true;
      try {
        hideBarOnWideViewports();
        fixReciterToolbarIcon();
        fixImmersiveBarLayout();
        ensureMobileDockRecite();
        ensureDesktopRecite();
        if (typeof window.__mutqinApplyBottomChrome === 'function') {
          window.__mutqinApplyBottomChrome();
        }
      } finally {
        syncing = false;
      }
    }

    var madaniChromeTimer = 0;
    function scheduleMadaniToolbarChrome() {
      window.clearTimeout(madaniChromeTimer);
      madaniChromeTimer = window.setTimeout(syncMadaniToolbarChrome, 280);
    }

    window.addEventListener('resize', scheduleMadaniToolbarChrome);
    window.addEventListener('mutqin:app-mounted', scheduleMadaniToolbarChrome);
    window.addEventListener('mutqin:theme-change', scheduleMadaniToolbarChrome);
    if (document.documentElement.dataset.mutqinAppMounted === '1') {
      scheduleMadaniToolbarChrome();
    }
    window.setTimeout(scheduleMadaniToolbarChrome, 0);
  })();
</script>
<script id="mutqin-mobile-reciter-v196">
  (function () {
    function isMobileWidth() {
      return window.innerWidth <= 767.98;
    }

    function isSetupReciterSelect(el) {
      if (!(el instanceof HTMLSelectElement)) return false;
      if (el.classList.contains('madani-fullscreen-bar__reciter-select')) return false;
      var field = el.closest('.field');
      if (!field) return false;
      var label = field.querySelector('label');
      if (!label) return false;
      var text = (label.textContent || '').toLowerCase();
      return text.indexOf('reciter') !== -1 || text.indexOf('qari') !== -1 || text.indexOf('قار') !== -1;
    }

    document.addEventListener('change', function (event) {
      if (!isMobileWidth()) return;
      var target = event.target;
      if (!isSetupReciterSelect(target)) return;
      var apply = window.__mutqinMobileReciterChange;
      if (typeof apply === 'function') {
        apply(event);
      }
    }, true);
  })();
</script>
<script id="mutqin-mushaf-ayah-tap-v168">
  (function () {
    function shouldPlayFullAyah() {
      var width = window.innerWidth;
      return width <= 767.98 || width >= 1080;
    }

    document.addEventListener('click', function (event) {
      if (!shouldPlayFullAyah()) return;
      var target = event.target;
      if (!(target instanceof Element)) return;
      var word = target.closest('.qpc-madani-word, .madani-word[data-verse-key], .wbw-word[data-verse-key]');
      if (!word || word.closest('.mushaf-ayah')) return;
      var verseKey = word.getAttribute('data-verse-key') || word.dataset.verseKey;
      if (!verseKey) return;
      var tap = window.__mutqinMemorisationAyahTap;
      if (typeof tap !== 'function') return;
      tap(verseKey);
      event.stopImmediatePropagation();
    }, true);
  })();
</script>
<style id="mutqin-word-audio-highlight-v196">
  /* Network-first word cursor. Survives stale memorisation chunks. */
  html body.memorisation-page .qpc-madani-word.highlighted,
  html body.memorisation-page .qpc-madani-word.phrase-highlighted,
  html body.memorisation-page .madani-word.highlighted,
  html body.memorisation-page .madani-word.phrase-highlighted,
  html body.memorisation-page .wbw-word.highlighted,
  html body.memorisation-page word.wbw-word.highlighted {
    background: color-mix(in srgb, #2b8a9a 40%, transparent) !important;
    box-shadow:
      inset 0 -0.14em 0 color-mix(in srgb, #1f5f6c 72%, transparent),
      0 0 0 0.08em color-mix(in srgb, #2b8a9a 42%, transparent) !important;
    border-radius: 0.18em !important;
  }
</style>
<style id="mutqin-memorisation-hotfix-v195">
  /* Last-wins phone inset for workspace shell only — progress rail stays full width. */
  @media (max-width: 767.98px) {
    html body.memorisation-page .app .main.madani-qpc-mode-active .workspace-shell:not(.is-idle-card),
    html body.memorisation-page .app .main.mushaf-mode-active .workspace-shell:not(.is-idle-card) {
      box-sizing: border-box !important;
      width: calc(100% - 2 * clamp(16px, 4.8vw, 22px)) !important;
      max-width: none !important;
      inline-size: calc(100% - 2 * clamp(16px, 4.8vw, 22px)) !important;
      max-inline-size: none !important;
      margin-inline: auto !important;
      border-radius: 20px !important;
      border-inline-width: 1px !important;
      padding: 0.72rem 0.82rem 0.62rem !important;
    }

    html body.memorisation-page .app .main.madani-qpc-mode-active .session-progress-rail__inner,
    html body.memorisation-page .app .main.mushaf-mode-active .session-progress-rail__inner,
    html body .app .session-progress-rail__inner {
      border-radius: 14px !important;
      border-inline-width: 1px !important;
      padding-inline: clamp(12px, 3.6vw, 16px) !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v198">
  /*
   * Tablet portrait + landscape: session chrome inset.
   * Do not use body.memorisation-page — that class is not always present.
   */
  @media (min-width: 768px) and (max-width: 1440px) {
    html body .app .workspace > .session-progress-rail,
    html body .app .main .workspace > .session-progress-rail,
    html body .app .main.mushaf-mode-active .workspace > .session-progress-rail,
    html body .app .main.madani-qpc-mode-active .workspace > .session-progress-rail,
    html body .app .workspace > .workspace-shell:not(.is-idle-card),
    html body .app .main.mushaf-mode-active .workspace > .workspace-shell:not(.is-idle-card),
    html body .app .main.madani-qpc-mode-active .workspace > .workspace-shell:not(.is-idle-card) {
      box-sizing: border-box !important;
      width: auto !important;
      inline-size: auto !important;
      max-width: none !important;
      max-inline-size: none !important;
      margin-inline: clamp(20px, 3.6vw, 40px) !important;
    }
  }

  @media (min-width: 768px) and (max-width: 1440px) and (orientation: portrait) {
    html body .app .workspace-shell-bottom {
      justify-content: flex-end !important;
    }

    html body .app .workspace-shell-reading-toggles,
    html body .app .workspace-shell-bottom .workspace-shell-reading-toggles {
      display: flex !important;
      flex: 0 0 auto !important;
      width: auto !important;
      max-width: none !important;
      margin-left: auto !important;
      margin-right: 0 !important;
      margin-inline-start: auto !important;
      margin-inline-end: 0 !important;
      justify-content: flex-end !important;
      align-self: flex-end !important;
    }

    html body .app .workspace-layout-toggle,
    html body .app .workspace-shell-reading-toggles .workspace-layout-toggle {
      width: auto !important;
      max-width: none !important;
      margin-left: auto !important;
      margin-right: 0 !important;
    }

    html body .app .workspace-layout-toggle .view-mode-btn {
      flex: 0 0 auto !important;
    }
  }

  @media (min-width: 768px) and (max-width: 1440px) {
    /* Hide the in-rail Mushaf mic — a parent transform keeps position:fixed in the rail. */
    html body .app .main.mushaf-mode-active .mushaf-font-zoom .mushaf-font-zoom__recite,
    html body .app .main.mushaf-mode-active .mushaf-font-zoom .mushaf-font-zoom__recite.workspace-recite-dock__button,
    html body .app .main.mushaf-mode-active .mushaf-font-zoom .mushaf-font-zoom__recite.workspace-ai-recite-cta.workspace-recite-dock__button,
    html body .main.mushaf-mode-active .mushaf-font-zoom .mushaf-font-zoom__recite.workspace-recite-dock__button {
      display: none !important;
      visibility: hidden !important;
      pointer-events: none !important;
    }

    html body .app .main.mushaf-mode-active .workspace-recite-dock--mobile {
      display: none !important;
    }

    /*
     * FAB lives on the physical right of the content container.
     * Do not set inset-inline after `right` — that resets the physical right
     * and drops the rail to the left. Do not use bottom: 0.
     */
    html body .workspace-float-rail,
    html body .workspace-float-rail--desktop,
    body > .workspace-float-rail {
      --back-to-top-rail: calc(clamp(20px, 3.6vw, 40px) + 12px);
      position: fixed !important;
      top: auto !important;
      bottom: calc(1.35rem + env(safe-area-inset-bottom, 0px) + var(--fixed-player-height, 0px)) !important;
      left: auto !important;
      right: var(--back-to-top-rail) !important;
      width: max-content !important;
      min-width: 52px !important;
      max-width: 64px !important;
      margin: 0 !important;
      transform: none !important;
      align-items: center !important;
      justify-content: flex-end !important;
    }

    html body .workspace-float-rail .back-to-top-fab,
    html body .workspace-float-rail .back-to-top-fab.fab-btn,
    body > .workspace-float-rail .back-to-top-fab,
    body > .workspace-float-rail .back-to-top-fab.fab-btn,
    html body .back-to-top-fab.fab-btn,
    html body .back-to-top-fab {
      position: relative !important;
      top: auto !important;
      bottom: auto !important;
      left: auto !important;
      right: auto !important;
      margin: 0 !important;
      transform: none !important;
    }

    /* Recite is viewport-centered; FAB stays in the right rail. */
    html body .workspace-float-rail .workspace-recite-dock,
    body > .workspace-float-rail .workspace-recite-dock {
      display: flex !important;
      position: fixed !important;
      left: 0 !important;
      right: 0 !important;
      inset-inline: 0 !important;
      width: 100% !important;
      justify-content: center !important;
      align-items: center !important;
      bottom: calc(1.65rem + env(safe-area-inset-bottom, 0px) + var(--fixed-player-height, 0px)) !important;
      pointer-events: none !important;
    }

    html body .workspace-float-rail .workspace-recite-dock__button,
    html body .workspace-float-rail .workspace-ai-recite-cta.workspace-recite-dock__button,
    body > .workspace-float-rail .workspace-recite-dock__button {
      margin-inline: auto !important;
      pointer-events: auto !important;
    }
  }

  /* Wide desktop Mushaf keeps the font-rail mic only. */
  @media (min-width: 1441px) {
    body:has(.main.mushaf-mode-active) .workspace-float-rail .workspace-recite-dock {
      display: none !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v199">
  /*
   * Mushaf / QPC: stretch full ayah rows edge-to-edge; leftover sparse rows centre
   * so desktop does not spray a few words across the viewport.
   */
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--session-partial:not(.qpc-madani-line--sparse),
  html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
  html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--session-partial:not(.qpc-madani-line--sparse),
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--session-partial:not(.qpc-madani-line--sparse),
  html body .app .qpc-madani-session-scroll .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
  html body .app .qpc-madani-session-scroll .qpc-madani-line--session-partial:not(.qpc-madani-line--sparse) {
    width: 100% !important;
    max-width: 100% !important;
    margin-inline: 0 !important;
    justify-content: space-between !important;
  }

  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--sparse,
  html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--sparse,
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--sparse,
  html body .app .qpc-madani-session-scroll .qpc-madani-line--sparse,
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--ayah.qpc-madani-line--centered,
  html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--ayah.qpc-madani-line--centered,
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah.qpc-madani-line--centered,
  html body .app .qpc-madani-session-scroll .qpc-madani-line--ayah.qpc-madani-line--centered,
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah[data-centered="1"],
  html body .app .qpc-madani-session-scroll .qpc-madani-line--ayah[data-centered="1"] {
    justify-content: center !important;
  }

  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
  html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page__sheet,
  html body .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
  html body .app .qpc-madani-session-scroll .qpc-madani-page__sheet {
    align-items: stretch !important;
  }

  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--basmala,
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--basmallah,
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--surah_name,
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmala,
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmallah,
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--surah_name {
    justify-content: center !important;
  }

  html body.memorisation-page .app .main.mushaf-mode-active .madani-page-sheet,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-page-sheet--unicode,
  html body.memorisation-page .app .main.mushaf-mode-active .mushaf-page-body,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-line--ayah,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-line--glyphs,
  html body .app .main.mushaf-mode-active .madani-page-sheet,
  html body .app .main.mushaf-mode-active .madani-page-sheet--unicode,
  html body .app .main.mushaf-mode-active .madani-line--ayah,
  html body .app .main.mushaf-mode-active .madani-line--glyphs {
    text-align: justify !important;
    text-align-last: justify !important;
  }

  html body.memorisation-page .app .main.mushaf-mode-active .madani-line--basmala,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-basmala,
  html body .app .main.mushaf-mode-active .madani-line--basmala,
  html body .app .main.mushaf-mode-active .madani-basmala {
    text-align: center !important;
    text-align-last: center !important;
  }

  @media (max-width: 767.98px) {
    html body .app {
      --mq-mushaf-inline-start: max(2px, var(--mq-safe-left, env(safe-area-inset-left, 0px)));
      --mq-mushaf-inline-end: max(2px, var(--mq-safe-right, env(safe-area-inset-right, 0px)));
    }

    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page__sheet,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-page__sheet,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page__sheet {
      padding-left: max(2px, env(safe-area-inset-left, 0px)) !important;
      padding-right: max(2px, env(safe-area-inset-right, 0px)) !important;
      padding-inline: max(2px, env(safe-area-inset-left, 0px)) max(2px, env(safe-area-inset-right, 0px)) !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v201">
  /* Phones (portrait + landscape): keep each mushaf ayah row inside the screen. */
  @media (max-width: 767.98px), (orientation: landscape) and (max-height: 520px) {
    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page__ornament,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
    html body .app .main.mushaf-mode-active .madani-page-sheet {
      max-width: 100% !important;
      overflow-x: clip !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah,
    html body .app .main.madani-qpc-mode-active .qpc-madani-line--session-partial {
      max-width: 100% !important;
      min-width: 0 !important;
      overflow-x: clip !important;
      overflow-y: visible !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v202">
  /* Player paints over the Recite mic. Recite stays behind, not lifted above the bar. */
  html body .app .player-dock:not(.tools-open),
  html body .player-dock:not(.tools-open) {
    z-index: 14050 !important;
  }

  html body .app .workspace-recite-dock,
  html body .app .workspace-recite-dock--mobile,
  html body .workspace-recite-dock--mobile,
  html body .workspace-float-rail,
  html body .workspace-float-rail--desktop,
  body > .workspace-float-rail {
    z-index: 1040 !important;
  }

  @media (max-width: 767.98px) {
    html body .app .main.madani-qpc-mode-active .workspace-recite-dock--mobile,
    html body .app .workspace-recite-dock--mobile,
    body:has(.player-dock):has(.workspace-recite-dock__button) .main.madani-qpc-mode-active .workspace-recite-dock--mobile {
      z-index: 1040 !important;
      bottom: calc(1.65rem + env(safe-area-inset-bottom, 0px)) !important;
    }
  }

  html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll,
  html body .app .main.mushaf-mode-active .mushaf-viewport-scroll,
  html body .app .main.mushaf-mode-active .mushaf-session-stack,
  html body .app .main.madani-qpc-mode-active,
  html body .app .main.mushaf-mode-active {
    scroll-behavior: smooth;
  }

  html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll__page,
  html body .app .main.mushaf-mode-active .mushaf-page--madani {
    animation: mutqin-mushaf-page-in 420ms cubic-bezier(0.22, 1, 0.36, 1) both;
  }

  @keyframes mutqin-mushaf-page-in {
    from {
      opacity: 0.35;
      transform: translate3d(0, 10px, 0);
    }
    to {
      opacity: 1;
      transform: translate3d(0, 0, 0);
    }
  }

  @media (prefers-reduced-motion: reduce) {
    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll,
    html body .app .main.mushaf-mode-active .mushaf-viewport-scroll,
    html body .app .main.mushaf-mode-active .mushaf-session-stack,
    html body .app .main.madani-qpc-mode-active,
    html body .app .main.mushaf-mode-active {
      scroll-behavior: auto;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll__page,
    html body .app .main.mushaf-mode-active .mushaf-page--madani {
      animation: none;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v200">
  /* Hide "Matched ayah" even when a stale Ask Mutqin chunk still renders the label. */
  html body .ask-mutqin-overlay .ask-mutqin-ayah.is-matched .ask-mutqin-ayah__label,
  html body .ask-mutqin-ayah.is-matched .ask-mutqin-ayah__label {
    display: none !important;
    visibility: hidden !important;
    width: 0 !important;
    height: 0 !important;
    margin: 0 !important;
    padding: 0 !important;
    overflow: hidden !important;
    font-size: 0 !important;
    line-height: 0 !important;
  }
</style>
<style id="mutqin-memorisation-hotfix-v203">
  /*
   * Keep each mushaf/QPC ayah as one printed row. Wrapping + last-line justify
   * piles words on top of each other (ayah markers jump lines).
   */
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--session-partial:not(.qpc-madani-line--sparse),
  html body .app .qpc-madani-session-scroll .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
  html body .app .qpc-madani-session-scroll .qpc-madani-line--session-partial:not(.qpc-madani-line--sparse),
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
  html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--ayah:not(.qpc-madani-line--sparse) {
    display: flex !important;
    flex-flow: row nowrap !important;
    flex-wrap: nowrap !important;
    justify-content: space-between !important;
    align-items: center !important;
    width: 100% !important;
    max-width: 100% !important;
    margin-inline: 0 !important;
    white-space: nowrap !important;
    overflow: visible !important;
  }

  html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah.qpc-madani-line--sparse,
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--session-partial.qpc-madani-line--sparse,
  html body .app .qpc-madani-session-scroll .qpc-madani-line--ayah.qpc-madani-line--sparse,
  html body .app .qpc-madani-session-scroll .qpc-madani-line--session-partial.qpc-madani-line--sparse,
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--ayah.qpc-madani-line--sparse,
  html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--ayah.qpc-madani-line--sparse {
    display: flex !important;
    flex-flow: row nowrap !important;
    flex-wrap: nowrap !important;
    justify-content: center !important;
    align-items: center !important;
    width: 100% !important;
    max-width: 100% !important;
    white-space: nowrap !important;
    overflow: visible !important;
  }

  html body .app .main.madani-qpc-mode-active .qpc-madani-word,
  html body .app .qpc-madani-session-scroll .qpc-madani-word {
    flex: 0 0 auto !important;
    white-space: nowrap !important;
  }

  html body .app .main.mushaf-mode-active .madani-line--ayah,
  html body .app .main.mushaf-mode-active .madani-line--glyphs,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-line--ayah,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-line--glyphs {
    display: flex !important;
    flex-flow: row nowrap !important;
    flex-wrap: nowrap !important;
    justify-content: space-between !important;
    white-space: nowrap !important;
    text-align: start !important;
    text-align-last: auto !important;
    overflow: visible !important;
  }

  @media (max-width: 767.98px) {
    html body .app {
      --mq-mushaf-inline-start: max(2px, var(--mq-safe-left, env(safe-area-inset-left, 0px)));
      --mq-mushaf-inline-end: max(2px, var(--mq-safe-right, env(safe-area-inset-right, 0px)));
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v204">
  /*
   * Mushaf layout only: every session page (including the first) is a printed
   * page — ayah rows stretch edge-to-edge. Page changes fade; no translate jitter.
   */
  html body .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
  html body .app .qpc-madani-session-scroll .qpc-madani-page__sheet,
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
  html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page__sheet,
  html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll__page:first-child .qpc-madani-page__sheet {
    align-items: stretch !important;
    width: 100% !important;
    max-width: 100% !important;
    padding-inline: max(2px, env(safe-area-inset-left, 0px)) max(2px, env(safe-area-inset-right, 0px)) !important;
  }

  html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--session-partial:not(.qpc-madani-line--sparse),
  html body .app .qpc-madani-session-scroll .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
  html body .app .qpc-madani-session-scroll .qpc-madani-line--session-partial:not(.qpc-madani-line--sparse),
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--session-partial:not(.qpc-madani-line--sparse),
  html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
  html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll__page:first-child .qpc-madani-line--ayah:not(.qpc-madani-line--sparse) {
    display: flex !important;
    flex-flow: row nowrap !important;
    flex-wrap: nowrap !important;
    justify-content: space-between !important;
    align-self: stretch !important;
    width: 100% !important;
    max-width: 100% !important;
    margin-inline: 0 !important;
    white-space: nowrap !important;
    overflow: visible !important;
  }

  html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah.qpc-madani-line--sparse,
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--session-partial.qpc-madani-line--sparse,
  html body .app .qpc-madani-session-scroll .qpc-madani-line--ayah.qpc-madani-line--sparse,
  html body .app .qpc-madani-session-scroll .qpc-madani-line--session-partial.qpc-madani-line--sparse,
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--ayah.qpc-madani-line--sparse,
  html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--ayah.qpc-madani-line--sparse,
  html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll__page:first-child .qpc-madani-line--ayah.qpc-madani-line--sparse {
    display: flex !important;
    flex-flow: row nowrap !important;
    flex-wrap: nowrap !important;
    justify-content: center !important;
    align-self: stretch !important;
    width: 100% !important;
    max-width: 100% !important;
    white-space: nowrap !important;
    overflow: visible !important;
  }

  html body .app .main.mushaf-mode-active .madani-page-sheet,
  html body .app .main.mushaf-mode-active .madani-page-sheet--unicode,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-page-sheet,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-page-sheet--unicode {
    width: 100% !important;
    max-width: 100% !important;
    padding-inline: max(2px, env(safe-area-inset-left, 0px)) max(2px, env(safe-area-inset-right, 0px)) !important;
  }

  html body .app .main.mushaf-mode-active .madani-line--ayah,
  html body .app .main.mushaf-mode-active .madani-line--glyphs,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-line--ayah,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-line--glyphs {
    display: flex !important;
    flex-flow: row nowrap !important;
    justify-content: space-between !important;
    width: 100% !important;
    max-width: 100% !important;
    margin-inline: 0 !important;
    white-space: nowrap !important;
    text-align: start !important;
    text-align-last: auto !important;
  }

  html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll,
  html body .app .main.mushaf-mode-active .mushaf-viewport-scroll,
  html body .app .main.mushaf-mode-active .mushaf-session-stack,
  html body .app .main.madani-qpc-mode-active,
  html body .app .main.mushaf-mode-active {
    scroll-behavior: auto;
  }

  html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll__page,
  html body .app .main.mushaf-mode-active .mushaf-page--madani {
    animation: mutqin-mushaf-page-in 180ms ease-out;
  }

  @keyframes mutqin-mushaf-page-in {
    from { opacity: 0; }
    to { opacity: 1; }
  }

  @media (prefers-reduced-motion: reduce) {
    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll__page,
    html body .app .main.mushaf-mode-active .mushaf-page--madani {
      animation: none;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v205">
  /* Every mushaf page, not only the first, is flush to both screen edges. */
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-session-scroll__page .qpc-madani-page__sheet,
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-session-scroll__page .qpc-madani-page,
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-session-scroll__page .qpc-madani-page__ornament,
  html body.memorisation-page .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet,
  html body.memorisation-page .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet--unicode {
    width: 100% !important;
    max-width: 100% !important;
    margin-inline: 0 !important;
    padding-inline: 0 !important;
    align-items: stretch !important;
  }

  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-session-scroll__page .qpc-madani-line--ayah,
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-session-scroll__page .qpc-madani-line--session-partial,
  html body.memorisation-page .app .main.mushaf-mode-active .mushaf-page--madani .madani-line--ayah,
  html body.memorisation-page .app .main.mushaf-mode-active .mushaf-page--madani .madani-line--glyphs {
    display: flex !important;
    flex-flow: row nowrap !important;
    justify-content: space-between !important;
    align-self: stretch !important;
    width: 100% !important;
    max-width: 100% !important;
    margin-inline: 0 !important;
    padding-inline: 0 !important;
    white-space: nowrap !important;
  }
</style>
<style id="mutqin-memorisation-hotfix-v206">
  /* Scrolling must not fade or slide mushaf pages. */
  html body .qpc-madani-session-scroll__page,
  html body .mushaf-page--madani,
  html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll,
  html body .app .main.mushaf-mode-active .mushaf-viewport-scroll,
  html body .app .main.mushaf-mode-active .mushaf-session-stack {
    animation: none !important;
    scroll-behavior: auto !important;
  }
</style>
<style id="mutqin-memorisation-hotfix-v207">
  /*
   * iOS treats overflow-x: clip as a scrollport and then stutters vertical
   * scrolling. Mushaf text must not create a second scroller.
   */
  html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll,
  html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll__page,
  html body .app .main.madani-qpc-mode-active .qpc-madani-page,
  html body .app .main.madani-qpc-mode-active .qpc-madani-page__ornament,
  html body .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
  html body .app .main.madani-qpc-mode-active .qpc-madani-line,
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah,
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--session-partial,
  html body .app .main.mushaf-mode-active .madani-page-sheet,
  html body .app .main.mushaf-mode-active .madani-line--ayah,
  html body .app .main.mushaf-mode-active .madani-line--glyphs {
    overflow: visible !important;
    overflow-x: visible !important;
    overflow-y: visible !important;
  }
</style>
<style id="mutqin-memorisation-hotfix-v208">
  /*
   * The session is a vertical stack of pages. Locking html/body/.app to
   * 100dvh clips everything below the first screen. One scroller, full height.
   */
  @media (max-width: 767.98px) {
    html:has(body.memorisation-page:not(.tools-panel-open) .qpc-madani-session-scroll) {
      height: auto !important;
      max-height: none !important;
      min-height: 100% !important;
      overflow-x: hidden !important;
      overflow-y: auto !important;
      -webkit-overflow-scrolling: touch;
    }

    html:has(body.memorisation-page:not(.tools-panel-open) .qpc-madani-session-scroll) body.memorisation-page,
    html:has(body.memorisation-page:not(.tools-panel-open) .qpc-madani-session-scroll) body.memorisation-page .app,
    html:has(body.memorisation-page:not(.tools-panel-open) .qpc-madani-session-scroll) body.memorisation-page .app .main.madani-qpc-mode-active,
    html:has(body.memorisation-page:not(.tools-panel-open) .qpc-madani-session-scroll) body.memorisation-page .app .main.madani-qpc-mode-active :is(
      .content,
      .workspace,
      .workspace-main,
      .madani-qpc-workspace,
      .madani-qpc-viewport,
      .madani-qpc-stage,
      .madani-qpc-stage__pages,
      .qpc-madani-session-scroll,
      .qpc-madani-session-scroll__page,
      .qpc-madani-page,
      .qpc-madani-page__ornament,
      .qpc-madani-page__sheet
    ) {
      height: auto !important;
      max-height: none !important;
      min-height: 0 !important;
      overflow: visible !important;
      overflow-x: visible !important;
      overflow-y: visible !important;
    }

    html body.memorisation-page .qpc-madani-session-scroll__page,
    html body.memorisation-page .qpc-madani-session-scroll__placeholder {
      opacity: 1 !important;
      animation: none !important;
      content-visibility: visible !important;
    }
  }

  @media (max-width: 767.98px) {
    html.is-app-fullscreen:has(.madani-fullscreen-bar--top):has(body.memorisation-page:not(.tools-panel-open) .qpc-madani-session-scroll),
    html.is-app-fullscreen:has(.madani-fullscreen-bar--top):has(body.memorisation-page:not(.tools-panel-open) .qpc-madani-session-scroll) body.memorisation-page,
    html.is-app-fullscreen:has(.madani-fullscreen-bar--top):has(body.memorisation-page:not(.tools-panel-open) .qpc-madani-session-scroll) body.memorisation-page .app.is-fullscreen {
      height: 100dvh !important;
      max-height: 100dvh !important;
      overflow: hidden !important;
    }

    html.is-app-fullscreen:has(.madani-fullscreen-bar--top) body.memorisation-page .app.is-fullscreen .main.madani-qpc-mode-active:has(.qpc-madani-session-scroll) {
      box-sizing: border-box !important;
      height: calc(100dvh - var(--madani-fs-top-clearance, 4.25rem)) !important;
      max-height: calc(100dvh - var(--madani-fs-top-clearance, 4.25rem)) !important;
      min-height: 0 !important;
      margin-top: var(--madani-fs-top-clearance, 4.25rem) !important;
      overflow-x: hidden !important;
      overflow-y: auto !important;
      -webkit-overflow-scrolling: touch;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v209">
  /*
   * Mobile mushaf: hairline gutter, full rows justify, leftover rows pack RTL.
   * One word-size per page is applied in MadaniPage; this layer only wins the cascade.
   */
  @media (max-width: 767.98px) {
    html body .app {
      --mq-mushaf-inline-start: max(2px, var(--mq-safe-left, env(safe-area-inset-left, 0px)));
      --mq-mushaf-inline-end: max(2px, var(--mq-safe-right, env(safe-area-inset-right, 0px)));
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-page__sheet,
    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-session-scroll__page .qpc-madani-page__sheet,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-session-scroll__page .qpc-madani-page__sheet,
    html body .app .main.mushaf-mode-active .madani-page-sheet,
    html body .app .main.mushaf-mode-active .madani-page-sheet--unicode,
    html body.memorisation-page .app .main.mushaf-mode-active .mushaf-page--madani .madani-page-sheet {
      width: 100% !important;
      max-width: 100% !important;
      margin-inline: 0 !important;
      padding-inline: var(--mq-mushaf-inline-start) var(--mq-mushaf-inline-end) !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-session-scroll__page .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-session-scroll__page .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
    html body .app .main.madani-qpc-mode-active .qpc-madani-line--session-partial:not(.qpc-madani-line--sparse),
    html body .app .qpc-madani-session-scroll .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
    html body .app .main.mushaf-mode-active .madani-line--ayah:not(.madani-line--sparse),
    html body .app .main.mushaf-mode-active .madani-line--glyphs:not(.madani-line--sparse),
    html body.memorisation-page .app .main.mushaf-mode-active .mushaf-page--madani .madani-line--ayah:not(.madani-line--sparse) {
      justify-content: space-between !important;
      width: 100% !important;
      max-width: 100% !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--sparse,
    html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah.qpc-madani-line--sparse,
    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-session-scroll__page .qpc-madani-line--ayah.qpc-madani-line--sparse,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-session-scroll__page .qpc-madani-line--ayah.qpc-madani-line--sparse,
    html body .app .qpc-madani-session-scroll .qpc-madani-line--sparse,
    html body .app .main.mushaf-mode-active .madani-line--sparse,
    html body.memorisation-page .app .main.mushaf-mode-active .mushaf-page--madani .madani-line--sparse {
      justify-content: center !important;
      width: 100% !important;
      max-width: 100% !important;
    }

    html body .app .workspace-reading-surface--stacked .verse-card {
      width: 100% !important;
      max-width: 100% !important;
      padding-inline: var(--mq-mushaf-inline-start) var(--mq-mushaf-inline-end) !important;
    }

    html body .app .workspace-reading-surface--stacked .verse-arabic {
      width: 100% !important;
      max-width: 100% !important;
      overflow-x: hidden !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v210">
  @media (max-width: 767.98px) {
    html body .app .main.madani-qpc-mode-active .qpc-madani-line--empty,
    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-line--empty {
      display: none !important;
      min-height: 0 !important;
      height: 0 !important;
      margin: 0 !important;
      padding: 0 !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-page__sheet,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-session-scroll__page .qpc-madani-page__sheet {
      display: flex !important;
      flex-direction: column !important;
      grid-template-rows: none !important;
      min-height: 0 !important;
      height: auto !important;
      justify-content: flex-start !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-break {
      min-height: 0 !important;
      margin: 0.45rem 0 0 !important;
      padding: 0.2rem 0 1.45rem !important;
      border: 0 !important;
      border-bottom: 0 !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-break {
      display: contents !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah {
      min-height: calc(var(--qpc-word-size, 24px) * 1.4) !important;
      margin-block-end: calc(var(--qpc-word-size, 24px) * 0.14) !important;
      padding-block: 0 !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmala,
    html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmallah {
      margin-block-end: calc(var(--qpc-word-size, 24px) * 0.48) !important;
      padding-block-end: calc(var(--qpc-word-size, 24px) * 0.22) !important;
    }

    /* Permanently hide any residual <br> under ayah / page numbers. */
    html body .app .main.madani-qpc-mode-active .qpc-madani-word br,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio br,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number br,
    html body .app .main.madani-qpc-mode-active .verse-ayah-end-number br {
      display: none !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll__page + .qpc-madani-session-scroll__page {
      margin-top: 0.55rem !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v211">
  /* Tablet + desktop only. Phones keep v209/v210. */
  @media (min-width: 768px) {
    html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
    html body .app .qpc-madani-session-scroll .qpc-madani-line--ayah:not(.qpc-madani-line--sparse) {
      justify-content: space-between !important;
      width: 100% !important;
      max-width: 100% !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah.qpc-madani-line--sparse,
    html body .app .qpc-madani-session-scroll .qpc-madani-line--ayah.qpc-madani-line--sparse {
      justify-content: center !important;
      width: 100% !important;
      max-width: 100% !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
    html body .app .qpc-madani-session-scroll .qpc-madani-page__sheet {
      width: 100% !important;
      max-width: 100% !important;
      align-items: stretch !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v212">
  /* Desktop + tablet: keep page at printed width; leftover rows centred; tighter leading. */
  @media (min-width: 768px) {
    html body .app .main.madani-qpc-mode-active .qpc-madani-page,
    html body .app .qpc-madani-session-scroll .qpc-madani-page,
    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page,
    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page--single {
      --qpc-line-min-height: 1.28;
      --qpc-line-height: 1.2;
      --qpc-line-gap: 0;
      width: min(100%, 40rem) !important;
      max-width: min(100%, 40rem) !important;
      margin-inline: auto !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
    html body .app .qpc-madani-session-scroll .qpc-madani-page__sheet {
      --qpc-line-min-height: 1.28;
      --qpc-line-height: 1.2;
      --qpc-line-gap: 0;
      width: 100% !important;
      max-width: 100% !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
    html body .app .qpc-madani-session-scroll .qpc-madani-line--ayah:not(.qpc-madani-line--sparse) {
      justify-content: space-between !important;
      width: 100% !important;
      max-width: 100% !important;
      gap: 0 !important;
      margin-block: 0 !important;
      padding-block: 0 !important;
      min-height: calc(var(--qpc-word-size, 22px) * 1.28) !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah.qpc-madani-line--sparse,
    html body .app .qpc-madani-session-scroll .qpc-madani-line--ayah.qpc-madani-line--sparse {
      justify-content: center !important;
      width: 100% !important;
      max-width: 100% !important;
      gap: 0 !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--surah_name {
      margin-block-end: calc(var(--qpc-word-size, 22px) * 0.08) !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmala,
    html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmallah {
      margin-block-end: calc(var(--qpc-word-size, 22px) * 0.18) !important;
      padding-block: 0 !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v213">
  /* Mobile: compact folio gaps, no tall placeholder bands, hairline side pad. */
  @media (max-width: 767.98px) {
    html body .app .qpc-madani-session-scroll__placeholder {
      min-height: 160px !important;
    }

    html body .app .qpc-madani-session-scroll__page + .qpc-madani-session-scroll__page {
      margin-top: 0.08rem !important;
    }

    html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio,
    html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio-break {
      min-height: 0 !important;
      margin: 0.45rem 0 0 !important;
      padding: 0.2rem 0 1.45rem !important;
      border: 0 !important;
      border-bottom: 0 !important;
    }

    html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio-break {
      display: contents !important;
      margin-bottom: 0 !important;
    }

    html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio-number {
      font-size: max(1.15rem, calc(var(--qpc-word-size, 24px) * 0.92)) !important;
    }

    html body .app .qpc-madani-page--session-scoped .qpc-madani-page__sheet {
      padding-inline:
        max(14px, env(safe-area-inset-left, 0px))
        max(14px, env(safe-area-inset-right, 0px)) !important;
      padding-block: 0.08rem 0.04rem !important;
    }

    html body .app .qpc-madani-line--empty,
    html body .app .qpc-madani-session-scroll .qpc-madani-line--empty {
      display: none !important;
      min-height: 0 !important;
      height: 0 !important;
      margin: 0 !important;
      padding: 0 !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v214">
  /* Desktop/tablet: stop oversized mushaf ink from blowing past the viewport. */
  @media (min-width: 768px) {
    html body .app .main.madani-qpc-mode-active .madani-qpc-viewport,
    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page__ornament,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
    html body .app .main.madani-qpc-mode-active .qpc-madani-spread,
    html body .app .main.madani-qpc-mode-active .qpc-madani-spread__leaf {
      max-width: 100% !important;
      overflow-x: clip !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah {
      max-width: 100% !important;
      box-sizing: border-box !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v215">
  /* Mobile containment: clip overflow, constrain flex min-width, keep ink inside. */
  @media (max-width: 767.98px) {
    html body .app .main.madani-qpc-mode-active,
    html body .app .main.madani-qpc-mode-active .madani-qpc-viewport,
    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll,
    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll__page,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page__ornament,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page__sheet {
      max-width: 100% !important;
      min-width: 0 !important;
      overflow-x: clip !important;
      box-sizing: border-box !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah {
      max-width: 100% !important;
      box-sizing: border-box !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll {
      padding-bottom: max(5.5rem, calc(env(safe-area-inset-bottom, 0px) + 4.5rem)) !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v216">
  /*
   * Mobile nuclear containment: full-bleed sheet, no letterbox, no ink past edges,
   * consistent word ceiling, room for the recite FAB.
   */
  @media (max-width: 767.98px) {
    html body .app .main.madani-qpc-mode-active .madani-qpc-viewport,
    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll,
    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll__page,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page__ornament,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
    html body .app .main.madani-qpc-mode-active .qpc-madani-spread,
    html body .app .main.madani-qpc-mode-active .qpc-madani-spread__leaf {
      width: 100% !important;
      max-width: 100% !important;
      min-width: 0 !important;
      margin-inline: 0 !important;
      overflow-x: clip !important;
      box-sizing: border-box !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page {
      padding: 0 !important;
      background: transparent !important;
      box-shadow: none !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__sheet {
      padding-inline:
        max(14px, env(safe-area-inset-left, 0px))
        max(14px, env(safe-area-inset-right, 0px)) !important;
      padding-block: 0.08rem 0.16rem !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah {
      max-width: 100% !important;
      box-sizing: border-box !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah.qpc-madani-line--sparse {
      justify-content: center !important;
    }

    html body .app .qpc-madani-session-scroll__placeholder {
      min-height: 160px !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll,
    html body .app .main.madani-qpc-mode-active .madani-qpc-viewport {
      padding-bottom: max(6rem, calc(env(safe-area-inset-bottom, 0px) + 5rem)) !important;
    }

    html body .app .workspace-recite-dock {
      top: auto !important;
      bottom: max(0.75rem, env(safe-area-inset-bottom, 0px)) !important;
      position: fixed !important;
      inset-inline: 0 !important;
      justify-content: center !important;
      pointer-events: none !important;
      z-index: 40 !important;
    }

    html body .app .workspace-recite-dock__button {
      pointer-events: auto !important;
      width: 56px !important;
      min-width: 56px !important;
      max-width: 56px !important;
      height: 56px !important;
      min-height: 56px !important;
      max-height: 56px !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v217">
  /* Mobile: same contained size for dense pages and short surahs, titles included. */
  @media (max-width: 767.98px) {
    html body .app .main.madani-qpc-mode-active .qpc-madani-page {
      --qpc-surah-title-scale: 3.5;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-word {
      font-size: var(--qpc-word-size, 24px) !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-surah-name {
      font-size: min(max(64px, calc(var(--qpc-word-size, 24px) * 3.5)), 84px) !important;
      max-width: 100% !important;
      overflow: hidden !important;
      line-height: 1.08 !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-basmallah {
      font-family: "Amiri Quran", "Amiri", "Noto Naskh Arabic", "Scheherazade New", serif !important;
      font-size: var(--qpc-word-size, 24px) !important;
      line-height: 1.8 !important;
      word-spacing: normal !important;
      letter-spacing: normal !important;
      white-space: nowrap !important;
      max-width: 100% !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__sheet {
      padding-inline:
        max(2px, env(safe-area-inset-left, 0px))
        max(2px, env(safe-area-inset-right, 0px)) !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v218">
  /* Mobile: breathing space between ayah rows + after Bismillah; no break under numbers. */
  @media (max-width: 767.98px) {
    html body .app .main.madani-qpc-mode-active .qpc-madani-page,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page__sheet {
      --qpc-line-min-height: 1.4;
      --qpc-line-height: 1.3;
      --qpc-line-gap: 0.14;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah {
      min-height: calc(var(--qpc-word-size, 22px) * 1.4) !important;
      margin-block-end: calc(var(--qpc-word-size, 22px) * 0.14) !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmala,
    html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmallah {
      margin-block-end: calc(var(--qpc-word-size, 22px) * 0.48) !important;
      padding-block-end: calc(var(--qpc-word-size, 22px) * 0.22) !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-break,
    html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio-break {
      display: contents !important;
      border: 0 !important;
      border-bottom: 0 !important;
      margin: 0 !important;
      padding: 0 !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-word br,
    html body .app .main.madani-qpc-mode-active .verse-ayah-end-number br {
      display: none !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v219">
  /* Always: no break/border under page numbers; surah title > ayat; Bismillah clearance. */
  html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio,
  html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-break,
  html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number,
  html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio,
  html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio-break,
  html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio-number {
    border: 0 !important;
    border-bottom: 0 !important;
    box-shadow: none !important;
    text-decoration: none !important;
  }

  html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-break,
  html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio-break {
    display: contents !important;
    margin: 0 !important;
    padding: 0 !important;
  }

  html body .app .main.madani-qpc-mode-active .qpc-madani-word br,
  html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio br,
  html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number br,
  html body .app .main.madani-qpc-mode-active .verse-ayah-end-number br {
    display: none !important;
  }

  @media (max-width: 767.98px) {
    html body .app .main.madani-qpc-mode-active .qpc-madani-page {
      --qpc-surah-title-scale: 3.5;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-surah-name {
      font-size: min(max(64px, calc(var(--qpc-word-size, 24px) * 3.5)), 84px) !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmala,
    html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmallah {
      margin-block-end: calc(var(--qpc-word-size, 24px) * 0.72) !important;
      padding-block-end: calc(var(--qpc-word-size, 24px) * 0.55) !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v220">
  /* Mobile readability: larger ayah ink + folio clearance (no border under the number). */
  @media (max-width: 767.98px) {
    html body .app .main.madani-qpc-mode-active .qpc-madani-word {
      font-size: var(--qpc-word-size, 24px) !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-surah-name {
      font-size: min(max(64px, calc(var(--qpc-word-size, 24px) * 3.5)), 84px) !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio,
    html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio {
      min-height: 0 !important;
      margin: 0.45rem 0 0 !important;
      padding: 0.2rem 0 1.45rem !important;
      border: 0 !important;
      border-bottom: 0 !important;
      box-shadow: none !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number,
    html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio-number {
      font-size: max(1.15rem, calc(var(--qpc-word-size, 24px) * 0.92)) !important;
      font-weight: 600 !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-break,
    html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio-break {
      display: contents !important;
      border: 0 !important;
      border-bottom: 0 !important;
      margin: 0 !important;
      padding: 0 !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll {
      scroll-padding-top: 3.25rem;
      padding-bottom: calc(8.5rem + env(safe-area-inset-bottom, 0px)) !important;
      scroll-padding-bottom: calc(8.5rem + env(safe-area-inset-bottom, 0px)) !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll__page:first-child .qpc-madani-page__sheet {
      padding-top: 0.55rem !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll__page + .qpc-madani-session-scroll__page {
      margin-top: 0.35rem !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll__page + .qpc-madani-session-scroll__page .qpc-madani-page__sheet {
      padding-top: 0.85rem !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmala,
    html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmallah {
      margin-block-end: calc(var(--qpc-word-size, 24px) * 0.72) !important;
      padding-block-end: calc(var(--qpc-word-size, 24px) * 0.55) !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v221">
  /* Mobile: force readable ayah size; surah > ayat; compact folio; no border under numbers. */
  @media (max-width: 767.98px) {
    html body .app .main.madani-qpc-mode-active .qpc-madani-page {
      --qpc-word-size: max(22px, var(--qpc-word-size, 24px));
      --qpc-surah-title-scale: 3.5;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-word,
    html body .app .qpc-madani-session-scroll .qpc-madani-word {
      font-size: max(22px, var(--qpc-word-size, 24px)) !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-surah-name {
      font-size: min(max(64px, calc(var(--qpc-word-size, 24px) * 3.5)), 84px) !important;
      line-height: 1.08 !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmala,
    html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmallah {
      margin-block-end: calc(var(--qpc-word-size, 24px) * 0.72) !important;
      padding-block-end: calc(var(--qpc-word-size, 24px) * 0.55) !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio,
    html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio {
      min-height: 0 !important;
      margin: 0.35rem 0 0 !important;
      padding: 0.15rem 0 1.55rem !important;
      border: 0 !important;
      border-bottom: 0 !important;
      box-shadow: none !important;
      font-family: "Noto Naskh Arabic", "Scheherazade New", "Amiri", serif !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number {
      font-family: "Noto Naskh Arabic", "Scheherazade New", "Amiri", serif !important;
      font-size: max(1.25rem, calc(var(--qpc-word-size, 24px) * 1.05)) !important;
      font-weight: 600 !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-break {
      display: contents !important;
      border: 0 !important;
      margin: 0 !important;
      padding: 0 !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v222">
  /* Larger surah title + clearance under Bismillah before first ayah row.
     Specificity must beat Memorisation.mobile-grid.css (1.7/42px cap). */
  @media (max-width: 767.98px) {
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page,
    html body.memorisation-page:not(.tools-panel-open) .app .main.madani-qpc-mode-active .qpc-madani-page {
      --qpc-surah-title-scale: 3.5;
    }

    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page .qpc-madani-surah-name,
    html body.memorisation-page:not(.tools-panel-open) .app .main.madani-qpc-mode-active .qpc-madani-page .qpc-madani-surah-name,
    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-surah-name,
    html.is-app-fullscreen body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-surah-name {
      font-size: min(max(64px, calc(var(--qpc-word-size, 24px) * 3.5)), 84px) !important;
      line-height: 1.08 !important;
    }

    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--basmala,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--basmallah,
    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--basmala,
    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--basmallah {
      margin-block-end: calc(var(--qpc-word-size, 24px) * 0.72) !important;
      padding-block-end: calc(var(--qpc-word-size, 24px) * 0.55) !important;
    }
  }

  html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmala,
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmallah {
    margin-block-end: calc(var(--qpc-word-size, 22px) * 0.55);
    padding-block-end: calc(var(--qpc-word-size, 22px) * 0.42);
  }
</style>
<style id="mutqin-memorisation-hotfix-v224">
  /*
   * Desktop Al-Fatihah / centered ayah rows: later sparse-only hotfixes (v211/v212)
   * were winning over v199 and spraying short centered lines edge-to-edge.
   * Also pack short opening pages to content height instead of a 15-row stretch.
   */
  @media (min-width: 768px) {
    html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah.qpc-madani-line--centered,
    html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah[data-centered="1"],
    html body .app .main.madani-qpc-mode-active .qpc-madani-line--ayah.qpc-madani-line--sparse,
    html body .app .qpc-madani-session-scroll .qpc-madani-line--ayah.qpc-madani-line--centered,
    html body .app .qpc-madani-session-scroll .qpc-madani-line--ayah[data-centered="1"],
    html body .app .qpc-madani-session-scroll .qpc-madani-line--ayah.qpc-madani-line--sparse,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--ayah.qpc-madani-line--centered,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--ayah[data-centered="1"],
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--ayah.qpc-madani-line--sparse {
      justify-content: center !important;
      gap: 0 !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page--opening .qpc-madani-page__ornament,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page--session-compact .qpc-madani-page__ornament,
    html body .app .main.madani-qpc-mode-active .qpc-madani-spread[data-desktop-short-page="true"] .qpc-madani-page__ornament {
      min-height: 0 !important;
      height: auto !important;
      justify-content: flex-start !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page--opening .qpc-madani-page__sheet,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page--session-compact .qpc-madani-page__sheet,
    html body .app .main.madani-qpc-mode-active .qpc-madani-spread[data-desktop-short-page="true"] .qpc-madani-page__sheet {
      display: flex !important;
      flex-direction: column !important;
      grid-template-rows: none !important;
      justify-content: flex-start !important;
      align-content: start !important;
      height: auto !important;
      min-height: 0 !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page--opening .qpc-madani-line--ayah,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page--session-compact .qpc-madani-line--ayah,
    html body .app .main.madani-qpc-mode-active .qpc-madani-spread[data-desktop-short-page="true"] .qpc-madani-line--ayah {
      flex: 0 0 auto !important;
      height: auto !important;
      min-height: calc(var(--qpc-word-size, 22px) * 1.42) !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v223">
  /* Mobile + fullscreen: edge-to-edge mushaf (plain + tajweed). */
  @media (max-width: 767.98px) {
    html body .app,
    html.is-app-fullscreen body .app,
    html.is-app-fullscreen.has-madani-fullscreen-bar body .app {
      --mq-mushaf-inline-start: max(0px, var(--mq-safe-left, env(safe-area-inset-left, 0px)));
      --mq-mushaf-inline-end: max(0px, var(--mq-safe-right, env(safe-area-inset-right, 0px)));
    }

    html body.memorisation-page .app .main.madani-qpc-mode-active,
    html body.memorisation-page .app .main.mushaf-mode-active,
    html.is-app-fullscreen body.memorisation-page .app .main.madani-qpc-mode-active,
    html.is-app-fullscreen .app.is-fullscreen .main.madani-qpc-mode-active {
      padding-inline: 0 !important;
      padding-left: 0 !important;
      padding-right: 0 !important;
    }

    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page--tajweed .qpc-madani-page__sheet,
    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page__sheet,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-page__sheet,
    html.is-app-fullscreen body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
    html.is-app-fullscreen body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page__sheet,
    html.is-app-fullscreen .app.is-fullscreen .madani-qpc-viewport .qpc-madani-page__sheet {
      width: 100% !important;
      max-width: 100% !important;
      margin-inline: 0 !important;
      overflow-x: visible !important;
      padding-inline: 0 !important;
      padding-left: var(--mq-mushaf-inline-start) !important;
      padding-right: var(--mq-mushaf-inline-end) !important;
    }

    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page--tajweed .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--session-partial:not(.qpc-madani-line--sparse),
    html.is-app-fullscreen body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
    html.is-app-fullscreen .app.is-fullscreen .madani-qpc-viewport .qpc-madani-line--ayah:not(.qpc-madani-line--sparse) {
      width: 100% !important;
      max-width: 100% !important;
      justify-content: space-between !important;
      overflow-x: visible !important;
    }

    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--sparse,
    html.is-app-fullscreen body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--sparse {
      justify-content: center !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v225">
  /* Kept for test/compat; refined folio chrome lives in v226. */
</style>
<style id="mutqin-memorisation-hotfix-v226">
  /*
   * Clean mushaf folio: Noto Naskh numerals, centered flanks, no second rule.
   * Grouped with the page above (tight top / roomy bottom).
   */
  @media (max-width: 767.98px) {
    html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio,
    html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page__folio,
    html.is-app-fullscreen body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page__folio {
      display: flex !important;
      flex-direction: column !important;
      align-items: center !important;
      justify-content: flex-start !important;
      min-height: 0 !important;
      height: auto !important;
      margin: 0.35rem 0 0 !important;
      padding: 0.15rem 0 1.55rem !important;
      border: 0 !important;
      border-bottom: 0 !important;
      box-shadow: none !important;
      font-family: "Noto Naskh Arabic", "Scheherazade New", "Amiri", serif !important;
      font-size: max(1.25rem, calc(var(--qpc-word-size, 24px) * 1.05)) !important;
      line-height: 1 !important;
      color: var(--mushaf-reading-ink, var(--qpc-ink, #1b140d)) !important;
      -webkit-text-fill-color: var(--mushaf-reading-ink, var(--qpc-ink, #1b140d)) !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio::after,
    html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio::after,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page__folio::after {
      content: none !important;
      display: none !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number,
    html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio-number,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number,
    html.is-app-fullscreen body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number {
      display: inline-flex !important;
      flex-direction: row !important;
      align-items: center !important;
      justify-content: center !important;
      gap: 0.65rem !important;
      font-family: "Noto Naskh Arabic", "Scheherazade New", "Amiri", serif !important;
      font-size: max(1.25rem, calc(var(--qpc-word-size, 24px) * 1.05)) !important;
      font-weight: 600 !important;
      letter-spacing: 0.12em !important;
      line-height: 1 !important;
      direction: ltr !important;
      unicode-bidi: isolate !important;
      color: inherit !important;
      -webkit-text-fill-color: inherit !important;
      opacity: 1 !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number::before,
    html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number::after,
    html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio-number::before,
    html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio-number::after,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number::before,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number::after {
      content: "" !important;
      display: block !important;
      width: 1.55rem !important;
      height: 1.5px !important;
      flex: 0 0 auto !important;
      align-self: center !important;
      margin: 0 !important;
      border-radius: 1px !important;
      background: currentColor !important;
      opacity: 0.7 !important;
      transform: translateY(0.02em) !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
    html body .app .qpc-madani-page--session-scoped .qpc-madani-page__sheet {
      padding-bottom: 0.02rem !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll__page + .qpc-madani-session-scroll__page {
      margin-top: 0.35rem !important;
    }

    html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll__page + .qpc-madani-session-scroll__page .qpc-madani-page__sheet {
      padding-top: 0.85rem !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v229">
  /* Folio ink follows theme (light / sepia / dark) on desktop + mobile. */
  html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio,
  html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number,
  html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio,
  html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio-number,
  html body.memorisation-page .app .qpc-madani-page__folio,
  html body.memorisation-page .app .qpc-madani-page__folio-number {
    color: var(--mushaf-reading-ink, var(--qpc-ink, #1b140d)) !important;
    -webkit-text-fill-color: var(--mushaf-reading-ink, var(--qpc-ink, #1b140d)) !important;
    opacity: 1 !important;
  }

  html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number::before,
  html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number::after,
  html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio-number::before,
  html body .app .qpc-madani-page--session-scoped .qpc-madani-page__folio-number::after,
  html body.memorisation-page .app .qpc-madani-page__folio-number::before,
  html body.memorisation-page .app .qpc-madani-page__folio-number::after {
    background: currentColor !important;
    opacity: 0.7 !important;
  }
</style>
<style id="mutqin-memorisation-hotfix-v227">
  /* Mobile header: one optical row — clearer title + matched, crisp icons. */
  @media (max-width: 767.98px) {
    html body .app .workspace-shell-head:not(.is-idle) > .workspace-shell-head-toolbar {
      align-items: center !important;
      column-gap: 0.45rem !important;
    }

    html body .app .workspace-shell-head-toolbar > .workspace-shell-copy,
    html body .app .workspace-shell-head-utility-row > .top-card-icon-controls,
    html body .app .top-card-icon-controls {
      align-self: center !important;
    }

    html body .app .workspace-shell-overview-toggle.workspace-shell-main-title,
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-main-title,
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-copy h1.workspace-shell-main-title {
      display: flex !important;
      flex-flow: row nowrap !important;
      align-items: baseline !important;
      justify-content: flex-start !important;
      gap: 0.4rem !important;
      min-height: 2.15rem !important;
      height: auto !important;
      max-height: none !important;
      margin: 0 !important;
      padding: 0.12rem 0 0.32rem !important;
      line-height: 1.45 !important;
      font-size: 1.08rem !important;
      letter-spacing: 0.01em !important;
      overflow: visible !important;
      color: color-mix(in srgb, var(--text, #1f1a17) 88%, var(--accent, #16382f) 12%) !important;
      -webkit-font-smoothing: antialiased !important;
      text-rendering: optimizeLegibility !important;
    }

    html body .app .workspace-shell-overview-toggle.workspace-shell-main-title::after,
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-main-title::after {
      inset-inline: 0 !important;
      bottom: 0 !important;
      height: 1px !important;
      opacity: 0.85 !important;
    }

    html body .app .workspace-shell-overview-toggle__text {
      display: inline-flex !important;
      flex: 0 1 auto !important;
      flex-wrap: nowrap !important;
      align-items: baseline !important;
      gap: 0.45rem !important;
      min-width: 0 !important;
      max-width: 100% !important;
      overflow: visible !important;
      line-height: 1.45 !important;
      padding-block: 0.05em !important;
    }

    html body .app .workspace-shell-overview-toggle__text .workspace-shell-surah-en,
    html body .app .workspace-shell-overview-toggle__text .workspace-shell-surah-ar,
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-surah-en,
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-surah-ar {
      display: inline !important;
      align-items: baseline !important;
      padding-block: 0.08em 0.12em !important;
      line-height: 1.45 !important;
      white-space: nowrap !important;
      overflow: visible !important;
      text-overflow: clip !important;
    }

    html body .app .workspace-shell-overview-toggle__text .workspace-shell-surah-ar,
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-surah-ar {
      font-size: 1.12em !important;
      font-family: "Scheherazade New", "Amiri", "Noto Naskh Arabic", serif !important;
      line-height: 1.5 !important;
      transform: none !important;
    }

    html body .app .workspace-shell-overview-toggle__chevron {
      flex: 0 0 16px !important;
      width: 16px !important;
      height: 16px !important;
      margin: 0 !important;
      opacity: 0.78 !important;
      color: color-mix(in srgb, var(--text) 55%, var(--accent) 45%) !important;
    }

    html body .app .top-card-icon-controls {
      --mq-top-icon: 34px;
      --top-card-toolbar-icon: 34px;
      --top-card-toolbar-gap: 0.35rem;
      display: inline-flex !important;
      flex-flow: row nowrap !important;
      align-items: center !important;
      gap: 0.35rem !important;
      height: 34px !important;
      min-height: 34px !important;
    }

    html body .app .top-card-icon-controls .top-card-controls-wrap,
    html body .app .top-card-icon-controls .top-card-menu-wrap,
    html body .app .top-card-icon-controls :is(
      .top-card-icon-control,
      .top-card-controls-trigger,
      .top-card-fullscreen-trigger,
      .top-card-search-trigger,
      .top-card-ellipsis
    ),
    html body .app .top-card-icon-controls .top-card-fullscreen-trigger.is-featured,
    html body .app .top-card-icon-controls .top-card-search-trigger.is-featured {
      width: 34px !important;
      height: 34px !important;
      min-width: 34px !important;
      min-height: 34px !important;
      max-width: 34px !important;
      max-height: 34px !important;
      flex: 0 0 34px !important;
      margin: 0 !important;
      padding: 0 !important;
      border-radius: 999px !important;
      border: 1px solid color-mix(in srgb, var(--accent) 34%, transparent) !important;
      background: #fff !important;
      color: var(--accent-strong) !important;
      box-shadow: none !important;
      transform: none !important;
      display: inline-flex !important;
      align-items: center !important;
      justify-content: center !important;
      -webkit-font-smoothing: antialiased !important;
    }

    html body .app .top-card-icon-controls :is(
      .top-card-icon-control,
      .top-card-controls-trigger,
      .top-card-fullscreen-trigger,
      .top-card-ellipsis
    ) i {
      font-size: 0.92rem !important;
      line-height: 1 !important;
      width: 1em !important;
      height: 1em !important;
      margin: 0 !important;
      color: inherit !important;
      -webkit-font-smoothing: antialiased !important;
    }

    html body .app .top-card-icon-controls .top-card-search-trigger .top-card-search-glyph {
      width: 1rem !important;
      height: 1rem !important;
    }

    html[data-theme="dark"] body .app .top-card-icon-controls :is(
      .top-card-icon-control,
      .top-card-controls-trigger,
      .top-card-fullscreen-trigger,
      .top-card-search-trigger,
      .top-card-ellipsis
    ),
    html[data-theme="dark"] body .app .top-card-icon-controls .top-card-fullscreen-trigger.is-featured,
    html[data-theme="dark"] body .app .top-card-icon-controls .top-card-search-trigger.is-featured {
      background: var(--toolbar-control-bg, var(--surface-strong)) !important;
      border-color: var(--toolbar-control-border, var(--border)) !important;
      color: var(--toolbar-control-fg, var(--text)) !important;
      box-shadow: none !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v230">
  /* Kept for id/compat; descender fix lives in v231 (pinned last). */
</style>
<style id="mutqin-memorisation-hotfix-v231">
  /*
   * Last-wins + pinned: beat mobile-grid
   * `html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-main-title { overflow:hidden }`
   * which was clipping An-Nas / Al-Qadr descenders on the underline.
   */
  html body .app .workspace-shell-surah-ar,
  html body .app .workspace-shell-idle-title-ar,
  html body .app .post-session-simple__surah-arabic {
    line-height: 1.55 !important;
    overflow: visible !important;
    text-overflow: clip !important;
    padding-block: 0.1em 0.18em !important;
  }

  @media (max-width: 767.98px) {
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-overview-toggle.workspace-shell-main-title,
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-main-title,
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-copy h1.workspace-shell-main-title,
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-copy h1,
    html body .app .workspace-shell-idle .workspace-shell-main-title {
      height: auto !important;
      max-height: none !important;
      min-height: 2.35rem !important;
      line-height: 1.55 !important;
      overflow: visible !important;
      text-overflow: clip !important;
      padding: 0.15rem 0 0.55rem !important;
      align-items: baseline !important;
    }

    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-overview-toggle.workspace-shell-main-title::after,
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-main-title::after,
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-copy h1.workspace-shell-main-title::after {
      bottom: 0.08rem !important;
      height: 1px !important;
      opacity: 0.75 !important;
    }

    html body .app .workspace-shell-overview-toggle__text,
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-overview-toggle__text,
    html body .app .workspace-shell-head-toolbar > .workspace-shell-copy,
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-copy {
      overflow: visible !important;
      line-height: 1.55 !important;
      max-height: none !important;
    }

    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-overview-toggle__text .workspace-shell-surah-en,
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-overview-toggle__text .workspace-shell-surah-ar,
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-surah-en,
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-surah-ar,
    html body .app .workspace-shell-idle-title-en,
    html body .app .workspace-shell-idle-title-ar {
      display: inline !important;
      overflow: visible !important;
      text-overflow: clip !important;
      line-height: 1.55 !important;
      max-height: none !important;
      white-space: nowrap !important;
    }

    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-overview-toggle__text .workspace-shell-surah-ar,
    html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-surah-ar,
    html body .app .workspace-shell-idle-title-ar {
      line-height: 1.65 !important;
      padding-block: 0.1em 0.2em !important;
      transform: none !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v232">
  /*
   * Mobile QPC (plain + tajweed): dense rows must stretch edge-to-edge.
   * Beats legacy v190 centering and JS inline justify-content.
   */
  @media (max-width: 767.98px) {
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page--tajweed .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--ayah:not(.qpc-madani-line--sparse),
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--session-partial:not(.qpc-madani-line--sparse) {
      display: flex !important;
      flex-flow: row nowrap !important;
      justify-content: space-between !important;
      align-items: center !important;
      width: 100% !important;
      max-width: 100% !important;
      margin-inline: 0 !important;
      box-sizing: border-box !important;
    }

    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--ayah.qpc-madani-line--sparse,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page--tajweed .qpc-madani-line--ayah.qpc-madani-line--sparse,
    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line--ayah.qpc-madani-line--sparse {
      justify-content: center !important;
      margin-inline: 0 !important;
    }

    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page__sheet {
      align-items: stretch !important;
    }
  }
</style>
<style id="mutqin-memorisation-hotfix-v233">
  /*
   * Unicode mushaf: ayah wrappers must stay display:contents so words join the
   * sheet’s RTL justify run. Flex space-between on .madani-word spans breaks shaping.
   */
  html body .app .main.mushaf-mode-active .madani-line--ayah,
  html body .app .main.mushaf-mode-active .madani-line--glyphs,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-line--ayah,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-line--glyphs,
  html body.memorisation-page .app .main.mushaf-mode-active .mushaf-page--madani .madani-line--ayah,
  html body.memorisation-page .app .main.mushaf-mode-active .mushaf-page--madani .madani-line--glyphs {
    display: contents !important;
    flex-flow: unset !important;
    flex-wrap: unset !important;
    justify-content: unset !important;
    align-self: unset !important;
    width: auto !important;
    max-width: none !important;
    margin-inline: unset !important;
    padding-inline: unset !important;
    white-space: normal !important;
    text-align: inherit !important;
    text-align-last: inherit !important;
    overflow: visible !important;
  }

  html body .app .main.mushaf-mode-active .mushaf-page--madani,
  html body.memorisation-page .app .main.mushaf-mode-active .mushaf-page--madani {
    display: block !important;
    direction: rtl !important;
    text-align: justify !important;
    text-align-last: justify !important;
    text-justify: inter-word !important;
    line-height: 1.75 !important;
  }

  html body .app .main.mushaf-mode-active .madani-page-sheet,
  html body .app .main.mushaf-mode-active .madani-page-sheet--unicode,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-page-sheet,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-page-sheet--unicode {
    display: contents !important;
    line-height: inherit !important;
  }

  html body .app .main.mushaf-mode-active .mushaf-page--madani {
    text-align-last: center !important;
  }

  html body .app .main.mushaf-mode-active .madani-word,
  html body .app .main.mushaf-mode-active .madani-word--unicode,
  html body .app .main.mushaf-mode-active .madani-word--fallback,
  html body .app .main.mushaf-mode-active .madani-basmala,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-word,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-word--unicode,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-word--fallback,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-basmala {
    display: inline !important;
    font-size: calc(clamp(3.15rem, 5.6vw, 4.5rem) * (var(--verse-font-percent, 150) * 0.01)) !important;
    line-height: 1.65 !important;
    margin-inline: 0.12em 0 !important;
    letter-spacing: 0 !important;
    word-spacing: normal !important;
    white-space: nowrap !important;
    vertical-align: baseline !important;
  }

  html body .app .main.mushaf-mode-active .madani-basmala,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-basmala {
    display: block !important;
  }

  html body .app .main.mushaf-mode-active .madani-word--glyph,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-word--glyph {
    font-size: calc(clamp(2.9rem, 5.1vw, 4.15rem) * (var(--verse-font-percent, 150) * 0.01)) !important;
    margin-inline: 0 !important;
  }

  @media (max-width: 767.98px) {
    html body .app .main.mushaf-mode-active .madani-word,
    html body .app .main.mushaf-mode-active .madani-word--unicode,
    html body .app .main.mushaf-mode-active .madani-word--fallback,
    html body .app .main.mushaf-mode-active .madani-word--glyph,
    html body .app .main.mushaf-mode-active .madani-basmala,
    html body.memorisation-page .app .main.mushaf-mode-active .madani-word,
    html body.memorisation-page .app .main.mushaf-mode-active .madani-word--unicode,
    html body.memorisation-page .app .main.mushaf-mode-active .madani-word--fallback,
    html body.memorisation-page .app .main.mushaf-mode-active .madani-word--glyph,
    html body.memorisation-page .app .main.mushaf-mode-active .madani-basmala {
      font-size: calc(clamp(2.15rem, 8.4vw, 3.05rem) * (var(--verse-font-percent, 150) * 0.01)) !important;
      line-height: 1.55 !important;
    }
  }

  html body .app .main.mushaf-mode-active .madani-line--basmala,
  html body .app .main.mushaf-mode-active .madani-line--basmala_ayah,
  html body .app .main.mushaf-mode-active .madani-line--basmala-ayah,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-line--basmala,
  html body.memorisation-page .app .main.mushaf-mode-active .madani-basmala {
    display: block !important;
    text-align: center !important;
    text-align-last: center !important;
  }
</style>
<script>
  (function () {
    function clearUnicodeMushafLine(line) {
      line.style.removeProperty('display')
      line.style.removeProperty('flex-wrap')
      line.style.removeProperty('white-space')
      line.style.removeProperty('width')
      line.style.removeProperty('max-width')
      line.style.removeProperty('align-self')
      line.style.removeProperty('margin-inline')
      line.style.removeProperty('box-sizing')
      line.style.removeProperty('overflow')
      line.style.removeProperty('justify-content')
    }

    function isUnicodeMushafAyahLine(line) {
      if (line.classList.contains('qpc-madani-line--ayah')) return false
      return line.classList.contains('madani-line--ayah') || line.classList.contains('madani-line--glyphs')
    }

    function stretchAyahLine(line) {
      if (!line) return
      if (isUnicodeMushafAyahLine(line)) {
        clearUnicodeMushafLine(line)
        return
      }
      var wasMeasuring = line.style.width === 'max-content'
      if (wasMeasuring) {
        line.style.setProperty('width', '100%', 'important')
        line.style.setProperty('max-width', '100%', 'important')
      }
      if (line.classList.contains('qpc-madani-line--surah_name')
        || line.classList.contains('qpc-madani-line--basmala')
        || line.classList.contains('qpc-madani-line--basmallah')
        || line.classList.contains('madani-line--basmala')
        || line.classList.contains('madani-line--surah_name')) return
      line.style.setProperty('display', 'flex', 'important')
      // Student reading keeps whole words visible at the readable font floor.
      var studentPhone = (window.innerWidth || 0) < 768 && line.classList.contains('qpc-madani-line--ayah') && line.closest('.student-practice-ui')
      line.style.setProperty('flex-wrap', studentPhone ? 'wrap' : 'nowrap', 'important')
      line.style.setProperty('white-space', 'nowrap', 'important')
      var mobile = (window.innerWidth || 0) < 768
      if (!mobile) {
        line.style.setProperty('overflow', 'visible', 'important')
      }
      line.style.setProperty('width', '100%', 'important')
      line.style.setProperty('max-width', '100%', 'important')
      line.style.setProperty('align-self', 'stretch', 'important')
      line.style.setProperty('margin-inline', '0', 'important')
      line.style.setProperty('box-sizing', 'border-box', 'important')
      var sparse = line.classList.contains('qpc-madani-line--sparse')
        || line.classList.contains('madani-line--sparse')
        || line.getAttribute('data-centered') === '1'
        || line.classList.contains('qpc-madani-line--centered')
      if (!sparse) {
        var words = line.querySelectorAll('.qpc-madani-word, .madani-word')
        var natural = 0
        for (var i = 0; i < words.length; i += 1) natural += words[i].offsetWidth || 0
        // Phone + desktop: centre short rows (≤8 words) or under-filled rows.
        // Phone ratio is looser (0.86) so dense tajweed rows still stretch.
        if (mobile) {
          var tajweedPage = !!(line.closest && line.closest('.qpc-madani-page--tajweed, .madani-page-sheet--tajweed'))
          var phoneRatio = tajweedPage ? 0.76 : 0.86
          sparse = (words.length > 0 && words.length <= 8 && (!(natural > 0) || !(line.clientWidth > 0)))
            || (natural > 0 && line.clientWidth > 0 && natural < line.clientWidth * phoneRatio)
        } else {
          var ratio = 0.96
          sparse = (words.length > 0 && words.length <= 8 && (!(natural > 0) || !(line.clientWidth > 0)))
            || (natural > 0 && line.clientWidth > 0 && natural < line.clientWidth * ratio)
        }
        line.classList.toggle('qpc-madani-line--sparse', sparse && line.classList.contains('qpc-madani-line--ayah'))
        line.classList.toggle('madani-line--sparse', sparse && (line.classList.contains('madani-line--ayah') || line.classList.contains('madani-line--glyphs')))
      } else if (line.classList.contains('qpc-madani-line--ayah')) {
        line.classList.add('qpc-madani-line--sparse')
      }
      line.style.removeProperty('justify-content')
      if (mobile && !sparse) {
        line.style.setProperty('width', '100%', 'important')
        line.style.setProperty('max-width', '100%', 'important')
        line.style.setProperty('margin-inline', '0', 'important')
      }
    }

    function containMushafRows() {
      var root = document.querySelector('.main.madani-qpc-mode-active, .main.mushaf-mode-active')
      if (!root) return
      root.querySelectorAll('.qpc-madani-line--ayah, .madani-line--ayah, .madani-line--glyphs').forEach(stretchAyahLine)
    }

    var lastWidth = 0
    var queued = false
    var timer = 0
    function schedule() {
      var width = window.innerWidth || 0
      if (lastWidth && Math.abs(width - lastWidth) < 4) return
      lastWidth = width
      if (queued) return
      queued = true
      window.clearTimeout(timer)
      timer = window.setTimeout(function () {
        queued = false
        containMushafRows()
      }, 160)
    }
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', schedule, { once: true })
    } else {
      schedule()
    }
    window.addEventListener('load', schedule)
    window.addEventListener('resize', schedule)

    // Surah title size: inject last so it beats Memorisation.mobile-grid.css (1.7/42px).
    function ensureSurahTitleSize() {
      var id = 'mutqin-surah-title-size-v3'
      var existing = document.getElementById(id)
      var css = [
        '@media (max-width: 767.98px) {',
        'html body.memorisation-page:not(.tools-panel-open) .app .main.madani-qpc-mode-active .qpc-madani-page .qpc-madani-surah-name,',
        'html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page .qpc-madani-surah-name,',
        'html.is-app-fullscreen body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-surah-name {',
        'font-size: 84px !important;',
        'line-height: 1.05 !important;',
        'overflow: visible !important;',
        '}',
        'html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--basmala,',
        'html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line--basmallah {',
        'margin-block-end: calc(var(--qpc-word-size, 24px) * 0.72) !important;',
        'padding-block-end: calc(var(--qpc-word-size, 24px) * 0.55) !important;',
        '}',
        '}'
      ].join('')
      if (existing) {
        existing.textContent = css
        document.head.appendChild(existing)
        return
      }
      var style = document.createElement('style')
      style.id = id
      style.textContent = css
      document.head.appendChild(style)
    }
    ensureSurahTitleSize()
    window.addEventListener('load', ensureSurahTitleSize)
    setTimeout(ensureSurahTitleSize, 50)
    setTimeout(ensureSurahTitleSize, 400)

    // Clean folio: Noto Naskh numerals + centered flanks (no second rule).
    function styleMadaniFolio(folio) {
      if (!folio || folio.nodeType !== 1) return
      var page = folio.closest('.qpc-madani-page')
      var ink = ''
      if (page) {
        ink = (window.getComputedStyle(page).getPropertyValue('--mushaf-reading-ink')
          || page.style.getPropertyValue('--mushaf-reading-ink')
          || window.getComputedStyle(page).getPropertyValue('--qpc-ink')
          || '').trim()
      }
      if (!ink) {
        ink = (window.getComputedStyle(document.documentElement).getPropertyValue('--mushaf-reading-ink') || '').trim()
      }
      if (!ink) ink = '#1b140d'
      // Theme ink on desktop + mobile (light / sepia / dark).
      folio.style.setProperty('color', ink, 'important')
      folio.style.setProperty('-webkit-text-fill-color', ink, 'important')
      folio.style.setProperty('opacity', '1', 'important')
      var number = folio.querySelector('.qpc-madani-page__folio-number')
      if (number) {
        number.style.setProperty('color', ink, 'important')
        number.style.setProperty('-webkit-text-fill-color', ink, 'important')
        number.style.setProperty('opacity', '1', 'important')
      }
      if (window.innerWidth >= 768) return
      var wordPx = 24
      if (page) {
        var raw = window.getComputedStyle(page).getPropertyValue('--qpc-word-size')
          || page.style.getPropertyValue('--qpc-word-size')
        var parsed = parseFloat(raw)
        if (parsed > 0) wordPx = parsed
      }
      var folioPx = Math.max(22, Math.round(wordPx * 1.05))
      folio.style.setProperty('display', 'flex', 'important')
      folio.style.setProperty('flex-direction', 'column', 'important')
      folio.style.setProperty('align-items', 'center', 'important')
      folio.style.setProperty('justify-content', 'flex-start', 'important')
      folio.style.setProperty('flex', '0 0 auto', 'important')
      folio.style.setProperty('margin-top', '0.35rem', 'important')
      folio.style.setProperty('margin-bottom', '0', 'important')
      folio.style.setProperty('padding', '0.15rem 0 1.55rem', 'important')
      folio.style.setProperty('min-height', '0', 'important')
      folio.style.setProperty('height', 'auto', 'important')
      folio.style.setProperty('max-height', 'none', 'important')
      folio.style.setProperty('font-family', '"Noto Naskh Arabic", "Scheherazade New", "Amiri", serif', 'important')
      folio.style.setProperty('font-size', folioPx + 'px', 'important')
      folio.style.setProperty('line-height', '1', 'important')
      folio.style.setProperty('border', '0', 'important')
      folio.style.setProperty('border-bottom', '0', 'important')
      folio.style.setProperty('box-shadow', 'none', 'important')
      if (number) {
        number.style.setProperty('display', 'inline-flex', 'important')
        number.style.setProperty('flex-direction', 'row', 'important')
        number.style.setProperty('align-items', 'center', 'important')
        number.style.setProperty('justify-content', 'center', 'important')
        number.style.setProperty('gap', '0.65rem', 'important')
        number.style.setProperty('font-family', '"Noto Naskh Arabic", "Scheherazade New", "Amiri", serif', 'important')
        number.style.setProperty('font-size', folioPx + 'px', 'important')
        number.style.setProperty('font-weight', '600', 'important')
        number.style.setProperty('line-height', '1', 'important')
        number.style.setProperty('letter-spacing', '0.12em', 'important')
        number.style.setProperty('direction', 'ltr', 'important')
        number.style.setProperty('unicode-bidi', 'isolate', 'important')
      }
      var sheet = page && page.querySelector('.qpc-madani-page__sheet')
      if (sheet) sheet.style.setProperty('padding-bottom', '0.02rem', 'important')
    }

    function ensureMadaniFolioChrome() {
      var stale = document.getElementById('mutqin-madani-folio-size-v1')
      if (stale) stale.remove()
      var stale2 = document.getElementById('mutqin-madani-folio-size-v2')
      if (stale2) stale2.remove()
      var stale3 = document.getElementById('mutqin-madani-folio-size-v3')
      if (stale3) stale3.remove()
      var stale4 = document.getElementById('mutqin-madani-folio-size-v4')
      if (stale4) stale4.remove()
      var stale5 = document.getElementById('mutqin-madani-folio-size-v5')
      if (stale5) stale5.remove()
      var stale6 = document.getElementById('mutqin-madani-folio-size-v6')
      if (stale6) stale6.remove()
      var id = 'mutqin-madani-folio-size-v7'
      var existing = document.getElementById(id)
      var css = [
        '@media (max-width: 767.98px) {',
        'html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio,',
        'html body.memorisation-page .app .qpc-madani-page__folio {',
        'display:flex !important;flex-direction:column !important;align-items:center !important;',
        'margin:0.35rem 0 0 !important;padding:0.15rem 0 1.55rem !important;height:auto !important;',
        'font-family:"Noto Naskh Arabic","Scheherazade New","Amiri",serif !important;',
        'font-size:max(1.25rem, calc(var(--qpc-word-size, 24px) * 1.05)) !important;',
        'line-height:1 !important;border:0 !important;box-shadow:none !important;',
        'color:var(--mushaf-reading-ink, var(--qpc-ink, #1b140d)) !important;',
        '-webkit-text-fill-color:var(--mushaf-reading-ink, var(--qpc-ink, #1b140d)) !important;',
        '}',
        'html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio::after,',
        'html body.memorisation-page .app .qpc-madani-page__folio::after {',
        'content:none !important;display:none !important;',
        '}',
        'html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number,',
        'html body.memorisation-page .app .qpc-madani-page__folio-number {',
        'display:inline-flex !important;flex-direction:row !important;align-items:center !important;justify-content:center !important;gap:0.65rem !important;',
        'font-family:"Noto Naskh Arabic","Scheherazade New","Amiri",serif !important;',
        'font-size:max(1.25rem, calc(var(--qpc-word-size, 24px) * 1.05)) !important;',
        'font-weight:600 !important;letter-spacing:0.12em !important;line-height:1 !important;',
        'direction:ltr !important;unicode-bidi:isolate !important;color:inherit !important;-webkit-text-fill-color:inherit !important;opacity:1 !important;',
        '}',
        'html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number::before,',
        'html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number::after,',
        'html body.memorisation-page .app .qpc-madani-page__folio-number::before,',
        'html body.memorisation-page .app .qpc-madani-page__folio-number::after {',
        'content:"" !important;display:block !important;width:1.55rem !important;height:1.5px !important;',
        'flex:0 0 auto !important;align-self:center !important;margin:0 !important;border-radius:1px !important;',
        'background:currentColor !important;opacity:0.7 !important;transform:translateY(0.02em) !important;',
        '}',
        'html body .app .main.madani-qpc-mode-active .qpc-madani-session-scroll__page + .qpc-madani-session-scroll__page .qpc-madani-page__sheet {',
        'padding-top:0.85rem !important;',
        '}',
        '}',
        'html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio,',
        'html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number,',
        'html body.memorisation-page .app .qpc-madani-page__folio,',
        'html body.memorisation-page .app .qpc-madani-page__folio-number {',
        'color:var(--mushaf-reading-ink, var(--qpc-ink, #1b140d)) !important;',
        '-webkit-text-fill-color:var(--mushaf-reading-ink, var(--qpc-ink, #1b140d)) !important;opacity:1 !important;',
        '}',
        'html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number::before,',
        'html body .app .main.madani-qpc-mode-active .qpc-madani-page__folio-number::after,',
        'html body.memorisation-page .app .qpc-madani-page__folio-number::before,',
        'html body.memorisation-page .app .qpc-madani-page__folio-number::after {',
        'background:currentColor !important;opacity:0.7 !important;',
        '}'
      ].join('')
      if (existing) {
        existing.textContent = css
        document.head.appendChild(existing)
      } else {
        var style = document.createElement('style')
        style.id = id
        style.textContent = css
        document.head.appendChild(style)
      }
      document.querySelectorAll('.qpc-madani-page__folio').forEach(styleMadaniFolio)
    }

    var folioChromeTimer = 0
    function scheduleMadaniFolioChrome() {
      window.clearTimeout(folioChromeTimer)
      folioChromeTimer = window.setTimeout(ensureMadaniFolioChrome, 80)
    }
    ensureMadaniFolioChrome()
    window.addEventListener('load', ensureMadaniFolioChrome)
    window.addEventListener('resize', scheduleMadaniFolioChrome)
    if (typeof MutationObserver !== 'undefined') {
      var themeFolioObserver = new MutationObserver(scheduleMadaniFolioChrome)
      themeFolioObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] })
      var appEl = document.querySelector('.app')
      if (appEl) themeFolioObserver.observe(appEl, { attributes: true, attributeFilter: ['data-theme'] })
    }
    setTimeout(ensureMadaniFolioChrome, 50)
    setTimeout(ensureMadaniFolioChrome, 400)
    setTimeout(ensureMadaniFolioChrome, 1200)
    if (typeof MutationObserver !== 'undefined') {
      var folioObserver = new MutationObserver(function (records) {
        for (var i = 0; i < records.length; i += 1) {
          var nodes = records[i].addedNodes
          for (var j = 0; j < nodes.length; j += 1) {
            var node = nodes[j]
            if (!node || node.nodeType !== 1) continue
            if (
              (node.classList && (
                node.classList.contains('qpc-madani-page__folio')
                || node.classList.contains('qpc-madani-page')
                || node.classList.contains('qpc-madani-session-scroll__page')
              ))
              || (node.querySelector && node.querySelector('.qpc-madani-page__folio'))
            ) {
              scheduleMadaniFolioChrome()
              return
            }
          }
        }
      })
      folioObserver.observe(document.documentElement, { childList: true, subtree: true })
    }
  })()
</script>
<!-- mutqin-bottom-chrome-v196 -->
<script id="mutqin-bottom-chrome-v196">
  (function () {
    function themeKey() {
      var app = document.querySelector('.app[data-theme], .madani-fullscreen-bar[data-theme]');
      return (app && app.getAttribute('data-theme')) || document.documentElement.getAttribute('data-theme') || 'light';
    }

    function glassChrome(theme) {
      if (theme === 'dark') {
        return {
          glass:
            'linear-gradient(165deg, rgba(80, 70, 60, 0.48) 0%, rgba(40, 34, 30, 0.34) 45%, rgba(22, 19, 17, 0.28) 100%)',
          blur: 'blur(44px) saturate(1.9) brightness(1.08)',
          shadow:
            '0 1.5px 0 rgba(255, 255, 255, 0.22) inset, 0 -0.5px 0 rgba(255, 255, 255, 0.06) inset, 0 16px 42px rgba(0, 0, 0, 0.4), 0 4px 14px rgba(0, 0, 0, 0.22)',
          border: 'rgba(255, 255, 255, 0.34)',
        };
      }
      if (theme === 'sepia') {
        return {
          glass:
            'linear-gradient(165deg, rgba(255, 250, 240, 0.7) 0%, rgba(255, 248, 236, 0.3) 40%, rgba(247, 239, 226, 0.2) 100%)',
          blur: 'blur(44px) saturate(2.05) brightness(1.06)',
          shadow:
            '0 1.5px 0 rgba(255, 255, 255, 0.7) inset, 0 -0.5px 0 rgba(255, 255, 255, 0.18) inset, 0 14px 40px rgba(60, 40, 18, 0.15), 0 4px 14px rgba(60, 40, 18, 0.07)',
          border: 'rgba(255, 252, 244, 0.76)',
        };
      }
      return {
        glass:
          'linear-gradient(165deg, rgba(255, 255, 255, 0.72) 0%, rgba(255, 255, 255, 0.28) 38%, rgba(255, 253, 249, 0.18) 100%)',
        blur: 'blur(44px) saturate(2.05) brightness(1.06)',
        shadow:
          '0 1.5px 0 rgba(255, 255, 255, 0.82) inset, 0 -0.5px 0 rgba(255, 255, 255, 0.2) inset, 0 14px 40px rgba(28, 20, 12, 0.16), 0 4px 14px rgba(28, 20, 12, 0.08)',
        border: 'rgba(255, 255, 255, 0.72)',
      };
    }

    function applyBottomChrome() {
      if (window.__mutqinReciterPickerOpen) return;
      var theme = themeKey();
      var chrome = glassChrome(theme);
      var insetL = 'max(0.7rem, env(safe-area-inset-left, 0px))';
      var insetR = 'max(0.7rem, env(safe-area-inset-right, 0px))';
      var insetB = 'max(0.65rem, env(safe-area-inset-bottom, 0px))';
      var bars = document.querySelectorAll(
        '.workspace-recite-dock.workspace-reading-bottom-bar, .workspace-reading-bottom-bar.workspace-recite-dock--mobile, .madani-fullscreen-bar--mobile:not(.madani-fullscreen-bar--top)'
      );
      bars.forEach(function (bar) {
        if (!(bar instanceof HTMLElement)) return;
        bar.style.setProperty('--mq-bottom-bar-glass', chrome.glass);
        bar.style.setProperty('--mq-bottom-bar-glass-shadow', chrome.shadow);
        bar.style.setProperty('--mq-bottom-bar-glass-blur', chrome.blur);
        bar.style.setProperty('--mq-bottom-bar-glass-border', chrome.border);
        bar.style.setProperty('position', 'fixed', 'important');
        bar.style.setProperty('top', 'auto', 'important');
        bar.style.setProperty('left', insetL, 'important');
        bar.style.setProperty('right', insetR, 'important');
        bar.style.setProperty('bottom', insetB, 'important');
        bar.style.setProperty('inset-inline-start', insetL, 'important');
        bar.style.setProperty('inset-inline-end', insetR, 'important');
        bar.style.setProperty('width', 'auto', 'important');
        bar.style.setProperty('margin', '0', 'important');
        bar.style.setProperty('transform', 'none', 'important');
        bar.style.setProperty('background', chrome.glass, 'important');
        bar.style.setProperty('border', '1px solid ' + chrome.border, 'important');
        bar.style.setProperty('border-radius', '999px', 'important');
        bar.style.setProperty('box-shadow', chrome.shadow, 'important');
        bar.style.setProperty('-webkit-backdrop-filter', chrome.blur, 'important');
        bar.style.setProperty('backdrop-filter', chrome.blur, 'important');
        bar.style.setProperty('isolation', 'isolate', 'important');
        bar.style.setProperty('min-height', '3.7rem', 'important');
        bar.style.setProperty('z-index', '1040', 'important');
      });

      document.querySelectorAll('.madani-fullscreen-bar__recite, .workspace-reading-bottom-bar__recite-btn').forEach(function (btn) {
        if (!(btn instanceof HTMLElement)) return;
        btn.style.setProperty('width', '46px', 'important');
        btn.style.setProperty('height', '46px', 'important');
        btn.style.setProperty('min-width', '46px', 'important');
        btn.style.setProperty('min-height', '46px', 'important');
        btn.style.setProperty('max-width', '46px', 'important');
        btn.style.setProperty('max-height', '46px', 'important');
        btn.classList.add('is-animated');
      });
    }

    var bottomChromeTimer = 0;
    function scheduleBottomChrome() {
      window.clearTimeout(bottomChromeTimer);
      bottomChromeTimer = window.setTimeout(applyBottomChrome, 150);
    }

    window.__mutqinApplyBottomChrome = applyBottomChrome;
    window.addEventListener('resize', scheduleBottomChrome);
    window.addEventListener('mutqin:app-mounted', scheduleBottomChrome);
    if (document.documentElement.dataset.mutqinAppMounted === '1') {
      scheduleBottomChrome();
    }
    window.setTimeout(scheduleBottomChrome, 400);
    window.setTimeout(scheduleBottomChrome, 1200);
    if (typeof MutationObserver !== 'undefined') {
      var themeChromeObserver = new MutationObserver(scheduleBottomChrome);
      themeChromeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
      var appThemeEl = document.querySelector('.app');
      if (appThemeEl) {
        themeChromeObserver.observe(appThemeEl, { attributes: true, attributeFilter: ['data-theme'] });
      }
    }
  })();
</script>
@endif
<style id="mutqin-final-mobile-polish-v2">
  @media (max-width: 767.98px) {
    html body .app .workspace-recite-dock.workspace-reading-bottom-bar,
    html body .app .workspace-recite-dock--mobile.workspace-reading-bottom-bar,
    html body .madani-fullscreen-bar--mobile:not(.madani-fullscreen-bar--top) {
      bottom: calc(env(safe-area-inset-bottom, 0px) + 1.1rem) !important;
      inset-block-end: calc(env(safe-area-inset-bottom, 0px) + 1.1rem) !important;
    }

    /* Transparent liquid glass: blur the page behind the dock without tinting it. */
    html body .app .workspace-recite-dock.workspace-reading-bottom-bar,
    html body .app .workspace-recite-dock--mobile.workspace-reading-bottom-bar,
    html body .madani-fullscreen-bar--mobile:not(.madani-fullscreen-bar--top) {
      background: transparent !important;
      border: 0 !important;
      box-shadow: none !important;
      -webkit-backdrop-filter: blur(44px) saturate(1.8) !important;
      backdrop-filter: blur(44px) saturate(1.8) !important;
    }
    html body .app .workspace-reading-bottom-bar__shell,
    html body .madani-fullscreen-bar--mobile:not(.madani-fullscreen-bar--top) .madani-fullscreen-bar__shell {
      background: transparent !important;
      box-shadow: none !important;
    }

    /* Give every stacked card a dependable content gutter. */
    html body .app .workspace-reading-surface--stacked .verse-card,
    html body .app .workspace-reading-surface--stacked .verse-card > * {
      box-sizing: border-box !important;
    }
    html body .app .workspace-reading-surface--stacked .verse-card {
      padding-inline: 1.15rem !important;
    }
    html body .app .workspace-reading-surface--stacked .verse-arabic,
    html body .app .workspace-reading-surface--stacked .verse-header,
    html body .app .workspace-reading-surface--stacked .verse-aid-block {
      max-width: 100% !important;
      padding-inline: 0 !important;
    }

    /* Keep the pulse visible even when the Vue animation state is false. */
    html body .app .workspace-reading-bottom-bar__recite-btn {
      position: relative !important;
      overflow: visible !important;
      isolation: isolate !important;
    }
    html body .app .workspace-reading-bottom-bar__recite-btn::before,
    html body .app .workspace-reading-bottom-bar__recite-btn::after {
      content: "" !important;
      display: block !important;
      position: absolute !important;
      inset: -7px !important;
      border: 2px solid #39c985 !important;
      border-radius: 50% !important;
      pointer-events: none !important;
      z-index: 0 !important;
      opacity: 0 !important;
      animation: mutqin-recite-pulse-final 2.2s ease-out infinite !important;
    }
    html body .app .workspace-reading-bottom-bar__recite-btn::after {
      animation-delay: 1.1s !important;
    }
    html body .app .workspace-reading-bottom-bar__recite-btn > .workspace-reading-bottom-bar__recite-ring {
      display: block !important;
      position: absolute !important;
      inset: -6px !important;
      width: auto !important;
      height: auto !important;
      border: 2px solid #3fca86 !important;
      border-radius: 50% !important;
      opacity: 0 !important;
      pointer-events: none !important;
      z-index: 0 !important;
      animation: mutqin-reading-recite-ring-v2 2.1s cubic-bezier(0.18, 0.72, 0.24, 1) infinite !important;
    }
    html body .app .workspace-reading-bottom-bar__recite-btn > .workspace-reading-bottom-bar__recite-ring--mid { animation-delay: .7s !important; }
    html body .app .workspace-reading-bottom-bar__recite-btn > .workspace-reading-bottom-bar__recite-ring--delayed { animation-delay: 1.4s !important; }
    html body .app .workspace-reading-bottom-bar__recite-btn > i {
      position: absolute !important;
      inset: 0 !important;
      z-index: 2 !important;
      display: flex !important;
      align-items: center !important;
      justify-content: center !important;
      width: 100% !important;
      height: 100% !important;
      margin: 0 !important;
      padding: 0 !important;
      line-height: 1 !important;
      text-align: center !important;
      transform: none !important;
      animation: none !important;
    }
    html body .app .workspace-reading-bottom-bar__recite-btn > span:not(.workspace-reading-bottom-bar__recite-ring):not(.sr-only) {
      position: relative !important;
      z-index: 1 !important;
    }
    html body .app .workspace-reading-bottom-bar__recite-btn > .sr-only {
      position: absolute !important;
      width: 1px !important;
      height: 1px !important;
      margin: -1px !important;
      overflow: hidden !important;
      clip: rect(0, 0, 0, 0) !important;
      clip-path: inset(50%) !important;
      white-space: nowrap !important;
      border: 0 !important;
      padding: 0 !important;
    }
  }

  @keyframes mutqin-recite-pulse-final {
    0% { opacity: .78; transform: scale(.92); }
    55% { opacity: .3; transform: scale(1.2); }
    100% { opacity: 0; transform: scale(1.45); }
  }
</style>
@if(request()->routeIs('memorisation', 'memorisation.demo'))
<style id="mutqin-memorisation-session-chrome-final">
  /* Keep the session header quiet: title, metadata, action. */
  html body .app .workspace-shell-head-toolbar > .workspace-shell-copy {
    gap: 1rem !important;
  }

  html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-main-title,
  html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-copy h1.workspace-shell-main-title {
    font-family: "Cormorant Garamond", "Source Serif 4", Georgia, serif !important;
    font-size: clamp(1.2rem, 1rem + 0.55vw, 1.65rem) !important;
    font-weight: 600 !important;
    line-height: 1.2 !important;
    padding-block: 0 !important;
  }

  html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-surah-en {
    font-family: "Cormorant Garamond", "Source Serif 4", Georgia, serif !important;
  }

  html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-surah-ar {
    font-family: "Amiri Quran", "Amiri", "Noto Naskh Arabic", serif !important;
    font-size: 1.08em !important;
    font-weight: 400 !important;
    transform: translateY(-0.08em) !important;
  }

  html body .app .workspace-shell-head:not(.is-idle) .workspace-shell-main-title::after {
    display: none !important;
  }

  /* Resume/Pause + End: one shared chip size on every viewport. */
  html body.memorisation-page .app .workspace-shell .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) {
    display: grid !important;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) !important;
    align-items: stretch !important;
    gap: 0.45rem !important;
  }

  html body.memorisation-page .app .workspace-shell .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) > .session-primary-action,
  html body.memorisation-page .app .workspace-shell .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) > .session-primary-action[style],
  html body.memorisation-page .app .workspace-shell .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) > .action-btn-exit,
  html body.memorisation-page .app .workspace-shell .top-card-session-cluster.has-paired-actions :is(.session-primary-action, .action-btn-exit),
  html body.memorisation-page .app .workspace-shell .top-card-session-cluster.has-paired-actions .session-primary-action[style] {
    box-sizing: border-box !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    width: 100% !important;
    min-width: 0 !important;
    max-width: none !important;
    height: var(--primary-action-min-height, 2.45rem) !important;
    min-height: var(--primary-action-min-height, 2.45rem) !important;
    max-height: var(--primary-action-min-height, 2.45rem) !important;
    block-size: var(--primary-action-min-height, 2.45rem) !important;
    min-block-size: var(--primary-action-min-height, 2.45rem) !important;
    max-block-size: var(--primary-action-min-height, 2.45rem) !important;
    margin: 0 !important;
    padding: 0 var(--primary-action-padding-x, 0.85rem) !important;
    gap: var(--primary-action-gap, 0.35rem) !important;
    border-radius: var(--primary-action-radius, 999px) !important;
    border-width: 1.5px !important;
    border-style: solid !important;
    font-size: var(--primary-action-font-size, 0.8rem) !important;
    font-weight: var(--primary-action-font-weight, 600) !important;
    line-height: 1 !important;
    letter-spacing: 0 !important;
    box-shadow: none !important;
    align-self: stretch !important;
    justify-self: stretch !important;
    flex: 1 1 0 !important;
  }

  html body.memorisation-page .app .workspace-shell .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) > :is(.session-primary-action, .action-btn-exit) > i,
  html body.memorisation-page .app .workspace-shell .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) > :is(.session-primary-action, .action-btn-exit) > span {
    font-size: inherit !important;
    line-height: 1 !important;
  }

  /*
   * Mobile session card only. Desktop toolbar is unchanged.
   * Icons stay on row 1 in both states so collapse does not move them.
   * Collapsed is exactly two rows: title+icons, then centered Resume.
   * Expanded inserts the pills between those rows.
   */
  @media (max-width: 767.98px) {
    html body.memorisation-page .app .workspace-shell .workspace-shell-head:not(.is-idle) > .workspace-shell-head-toolbar,
    html body.memorisation-page .app .workspace-shell .workspace-shell-head:not(.is-idle) > .workspace-shell-head-toolbar:has(> .workspace-shell-progress-pills) {
      position: relative !important;
      display: grid !important;
      grid-template-columns: minmax(0, 1fr) !important;
      grid-template-rows: auto auto auto !important;
      grid-template-areas:
        "copy"
        "pills"
        "resume" !important;
      align-items: center !important;
      justify-items: stretch !important;
      column-gap: 0 !important;
      row-gap: 0.55rem !important;
      width: 100% !important;
      max-width: 100% !important;
      overflow: visible !important;
    }

    html body.memorisation-page .app .workspace-shell-head-toolbar > .workspace-shell-copy,
    html body.memorisation-page .app .workspace-shell-head-toolbar:has(> .workspace-shell-progress-pills) > .workspace-shell-copy {
      grid-area: copy !important;
      grid-column: 1 !important;
      grid-row: 1 !important;
      display: block !important;
      width: 100% !important;
      max-width: 100% !important;
      min-width: 0 !important;
      overflow: hidden !important;
      align-self: center !important;
    }

    html body.memorisation-page .app .workspace-shell-head:not(.is-idle) .workspace-shell-overview-toggle.workspace-shell-main-title {
      display: flex !important;
      flex-flow: row nowrap !important;
      align-items: center !important;
      justify-content: flex-start !important;
      gap: 0.35rem !important;
      width: 100% !important;
      max-width: 100% !important;
      min-width: 0 !important;
      min-height: 2.35rem !important;
      overflow: hidden !important;
    }

    html body.memorisation-page .app .workspace-shell-head:not(.is-idle) .workspace-shell-overview-toggle__text,
    html body.memorisation-page .app .workspace-shell-head:not(.is-idle) .workspace-shell-main-title.mutqin-surah-bilingual,
    html body.memorisation-page .app .workspace-shell-head:not(.is-idle) h1.mutqin-surah-bilingual {
      display: flex !important;
      flex-flow: row nowrap !important;
      align-items: baseline !important;
      width: auto !important;
      max-width: 100% !important;
      min-width: 0 !important;
      overflow: hidden !important;
      white-space: nowrap !important;
      text-overflow: clip !important;
    }

    html body.memorisation-page .app .workspace-shell-head:not(.is-idle) .workspace-shell-overview-toggle__text {
      flex: 1 1 auto !important;
    }

    html body.memorisation-page .app .workspace-shell-head:not(.is-idle) .workspace-shell-overview-toggle__chevron {
      flex: 0 0 auto !important;
      margin-inline-start: 0.15rem !important;
    }

    html body.memorisation-page .app .workspace-shell-head:not(.is-idle) .workspace-shell-surah-en,
    html body.memorisation-page .app .workspace-shell-head:not(.is-idle) .workspace-shell-surah-ar,
    html body.memorisation-page .app .workspace-shell-head:not(.is-idle) .workspace-shell-surah-sep {
      flex: 0 0 auto !important;
      overflow: visible !important;
      max-width: none !important;
      text-overflow: clip !important;
    }

    html body.memorisation-page .app .workspace-shell-head-toolbar > .workspace-shell-progress-pills,
    html body.memorisation-page .app .workspace-shell-head-toolbar:has(> .workspace-shell-progress-pills) > .workspace-shell-progress-pills {
      grid-area: pills !important;
      grid-column: 1 / -1 !important;
      grid-row: 2 !important;
      display: flex !important;
      flex-flow: row nowrap !important;
      align-items: center !important;
      gap: 0.32rem !important;
      width: 100% !important;
      max-width: 100% !important;
      min-width: 0 !important;
      margin: 0 !important;
      padding: 0 !important;
      overflow-x: auto !important;
      overflow-y: hidden !important;
      -webkit-overflow-scrolling: touch !important;
      scrollbar-width: none !important;
    }

    html body.memorisation-page .app .workspace-shell-head-toolbar > .workspace-shell-progress-pills::-webkit-scrollbar {
      display: none !important;
      height: 0 !important;
    }

    html body.memorisation-page .app .workspace-shell-head-toolbar > .workspace-shell-head-utility-row,
    html body.memorisation-page .app .workspace-shell-head-toolbar:has(> .workspace-shell-progress-pills) > .workspace-shell-head-utility-row {
      display: block !important;
      grid-area: resume !important;
      grid-column: 1 !important;
      grid-row: 3 !important;
      position: static !important;
      width: 100% !important;
      max-width: 100% !important;
      min-width: 0 !important;
      margin: 0 !important;
      pointer-events: auto !important;
    }

    html body.memorisation-page .app .workspace-shell-head-utility-row > .workspace-shell-actions,
    html body.memorisation-page .app .workspace-shell-head-utility-row > .workspace-shell-head-actions,
    html body.memorisation-page .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed:not(.is-idle-card) .workspace-shell-head-utility-row > .workspace-shell-actions,
    html body.memorisation-page .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed:not(.is-idle-card) .workspace-shell-head-utility-row > .workspace-shell-head-actions {
      display: flex !important;
      flex-flow: row nowrap !important;
      align-items: center !important;
      justify-content: center !important;
      width: 100% !important;
      max-width: 100% !important;
      min-width: 0 !important;
      margin: 0 !important;
      pointer-events: auto !important;
    }

    html body.memorisation-page .app .workspace-shell-head-utility-row .action-buttons-group,
    html body.memorisation-page .app .workspace-shell-head-utility-row .action-buttons-group.w-100,
    html body.memorisation-page .app .workspace-shell-head-utility-row .top-card-session-cluster,
    html body.memorisation-page .app .workspace-shell-head-utility-row .top-card-session-cluster.w-100,
    html body.memorisation-page .app .workspace-shell-head-utility-row .top-card-session-actions,
    html body.memorisation-page .app .workspace-shell-head-utility-row .top-card-session-actions.w-100 {
      display: flex !important;
      flex-flow: row nowrap !important;
      align-items: center !important;
      justify-content: center !important;
      grid-area: auto !important;
      grid-column: auto !important;
      grid-row: auto !important;
      width: 100% !important;
      max-width: 100% !important;
      min-width: 0 !important;
      margin: 0 !important;
    }

    /* Solo Resume (no End): keep it prominent and centered. */
    html body.memorisation-page .app .workspace-shell-head-utility-row .top-card-session-actions:not(.has-paired-actions) > .session-primary-action,
    html body.memorisation-page .app .workspace-shell-head-utility-row .top-card-session-actions:not(.has-paired-actions) > .session-primary-action[style],
    html body.memorisation-page .app .workspace-shell-head-utility-row .top-card-session-cluster:not(.has-paired-actions) .session-primary-action {
      width: auto !important;
      min-width: 12.75rem !important;
      max-width: none !important;
      flex: 0 0 auto !important;
      align-self: center !important;
      justify-self: center !important;
      height: 3rem !important;
      min-height: 3rem !important;
      max-height: 3rem !important;
      block-size: 3rem !important;
      min-block-size: 3rem !important;
      max-block-size: 3rem !important;
      padding: 0 1.7rem !important;
      font-size: 1.05rem !important;
      font-weight: 650 !important;
      letter-spacing: 0.01em !important;
      box-shadow: 0 10px 22px rgba(92, 54, 28, 0.24) !important;
    }

    /* Paired Resume/Pause + End: identical chip geometry. */
    html body.memorisation-page .app .workspace-shell-head-utility-row .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) {
      display: grid !important;
      grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) !important;
      align-items: stretch !important;
      gap: 0.45rem !important;
      width: 100% !important;
    }

    html body.memorisation-page .app .workspace-shell-head-utility-row .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) > .session-primary-action,
    html body.memorisation-page .app .workspace-shell-head-utility-row .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) > .session-primary-action[style],
    html body.memorisation-page .app .workspace-shell-head-utility-row .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) > .action-btn-exit,
    html body.memorisation-page .app .workspace-shell-head-utility-row .top-card-session-cluster.has-paired-actions :is(.session-primary-action, .action-btn-exit) {
      box-sizing: border-box !important;
      display: inline-flex !important;
      align-items: center !important;
      justify-content: center !important;
      width: 100% !important;
      min-width: 0 !important;
      max-width: none !important;
      height: 2.75rem !important;
      min-height: 2.75rem !important;
      max-height: 2.75rem !important;
      block-size: 2.75rem !important;
      min-block-size: 2.75rem !important;
      max-block-size: 2.75rem !important;
      margin: 0 !important;
      padding: 0 0.95rem !important;
      gap: 0.35rem !important;
      border-radius: 999px !important;
      border-width: 1.5px !important;
      border-style: solid !important;
      font-size: 0.92rem !important;
      font-weight: 600 !important;
      line-height: 1 !important;
      letter-spacing: 0 !important;
      box-shadow: none !important;
      align-self: stretch !important;
      justify-self: stretch !important;
      flex: 1 1 0 !important;
    }

    html body.memorisation-page .app .workspace-shell-head-utility-row .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) > :is(.session-primary-action, .action-btn-exit) > i,
    html body.memorisation-page .app .workspace-shell-head-utility-row .top-card-session-actions.has-paired-actions:not(.post-session-choice-pair) > :is(.session-primary-action, .action-btn-exit) > span {
      font-size: inherit !important;
      line-height: 1 !important;
    }

    html body.memorisation-page .app .workspace-shell-head-utility-row > .top-card-icon-controls,
    html body.memorisation-page .app .workspace-shell-head-toolbar > .workspace-shell-head-utility-row > .top-card-icon-controls,
    html body.memorisation-page .app .workspace-shell-head-toolbar:has(> .workspace-shell-progress-pills) > .workspace-shell-head-utility-row > .top-card-icon-controls,
    html body.memorisation-page .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed .workspace-shell-head-utility-row > .top-card-icon-controls,
    html body.memorisation-page .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed:not(.is-idle-card) .workspace-shell-head-utility-row > .top-card-icon-controls {
      display: inline-flex !important;
      flex-flow: row nowrap !important;
      align-items: center !important;
      justify-content: flex-end !important;
      position: absolute !important;
      top: 0 !important;
      inset-inline-end: 0 !important;
      z-index: 3 !important;
      width: max-content !important;
      max-width: none !important;
      min-width: max-content !important;
      height: 2.35rem !important;
      margin: 0 !important;
      padding: 0 !important;
      pointer-events: auto !important;
      white-space: nowrap !important;
    }

    html body.memorisation-page .app .workspace-shell-head-toolbar > .workspace-shell-copy {
      padding-inline-end: 7.6rem !important;
    }

    html body.memorisation-page .app .workspace-shell .workspace-shell-head .workspace-shell-head-toolbar .workspace-shell-head-utility-row .action-buttons-group .top-card-session-cluster.w-100 > .top-card-session-actions,
    html body.memorisation-page .app .workspace-shell .workspace-shell-head .workspace-shell-head-toolbar .workspace-shell-head-utility-row .action-buttons-group .top-card-session-cluster.w-100 > .top-card-session-actions.w-100,
    html body.memorisation-page .app .workspace-shell .workspace-shell-head .workspace-shell-head-toolbar .workspace-shell-head-utility-row .top-card-session-cluster.w-100 > .top-card-session-actions.w-100 {
      display: flex !important;
      pointer-events: auto !important;
    }

    html body.memorisation-page .app .workspace-shell .workspace-shell-head .workspace-shell-head-toolbar .workspace-shell-head-utility-row .top-card-session-cluster.w-100 > .top-card-session-actions.has-paired-actions,
    html body.memorisation-page .app .workspace-shell .workspace-shell-head .workspace-shell-head-toolbar .workspace-shell-head-utility-row .top-card-session-cluster.w-100 > .top-card-session-actions.has-paired-actions.w-100 {
      display: grid !important;
      grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) !important;
      pointer-events: auto !important;
    }

    html body.memorisation-page .app .workspace-shell-head-utility-row .session-primary-action,
    html body.memorisation-page .app .workspace-shell-head-utility-row .action-btn-exit,
    html body.memorisation-page .app .workspace-shell .workspace-shell-head button.session-primary-action,
    html body.memorisation-page .app .workspace-shell .workspace-shell-head button.action-btn-exit {
      pointer-events: auto !important;
      position: relative !important;
      z-index: 6 !important;
      touch-action: manipulation !important;
      cursor: pointer !important;
      -webkit-tap-highlight-color: transparent !important;
    }

    html body.memorisation-page .app .workspace-shell .session-primary-action > span,
    html body.memorisation-page .app .workspace-shell .session-primary-action > i,
    html body.memorisation-page .app .workspace-shell .action-btn-exit > span,
    html body.memorisation-page .app .workspace-shell .action-btn-exit > i {
      position: static !important;
      width: auto !important;
      height: auto !important;
      min-width: 0 !important;
      min-height: 0 !important;
      margin: 0 !important;
      overflow: visible !important;
      clip: auto !important;
      clip-path: none !important;
      pointer-events: none !important;
    }

    html body.memorisation-page .app .workspace-shell-head-utility-row > .top-card-icon-controls > *,
    html body.memorisation-page .app .top-card-icon-controls .top-card-setup-trigger,
    html body.memorisation-page .app .top-card-icon-controls .top-card-search-trigger,
    html body.memorisation-page .app .top-card-icon-controls .top-card-menu-wrap,
    html body.memorisation-page .app .top-card-icon-controls .top-card-ellipsis {
      flex: 0 0 auto !important;
      float: none !important;
    }

    html body.memorisation-page .app .workspace-shell-head-utility-row > .top-card-session-hr,
    html body.memorisation-page .app .workspace-shell-head-toolbar > .workspace-shell-head-utility-row > .top-card-session-hr,
    html body.memorisation-page .app .workspace-shell-head-toolbar:has(> .workspace-shell-progress-pills) > .workspace-shell-head-utility-row > .top-card-session-hr {
      display: none !important;
      width: 0 !important;
      min-width: 0 !important;
      height: 0 !important;
      margin: 0 !important;
      padding: 0 !important;
      border: 0 !important;
      background: transparent !important;
    }

    html body.memorisation-page .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed .workspace-shell-head:not(.is-idle) > .workspace-shell-head-toolbar,
    html body.memorisation-page .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed:not(.is-idle-card) .workspace-shell-head:not(.is-idle) > .workspace-shell-head-toolbar,
    html body.memorisation-page .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed .workspace-shell-head-toolbar:has(> .workspace-shell-progress-pills) {
      grid-template-columns: minmax(0, 1fr) !important;
      grid-template-rows: auto auto !important;
      grid-template-areas:
        "copy"
        "resume" !important;
      row-gap: 0.55rem !important;
    }

    html body.memorisation-page .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed .workspace-shell-progress-pills,
    html body.memorisation-page .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed:not(.is-idle-card) .workspace-shell-head:not(.is-idle) > .workspace-shell-progress-pills,
    html body.memorisation-page .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed .workspace-shell-head-utility-row > .top-card-session-hr,
    html body.memorisation-page .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed:not(.is-idle-card) .workspace-shell-head-utility-row > .top-card-session-hr {
      display: none !important;
    }

    html body.memorisation-page .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed .workspace-shell-head-toolbar > .workspace-shell-head-utility-row,
    html body.memorisation-page .app .workspace-shell.workspace-shell--mobile-collapsible.collapsed:not(.is-idle-card) .workspace-shell-head-toolbar > .workspace-shell-head-utility-row {
      grid-row: 2 !important;
    }
  }

  html body .app .workspace-shell-head-metadata {
    gap: 0.5rem !important;
    margin-inline: 0 !important;
    padding-inline-start: 0.85rem !important;
    border-inline-start: 1px solid color-mix(in srgb, var(--accent, #c49a6c) 45%, transparent) !important;
  }

  html body .app .workspace-shell-head-metadata .workspace-shell-metadata-pill {
    min-height: 1.8rem !important;
    padding: 0.3rem 0.65rem !important;
    border: 1px solid color-mix(in srgb, var(--accent, #c49a6c) 22%, transparent) !important;
    border-radius: 999px !important;
    background: color-mix(in srgb, var(--surface, var(--bg)) 12%, transparent) !important;
    box-shadow: 0 1px 0 color-mix(in srgb, #fff 12%, transparent) !important;
    font-size: 0.74rem !important;
  }

  /* Session setup needs all four settings at a glance. Do not make this row
     horizontally scroll before moving the action into the available space. */
  @media (min-width: 1025px) and (max-width: 1199.98px) {
    html body.memorisation-page .app .workspace-shell .workspace-shell-head > .workspace-shell-head-toolbar {
      grid-template-columns: minmax(0, 1fr) !important;
      grid-template-rows: auto auto !important;
      row-gap: 0.55rem !important;
    }

    html body.memorisation-page .app .workspace-shell .workspace-shell-head-toolbar > .workspace-shell-copy {
      grid-row: 1 !important;
      flex-wrap: wrap !important;
      overflow: visible !important;
    }

    html body.memorisation-page .app .workspace-shell .workspace-shell-head-metadata {
      flex: 1 1 100% !important;
      flex-wrap: wrap !important;
      max-width: 100% !important;
      overflow: visible !important;
    }

    html body.memorisation-page .app .workspace-shell .workspace-shell-head-toolbar > .workspace-shell-head-utility-row {
      grid-column: 1 !important;
      grid-row: 2 !important;
      width: 100% !important;
      max-width: 100% !important;
      justify-content: flex-end !important;
      margin-inline-start: 0 !important;
    }
  }

  @media (min-width: 1200px) {
    html body.memorisation-page .app .workspace-shell .workspace-shell-head > .workspace-shell-head-toolbar {
      column-gap: 0.45rem !important;
    }

    html body.memorisation-page .app .workspace-shell .workspace-shell-head-toolbar > .workspace-shell-copy {
      overflow: visible !important;
    }

    html body.memorisation-page .app .workspace-shell .workspace-shell-head-toolbar > .workspace-shell-copy > .workspace-shell-main-title {
      flex: 0 1 auto !important;
      min-width: 0 !important;
      max-width: min(15vw, 14rem) !important;
      overflow: hidden !important;
      text-overflow: ellipsis !important;
      white-space: nowrap !important;
    }

    html body.memorisation-page .app .workspace-shell .workspace-shell-head-metadata {
      flex: 0 1 auto !important;
      flex-wrap: wrap !important;
      gap: 0.35rem !important;
      max-width: 100% !important;
      padding-inline-start: 0.55rem !important;
      overflow: visible !important;
    }

    html body.memorisation-page .app .workspace-shell .workspace-shell-head-metadata .workspace-shell-metadata-pill {
      max-width: 100% !important;
      padding-inline: 0.5rem !important;
      font-size: 0.72rem !important;
      white-space: normal !important;
    }

    html body.memorisation-page .app .workspace-shell .workspace-shell-head-toolbar > .workspace-shell-head-utility-row {
      margin-inline-start: 0.35rem !important;
    }
  }

  /* Desktop stacked reading only: reduce Arabic ayah text, never Mushaf/mobile. */
  @media (min-width: 768px) {
    html body .app .main:not(.mushaf-mode-active) .workspace-reading-surface--stacked .verses-grid .verse-arabic,
    html body .app .main:not(.mushaf-mode-active) .workspace-reading-surface--stacked .verse-card .verse-arabic {
      --verse-font-percent: 100 !important;
      font-size: calc((var(--verse-font-percent, 100) / 100) * clamp(1.35rem, 3.4vw, 1.85rem)) !important;
      line-height: 1.9 !important;
    }

    html body .app .main:not(.mushaf-mode-active) .workspace-reading-surface--stacked .verses-grid .verse-arabic--qpc-madani .qpc-madani-word {
      font-size: calc(var(--qpc-word-size, 22px) * 0.72) !important;
    }

    /* Desktop Mushaf only: add a small amount of breathing room between rows. */
    html body .app .main.mushaf-mode-active .madani-qpc-viewport .qpc-madani-line--ayah,
    html body .app .main.madani-qpc-mode-active .madani-qpc-viewport .qpc-madani-line--ayah {
      min-height: calc(var(--qpc-word-size, 22px) * 1.26) !important;
      margin-block-end: calc(var(--qpc-word-size, 22px) * 0.05) !important;
      line-height: 1.32 !important;
    }
  }

  /*
   * Session pages are deliberately a single vertical stack, but they must
   * retain a printed-page measure on a desktop. Earlier full-bleed rules are
   * useful on phones and were also winning here through selector specificity.
   */
  @media (min-width: 1080px) {
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-session-scroll__page > .qpc-madani-page,
    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-session-scroll__page > .qpc-madani-page {
      width: min(100%, 40rem) !important;
      max-width: min(100%, 40rem) !important;
      margin-inline: auto !important;
    }

    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-session-scroll__page > .qpc-madani-page > .qpc-madani-page__ornament,
    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-session-scroll__page > .qpc-madani-page > .qpc-madani-page__ornament,
    html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-session-scroll .qpc-madani-page__sheet,
    html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page__sheet {
      box-sizing: border-box !important;
      width: 100% !important;
      max-width: 100% !important;
    }
  }

  /* Keep progress visible while the reading surface scrolls. */
  html body .app .workspace > .session-progress-rail,
  html body .app .main .workspace > .session-progress-rail {
    position: sticky !important;
    top: calc(var(--navbar-height, var(--navbar-offset, 64px)) + 0.5rem) !important;
    inset-block-start: calc(var(--navbar-height, var(--navbar-offset, 64px)) + 0.5rem) !important;
    z-index: 90 !important;
    align-self: stretch !important;
    width: 100% !important;
    max-width: none !important;
    margin-block: 0.4rem 0 !important;
  }

  @media (min-width: 768px) {
    html body .app .workspace > .session-progress-rail,
    html body .app .main .workspace > .session-progress-rail {
      display: none !important;
    }
  }

  /* Keep the Mushaf ink clear of the page edge at every viewport size. */
  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-page__sheet,
  html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-page__sheet {
    padding-block: 0.45rem 0.55rem !important;
    padding-inline: max(0.28rem, env(safe-area-inset-left, 0px)) max(0.28rem, env(safe-area-inset-right, 0px)) !important;
  }

  html body.memorisation-page .app .main.madani-qpc-mode-active .qpc-madani-line,
  html body.memorisation-page .app .qpc-madani-session-scroll .qpc-madani-line {
    padding-inline: 0.12rem !important;
  }

  /* The ayah finder stays in the toolbar, including the mobile/post-session layout. */
  html body .app .top-card-icon-controls > .top-card-search-trigger {
    display: inline-flex !important;
    visibility: visible !important;
    opacity: 1 !important;
    pointer-events: auto !important;
    flex: 0 0 var(--mq-top-icon, var(--top-card-toolbar-icon, 2.25rem)) !important;
    width: var(--mq-top-icon, var(--top-card-toolbar-icon, 2.25rem)) !important;
    height: var(--mq-top-icon, var(--top-card-toolbar-icon, 2.25rem)) !important;
    min-width: var(--mq-top-icon, var(--top-card-toolbar-icon, 2.25rem)) !important;
    min-height: var(--mq-top-icon, var(--top-card-toolbar-icon, 2.25rem)) !important;
  }
</style>
<style id="mutqin-memorisation-hotfix-v200">
  @media (max-width: 767.98px) {
    html body .app .session-progress-rail__inner,
    html body .app .session-progress-rail__stack {
      width: 100% !important;
      max-width: 100% !important;
      box-sizing: border-box !important;
    }

    html body .app .session-progress-rail__row,
    html body .app .session-progress-rail__copy {
      width: 100% !important;
      max-width: 100% !important;
      justify-content: flex-start !important;
      text-align: start !important;
      gap: 0.22rem !important;
    }

    html body .app .session-progress-rail__track {
      width: 100% !important;
      max-width: 100% !important;
      margin-inline: auto !important;
    }

    html body .app .tools-body .sheet-toggle.sheet-toggle--practice .st-right-group {
      width: auto !important;
      min-width: calc(2.75rem + 2rem + 0.45rem) !important;
      max-width: none !important;
      grid-template-columns: 2.75rem 2rem !important;
    }

    html body .app .tools-body .sheet-toggle--practice .mode-radio::before {
      content: none !important;
      display: none !important;
    }

    html body .app .tools-body .sheet-toggle--practice .mode-radio::after {
      top: 50% !important;
      transform: translateY(-50%) !important;
    }

    html body .app .madani-fullscreen-bar--mobile .madani-fullscreen-bar__reciter-select {
      pointer-events: auto !important;
      touch-action: manipulation !important;
      opacity: 0.001 !important;
      z-index: 4 !important;
    }
  }
</style>
<style id="mutqin-ui-fix-v209">
  /*
   * Last paint:
   * - progress CARD stays inset; INNER copy expands
   * - Madani v2 basmala stays centred
   * - fullscreen mobile bar uses equal grid columns so transport is true-center
   * - dark-mode control hints
   */
  html body .app .session-progress-rail-fluid,
  html body .app .workspace > .session-progress-rail-fluid,
  html body .app .main .workspace > .session-progress-rail-fluid {
    display: block !important;
    box-sizing: border-box !important;
    width: calc(100% - 2 * clamp(16px, 4.8vw, 22px)) !important;
    max-width: none !important;
    margin-inline: auto !important;
    padding-inline: 0 !important;
  }

  html body .app .session-progress-rail-fluid .session-progress-rail,
  html body .app .session-progress-rail,
  html body .app .workspace .session-progress-rail,
  html body .app .main .workspace .session-progress-rail,
  html body .app .main.mushaf-mode-active .session-progress-rail,
  html body .app .main.madani-qpc-mode-active .session-progress-rail,
  html body .app .main:not(.mushaf-mode-active):not(.madani-qpc-mode-active) .session-progress-rail {
    width: 100% !important;
    max-width: none !important;
    inline-size: 100% !important;
    max-inline-size: none !important;
    margin-inline: 0 !important;
    margin-block: 0.35rem 0.45rem !important;
    box-sizing: border-box !important;
  }

  html body .app .session-progress-rail__inner {
    width: 100% !important;
    max-width: none !important;
    border-radius: 14px !important;
    border: 1px solid color-mix(in srgb, var(--zone-divider, var(--border)) 70%, transparent) !important;
    box-sizing: border-box !important;
    padding-inline: clamp(12px, 3.6vw, 16px) !important;
  }

  html body .app .session-progress-rail__stack,
  html body .app .session-progress-rail__row,
  html body .app .session-progress-rail__copy,
  html body .app .session-progress-rail__track {
    width: 100% !important;
    max-width: 100% !important;
    min-width: 0 !important;
    margin-inline: 0 !important;
  }

  html body .app .session-progress-rail__copy {
    display: flex !important;
    flex-wrap: nowrap !important;
    align-items: baseline !important;
    justify-content: flex-start !important;
    text-align: start !important;
    gap: 0.22rem !important;
  }

  html body .app .session-progress-rail__title,
  html body .app .session-progress-rail__meta,
  html body .app .session-progress-rail__hint,
  html body .app .session-progress-rail__value {
    overflow: visible !important;
    text-overflow: unset !important;
    white-space: nowrap !important;
    flex: 0 0 auto !important;
    font-size: clamp(0.58rem, 2.1vw, 0.68rem) !important;
    line-height: 1.1 !important;
  }

  html body .app .session-progress-rail__sep {
    flex: 0 0 auto !important;
    font-size: 0.55rem !important;
    opacity: 0.72 !important;
  }

  html body .app .session-progress-rail__track {
    width: 100% !important;
  }

  /* Madani v2 basmala — permanently centered. Never override. */
  html body .app .qpc-madani-line--basmala,
  html body .app .qpc-madani-line--basmallah,
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmala,
  html body .app .main.madani-qpc-mode-active .qpc-madani-line--basmallah,
  html body .app .qpc-madani-session-scroll .qpc-madani-line--basmala,
  html body .app .qpc-madani-session-scroll .qpc-madani-line--basmallah {
    direction: ltr !important;
    display: flex !important;
    justify-content: center !important;
    align-items: center !important;
    text-align: center !important;
    width: 100% !important;
    max-width: 100% !important;
    margin-inline: 0 !important;
  }

  html body .app .qpc-madani-basmallah,
  html body .app .qpc-madani-basmallah-words {
    margin-inline: auto !important;
    justify-content: center !important;
    text-align: center !important;
  }

  @media (max-width: 767.98px) {
    html body .madani-fullscreen-bar--mobile:not(.madani-fullscreen-bar--top) .madani-fullscreen-bar__inner,
    html body .app .madani-fullscreen-bar--mobile .madani-fullscreen-bar__inner {
      display: grid !important;
      grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr) !important;
      align-items: center !important;
      justify-content: stretch !important;
      gap: 0.15rem !important;
      position: relative !important;
      width: 100% !important;
      min-height: 3.7rem !important;
    }

    html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__cluster--leading,
    html body .app .madani-fullscreen-bar--mobile .madani-fullscreen-bar__cluster--leading {
      grid-column: 1 !important;
      justify-self: start !important;
      display: inline-flex !important;
      align-items: center !important;
      justify-content: flex-start !important;
      gap: 0.05rem !important;
      position: relative !important;
      transform: none !important;
      left: auto !important;
      inset-inline-start: auto !important;
      flex: none !important;
      z-index: 3 !important;
    }

    html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__cluster--transport,
    html body .app .madani-fullscreen-bar--mobile .madani-fullscreen-bar__cluster--transport {
      grid-column: 2 !important;
      justify-self: center !important;
      display: inline-flex !important;
      align-items: center !important;
      justify-content: center !important;
      gap: 0.05rem !important;
      position: relative !important;
      transform: none !important;
      left: auto !important;
      inset-inline-start: auto !important;
      margin: 0 !important;
      max-width: none !important;
      flex: none !important;
      z-index: 2 !important;
    }

    html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__recite,
    html body .app .madani-fullscreen-bar--mobile .madani-fullscreen-bar__recite {
      grid-column: 3 !important;
      justify-self: end !important;
      position: relative !important;
      transform: none !important;
      left: auto !important;
      inset-inline-start: auto !important;
      margin: 0 !important;
      flex: none !important;
    }

    html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__reciter-select {
      position: absolute !important;
      inset: 0 !important;
      width: 100% !important;
      height: 100% !important;
      opacity: 0.011 !important;
      font-size: 16px !important;
      -webkit-appearance: none !important;
      appearance: none !important;
      pointer-events: auto !important;
      z-index: 6 !important;
    }
  }

  html[data-theme="dark"] body.memorisation-page .tools .tools-title__hint,
  [data-theme="dark"] .app .tools .tools-title__hint,
  .app[data-theme="dark"] .tools .tools-title__hint,
  html[data-theme="dark"] body.memorisation-page .tools .tools-title__hint,
  body.memorisation-page .app[data-theme="dark"] .tools .tools-title__hint {
    color: #eadfd3 !important;
    opacity: 1 !important;
  }
</style>
<style id="mutqin-ui-fix-v210">
  /* Mic glyph true-center; progress copy compact (left-aligned). */
  html body .app .workspace-reading-bottom-bar__recite-btn.workspace-recite-dock__button,
  html body .app .workspace-reading-bottom-bar__recite-btn.workspace-recite-dock__button.is-animated,
  html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__recite {
    display: grid !important;
    place-items: center !important;
    gap: 0 !important;
    padding: 0 !important;
  }

  html body .app .workspace-reading-bottom-bar__recite-btn i,
  html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__recite i {
    grid-area: 1 / 1 !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    width: 1em !important;
    height: 1em !important;
    margin: 0 !important;
    padding: 0 !important;
    line-height: 1 !important;
    text-align: center !important;
    transform: translateX(0.02em) !important;
  }

  html body .app .workspace-reading-bottom-bar__recite-btn .sr-only,
  html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__recite .sr-only {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    margin: -1px !important;
    overflow: hidden !important;
    clip: rect(0, 0, 0, 0) !important;
    clip-path: inset(50%) !important;
    white-space: nowrap !important;
  }

  html body .app .session-progress-rail__copy,
  html body .app .session-progress-rail__row {
    justify-content: flex-start !important;
    gap: 0.2rem !important;
  }

  html body .app .session-progress-rail__title,
  html body .app .session-progress-rail__meta,
  html body .app .session-progress-rail__hint,
  html body .app .session-progress-rail__value {
    flex: 0 0 auto !important;
    font-size: clamp(0.58rem, 2.1vw, 0.68rem) !important;
    line-height: 1.1 !important;
  }

  html body .app .session-progress-rail__sep {
    flex: 0 0 auto !important;
    font-size: 0.55rem !important;
    opacity: 0.72 !important;
  }
</style>
<style id="mutqin-ui-fix-v211">
  html body .app .workspace-reading-bottom-bar__recite-btn.workspace-recite-dock__button,
  html body .app .workspace-reading-bottom-bar__recite-btn.workspace-ai-recite-cta,
  html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__recite {
    display: block !important;
    position: relative !important;
    padding: 0 !important;
    gap: 0 !important;
  }

  html body .app .workspace-reading-bottom-bar__recite-btn.workspace-ai-recite-cta.is-animated::after {
    content: none !important;
    display: none !important;
  }

  html body .app .workspace-reading-bottom-bar__recite-btn > i.bi,
  html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__recite > i.bi {
    position: absolute !important;
    inset: 0 !important;
    z-index: 2 !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    width: 100% !important;
    height: 100% !important;
    margin: 0 !important;
    padding: 0 !important;
    font-size: 1.45rem !important;
    line-height: 1 !important;
    grid-area: auto !important;
    transform: none !important;
    animation: none !important;
  }

  html body .app .workspace-reading-bottom-bar__recite-btn > i.bi::before,
  html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__recite > i.bi::before {
    display: block !important;
    line-height: 1 !important;
    margin: 0 !important;
    transform: translateX(-0.04em) !important;
  }

  html body .app .workspace-reading-bottom-bar__recite-btn > .sr-only,
  html body .madani-fullscreen-bar--mobile .madani-fullscreen-bar__recite > .sr-only {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    margin: -1px !important;
    overflow: hidden !important;
    clip: rect(0, 0, 0, 0) !important;
    clip-path: inset(50%) !important;
    white-space: nowrap !important;
    border: 0 !important;
    padding: 0 !important;
  }
</style>
@endif
    @if (! is_array($mutqinEntitlements ?? null) || ($mutqinEntitlements['upgrade_prompt'] ?? true) !== false)
    @php
        $upgradeCopy = [
            'dismiss' => __('billing.upgrade_dismiss'),
            'close' => __('billing.upgrade_close'),
            'remaining' => __('billing.upgrade_usage_remaining'),
            'used' => __('billing.upgrade_usage_used'),
            'unlimited' => __('billing.upgrade_unlimited'),
            'resets' => __('billing.upgrade_resets'),
            'included' => __('billing.upgrade_included'),
            'price' => __('billing.upgrade_price'),
            'plans' => [
                'premium' => __('billing.premium'),
                'premium_plus' => __('billing.premium_plus'),
            ],
            'cta' => [
                'premium' => __('billing.upgrade_cta_premium'),
                'plus' => __('billing.upgrade_cta_plus'),
                'trial' => __('billing.upgrade_cta_trial'),
            ],
            'features' => collect(__('billing.upgrade_features'))
                ->map(fn ($row) => [
                    'title' => is_array($row) ? ($row['title'] ?? '') : '',
                    'body' => is_array($row) ? ($row['body'] ?? '') : '',
                ])
                ->all(),
            'minTier' => [
                'ai_recitation' => 'premium',
                'saved_sessions' => 'premium',
                'ayah_search' => 'premium',
                'memorisation_tools' => 'premium',
                'word_by_word' => 'premium',
                'advanced_analytics' => 'premium',
                'offline_downloads' => 'premium_plus',
                'report_export' => 'premium',
                'weak_ayah_insights' => 'premium',
                'plan_required' => 'premium',
            ],
            'icons' => [
                'ai_recitation' => 'bi-mic',
                'saved_sessions' => 'bi-bookmark',
                'ayah_search' => 'bi-search',
                'memorisation_tools' => 'bi-layers',
                'word_by_word' => 'bi-grid-3x2-gap',
                'advanced_analytics' => 'bi-bar-chart-line',
                'offline_downloads' => 'bi-cloud-arrow-down',
                'report_export' => 'bi-file-earmark-lock',
                'weak_ayah_insights' => 'bi-flag',
                'plan_required' => 'bi-stars',
            ],
            'metered' => ['ai_recitation', 'saved_sessions', 'ayah_search'],
            'pricingUrl' => route('pricing'),
        ];
    @endphp
    <div class="mutqin-upgrade-backdrop" id="mutqin-upgrade-backdrop" hidden></div>
    <div class="modal fade mutqin-upgrade-modal" id="mutqin-upgrade-modal" hidden aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div
                class="modal-content"
                role="dialog"
                aria-modal="true"
                aria-labelledby="mutqin-upgrade-title"
                tabindex="-1"
            >
                <div class="modal-header align-items-start">
                    <div class="min-w-0">
                        <p class="mutqin-upgrade-modal__kicker" id="mutqin-upgrade-kicker"></p>
                        <h2 id="mutqin-upgrade-title" class="modal-title h5 mb-0"></h2>
                    </div>
                    <button type="button" class="btn-close" id="mutqin-upgrade-close" aria-label="{{ __('billing.upgrade_close') }}"></button>
                </div>
                <div class="modal-body">
                    <p class="mutqin-upgrade-modal__icon" id="mutqin-upgrade-icon" aria-hidden="true"></p>
                    <p class="mutqin-upgrade-modal__body" id="mutqin-upgrade-body"></p>
                    <p class="mutqin-upgrade-modal__meta" id="mutqin-upgrade-usage"></p>
                    <p class="mutqin-upgrade-modal__meta" id="mutqin-upgrade-reset" hidden></p>
                    <p class="mutqin-upgrade-modal__meta" id="mutqin-upgrade-plan"></p>
                    <p class="mutqin-upgrade-modal__price" id="mutqin-upgrade-price"></p>
                </div>
                <div class="modal-footer">
                    <form method="POST" action="{{ route('checkout') }}" id="mutqin-upgrade-form">
                        @csrf
                        <input type="hidden" name="plan" id="mutqin-upgrade-plan-input" value="">
                        <input type="hidden" name="confirm" value="1">
                        <button type="submit" class="btn btn-primary" id="mutqin-upgrade-cta">{{ __('billing.upgrade_cta_premium') }}</button>
                    </form>
                    <button type="button" class="btn btn-outline-secondary" id="mutqin-upgrade-later">{{ __('billing.upgrade_dismiss') }}</button>
                </div>
            </div>
        </div>
    </div>
    <style>
        #mutqin-upgrade-backdrop[hidden],
        .mutqin-upgrade-modal[hidden] {
            display: none !important;
        }
        .mutqin-upgrade-modal.show {
            position: fixed;
            inset: 0;
            z-index: 13010;
            display: flex !important;
            align-items: center;
            justify-content: center;
            padding: 1rem;
            background: transparent;
            overflow: auto;
        }
        .mutqin-upgrade-backdrop.show,
        #mutqin-upgrade-backdrop.show {
            position: fixed;
            inset: 0;
            z-index: 13000;
            display: block !important;
            background: color-mix(in srgb, #10241f 58%, transparent);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            opacity: 1;
        }
        #mutqin-upgrade-cta {
            background: linear-gradient(145deg, #8fb3a2 0%, #16382f 48%, #10241f 100%);
            border-color: #10241f;
            color: #ffffff;
        }
        #mutqin-upgrade-cta:hover {
            background: linear-gradient(145deg, #a8c4b6 0%, #16382f 48%, #0e221c 100%);
            color: #ffffff;
        }
        .mutqin-upgrade-modal .modal-dialog {
            width: min(26.5rem, calc(100% - 1.5rem));
            min-height: 0;
            height: auto;
            margin: 0 auto;
        }
        .mutqin-upgrade-modal .modal-content {
            background: var(--surface, #fff);
            color: var(--text, #2b2118);
            border: 1px solid color-mix(in srgb, var(--accent, #16382f) 16%, var(--border, rgba(43, 33, 24, 0.16)));
            border-radius: 1.15rem;
            box-shadow: 0 28px 56px -24px rgba(16, 36, 31, 0.5);
            overflow: hidden;
        }
        .mutqin-upgrade-modal .modal-header,
        .mutqin-upgrade-modal .modal-footer {
            border-color: color-mix(in srgb, var(--border, rgba(43, 33, 24, 0.16)) 80%, transparent);
        }
        .mutqin-upgrade-modal .modal-header {
            display: flex !important;
            flex-wrap: nowrap !important;
            align-items: flex-start !important;
            justify-content: space-between !important;
            gap: 0.75rem !important;
        }
        .mutqin-upgrade-modal .modal-header .min-w-0 {
            flex: 1 1 auto !important;
            min-width: 0 !important;
            max-width: calc(100% - 2.75rem);
        }
        .mutqin-upgrade-modal .btn-close {
            flex: 0 0 auto !important;
            width: 2rem !important;
            height: 2rem !important;
            padding: 0.4rem !important;
            margin: 0.1rem 0 0 !important;
            background-size: 0.75rem !important;
        }
        .mutqin-upgrade-modal .modal-footer {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: flex-start;
            gap: 0.5rem;
        }
        .mutqin-upgrade-modal .modal-footer .btn,
        .mutqin-upgrade-modal .modal-footer .btn-primary {
            min-height: 2.5rem;
        }
        #mutqin-upgrade-later {
            margin-inline-start: auto;
        }
        #mutqin-upgrade-form { margin: 0; }
        #mutqin-upgrade-form[hidden] { display: none !important; }
        .mutqin-upgrade-modal__kicker {
            margin: 0 0 0.2rem;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: var(--text-muted, #6d6258);
        }
        .mutqin-upgrade-modal__icon { margin: 0 0 0.35rem; font-size: 1.25rem; }
        .mutqin-upgrade-modal__body { margin: 0 0 0.75rem; }
        .mutqin-upgrade-modal__meta,
        .mutqin-upgrade-modal__price { margin: 0 0 0.35rem; font-size: 0.92rem; }
        .mutqin-upgrade-modal__price { font-weight: 700; }
        html[data-theme="dark"] .mutqin-upgrade-modal .modal-content {
            background: var(--surface, #14332c);
            color: var(--text, #f4f7f5);
            border-color: color-mix(in srgb, #d7ebe0 18%, transparent);
        }
        html[data-theme="dark"] #mutqin-upgrade-backdrop.show {
            background: color-mix(in srgb, #06110e 72%, transparent);
        }
        .mutqin-upgrade-modal .btn:focus-visible,
        .mutqin-upgrade-modal .btn-close:focus-visible {
            outline: 2px solid var(--accent, #2f6662);
            outline-offset: 2px;
        }
    </style>
    <script>
        (function () {
            var copy = @json($upgradeCopy);
            var modal = document.getElementById('mutqin-upgrade-modal');
            var backdrop = document.getElementById('mutqin-upgrade-backdrop');
            if (!backdrop) {
                backdrop = document.createElement('div');
                backdrop.id = 'mutqin-upgrade-backdrop';
                backdrop.className = 'mutqin-upgrade-backdrop';
                backdrop.hidden = true;
                document.body.appendChild(backdrop);
            }
            var dialog = modal ? modal.querySelector('.modal-content') : null;
            var later = document.getElementById('mutqin-upgrade-later');
            var closeBtn = document.getElementById('mutqin-upgrade-close');
            var cta = document.getElementById('mutqin-upgrade-cta');
            if (!modal || !dialog || !later || !cta) return;
            var activeFeature = '';
            var returnFocus = null;

            function today() { return new Date().toISOString().slice(0, 10); }
            function fill(template, values) {
                return String(template || '').replace(/:([a-z_]+)/g, function (_, key) {
                    return values[key] == null ? '' : String(values[key]);
                });
            }
            function dismissed(feature) {
                try {
                    var map = JSON.parse(sessionStorage.getItem('mutqin-upgrade-dismissed-features') || '{}');
                    return map[feature] === today();
                } catch (e) { return false; }
            }
            function rememberDismiss(feature) {
                try {
                    var map = JSON.parse(sessionStorage.getItem('mutqin-upgrade-dismissed-features') || '{}');
                    map[feature] = today();
                    sessionStorage.setItem('mutqin-upgrade-dismissed-features', JSON.stringify(map));
                } catch (e) {}
            }
            function resolveFeature(detail) {
                var feature = String((detail && (detail.feature || detail.reason)) || '');
                var aliases = {
                    daily_limit: 'ai_recitation',
                    ai_assessment: 'ai_recitation',
                    ai_checks_per_day: 'ai_recitation',
                    find_ayah: 'ayah_search',
                    ayah_searches_per_day: 'ayah_search',
                    'memorisation.advanced': 'memorisation_tools',
                    'analytics.advanced': 'advanced_analytics',
                    offline_audio: 'offline_downloads',
                    report_export: 'report_export',
                    reports: 'report_export',
                    analytics: 'advanced_analytics',
                    weak_ayah: 'weak_ayah_insights',
                    weak_ayahs: 'weak_ayah_insights'
                };
                if (detail && detail.reason === 'daily_limit' && !detail.feature) feature = 'ai_recitation';
                feature = aliases[feature] || feature;
                if (!copy.features[feature]) feature = 'plan_required';
                return copy.features[feature] ? feature : '';
            }
            function currentTier() {
                var access = window.mutqinEntitlements || {};
                var plan = String((access.access && access.access.effective_plan) || access.plan || '');
                if (plan === 'premium_plus') return 'pro';
                if (plan === 'premium' || plan === 'free') return plan;
                if (access.tier) return String(access.tier);
                return '';
            }
            function minTierFor(feature, detail) {
                if (detail && detail.minTier) return detail.minTier;
                var plans = detail && Array.isArray(detail.upgrade_plans) ? detail.upgrade_plans : [];
                if (plans.indexOf('premium_plus') !== -1 && plans.indexOf('premium') === -1) return 'premium_plus';
                if (plans.indexOf('premium') !== -1) return 'premium';
                var tier = currentTier();
                if (!tier) return copy.minTier[feature] || 'premium';
                if (copy.metered.indexOf(feature) !== -1 && (tier === 'premium' || tier === 'pro')) return 'premium_plus';
                return copy.minTier[feature] || 'premium';
            }
            function priceFor(tier) {
                var billing = window.mutqinBilling || {};
                var symbol = billing.currencySymbol || '';
                var amount = tier === 'premium_plus' ? billing.premiumPlusMonthly : billing.premiumMonthly;
                if (!amount) return '';
                return fill(copy.price, { amount: symbol + amount });
            }
            function planKey(tier) {
                return tier === 'premium_plus' ? 'premium_plus_monthly' : 'premium_monthly';
            }
            function usageFrom(detail) {
                if (!detail) return null;
                if (detail.usage && typeof detail.usage === 'object') return detail.usage;
                if (detail.limit != null || detail.remaining != null || detail.used != null) {
                    return {
                        limit: detail.limit,
                        remaining: detail.remaining,
                        used: detail.used,
                        unlimited: detail.limit == null,
                        resets_at: detail.resets_at
                    };
                }
                return null;
            }
            function text(id, value, hidden) {
                var node = document.getElementById(id);
                if (!node) return;
                node.textContent = value || '';
                node.hidden = hidden === true || !value;
            }
            function hide() {
                modal.hidden = true;
                modal.classList.remove('show', 'd-block');
                modal.setAttribute('aria-hidden', 'true');
                if (backdrop) {
                    backdrop.hidden = true;
                    backdrop.classList.remove('show');
                }
                document.removeEventListener('keydown', onKey);
                if (returnFocus && returnFocus.focus) returnFocus.focus();
                returnFocus = null;
            }
            function dismiss() {
                if (activeFeature) rememberDismiss(activeFeature);
                hide();
            }
            function focusable() {
                return Array.prototype.slice.call(dialog.querySelectorAll('a, button')).filter(function (node) {
                    return !node.disabled && node.offsetParent !== null;
                });
            }
            function onKey(event) {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    dismiss();
                    return;
                }
                if (event.key !== 'Tab') return;
                var nodes = focusable();
                if (!nodes.length) return;
                var first = nodes[0];
                var last = nodes[nodes.length - 1];
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            }
            function show(detail) {
                var feature = resolveFeature(detail || {});
                if (!feature) return false;
                if (!(detail && detail.force) && dismissed(feature)) return false;
                var spec = copy.features[feature];
                var tier = minTierFor(feature, detail || {});
                var planName = copy.plans[tier] || copy.plans.premium;
                var usage = usageFrom(detail || {});
                activeFeature = feature;
                document.getElementById('mutqin-upgrade-kicker').textContent = planName;
                document.getElementById('mutqin-upgrade-title').textContent = spec.title;
                var icon = document.getElementById('mutqin-upgrade-icon');
                icon.innerHTML = '';
                var mark = document.createElement('i');
                mark.className = 'bi ' + (copy.icons[feature] || 'bi-stars');
                icon.appendChild(mark);
                document.getElementById('mutqin-upgrade-body').textContent = spec.body;
                var showUsage = copy.metered.indexOf(feature) !== -1;
                if (showUsage && usage && usage.unlimited) {
                    text('mutqin-upgrade-usage', copy.unlimited, false);
                    text('mutqin-upgrade-reset', '', true);
                } else if (showUsage && usage && usage.limit != null && usage.remaining != null) {
                    text('mutqin-upgrade-usage', fill(copy.remaining, { remaining: usage.remaining, limit: usage.limit }), false);
                } else if (showUsage && usage && usage.limit != null && usage.used != null) {
                    text('mutqin-upgrade-usage', fill(copy.used, { used: usage.used, limit: usage.limit }), false);
                } else {
                    text('mutqin-upgrade-usage', '', true);
                }
                if (showUsage && usage && usage.resets_at && feature !== 'saved_sessions') {
                    var when = new Date(usage.resets_at);
                    text('mutqin-upgrade-reset', Number.isNaN(when.getTime()) ? '' : fill(copy.resets, { when: when.toLocaleString() }), Number.isNaN(when.getTime()));
                } else {
                    text('mutqin-upgrade-reset', '', true);
                }
                text('mutqin-upgrade-plan', fill(copy.included, { plan: planName }), false);
                text('mutqin-upgrade-price', priceFor(tier), false);
                var subscription = window.mutqinSubscription || {};
                var billing = window.mutqinBilling || {};
                var trial = tier === 'premium_plus'
                    && currentTier() === 'free'
                    && window.mutqinAuthCheck
                    && subscription.trial_eligible === true
                    && subscription.trial_used !== true
                    && billing.trialOperational === true;
                cta.textContent = tier === 'premium' ? copy.cta.premium : (trial ? copy.cta.trial : copy.cta.plus);
                var planInput = document.getElementById('mutqin-upgrade-plan-input');
                var upgradeForm = document.getElementById('mutqin-upgrade-form');
                if (planInput) planInput.value = planKey(tier);
                if (upgradeForm) {
                    upgradeForm.onsubmit = function (event) {
                        try { sessionStorage.setItem('mutqin-upgrade-pending', feature); } catch (e) {}
                        if (!window.mutqinAuthCheck) {
                            event.preventDefault();
                            window.location.assign(copy.pricingUrl + '?plan=' + encodeURIComponent(planKey(tier)));
                        }
                    };
                }
                returnFocus = document.activeElement;
                modal.hidden = false;
                modal.classList.add('show', 'd-block');
                modal.removeAttribute('aria-hidden');
                if (backdrop) {
                    backdrop.hidden = false;
                    backdrop.classList.add('show');
                }
                document.addEventListener('keydown', onKey);
                dialog.focus();
                return true;
            }
            function onRequired(event) {
                var detail = event && event.detail ? event.detail : {};
                detail.opened = show(detail);
            }
            later.addEventListener('click', dismiss);
            closeBtn.addEventListener('click', dismiss);
            if (backdrop) backdrop.addEventListener('click', dismiss);
            modal.addEventListener('mousedown', function (event) {
                if (event.target === modal) dismiss();
            });
            window.addEventListener('mutqin:upgrade-required', onRequired);

            function refreshEntitlements() {
                if (!window.mutqinAuthCheck) return;
                fetch('/api/entitlements', {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                }).then(function (response) {
                    return response.ok ? response.json() : null;
                }).then(function (payload) {
                    if (!payload) return;
                    window.mutqinEntitlements = payload.entitlements || payload;
                    try { sessionStorage.removeItem('mutqin-upgrade-pending'); } catch (e) {}
                    window.dispatchEvent(new CustomEvent('mutqin:entitlements-refreshed', { detail: window.mutqinEntitlements }));
                }).catch(function () {});
            }
            document.addEventListener('visibilitychange', function () {
                if (document.visibilityState === 'visible') refreshEntitlements();
            });
        })();
    </script>
    @endif
    @include('partials.marketing-consent-banner')
</body>
</html>
