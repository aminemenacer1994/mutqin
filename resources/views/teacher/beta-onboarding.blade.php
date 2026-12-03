@extends('layouts.teacher-beta')

@section('content')
    @php
        $stepNumber = match ($betaStep) {
            'students' => 3,
            'tour' => 2,
            default => 1,
        };
        $progress = match ($betaStep) {
            'students' => '100%',
            'tour' => '66%',
            default => '33%',
        };
        $tourSections = [
            ['title' => 'ui.teacher_beta_tour_overview_title', 'body' => 'ui.teacher_beta_tour_overview_body', 'icon' => '⌂'],
            ['title' => 'ui.teacher_beta_tour_students_title', 'body' => 'ui.teacher_beta_tour_students_body', 'icon' => '☺'],
            ['title' => 'ui.teacher_beta_tour_assignments_title', 'body' => 'ui.teacher_beta_tour_assignments_body', 'icon' => '▣'],
            ['title' => 'ui.teacher_beta_tour_plans_title', 'body' => 'ui.teacher_beta_tour_plans_body', 'icon' => '▤'],
            ['title' => 'ui.teacher_beta_tour_messages_title', 'body' => 'ui.teacher_beta_tour_messages_body', 'icon' => '✉'],
            ['title' => 'ui.teacher_beta_tour_attendance_title', 'body' => 'ui.teacher_beta_tour_attendance_body', 'icon' => '✓'],
            ['title' => 'ui.teacher_beta_tour_settings_title', 'body' => 'ui.teacher_beta_tour_settings_body', 'icon' => '⚙'],
        ];
    @endphp
    <main class="beta-card">
        <div class="step">
            <span>{{ __('ui.teacher_beta_setup_kicker') }}</span>
            <span>{{ __('ui.auth_register_step', ['current' => $stepNumber, 'total' => 3]) }}</span>
        </div>
        <div class="bar" aria-hidden="true"><span style="width: {{ $progress }}"></span></div>

        @if ($errors->any())
            <p class="error" role="alert">{{ $errors->first() }}</p>
        @endif

        @if ($betaStep === 'students')
            <h1 class="left">{{ __('ui.teacher_beta_students_title') }}</h1>
            <p class="lede left">{{ __('ui.teacher_beta_students_lede') }}</p>
            <form method="post" action="{{ route('teacher.onboarding.update') }}" enctype="multipart/form-data">
                @csrf
                <label class="choice is-on">
                    <input type="radio" name="setup" value="sample" checked>
                    <strong>{{ __('ui.teacher_beta_students_sample') }}</strong>
                    <small>{{ __('ui.teacher_beta_students_sample_recommended') }}</small>
                    <span>{{ __('ui.teacher_beta_students_sample_body') }}</span>
                </label>
                <label class="choice">
                    <input type="radio" name="setup" value="own">
                    <strong>{{ __('ui.teacher_beta_students_own') }}</strong>
                    <span>{{ __('ui.teacher_beta_students_own_body') }}</span>
                </label>
                <label class="choice">
                    <input type="radio" name="setup" value="import">
                    <strong>{{ __('ui.teacher_beta_students_import') }}</strong>
                    <span>{{ __('ui.teacher_beta_students_import_body') }}</span>
                </label>
                <p class="notice">{{ __('ui.teacher_beta_students_notice') }}</p>
                <div data-own hidden>
                    <label for="student_names">{{ __('ui.teacher_onboarding_names_label') }}</label>
                    <textarea id="student_names" name="student_names" rows="4" placeholder="{{ __('ui.teacher_onboarding_names_multiline_help') }}"></textarea>
                </div>
                <div data-import hidden>
                    <label for="roster">{{ __('ui.teacher_onboarding_import_file_label') }}</label>
                    <input id="roster" name="files[]" type="file" accept=".csv,text/csv">
                </div>
                <button class="btn" type="submit" name="action" value="students">{{ __('ui.teacher_beta_students_create_sample') }}</button>
            </form>
            <form method="post" action="{{ route('teacher.onboarding.update') }}">
                @csrf
                <button class="quiet" type="submit" name="action" value="dismiss" style="background:none;border:0;width:100%;">{{ __('ui.teacher_beta_students_skip') }}</button>
            </form>
            <script>
                const choices = document.querySelectorAll('input[name="setup"]');
                const own = document.querySelector('[data-own]');
                const imported = document.querySelector('[data-import]');
                const button = document.querySelector('button[name="action"][value="students"]');
                const labels = {
                    sample: @json(__('ui.teacher_beta_students_create_sample')),
                    own: @json(__('ui.teacher_onboarding_names_confirm')),
                    import: @json(__('ui.teacher_onboarding_import_confirm')),
                };
                function sync() {
                    const value = document.querySelector('input[name="setup"]:checked')?.value || 'sample';
                    choices.forEach((input) => input.closest('.choice')?.classList.toggle('is-on', input.checked));
                    own.hidden = value !== 'own';
                    imported.hidden = value !== 'import';
                    button.textContent = labels[value] || labels.sample;
                }
                choices.forEach((input) => input.addEventListener('change', sync));
                sync();
            </script>
        @elseif ($betaStep === 'tour')
            <h1 class="left">{{ __('ui.teacher_beta_tour_title') }}</h1>
            <p class="lede left">{{ __('ui.teacher_beta_tour_lede') }}</p>
            @foreach ($tourSections as $section)
                <div class="feature">
                    <div class="beta-icon" style="width:42px;height:42px;margin:0;font-size:18px;" aria-hidden="true">{{ $section['icon'] }}</div>
                    <div>
                        <strong>{{ __($section['title']) }}</strong>
                        <p>{{ __($section['body']) }}</p>
                    </div>
                </div>
            @endforeach
            <form method="post" action="{{ route('teacher.onboarding.update') }}">
                @csrf
                <button class="btn" type="submit" name="action" value="beta_students">{{ __('ui.teacher_beta_tour_continue') }}</button>
            </form>
            <form method="post" action="{{ route('teacher.onboarding.update') }}">
                @csrf
                <button class="quiet" type="submit" name="action" value="dismiss" style="background:none;border:0;width:100%;">{{ __('ui.teacher_beta_setup_skip_intro') }}</button>
            </form>
        @else
            <div class="beta-icon" aria-hidden="true">☰</div>
            <h1>{{ $greetingName !== '' ? __('ui.teacher_onboarding_greeting', ['name' => $greetingName]) : __('ui.teacher_beta_welcome_title') }}</h1>
            <p class="lede">{{ __('ui.teacher_beta_setup_welcome') }}</p>
            <p class="notice">{{ __('ui.teacher_beta_disclaimer') }}</p>
            <div class="feature"><div class="beta-icon" style="width:42px;height:42px;margin:0;font-size:18px;">☺</div><div><strong>{{ __('ui.teacher_beta_setup_students_title') }}</strong><p>{{ __('ui.teacher_beta_setup_students_body') }}</p></div></div>
            <div class="feature"><div class="beta-icon" style="width:42px;height:42px;margin:0;font-size:18px;">▣</div><div><strong>{{ __('ui.teacher_beta_setup_teach_title') }}</strong><p>{{ __('ui.teacher_beta_setup_teach_body') }}</p></div></div>
            <div class="feature"><div class="beta-icon" style="width:42px;height:42px;margin:0;font-size:18px;">↗</div><div><strong>{{ __('ui.teacher_beta_setup_progress_title') }}</strong><p>{{ __('ui.teacher_beta_setup_progress_body') }}</p></div></div>
            <form method="post" action="{{ route('teacher.onboarding.update') }}">
                @csrf
                <button class="btn" type="submit" name="action" value="beta_tour">{{ __('ui.teacher_beta_welcome_continue') }}</button>
            </form>
            <form method="post" action="{{ route('teacher.onboarding.update') }}">
                @csrf
                <button class="quiet" type="submit" name="action" value="dismiss" style="background:none;border:0;width:100%;">{{ __('ui.teacher_beta_setup_skip_intro') }}</button>
            </form>
        @endif
    </main>
@endsection