@extends('layouts.app')

@php
    use App\Support\TeacherOnboarding;

    $step = $state['step'];
    $preferences = $state['preferences'];
    $greetingName = $greetingName ?? '';
    $stepNumber = (int) array_search($step, $steps, true) + 1;
    $isLast = $step === 'migration';
    $migration = is_array($migration ?? null) ? $migration : null;
    $migrationMethod = is_array($migration) ? ($migration['method'] ?? null) : null;
    $screens = [
        'environment' => [
            'greeting' => $greetingName !== ''
                ? __('ui.teacher_onboarding_greeting', ['name' => $greetingName])
                : __('ui.teacher_onboarding_greeting_plain'),
            'title' => __('ui.teacher_onboarding_environment_title'),
            'lede' => __('ui.teacher_onboarding_environment_lede'),
            'note' => null,
        ],
        'size' => [
            'greeting' => null,
            'title' => __('ui.teacher_onboarding_size_title'),
            'lede' => __('ui.teacher_onboarding_size_lede'),
            'note' => null,
        ],
        'migration' => [
            'greeting' => null,
            'title' => match ($migrationMethod) {
                'import' => __('ui.teacher_onboarding_migration_title_import'),
                'demo' => __('ui.teacher_onboarding_migration_title_demo'),
                default => __('ui.teacher_onboarding_migration_title_names'),
            },
            'lede' => match ($migrationMethod) {
                'import' => __('ui.teacher_onboarding_migration_lede_import'),
                'demo' => __('ui.teacher_onboarding_migration_lede_none'),
                'names' => (($migration['name_mode'] ?? '') === 'multiline')
                    ? __('ui.teacher_onboarding_migration_lede_1_10')
                    : __('ui.teacher_onboarding_migration_lede_default'),
                default => TeacherOnboarding::migrationLede($preferences['classroom_size'] ?? null),
            },
            'note' => TeacherOnboarding::environmentNote($preferences['teaching_environment'] ?? null),
        ],
    ];
    $screen = $screens[$step];
    $alternativeKey = 'ui.teacher_onboarding_alternative_import';
    if (is_array($migration) && ($migration['alternative'] ?? '') === 'names') {
        $alternativeKey = ($migration['name_mode'] ?? '') === 'multiline'
            ? 'ui.teacher_onboarding_alternative_names'
            : 'ui.teacher_onboarding_alternative_simple';
    }
@endphp

@section('content')
    @if(app(\App\Services\TeacherBeta\TeacherActivity::class)->eligible(request()))
        <span hidden data-teacher-activity-page></span>
    @endif
