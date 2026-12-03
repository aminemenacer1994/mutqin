@extends('layouts.app')

@section('content')
    @php
        $stepNumber = match ($betaStep) {
            'students' => 3,
            'tour' => 2,
            default => 1,
        };
        $steps = [
            1 => __('ui.teacher_beta_step_welcome'),
            2 => __('ui.teacher_beta_step_tour'),
            3 => __('ui.teacher_beta_step_students'),
        ];
        $tourSections = [
            ['title' => 'ui.teacher_beta_tour_overview_title', 'body' => 'ui.teacher_beta_tour_overview_body', 'icon' => 'bi-house'],
            ['title' => 'ui.teacher_beta_tour_students_title', 'body' => 'ui.teacher_beta_tour_students_body', 'icon' => 'bi-people'],
            ['title' => 'ui.teacher_beta_tour_assignments_title', 'body' => 'ui.teacher_beta_tour_assignments_body', 'icon' => 'bi-journal-text'],
            ['title' => 'ui.teacher_beta_tour_plans_title', 'body' => 'ui.teacher_beta_tour_plans_body', 'icon' => 'bi-calendar-week'],
            ['title' => 'ui.teacher_beta_tour_messages_title', 'body' => 'ui.teacher_beta_tour_messages_body', 'icon' => 'bi-chat-dots'],
            ['title' => 'ui.teacher_beta_tour_attendance_title', 'body' => 'ui.teacher_beta_tour_attendance_body', 'icon' => 'bi-calendar-check'],
            ['title' => 'ui.teacher_beta_tour_settings_title', 'body' => 'ui.teacher_beta_tour_settings_body', 'icon' => 'bi-gear'],
        ];
    @endphp
    <section class="beta-setup">
        @if ($betaStep !== 'welcome')
            <form class="beta-setup__back" method="post" action="{{ route('teacher.onboarding.update') }}">
                @csrf
                <button type="submit" name="action" value="beta_back">
                    <i class="bi bi-arrow-left" aria-hidden="true"></i>
                    <span>{{ __('ui.teacher_beta_back') }}</span>
                </button>
            </form>
        @endif

        <p class="beta-setup__kicker">{{ __('ui.teacher_beta_setup_kicker') }}</p>
        <ol class="beta-setup__steps" aria-label="{{ __('ui.teacher_beta_setup_kicker') }}">
            @foreach ($steps as $number => $label)
                <li @class(['is-current' => $number === $stepNumber, 'is-done' => $number < $stepNumber])>
                    <span>{{ $number }}</span>
                    {{ $label }}
                </li>
            @endforeach
        </ol>

        @if ($errors->any())
            <p class="beta-setup__error" role="alert">{{ $errors->first() }}</p>
        @endif

        @if ($betaStep === 'students')
            <h1>{{ __('ui.teacher_beta_students_title') }}</h1>
            <p class="beta-setup__lede">{{ __('ui.teacher_beta_students_lede') }}</p>
            <form method="post" action="{{ route('teacher.onboarding.update') }}" enctype="multipart/form-data">
                @csrf
                <label class="beta-setup__choice is-on">
                    <input type="radio" name="setup" value="sample" checked>
                    <span>
                        <strong>{{ __('ui.teacher_beta_students_sample') }}</strong>
                        <small>{{ __('ui.teacher_beta_students_sample_recommended') }}</small>
                        <em>{{ __('ui.teacher_beta_students_sample_body') }}</em>
                    </span>
                </label>
                <label class="beta-setup__choice">
                    <input type="radio" name="setup" value="own">
                    <span>
                        <strong>{{ __('ui.teacher_beta_students_own') }}</strong>
                        <em>{{ __('ui.teacher_beta_students_own_body') }}</em>
                    </span>
                </label>
                <label class="beta-setup__choice">
                    <input type="radio" name="setup" value="import">
                    <span>
                        <strong>{{ __('ui.teacher_beta_students_import') }}</strong>
                        <em>{{ __('ui.teacher_beta_students_import_body') }}</em>
                    </span>
                </label>
                <p class="beta-setup__notice">{{ __('ui.teacher_beta_students_notice') }}</p>
                <div data-own hidden>
                    <label class="beta-setup__field" for="student_names">{{ __('ui.teacher_onboarding_names_label') }}</label>
                    <textarea id="student_names" name="student_names" rows="4" placeholder="{{ __('ui.teacher_onboarding_names_multiline_help') }}"></textarea>
                </div>
                <div data-import hidden>
                    <label class="beta-setup__field" for="roster">{{ __('ui.teacher_onboarding_import_file_label') }}</label>
                    <input id="roster" name="files[]" type="file" accept=".csv,text/csv">
                </div>
                <button class="beta-setup__submit" type="submit" name="action" value="students">{{ __('ui.teacher_beta_students_create_sample') }}</button>
            </form>
            <form method="post" action="{{ route('teacher.onboarding.update') }}">
                @csrf
                <button class="beta-setup__quiet" type="submit" name="action" value="dismiss">{{ __('ui.teacher_beta_students_skip') }}</button>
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
                    choices.forEach((input) => input.closest('.beta-setup__choice')?.classList.toggle('is-on', input.checked));
                    if (own) own.hidden = value !== 'own';
                    if (imported) imported.hidden = value !== 'import';
                    if (button) button.textContent = labels[value] || labels.sample;
                }
                choices.forEach((input) => input.addEventListener('change', sync));
                sync();
            </script>
        @elseif ($betaStep === 'tour')
            <h1>{{ __('ui.teacher_beta_tour_title') }}</h1>
            <p class="beta-setup__lede">{{ __('ui.teacher_beta_tour_lede') }}</p>
            <div class="beta-setup__list">
                @foreach ($tourSections as $section)
                    <article>
                        <i class="bi {{ $section['icon'] }}" aria-hidden="true"></i>
                        <div>
                            <strong>{{ __($section['title']) }}</strong>
                            <p>{{ __($section['body']) }}</p>
                        </div>
                    </article>
                @endforeach
            </div>
            <form method="post" action="{{ route('teacher.onboarding.update') }}">
                @csrf
                <button class="beta-setup__submit" type="submit" name="action" value="beta_students">{{ __('ui.teacher_beta_tour_continue') }}</button>
            </form>
            <form method="post" action="{{ route('teacher.onboarding.update') }}">
                @csrf
                <button class="beta-setup__quiet" type="submit" name="action" value="dismiss">{{ __('ui.teacher_beta_setup_skip_intro') }}</button>
            </form>
        @else
            <h1>{{ $greetingName !== '' ? __('ui.teacher_onboarding_greeting', ['name' => $greetingName]) : __('ui.teacher_beta_welcome_title') }}</h1>
            <p class="beta-setup__lede">{{ __('ui.teacher_beta_setup_welcome') }}</p>
            <p class="beta-setup__notice">{{ __('ui.teacher_beta_disclaimer') }}</p>
            <div class="beta-setup__list">
                <article>
                    <i class="bi bi-signpost-2" aria-hidden="true"></i>
                    <div>
                        <strong>{{ __('ui.teacher_beta_step_tour') }}</strong>
                        <p>{{ __('ui.teacher_beta_setup_tour_body') }}</p>
                    </div>
                </article>
                <article>
                    <i class="bi bi-people" aria-hidden="true"></i>
                    <div>
                        <strong>{{ __('ui.teacher_beta_step_students') }}</strong>
                        <p>{{ __('ui.teacher_beta_setup_students_body') }}</p>
                    </div>
                </article>
                <article>
                    <i class="bi bi-easel2" aria-hidden="true"></i>
                    <div>
                        <strong>{{ __('ui.teacher_beta_step_workspace') }}</strong>
                        <p>{{ __('ui.teacher_beta_setup_workspace_body') }}</p>
                    </div>
                </article>
            </div>
            <form method="post" action="{{ route('teacher.onboarding.update') }}">
                @csrf
                <button class="beta-setup__submit" type="submit" name="action" value="beta_tour">{{ __('ui.teacher_beta_welcome_continue') }}</button>
            </form>
            <form method="post" action="{{ route('teacher.onboarding.update') }}">
                @csrf
                <button class="beta-setup__quiet" type="submit" name="action" value="dismiss">{{ __('ui.teacher_beta_setup_skip_intro') }}</button>
            </form>
        @endif
    </section>
    <style>
    .beta-setup {
        width: min(36rem, calc(100% - 1.5rem));
        margin: 1.25rem auto 2.5rem;
        padding: 1.35rem 1.2rem 1.25rem;
        background: var(--surface, #fffdfb);
        color: var(--text, #1f1a17);
        border: 1px solid var(--border, #e7dfd4);
        border-radius: 20px;
        box-shadow: var(--shadow-sm, 0 10px 22px rgba(45, 32, 20, 0.08));
        font-family: var(--font-ui, "Plus Jakarta Sans", system-ui, sans-serif);
    }
    .beta-setup__back { margin: 0 0 0.85rem; }
    .beta-setup__back button {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        min-height: 44px;
        padding: 0.35rem 0.15rem;
        border: 0;
        background: transparent;
        color: var(--accent-strong, #6f4a2e);
        font: inherit;
        font-size: 0.92rem;
        font-weight: 650;
        cursor: pointer;
    }
    .beta-setup__kicker {
        margin: 0 0 0.75rem;
        color: var(--muted, #6d6258);
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.06em;
        text-transform: uppercase;
    }
    .beta-setup__steps {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 0.45rem;
        margin: 0 0 1.15rem;
        padding: 0;
        list-style: none;
    }
    .beta-setup__steps li {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        min-height: 2.25rem;
        padding: 0.35rem 0.45rem;
        border-radius: 999px;
        background: color-mix(in srgb, var(--accent, #8b5e3c) 8%, var(--surface, #fff));
        color: var(--muted, #6d6258);
        font-size: 0.78rem;
        font-weight: 650;
        line-height: 1.2;
    }
    .beta-setup__steps span {
        display: grid;
        place-items: center;
        width: 1.35rem;
        height: 1.35rem;
        border-radius: 999px;
        background: var(--surface, #fff);
        font-size: 0.72rem;
    }
    .beta-setup__steps .is-current,
    .beta-setup__steps .is-done {
        background: var(--accent-strong, #6f4a2e);
        color: #fffdfb;
    }
    .beta-setup__steps .is-current span,
    .beta-setup__steps .is-done span {
        background: rgba(255, 253, 251, 0.18);
        color: inherit;
    }
    .beta-setup h1 {
        margin: 0 0 0.45rem;
        font-family: var(--font-ui, "Plus Jakarta Sans", system-ui, sans-serif);
        font-size: clamp(1.45rem, 2.4vw, 1.85rem);
        font-weight: 700;
        letter-spacing: -0.03em;
        line-height: 1.2;
        text-align: start;
    }
    .beta-setup__lede {
        margin: 0 0 1rem;
        color: var(--muted, #6d6258);
        font-size: 0.98rem;
        line-height: 1.5;
    }
    .beta-setup__notice {
        margin: 0 0 1rem;
        padding: 0.75rem 0.85rem;
        border-radius: 12px;
        background: var(--callout-bg, #f3e7d6);
        color: var(--callout-fg, #1f1a17);
        font-size: 0.9rem;
        line-height: 1.45;
    }
    .beta-setup__error {
        margin: 0 0 0.85rem;
        color: var(--danger-strong, #9a4336);
        font-size: 0.92rem;
    }
    .beta-setup__list { display: grid; gap: 0.65rem; margin-bottom: 1.1rem; }
    .beta-setup__list article {
        display: flex;
        gap: 0.75rem;
        align-items: flex-start;
        padding: 0.8rem 0.85rem;
        border: 1px solid var(--border, #e7dfd4);
        border-radius: 14px;
        background: color-mix(in srgb, var(--surface, #fff) 92%, var(--accent, #8b5e3c));
    }
    .beta-setup__list i {
        display: grid;
        place-items: center;
        width: 2.25rem;
        height: 2.25rem;
        flex: none;
        border-radius: 999px;
        background: color-mix(in srgb, var(--accent, #8b5e3c) 14%, var(--surface, #fff));
        color: var(--accent-strong, #6f4a2e);
        font-size: 1rem;
    }
    .beta-setup__list strong,
    .beta-setup__list p { display: block; margin: 0; }
    .beta-setup__list p {
        margin-top: 0.15rem;
        color: var(--muted, #6d6258);
        font-size: 0.9rem;
        line-height: 1.45;
    }
    .beta-setup__choice {
        display: flex;
        gap: 0.75rem;
        align-items: flex-start;
        margin: 0 0 0.65rem;
        padding: 0.9rem 0.85rem;
        border: 1px solid var(--border, #e7dfd4);
        border-radius: 14px;
        background: var(--surface, #fff);
        cursor: pointer;
    }
    .beta-setup__choice.is-on {
        border-color: var(--accent-strong, #6f4a2e);
        background: color-mix(in srgb, var(--accent, #8b5e3c) 10%, var(--surface, #fff));
    }
    .beta-setup__choice input { margin-top: 0.25rem; accent-color: var(--accent-strong, #6f4a2e); }
    .beta-setup__choice strong,
    .beta-setup__choice small,
    .beta-setup__choice em { display: block; font-style: normal; }
    .beta-setup__choice small {
        margin-top: 0.1rem;
        color: var(--accent-strong, #6f4a2e);
        font-size: 0.78rem;
        font-weight: 700;
    }
    .beta-setup__choice em {
        margin-top: 0.2rem;
        color: var(--muted, #6d6258);
        font-size: 0.9rem;
        line-height: 1.4;
    }
    .beta-setup__field {
        margin: 0.35rem 0 0.4rem;
        font-size: 0.88rem;
        font-weight: 700;
    }
    .beta-setup textarea,
    .beta-setup input[type="file"] {
        width: 100%;
        margin: 0 0 0.85rem;
        padding: 0.75rem 0.8rem;
        border: 1px solid var(--border, #e7dfd4);
        border-radius: 12px;
        background: var(--surface, #fff);
        color: inherit;
        font: inherit;
    }
    .beta-setup__submit {
        display: block;
        width: 100%;
        min-height: 48px;
        margin-top: 0.35rem;
        border: 0;
        border-radius: 12px;
        background: var(--accent-strong, #6f4a2e);
        color: #fffdfb;
        font: inherit;
        font-size: 1rem;
        font-weight: 700;
        cursor: pointer;
    }
    .beta-setup__quiet {
        display: block;
        width: 100%;
        min-height: 44px;
        margin-top: 0.35rem;
        border: 0;
        background: transparent;
        color: var(--muted, #6d6258);
        font: inherit;
        font-size: 0.92rem;
        cursor: pointer;
    }
    @media (max-width: 640px) {
        .beta-setup {
            width: calc(100% - 1rem);
            margin-top: 0.75rem;
            padding: 1.05rem 0.9rem 1rem;
            border-radius: 16px;
        }
        .beta-setup__steps li { font-size: 0; }
        .beta-setup__steps li.is-current { font-size: 0.78rem; }
        .beta-setup__steps span { font-size: 0.72rem; }
    }
</style>
@endsection
