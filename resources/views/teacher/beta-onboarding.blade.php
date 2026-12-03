@extends('layouts.teacher-beta')

@section('content')
    <main class="beta-card">
        <div class="step">
            <span>{{ __('ui.teacher_beta_setup_kicker') }}</span>
            <span>{{ __('ui.auth_register_step', ['current' => $step === 'students' ? 2 : 1, 'total' => 2]) }}</span>
        </div>
        <div class="bar" aria-hidden="true"><span style="width: {{ $step === 'students' ? '100%' : '50%' }}"></span></div>

        @if ($errors->any())
            <p class="error" role="alert">{{ $errors->first() }}</p>
        @endif

        @if ($step === 'students')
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
        @else
            <div class="beta-icon" aria-hidden="true">☰</div>
            <h1>{{ $greetingName !== '' ? __('ui.teacher_onboarding_greeting', ['name' => $greetingName]) : __('ui.teacher_onboarding_greeting_plain') }}</h1>
            <p class="lede">{{ __('ui.teacher_beta_setup_welcome') }}</p>
            <div class="feature"><div class="beta-icon" style="width:42px;height:42px;margin:0;font-size:18px;">☺</div><div><strong>{{ __('ui.teacher_beta_setup_students_title') }}</strong><p>{{ __('ui.teacher_beta_setup_students_body') }}</p></div></div>
            <div class="feature"><div class="beta-icon" style="width:42px;height:42px;margin:0;font-size:18px;">▣</div><div><strong>{{ __('ui.teacher_beta_setup_teach_title') }}</strong><p>{{ __('ui.teacher_beta_setup_teach_body') }}</p></div></div>
            <div class="feature"><div class="beta-icon" style="width:42px;height:42px;margin:0;font-size:18px;">↗</div><div><strong>{{ __('ui.teacher_beta_setup_progress_title') }}</strong><p>{{ __('ui.teacher_beta_setup_progress_body') }}</p></div></div>
            <form method="post" action="{{ route('teacher.onboarding.update') }}">
                @csrf
                <button class="btn" type="submit" name="action" value="beta_students">{{ __('ui.teacher_beta_setup_start') }}</button>
            </form>
            <form method="post" action="{{ route('teacher.onboarding.update') }}">
                @csrf
                <button class="quiet" type="submit" name="action" value="dismiss" style="background:none;border:0;width:100%;">{{ __('ui.teacher_beta_setup_skip_intro') }}</button>
            </form>
        @endif
    </main>
@endsection