<div class="auth-page auth-page--compact">
    <div class="auth-panel teacher-onboarding">
        <header class="auth-greeting">
            @if ($screen['greeting'])
                <p class="auth-greeting__kicker">{{ $screen['greeting'] }}</p>
            @endif
            <h1 class="auth-heading">{{ $screen['title'] }}</h1>
            <p class="auth-lede">{{ $screen['lede'] }}</p>
            @if ($screen['note'])
                <p class="auth-offer">{{ $screen['note'] }}</p>
            @endif
            <p class="auth-step" id="teacher-onboarding-step">{{ __('ui.auth_register_step', ['current' => $stepNumber, 'total' => count($steps)]) }}</p>
            <div
                class="auth-progress"
                role="progressbar"
                aria-labelledby="teacher-onboarding-step"
                aria-valuemin="1"
                aria-valuemax="{{ count($steps) }}"
                aria-valuenow="{{ $stepNumber }}"
            >
                @foreach ($steps as $index => $stepKey)
                    <span @class(['is-on' => $index < $stepNumber])></span>
                @endforeach
            </div>
        </header>

        @if ($errors->any())
            <div class="alert alert-danger auth-alert" role="alert">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('teacher.onboarding.update') }}" class="auth-form" @if ($isLast) enctype="multipart/form-data" @endif>
            @csrf

            @if ($isLast && is_array($migration))
                @if ($migration['method'] === 'names')
                    @if (count($migration['groups']) > 1)
                        <div class="teacher-onboarding__field">
                            <label class="form-label" for="teacher-onboarding-group">{{ __('ui.teacher_onboarding_import_group') }}</label>
                            <select id="teacher-onboarding-group" name="group_id" class="form-control">
                                @foreach ($migration['groups'] as $group)
                                    <option value="{{ $group->id }}">{{ $group->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    @if ($migration['names'] === [])
                        <div class="teacher-onboarding__field">
                            @if ($migration['name_mode'] === 'multiline')
                                <label class="form-label" for="teacher-onboarding-student-names">{{ __('ui.teacher_onboarding_names_label') }}</label>
                                <textarea
                                    id="teacher-onboarding-student-names"
                                    name="student_names"
                                    class="form-control"
                                    rows="4"
                                    autocomplete="off"
                                    @error('names') aria-invalid="true" @enderror
                                >{{ old('student_names') }}</textarea>
                                <p class="auth-offer">{{ __('ui.teacher_onboarding_names_multiline_help') }}</p>
                            @else
                                <label class="form-label" for="teacher-onboarding-student-name">{{ __('ui.teacher_onboarding_names_simple_label') }}</label>
                                <input
                                    id="teacher-onboarding-student-name"
                                    name="student_name"
                                    class="form-control"
                                    type="text"
                                    maxlength="120"
                                    autocomplete="off"
                                    value="{{ old('student_name') }}"
                                    @error('names') aria-invalid="true" @enderror
                                >
                            @endif
                        </div>
                        <button type="submit" name="action" value="preview" class="btn auth-submit">
                            {{ __('ui.teacher_onboarding_names_review') }}
                        </button>
                    @else
                        <ul class="teacher-onboarding__roster" aria-label="{{ __('ui.teacher_onboarding_names_label') }}">
                            @foreach ($migration['names'] as $index => $row)
                                <li @class(['is-duplicate' => $row['duplicate']])>
                                    <label class="form-label" for="teacher-onboarding-name-{{ $index }}">{{ __('ui.teacher_onboarding_import_name') }}</label>
                                    <input
                                        id="teacher-onboarding-name-{{ $index }}"
                                        class="form-control"
                                        type="text"
                                        name="names[]"
                                        maxlength="120"
                                        autocomplete="off"
                                        value="{{ $row['name'] }}"
                                        @if ($row['duplicate']) aria-invalid="true" aria-describedby="teacher-onboarding-name-{{ $index }}-flag" @endif
                                    >
                                    @if ($row['duplicate'])
                                        <p class="teacher-onboarding__flag" id="teacher-onboarding-name-{{ $index }}-flag" role="status">{{ __('ui.teacher_onboarding_names_duplicate') }}</p>
                                    @endif
                                </li>
                            @endforeach
                            <li>
                                <label class="form-label" for="teacher-onboarding-name-extra">{{ __('ui.teacher_onboarding_import_name') }}</label>
                                <input id="teacher-onboarding-name-extra" class="form-control" type="text" name="names[]" maxlength="120" autocomplete="off" value="">
                            </li>
                        </ul>
                        <button type="submit" name="action" value="confirm" class="btn auth-submit">
                            {{ __('ui.teacher_onboarding_names_confirm') }}
                        </button>
                    @endif
                @elseif ($migration['method'] === 'import')
                    @if (count($migration['groups']) > 1)
                        <div class="teacher-onboarding__field">
                            <label class="form-label" for="teacher-onboarding-group">{{ __('ui.teacher_onboarding_import_group') }}</label>
                            <select id="teacher-onboarding-group" name="group_id" class="form-control">
                                @foreach ($migration['groups'] as $group)
                                    <option value="{{ $group->id }}">{{ $group->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    @if ($migration['rows'] === [])
                        <div class="teacher-onboarding__field">
                            <label class="form-label" for="teacher-onboarding-roster-file">{{ __('ui.teacher_onboarding_import_file_label') }}</label>
                            <input id="teacher-onboarding-roster-file" class="form-control" type="file" name="files[]" multiple>
                        </div>
                        <div class="teacher-onboarding__field">
                            <label class="form-label" for="teacher-onboarding-roster-paste">{{ __('ui.teacher_onboarding_import_paste_label') }}</label>
                            <textarea id="teacher-onboarding-roster-paste" name="pasted_text" class="form-control" rows="4" autocomplete="off">{{ old('pasted_text') }}</textarea>
                        </div>
                        <button type="submit" name="action" value="preview" class="btn auth-submit">
                            {{ __('ui.teacher_onboarding_import_review') }}
                        </button>
                    @else
                        <ul class="teacher-onboarding__roster" aria-label="{{ __('ui.teacher_onboarding_import_review') }}">
                            @foreach ($migration['rows'] as $row)
                                <li @class(['is-duplicate' => $row['duplicate'], 'is-invalid' => $row['status'] === 'invalid' || $row['status'] === 'failed'])>
                                    <label class="form-label" for="teacher-onboarding-row-{{ $row['id'] }}-name">{{ __('ui.teacher_onboarding_import_name') }}</label>
                                    <input id="teacher-onboarding-row-{{ $row['id'] }}-name" class="form-control" type="text" name="rows[{{ $row['id'] }}][name]" maxlength="255" autocomplete="off" value="{{ $row['name'] }}">
                                    <label class="form-label" for="teacher-onboarding-row-{{ $row['id'] }}-email">{{ __('ui.teacher_onboarding_import_email') }}</label>
                                    <input
                                        id="teacher-onboarding-row-{{ $row['id'] }}-email"
                                        class="form-control"
                                        type="email"
                                        name="rows[{{ $row['id'] }}][email]"
                                        maxlength="255"
                                        autocomplete="off"
                                        dir="ltr"
                                        value="{{ $row['email'] }}"
                                        @if ($row['duplicate'] || $row['errors'] !== []) aria-invalid="true" aria-describedby="teacher-onboarding-row-{{ $row['id'] }}-flag" @endif
                                    >
                                    @if ($row['duplicate'])
                                        <p class="teacher-onboarding__flag" id="teacher-onboarding-row-{{ $row['id'] }}-flag" role="status">{{ __('ui.teacher_onboarding_import_duplicate') }}</p>
                                    @elseif ($row['errors'] !== [])
                                        <p class="teacher-onboarding__flag" id="teacher-onboarding-row-{{ $row['id'] }}-flag" role="status">{{ $row['errors'][0] }}</p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        <button type="submit" name="action" value="confirm" class="btn auth-submit">
                            {{ __('ui.teacher_onboarding_import_confirm') }}
                        </button>
                    @endif
                @else
                    <button type="submit" name="action" value="demo" class="btn auth-submit">
                        {{ __('ui.teacher_onboarding_demo_open') }}
                    </button>
                @endif

                <p class="auth-footer auth-footer--quiet teacher-onboarding__footer">
                    <button type="submit" name="action" value="back" class="auth-link" formnovalidate>{{ __('ui.auth_register_back') }}</button>
                    @if ($migration['names'] !== [] || $migration['rows'] !== [])
                        <button type="submit" name="action" value="clear" class="auth-link" formnovalidate>{{ __('ui.teacher_onboarding_start_again') }}</button>
                    @endif
                    <button type="submit" name="action" value="switch" class="auth-link teacher-onboarding__alternative" formnovalidate>{{ __($alternativeKey) }}</button>
                    <button type="submit" name="action" value="dashboard" class="auth-link" formnovalidate>{{ __('ui.teacher_onboarding_go_dashboard') }}</button>
                </p>
                <input type="hidden" name="migration_method" value="{{ $migration['alternative'] }}">
            @else
                @php
                    $choices = match ($step) {
                        'environment' => [
                            'name' => 'teaching_environment',
                            'error' => 'teaching_environment',
                            'selected' => old('teaching_environment', $preferences['teaching_environment'] ?? null),
                            'options' => [
                                'independent' => ['bi-person', 'teacher_onboarding_environment_independent'],
                                'academy' => ['bi-building', 'teacher_onboarding_environment_academy'],
                                'masjid' => ['bi-moon', 'teacher_onboarding_environment_masjid'],
                                'starting' => ['bi-compass', 'teacher_onboarding_environment_starting'],
                            ],
                        ],
                        default => [
                            'name' => 'classroom_size',
                            'error' => 'classroom_size',
                            'selected' => old('classroom_size', $preferences['classroom_size'] ?? null),
                            'options' => [
                                '1_10' => ['bi-person', 'teacher_onboarding_size_1_10'],
                                '11_30' => ['bi-people', 'teacher_onboarding_size_11_30'],
                                '31_plus' => ['bi-people-fill', 'teacher_onboarding_size_31_plus'],
                                'none' => ['bi-person-dash', 'teacher_onboarding_size_none'],
                            ],
                        ],
                    };
                @endphp

                <fieldset class="auth-role">
                    <legend class="visually-hidden">{{ $screen['title'] }}</legend>
                    <div class="auth-role__options" role="radiogroup" aria-label="{{ $screen['title'] }}" @error($choices['error']) aria-invalid="true" @enderror>
                        @foreach ($choices['options'] as $value => [$icon, $titleKey])
                            <label class="auth-role__option" for="teacher-onboarding-{{ $choices['name'] }}-{{ $value }}">
                                <input
                                    id="teacher-onboarding-{{ $choices['name'] }}-{{ $value }}"
                                    type="radio"
                                    name="{{ $choices['name'] }}"
                                    value="{{ $value }}"
                                    @checked($choices['selected'] === $value)
                                    required
                                >
                                <span class="auth-role__icon" aria-hidden="true"><i class="bi {{ $icon }}"></i></span>
                                <span class="auth-role__copy">
                                    <span class="auth-role__title">{{ __("ui.$titleKey") }}</span>
                                </span>
                                <span class="auth-role__mark" aria-hidden="true"></span>
                            </label>
                        @endforeach
                    </div>
                    @error($choices['error'])
                        <span class="invalid-feedback d-block" role="alert">{{ $message }}</span>
                    @enderror
                </fieldset>

                <button type="submit" name="action" value="continue" class="btn auth-submit">
                    {{ __('ui.connections_continue') }}
                </button>

                <p class="auth-footer auth-footer--quiet teacher-onboarding__footer">
                    @if ($stepNumber > 1)
                        <button type="submit" name="action" value="back" class="auth-link" formnovalidate>{{ __('ui.auth_register_back') }}</button>
                    @endif
                    <button type="submit" name="action" value="skip" class="auth-link" formnovalidate>{{ __('ui.teacher_onboarding_skip_step') }}</button>
                    <button type="submit" name="action" value="dismiss" class="auth-link" formnovalidate>{{ __('ui.teacher_onboarding_skip_setup') }}</button>
                </p>
            @endif
        </form>
    </div>
</div>
@include('partials.auth-flow-compact')
@endsection
