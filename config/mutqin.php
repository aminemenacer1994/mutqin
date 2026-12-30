<?php

$rawRecordingRetention = strtolower(trim((string) env(
    'MUTQIN_RAW_RECORDING_RETENTION',
    // Legacy boolean: true → retain, false → temporary (never accidental indefinite retention).
    filter_var(env('MUTQIN_RETAIN_RAW_AUDIO', false), FILTER_VALIDATE_BOOL) ? 'retain' : 'temporary'
)));

if (! in_array($rawRecordingRetention, ['never', 'temporary', 'retain'], true)) {
    $rawRecordingRetention = 'temporary';
}

return [
    /*
     | Post-session recommendation plan.
     |
     | Enabled by default so a completed sitting offers a clear next range.
     | Set SHOW_RECOMMENDATION_PLAN=false to hide the plan and return to the dashboard only.
     */
    'show_recommendation_plan' => filter_var(env('SHOW_RECOMMENDATION_PLAN', true), FILTER_VALIDATE_BOOL),

    /*
     | Teacher and student management (registration roles, organisations,
     | teacher dashboard, assignments, notes, groups).
     |
     | Off unless MUTQIN_TEACHER_FEATURES_ENABLED=true. Do not infer this from
     | APP_ENV. Laravel Cloud config:cache reads this value at deploy time, so
     | set it in each environment before caching config. One application serves
     | the public site, so false hides teacher features everywhere.
     */
    'teacher_features_enabled' => filter_var(env('MUTQIN_TEACHER_FEATURES_ENABLED', false), FILTER_VALIDATE_BOOL),

    /*
     | Private teacher beta for beta.mutqin.ai only.
     |
     | Off unless MUTQIN_TEACHER_BETA_ENABLED=true. Enforcement also requires the
     | request host (or APP_URL, for artisan) to match MUTQIN_TEACHER_BETA_HOST.
     | Production mutqin.ai stays multi-role even if the flag is copied across.
     |
     | Beta deployment (separate database and config cache):
     | APP_URL=https://beta.mutqin.ai
     | MUTQIN_TEACHER_BETA_ENABLED=true
     | MUTQIN_TEACHER_BETA_HOST=beta.mutqin.ai
     | MUTQIN_TEACHER_FEATURES_ENABLED=true
     | MUTQIN_PARENT_FEATURES_ENABLED=false
     | MUTQIN_ADMIN_EMAILS=authorised operators only
     | Teachers create their own accounts at /register.
     */
    'teacher_beta' => [
        'enabled' => filter_var(env('MUTQIN_TEACHER_BETA_ENABLED', false), FILTER_VALIDATE_BOOL),
        'host' => env('MUTQIN_TEACHER_BETA_HOST', 'beta.mutqin.ai'),
        // Narrower than MUTQIN_ADMIN_EMAILS. Empty uses that allowlist.
        // A beta administrator must still be on MUTQIN_ADMIN_EMAILS.
        'admin_emails' => array_values(array_filter(array_map(
            static fn (string $email): string => strtolower(trim($email)),
            explode(',', (string) env('MUTQIN_TEACHER_BETA_ADMIN_EMAILS', ''))
        ))),
        'ai_recite_daily_limit' => max(0, (int) env('MUTQIN_TEACHER_BETA_AI_RECITE_DAILY_LIMIT', 5)),
        'starts_at' => env('MUTQIN_TEACHER_BETA_STARTS_AT'),
        'ends_at' => env('MUTQIN_TEACHER_BETA_ENDS_AT'),
        'invite_link_ttl_hours' => max(1, (int) env('MUTQIN_TEACHER_BETA_INVITE_LINK_TTL_HOURS', 168)),
        'billing_disabled' => filter_var(env('MUTQIN_TEACHER_BETA_BILLING_DISABLED', true), FILTER_VALIDATE_BOOL),
        'real_student_imports' => filter_var(env('MUTQIN_TEACHER_BETA_REAL_STUDENT_IMPORTS', false), FILTER_VALIDATE_BOOL),
        /*
         | Optional password applied to beta operator accounts when
         | mutqin:seed-teacher-beta runs. Never printed or committed. When set, missing
         | allowlisted operators are created; existing rows get password + workspace refresh.
         */
        'operator_password' => env('MUTQIN_TEACHER_BETA_OPERATOR_PASSWORD'),
        /*
         | Shared secret so mutqin.ai can read private-beta analytics from
         | beta.mutqin.ai. Set the same value on both Laravel Cloud apps.
         */
        'analytics_token' => env('MUTQIN_TEACHER_BETA_ANALYTICS_TOKEN'),
        /*
         | Optional USD rate used only for internal beta cost estimates.
         | Leave empty when the contract rate is unknown — the admin view
         | then reports missing pricing instead of treating cost as zero.
         */
        'ai_cost_per_assessment_usd' => env('MUTQIN_TEACHER_BETA_AI_COST_PER_ASSESSMENT_USD'),
    ],

    /*
     | Daily AI checks for teacher-assigned recitation. Charged to the teacher,
     | or to the institution catalog plan when one is configured. This is not
     | the learner's personal allowance.
     */
    'assigned_ai' => [
        'checks_per_day' => max(0, (int) env('MUTQIN_ASSIGNED_AI_CHECKS_PER_DAY', 20)),
    ],

    /*
     | Optional next-assignment suggestions after a teacher approves homework.
     | Suggestions are advisory. They never create, publish, or assign homework.
     | Requires teacher features. Off unless MUTQIN_ASSIGNMENT_SUGGESTIONS_ENABLED=true.
     */
    'assignment_suggestions_enabled' => filter_var(env('MUTQIN_ASSIGNMENT_SUGGESTIONS_ENABLED', false), FILTER_VALIDATE_BOOL),

    /*
     | Learner dashboard block ("From your teacher"). Requires teacher_features_enabled.
     | Off by default in deployed environments; local/testing mirror teacher_features unless set.
     */
    'learner_teacher_section_enabled' => filter_var(
        env(
            'MUTQIN_LEARNER_TEACHER_SECTION_ENABLED',
            in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)
                ? env('MUTQIN_TEACHER_FEATURES_ENABLED', false)
                : false
        ),
        FILTER_VALIDATE_BOOL
    ),

    /*
     | Parent Platform (guardian links, parent dashboard shell).
     |
     | Off unless MUTQIN_PARENT_FEATURES_ENABLED=true. Independent of teacher
     | features; a user may be a teacher, parent, or both.
     */
    'parent_features_enabled' => filter_var(env('MUTQIN_PARENT_FEATURES_ENABLED', false), FILTER_VALIDATE_BOOL),

    /*
     | Parent learning assistant. Answers are composed on the server from
     | records the guardian may already see. There is no external chat model:
     | Ask Mutqin and recitation checks stay the approved AI services.
     */
    'parent_assistant' => [
        'daily_questions' => (int) env('MUTQIN_PARENT_ASSISTANT_DAILY_QUESTIONS', 20),
    ],

    /*
     | Password for php artisan mutqin:seed-platform-demo.
     | Never committed. The seeder refuses to run when this is empty and never prints it.
     */
    'platform_demo_password' => env('MUTQIN_PLATFORM_DEMO_PASSWORD'),

    /*
     | Comma-separated student mailboxes enrolled into every demo teacher group when
     | organisation-network or teacher-demo seeders run (non-production only).
     | Leave empty in production. Example: menacer72@gmail.com
     */
    'teacher_anchor_student_emails' => array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('MUTQIN_TEACHER_ANCHOR_STUDENT_EMAILS', ''))
    ))),

    /*
     | Host-based routing (production): mutqin.ai is the canonical app and marketing host.
     | Disabled when marketing and app hosts match (local/tests).
     */
    'domains' => [
        'marketing_host' => env('MUTQIN_MARKETING_HOST', 'mutqin.ai'),
        'app_host' => env('MUTQIN_APP_HOST', 'mutqin.ai'),
        'enable_in_local' => filter_var(env('MUTQIN_DOMAIN_ROUTING_IN_LOCAL', false), FILTER_VALIDATE_BOOL),
        'enable_in_tests' => filter_var(env('MUTQIN_DOMAIN_ROUTING_IN_TESTS', false), FILTER_VALIDATE_BOOL),
        'force_enabled' => filter_var(env('MUTQIN_DOMAIN_ROUTING_FORCE', false), FILTER_VALIDATE_BOOL),
        'force_disabled' => filter_var(env('MUTQIN_DOMAIN_ROUTING_DISABLE', false), FILTER_VALIDATE_BOOL),
    ],

    // MVP admin allowlist (MUTQIN_ADMIN_EMAILS). Used with users.is_admin + verified email.
    // Also blocks these mailboxes on register/profile for non-admins.
    // Default primary operator when env is unset (Laravel Cloud). Override with
    // MUTQIN_ADMIN_EMAILS= or a comma-separated list for multiple super admins.
    'admin_emails' => array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('MUTQIN_ADMIN_EMAILS', 'menacer72@gmail.com'))
    ))),

    // Who sees the admin nav item. Narrower than the admin role allowlist.
    'admin_navigation_emails' => array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('MUTQIN_ADMIN_NAVIGATION_EMAILS', 'menacer72@gmail.com'))
    ))),

    /*
     | Master switch for /preview marketing + demo sandbox. When false, /preview is 404
     | and teacher/parent/student accounts behave like normal logins (no sandbox gate).
     */
    'landing_preview_enabled' => filter_var(
        env('MUTQIN_LANDING_PREVIEW_ENABLED', false),
        FILTER_VALIDATE_BOOL
    ),

    /*
     | Verified accounts allowed to open /preview marketing drafts (Mutqin 2.0).
     | Default: menacer72@gmail.com. Not linked from the public site.
     */
    'landing_preview_emails' => array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('MUTQIN_LANDING_PREVIEW_EMAILS', 'menacer72@gmail.com'))
    ))),

    /*
     | Group J1 — /preview/demo sandbox sessions (server-side isolation).
     | public_access_enabled stays false until marketing approves open demos.
     */
    'preview_sandbox' => [
        'enabled' => filter_var(env('MUTQIN_PREVIEW_SANDBOX_ENABLED', true), FILTER_VALIDATE_BOOL),
        'public_access_enabled' => filter_var(env('MUTQIN_PREVIEW_SANDBOX_PUBLIC', false), FILTER_VALIDATE_BOOL),
        'session_ttl_minutes' => (int) env('MUTQIN_PREVIEW_SANDBOX_TTL_MINUTES', 120),
        'max_active_sessions_per_owner' => (int) env('MUTQIN_PREVIEW_SANDBOX_MAX_SESSIONS', 3),
        'enter_per_minute' => (int) env('MUTQIN_PREVIEW_SANDBOX_ENTER_PER_MINUTE', 12),
        'ai_assessments_per_session' => (int) env('MUTQIN_PREVIEW_SANDBOX_AI_QUOTA', 25),
        'suppress_outbound_mail' => filter_var(env('MUTQIN_PREVIEW_SANDBOX_SUPPRESS_MAIL', true), FILTER_VALIDATE_BOOL),
    ],

    /*
     | When true, navigation owners see both Admin and Progress in the main nav.
     | Default is local-only; production keeps Admin instead of Progress for owners.
     */
    'admin_navigation_dual_progress' => filter_var(
        env(
            'MUTQIN_ADMIN_NAVIGATION_DUAL_PROGRESS',
            env('APP_ENV', 'production') === 'local' ? 'true' : 'false'
        ),
        FILTER_VALIDATE_BOOL
    ),

    /*
     | File-based /articles index and detail pages. Default is local-only so
     | drafts do not ship in production nav, sitemap, or public URLs.
     */
    'show_articles' => filter_var(
        env(
            'MUTQIN_SHOW_ARTICLES',
            env('APP_ENV', 'production') === 'local' ? 'true' : 'false'
        ),
        FILTER_VALIDATE_BOOL
    ),

    'show_donate' => filter_var(
        env('MUTQIN_SHOW_DONATE', 'false'),
        FILTER_VALIDATE_BOOL
    ),

    'show_how_it_works' => filter_var(
        env('MUTQIN_SHOW_HOW_IT_WORKS', 'true'),
        FILTER_VALIDATE_BOOL
    ),

    /*
     | Optional YouTube watch URLs for /features walkthrough cards (full watch?v= links).
     */
    'how_it_works_videos' => [
        'ai-recite' => env('MUTQIN_HOW_IT_WORKS_VIDEO_AI_RECITE'),
        'mushaf' => env('MUTQIN_HOW_IT_WORKS_VIDEO_MUSHAF'),
        'mutashabihat' => env('MUTQIN_HOW_IT_WORKS_VIDEO_MUTASHABIHAT'),
        'find-an-ayah' => env('MUTQIN_HOW_IT_WORKS_VIDEO_FIND_AN_AYAH'),
        'quran-revision' => env('MUTQIN_HOW_IT_WORKS_VIDEO_REVISION'),
        'hifz-plan' => env('MUTQIN_HOW_IT_WORKS_VIDEO_HIFZ_PLAN'),
    ],

    'learning_history' => [
        // Explainable historical results.
        'algorithm_version' => env('MUTQIN_ALGORITHM_VERSION', 'mutqin-recitation-v1'),
        'default_model_version' => env('MUTQIN_MODEL_VERSION', 'client-asr-v1'),
        'default_review_days' => (int) env('MUTQIN_DEFAULT_REVIEW_DAYS', 1),
        // 0 disables automatic soft-deletion of old completed assessments.
        'assessment_soft_delete_days' => (int) env('MUTQIN_ASSESSMENT_SOFT_DELETE_DAYS', 0),
        // Legacy alias: true only when raw_recording_retention === retain.
        'retain_raw_audio' => $rawRecordingRetention === 'retain',
    ],

    /*
     | Automated revision reminders (spaced murājaʿah + teacher tasks).
     | Zone ladders mirror resources/js/scripts/composables/useRetentionZones.js.
     */
    /*
     | Deterministic teacher revision recommendations and weak-spot evidence.
     | Lower reason_rank = higher priority when two sources target the same passage.
     */
    'revision_recommendations' => [
        'reason_rank' => [
            'teacher_tajweed_finding' => 1,
            'teacher_pronunciation_finding' => 1,
            'teacher_memorisation_finding' => 1,
            'teacher_confirmed_difficulty' => 2,
            'teacher_mushaf_annotation' => 2,
            'previous_revision' => 3,
            'previous_feedback' => 4,
            'plan_goal' => 5,
            'outstanding_assignment' => 6,
            'ai_word_match' => 7,
            'default' => 99,
        ],
        'min_weak_spot_attempts' => max(1, (int) env('MUTQIN_REVISION_MIN_WEAK_SPOT_ATTEMPTS', 2)),
        'min_recurring_mistake_count' => max(2, (int) env('MUTQIN_REVISION_MIN_RECURRING_MISTAKE_COUNT', 2)),
    ],

    'assignment_schedules' => [
        'max_open_per_teacher' => max(1, (int) env('MUTQIN_ASSIGNMENT_SCHEDULE_MAX_OPEN', 40)),
        'max_students' => max(1, (int) env('MUTQIN_ASSIGNMENT_SCHEDULE_MAX_STUDENTS', 80)),
        'max_catchup_per_run' => max(1, (int) env('MUTQIN_ASSIGNMENT_SCHEDULE_MAX_CATCHUP', 31)),
        'generate_limit' => max(1, (int) env('MUTQIN_ASSIGNMENT_SCHEDULE_GENERATE_LIMIT', 200)),
    ],

    'revision_reminders' => [
        'zones' => [
            'Fresh' => [0, 1, 2],
            'Stable' => [3, 7, 14],
            'Strong' => [30, 60, 90],
        ],
        'quiet_hours' => [
            'start' => max(0, min(23, (int) env('MUTQIN_REVISION_REMINDER_QUIET_START', 22))),
            'end' => max(0, min(23, (int) env('MUTQIN_REVISION_REMINDER_QUIET_END', 7))),
        ],
        'max_in_app_per_day' => max(1, (int) env('MUTQIN_REVISION_REMINDER_MAX_IN_APP_PER_DAY', 3)),
        'default_snooze_hours' => max(1, min(72, (int) env('MUTQIN_REVISION_REMINDER_SNOOZE_HOURS', 4))),
        'max_emails_per_day' => max(1, (int) env('MUTQIN_REVISION_REMINDER_MAX_EMAILS_PER_DAY', 1)),
    ],

    /*
     | Homework and lesson monitoring. Rates stay null when the underlying
     | records are missing. Time in the app is never a learning score.
     | Reminders only notify. They do not change a learning plan or create work.
     */
    'homework_monitoring' => [
        'attention' => [
            'overdue_homework' => true,
            'awaiting_review' => true,
            'revision_inconsistent' => true,
            'revision_consistency_below' => max(0, min(100, (int) env('MUTQIN_HOMEWORK_REVISION_BELOW', 50))),
            'repeated_absence' => true,
            'repeated_absence_min' => max(2, (int) env('MUTQIN_HOMEWORK_ABSENCE_MIN', 2)),
            'low_wording' => true,
            'min_wording_attempts' => max(2, (int) env('MUTQIN_HOMEWORK_MIN_WORDING_ATTEMPTS', 2)),
            'low_wording_percent' => max(0, min(100, (int) env('MUTQIN_HOMEWORK_LOW_WORDING_PERCENT', 65))),
        ],
        'reminders' => [
            'enabled' => filter_var(env('MUTQIN_HOMEWORK_REMINDERS_ENABLED', true), FILTER_VALIDATE_BOOL),
            'homework_lead_hours' => max(1, (int) env('MUTQIN_HOMEWORK_REMINDER_LEAD_HOURS', 24)),
            'lesson_lead_hours' => max(1, (int) env('MUTQIN_LESSON_REMINDER_LEAD_HOURS', 24)),
            'include_revision' => true,
            'include_overdue' => true,
            'max_per_student_per_day' => max(1, (int) env('MUTQIN_HOMEWORK_REMINDER_MAX_PER_DAY', 3)),
        ],
    ],

    /*
     | Dedicated teacher private notes (author-only; never exposed to learners/parents).
     | 0 disables the corresponding purge window.
     */
    'teacher_private_notes' => [
        'archive_purge_days' => max(0, (int) env('MUTQIN_TEACHER_PRIVATE_NOTE_ARCHIVE_PURGE_DAYS', 365)),
        'soft_delete_purge_days' => max(0, (int) env('MUTQIN_TEACHER_PRIVATE_NOTE_SOFT_DELETE_PURGE_DAYS', 30)),
    ],

    /**
     * Microphone + AI audio privacy.
     *
     * raw_recording_retention:
     * - never: do not persist learner audio blobs (memory/review URLs only for the active turn)
     * - temporary: may persist briefly, then delete via TTL / cleanup jobs (default)
     * - retain: intentionally keep local/session audio for learner replay (still never sold)
     *
     * Mutqin servers never store raw learner recordings in assessment tables regardless of mode.
     * Live PCM may be streamed to the configured external processor during an AI check.
     */
    'audio_privacy' => [
        'policy_version' => (string) env('MUTQIN_AUDIO_PRIVACY_POLICY_VERSION', '2026-09-01'),
        'processor_name' => (string) env('MUTQIN_AUDIO_PROCESSOR_NAME', 'Speechmatics'),
        'raw_recording_retention' => $rawRecordingRetention,
        // Hours before temporary local/server temp audio must be deleted.
        'temporary_ttl_hours' => max(1, (int) env('MUTQIN_TEMPORARY_RECORDING_TTL_HOURS', 24)),
        // Server-side scratch directory for any accidental temp audio files (never for long-term storage).
        'temp_disk_path' => env('MUTQIN_LEARNER_AUDIO_TEMP_PATH')
            ?: storage_path('app/tmp/learner-audio'),
    ],

    'recitation_mastery' => [
        'ema_alpha' => 0.15,
        'max_session_delta' => 0.10,
        'high_confidence_threshold' => 0.72,
        'persistent_weak_attempts' => 2,
    ],

    /*
     | Experimental acoustic Tajweed / Makharij pipeline (async job). Disabled by default.
     | Does not affect Speechmatics wording scores or student-facing grades when off.
     */
    'acoustic_tajweed' => [
        'enabled' => filter_var(env('MUTQIN_ACOUSTIC_TAJWEED_ENABLED', false), FILTER_VALIDATE_BOOL),
        'expose_teacher_playback' => filter_var(
            env('MUTQIN_ACOUSTIC_TAJWEED_EXPOSE_TEACHER', false),
            FILTER_VALIDATE_BOOL
        ),
        'provider' => (string) env('MUTQIN_ACOUSTIC_TAJWEED_PROVIDER', 'null'),
        'min_confidence' => max(0.0, min(1.0, (float) env('MUTQIN_ACOUSTIC_TAJWEED_MIN_CONFIDENCE', 0.3))),
        'queue' => (string) env('MUTQIN_ACOUSTIC_TAJWEED_QUEUE', 'default'),
        'hisnlabs' => [
            'python' => (string) env('MUTQIN_HISNLABS_PYTHON', 'python3'),
            'timeout_seconds' => max(10, (int) env('MUTQIN_HISNLABS_TIMEOUT_SECONDS', 90)),
        ],
    ],

    'ai_recite' => [
        'pause_policy' => [
            'hesitation_seconds' => max(0.5, (float) env('MUTQIN_HESITATION_PAUSE_SECONDS', 1.35)),
            'self_correction_seconds' => max(0.0, (float) env('MUTQIN_SELF_CORRECTION_PAUSE_SECONDS', 0.55)),
        ],
        /*
         * Optional default lifetime cap on AI voice checks (MemorisationAssessment rows).
         * Null / empty = no default cap; per-user override via users.ai_recite_lifetime_limit.
         */
        'default_lifetime_limit' => env('MUTQIN_AI_RECITE_DEFAULT_LIFETIME_LIMIT'),
        // UTC-day cap on saved voice checks (MemorisationAssessment rows). 0 disables.
        'default_daily_limit' => max(0, (int) env('MUTQIN_AI_RECITE_DEFAULT_DAILY_LIMIT', 10)),
        'daily_limit_exempt_emails' => array_values(array_filter(array_map(
            static fn (string $email): string => strtolower(trim($email)),
            explode(',', (string) env('MUTQIN_AI_RECITE_DAILY_LIMIT_EXEMPT_EMAILS', 'menacer72@gmail.com'))
        ))),
        'daily_limit_exempt_names' => array_values(array_filter(array_map(
            static fn (string $name): string => strtolower(preg_replace('/\s+/', ' ', trim($name)) ?? ''),
            explode('|', (string) env('MUTQIN_AI_RECITE_DAILY_LIMIT_EXEMPT_NAMES', 'amine menacer'))
        ))),
    ],

    /*
     | Learner referral programme.
     | Activation = referred user completes first real sitting (recognition only).
     | Reward = every N referred Pro conversions grants one complimentary Pro month.
     */
    'referrals' => [
        'pro_signups_for_free_month' => max(1, (int) env('MUTQIN_REFERRAL_PRO_SIGNUPS_FOR_FREE_MONTH', 3)),
    ],

    /*
     | User-owned durable files (feedback screenshots). Not AI temp audio.
     | Disk name must exist in config/filesystems.php (local | user_files | s3 | …).
     */
    'user_files' => [
        'disk' => env('MUTQIN_USER_FILES_DISK', 'local'),
        'screenshot_prefix' => 'feedback-screenshots',
        'avatar_prefix' => 'profile-avatars',
    ],

    /*
     | App-level encrypted backups (spatie/laravel-backup). Off by default until
     | destination credentials + archive password + scheduler are configured.
     | Laravel Cloud MySQL snapshots remain the primary DB recovery path.
     | See docs/backups.md.
     */
    'backup' => [
        'enabled' => filter_var(env('MUTQIN_BACKUP_ENABLED', false), FILTER_VALIDATE_BOOL),
        'disk' => env('BACKUP_DISK', 'backups'),
        'require_encryption' => filter_var(env('BACKUP_REQUIRE_ENCRYPTION', true), FILTER_VALIDATE_BOOL),
        'clean_at' => env('BACKUP_CLEAN_AT', '01:00'),
        'run_at' => env('BACKUP_RUN_AT', '01:30'),
        'monitor_at' => env('BACKUP_MONITOR_AT', '02:00'),
        // Laravel Cloud MySQL automated snapshot retention (dashboard), documented for ops.
        'cloud_mysql_retention_days' => (int) env('MUTQIN_CLOUD_MYSQL_BACKUP_RETENTION_DAYS', 30),
    ],

    'registered_users' => [
        'broadcast_email' => [
            'campaign_key' => (string) env('MUTQIN_REGISTERED_USER_BROADCAST_CAMPAIGN_KEY', 'registered_broadcast_2026'),
            'batch_size' => max(1, (int) env('MUTQIN_REGISTERED_USER_BROADCAST_BATCH_SIZE', 25)),
            'batch_delay_seconds' => max(1, (int) env('MUTQIN_REGISTERED_USER_BROADCAST_BATCH_DELAY_SECONDS', 60)),
            'queue' => (string) env('MUTQIN_REGISTERED_USER_BROADCAST_QUEUE', 'default'),
        ],
    ],

    /*
     | When true, authenticated learners receive the full feature set.
     | Tests set MUTQIN_UNRESTRICTED_SUBSCRIPTION=false. Production must keep
     | paid gates on unless this flag is explicitly enabled.
     */
    'unrestricted_subscription' => filter_var(env('MUTQIN_UNRESTRICTED_SUBSCRIPTION', false), FILTER_VALIDATE_BOOL),

    'waiting_list' => [
        // Set true only in local/dev if DNS checks block legitimate test signups.
        'skip_mail_domain_dns_check' => filter_var(env('MUTQIN_WAITING_LIST_SKIP_DNS', true), FILTER_VALIDATE_BOOL),
        // mutqin.ai Cloud env: set to mysql, mutqin_signups, or attach the app MySQL cluster
        // as the default DB (see .env.example). When MUTQIN_SIGNUP_DB_DATABASE is set,
        // mutqin_signups is used automatically unless MUTQIN_WAITING_LIST_DB_CONNECTION overrides.
        'database_connection' => env('MUTQIN_WAITING_LIST_DB_CONNECTION')
            ?: (trim((string) env('MUTQIN_SIGNUP_DB_DATABASE', '')) !== ''
                ? 'mutqin_signups'
                : null),
        'launch_email' => [
            'campaign_key' => (string) env('MUTQIN_WAITLIST_LAUNCH_CAMPAIGN_KEY', 'waitlist_launch_2026'),
            'batch_size' => max(1, (int) env('MUTQIN_WAITLIST_LAUNCH_BATCH_SIZE', 25)),
            'batch_delay_seconds' => max(1, (int) env('MUTQIN_WAITLIST_LAUNCH_BATCH_DELAY_SECONDS', 60)),
            'queue' => (string) env('MUTQIN_WAITLIST_LAUNCH_QUEUE', 'default'),
        ],
    ],

    /*
     | Favicon / PWA icon cache bust (public/favicon-*.png, public/icons/*).
     | Bump when running scripts/render-brand-icons.php; keep in sync with BRAND_ICONS_VERSION in public/sw.js.
     */
    'brand_icons' => [
        'version' => (string) env('MUTQIN_BRAND_ICONS_VERSION', '20261216b'),
    ],

    /*
     | Universal student / class roster import (Mutqin 2.0).
     | Uploads stay on a private disk until reviewed; extraction never writes live records.
     */
    'student_import' => [
        'disk' => (string) env('MUTQIN_STUDENT_IMPORT_DISK', 'student_imports'),
        /*
         | When false (default), roster files are parsed during the upload request so teachers
         | can review without a queue worker. Set true in production if a worker cluster handles
         | ProcessStudentImportBatchJob instead.
         */
        'queue_processing' => filter_var(env('MUTQIN_STUDENT_IMPORT_QUEUE_PROCESSING', false), FILTER_VALIDATE_BOOL),
        'retention_hours' => max(1, (int) env('MUTQIN_STUDENT_IMPORT_RETENTION_HOURS', 72)),
        'max_file_bytes' => max(1024, (int) env('MUTQIN_STUDENT_IMPORT_MAX_FILE_BYTES', 10 * 1024 * 1024)),
        'max_files_per_batch' => max(1, (int) env('MUTQIN_STUDENT_IMPORT_MAX_FILES', 10)),
        'max_pasted_text_bytes' => max(1024, (int) env('MUTQIN_STUDENT_IMPORT_MAX_PASTE_BYTES', 512 * 1024)),
        'max_spreadsheet_rows' => max(10, (int) env('MUTQIN_STUDENT_IMPORT_MAX_SHEET_ROWS', 10000)),
        'max_spreadsheet_columns' => max(4, (int) env('MUTQIN_STUDENT_IMPORT_MAX_SHEET_COLS', 64)),
        'clamav_socket' => (string) env('MUTQIN_STUDENT_IMPORT_CLAMAV_SOCKET', ''),
        'allowed_extensions' => ['csv', 'xlsx', 'xls', 'ods', 'docx', 'doc', 'md', 'markdown', 'txt', 'pdf', 'json'],
        'mime_map' => [
            'csv' => ['text/csv', 'text/plain', 'application/csv'],
            'txt' => ['text/plain'],
            'md' => ['text/plain', 'text/markdown'],
            'markdown' => ['text/plain', 'text/markdown'],
            'json' => ['application/json', 'text/plain'],
            'pdf' => ['application/pdf'],
            'xlsx' => [
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/zip',
            ],
            'xls' => ['application/vnd.ms-excel'],
            'ods' => ['application/vnd.oasis.opendocument.spreadsheet'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'doc' => ['application/msword', 'application/octet-stream', 'text/plain'],
        ],
    ],
];
