<?php

return [
    /*
    | Native home-screen widgets (iOS, Android, macOS, Windows). Off unless
    | MUTQIN_WIDGETS_ENABLED=true. Does not affect the PWA or web dashboard.
    */
    'enabled' => filter_var(env('MUTQIN_WIDGETS_ENABLED', true), FILTER_VALIDATE_BOOL),

    'api_version' => '1',

    'sanctum_token_name' => 'widget-device',

    'abilities' => [
        'read' => 'widget:read',
    ],

    /*
    | Snapshot cache (per user, per widget bundle). Widget clients should still
    | respect generated_at and ttl_seconds in the payload.
    */
    'cache_ttl_seconds' => max(30, (int) env('MUTQIN_WIDGET_CACHE_TTL', 120)),

    'device_token_expiry_days' => max(1, (int) env('MUTQIN_WIDGET_TOKEN_EXPIRY_DAYS', 180)),

    'max_devices_per_user' => max(1, (int) env('MUTQIN_WIDGET_MAX_DEVICES', 8)),

    'platforms' => ['ios', 'android', 'macos', 'windows', 'other'],

    'allowed_deep_link_routes' => [
        'memorisation',
        'dashboard',
        'teacher.dashboard',
        'parent.dashboard',
    ],

    /*
    | Catalog entries power Settings → Widgets & Shortcuts previews. kind=native
    | only — never label install-to-home-screen flows as WidgetKit/Glance widgets.
    */
    'catalog' => [
        'continue_learning' => [
            'roles' => ['learner'],
            'platforms' => ['ios', 'android', 'macos', 'windows'],
            'kind' => 'native',
            'sizes' => ['small', 'medium'],
            'privacy' => 'aggregate',
            'title_key' => 'widgets.catalog.continue_learning.title',
            'description_key' => 'widgets.catalog.continue_learning.description',
        ],
        'todays_learning' => [
            'roles' => ['learner'],
            'platforms' => ['ios', 'android', 'macos', 'windows'],
            'kind' => 'native',
            'sizes' => ['medium'],
            'privacy' => 'aggregate',
            'title_key' => 'widgets.catalog.todays_learning.title',
            'description_key' => 'widgets.catalog.todays_learning.description',
        ],
        'last_memorisation_session' => [
            'roles' => ['learner'],
            'platforms' => ['ios', 'android', 'macos', 'windows'],
            'kind' => 'native',
            'sizes' => ['small', 'medium'],
            'privacy' => 'aggregate',
            'title_key' => 'widgets.catalog.last_memorisation_session.title',
            'description_key' => 'widgets.catalog.last_memorisation_session.description',
            'refresh_note_key' => 'widgets.catalog.refresh_os_limited',
        ],
        'smart_revision' => [
            'roles' => ['learner'],
            'platforms' => ['ios', 'android', 'macos', 'windows'],
            'kind' => 'native',
            'sizes' => ['medium', 'large'],
            'privacy' => 'aggregate',
            'title_key' => 'widgets.catalog.smart_revision.title',
            'description_key' => 'widgets.catalog.smart_revision.description',
        ],
        'last_played_recitation' => [
            'roles' => ['learner'],
            'platforms' => ['ios', 'android', 'macos'],
            'kind' => 'native',
            'sizes' => ['small', 'medium'],
            'privacy' => 'aggregate',
            'title_key' => 'widgets.catalog.last_played_recitation.title',
            'description_key' => 'widgets.catalog.last_played_recitation.description',
        ],
        'todays_assignments' => [
            'roles' => ['learner'],
            'platforms' => ['ios', 'android', 'macos', 'windows'],
            'kind' => 'native',
            'sizes' => ['medium'],
            'privacy' => 'aggregate',
            'title_key' => 'widgets.catalog.todays_assignments.title',
            'description_key' => 'widgets.catalog.todays_assignments.description',
        ],
        'teacher_daily_overview' => [
            'roles' => ['teacher'],
            'platforms' => ['ios', 'android', 'macos', 'windows'],
            'kind' => 'native',
            'sizes' => ['medium', 'large'],
            'privacy' => 'aggregate',
            'title_key' => 'widgets.catalog.teacher_daily_overview.title',
            'description_key' => 'widgets.catalog.teacher_daily_overview.description',
        ],
        'teacher_todays_teaching' => [
            'roles' => ['teacher'],
            'platforms' => ['ios', 'android', 'macos', 'windows'],
            'kind' => 'native',
            'sizes' => ['medium', 'large'],
            'privacy' => 'teacher_device',
            'title_key' => 'widgets.catalog.teacher_todays_teaching.title',
            'description_key' => 'widgets.catalog.teacher_todays_teaching.description',
        ],
        'teacher_attendance' => [
            'roles' => ['teacher'],
            'platforms' => ['ios', 'android', 'macos', 'windows'],
            'kind' => 'native',
            'sizes' => ['medium'],
            'privacy' => 'aggregate',
            'title_key' => 'widgets.catalog.teacher_attendance.title',
            'description_key' => 'widgets.catalog.teacher_attendance.description',
        ],
        'teacher_students_needing_attention' => [
            'roles' => ['teacher'],
            'platforms' => ['ios', 'android', 'macos'],
            'kind' => 'native',
            'sizes' => ['medium', 'large'],
            'privacy' => 'teacher_device',
            'title_key' => 'widgets.catalog.teacher_students_needing_attention.title',
            'description_key' => 'widgets.catalog.teacher_students_needing_attention.description',
        ],
        'parent_progress_summary' => [
            'roles' => ['parent'],
            'platforms' => ['ios', 'android', 'macos', 'windows'],
            'kind' => 'native',
            'sizes' => ['medium'],
            'privacy' => 'aggregate',
            'title_key' => 'widgets.catalog.parent_progress_summary.title',
            'description_key' => 'widgets.catalog.parent_progress_summary.description',
        ],
        'parent_children_overview' => [
            'roles' => ['parent'],
            'platforms' => ['ios', 'android', 'macos'],
            'kind' => 'native',
            'sizes' => ['medium', 'large'],
            'privacy' => 'aggregate',
            'title_key' => 'widgets.catalog.parent_children_overview.title',
            'description_key' => 'widgets.catalog.parent_children_overview.description',
        ],
        'parent_todays_homework' => [
            'roles' => ['parent'],
            'platforms' => ['ios', 'android', 'macos', 'windows'],
            'kind' => 'native',
            'sizes' => ['medium', 'large'],
            'privacy' => 'aggregate',
            'title_key' => 'widgets.catalog.parent_todays_homework.title',
            'description_key' => 'widgets.catalog.parent_todays_homework.description',
        ],
        'parent_teacher_updates' => [
            'roles' => ['parent'],
            'platforms' => ['ios', 'android', 'macos', 'windows'],
            'kind' => 'native',
            'sizes' => ['medium'],
            'privacy' => 'aggregate',
            'title_key' => 'widgets.catalog.parent_teacher_updates.title',
            'description_key' => 'widgets.catalog.parent_teacher_updates.description',
        ],
    ],

    'shortcut_disclaimer_key' => 'widgets.settings.shortcut_not_widget',

    'platform_guides' => [
        [
            'platform' => 'ios',
            'title_key' => 'widgets.platform.ios.title',
            'steps_key' => 'widgets.platform.ios.steps',
            'requires_host_app' => true,
        ],
        [
            'platform' => 'android',
            'title_key' => 'widgets.platform.android.title',
            'steps_key' => 'widgets.platform.android.steps',
            'requires_host_app' => true,
        ],
        [
            'platform' => 'macos',
            'title_key' => 'widgets.platform.macos.title',
            'steps_key' => 'widgets.platform.macos.steps',
            'requires_host_app' => true,
        ],
        [
            'platform' => 'windows',
            'title_key' => 'widgets.platform.windows.title',
            'steps_key' => 'widgets.platform.windows.steps',
            'requires_host_app' => true,
        ],
    ],
];