@extends('layouts.app')

@section('content')
    @php
        $steps = [
            [
                'kicker' => __('ui.teacher_beta_spotlight_1_kicker'),
                'title' => __('ui.teacher_beta_spotlight_1_title'),
                'body' => __('ui.teacher_beta_spotlight_1_body'),
                'icon' => 'bi-mortarboard',
            ],
            [
                'kicker' => __('ui.teacher_beta_spotlight_2_kicker'),
                'title' => __('ui.teacher_beta_spotlight_2_title'),
                'body' => __('ui.teacher_beta_spotlight_2_body'),
                'icon' => 'bi-people',
            ],
            [
                'kicker' => __('ui.teacher_beta_spotlight_3_kicker'),
                'title' => __('ui.teacher_beta_spotlight_3_title'),
                'body' => __('ui.teacher_beta_spotlight_3_body'),
                'icon' => 'bi-journal-text',
            ],
            [
                'kicker' => __('ui.teacher_beta_spotlight_4_kicker'),
                'title' => __('ui.teacher_beta_spotlight_4_title'),
                'body' => __('ui.teacher_beta_spotlight_4_body'),
                'icon' => 'bi-mic',
            ],
            [
                'kicker' => __('ui.teacher_beta_spotlight_5_kicker'),
                'title' => __('ui.teacher_beta_spotlight_5_title'),
                'body' => __('ui.teacher_beta_spotlight_5_body'),
                'icon' => 'bi-chat-dots',
            ],
        ];
        $index = max(0, min(count($steps) - 1, (int) $spotlightStep));
        $current = $steps[$index];
        $isLast = $index === count($steps) - 1;
        $total = count($steps);
    @endphp
    <section class="beta-spotlight" aria-labelledby="beta-spotlight-title">
        <p class="beta-spotlight__badge">{{ __('ui.teacher_beta_badge') }}</p>
        <div class="beta-spotlight__progress" role="progressbar" aria-valuemin="1" aria-valuemax="{{ $total }}" aria-valuenow="{{ $index + 1 }}" aria-label="{{ __('ui.teacher_beta_spotlight_progress', ['current' => $index + 1, 'total' => $total]) }}">
            @foreach ($steps as $i => $step)
                <span @class(['is-on' => $i <= $index])></span>
            @endforeach
        </div>
        <p class="beta-spotlight__kicker">{{ $current['kicker'] }}</p>
        <div class="beta-spotlight__icon" aria-hidden="true">
            <i class="bi {{ $current['icon'] }}"></i>
        </div>
        <h1 id="beta-spotlight-title">{{ $current['title'] }}</h1>
        <p class="beta-spotlight__body">{{ $current['body'] }}</p>

        @if ($errors->any())
            <p class="beta-spotlight__error" role="alert">{{ $errors->first() }}</p>
        @endif

        <form method="post" action="{{ route('teacher.onboarding.update') }}" class="beta-spotlight__actions">
            @csrf
            @if ($index > 0)
                <button class="beta-spotlight__back" type="submit" name="action" value="spotlight_back">{{ __('ui.teacher_beta_back') }}</button>
            @endif
            <button class="beta-spotlight__next" type="submit" name="action" value="{{ $isLast ? 'spotlight_finish' : 'spotlight_next' }}">
                {{ $isLast ? __('ui.teacher_beta_spotlight_finish') : __('ui.connections_continue') }}
            </button>
        </form>
        <form method="post" action="{{ route('teacher.onboarding.update') }}">
            @csrf
            <button class="beta-spotlight__skip" type="submit" name="action" value="spotlight_finish">{{ __('ui.teacher_beta_spotlight_skip') }}</button>
        </form>
    </section>
    <style>
        .beta-spotlight {
            width: min(28rem, calc(100% - 1.5rem));
            margin: 1.5rem auto 2.5rem;
            padding: 1.5rem 1.25rem 1.2rem;
            border: 1px solid var(--border, #e7dfd4);
            border-radius: 22px;
            background: var(--surface, #fffdfb);
            color: var(--text, #1f1a17);
            box-shadow: var(--shadow-sm, 0 10px 22px rgba(45, 32, 20, 0.08));
            font-family: var(--font-ui, "Plus Jakarta Sans", system-ui, sans-serif);
            text-align: center;
        }
        .beta-spotlight__badge {
            margin: 0 auto 0.85rem;
            display: inline-flex;
            padding: 0.22rem 0.65rem;
            border-radius: 999px;
            border: 1px solid color-mix(in srgb, var(--accent-strong, #6f4a2e) 35%, var(--border, #e7dfd4));
            background: color-mix(in srgb, var(--accent-strong, #6f4a2e) 10%, var(--surface, #fff));
            color: color-mix(in srgb, var(--accent-strong, #6f4a2e) 72%, var(--text, #1f1a17));
            font-size: 0.68rem;
            font-weight: 600;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }
        .beta-spotlight__progress {
            display: flex;
            gap: 0.35rem;
            width: min(11rem, 70%);
            margin: 0 auto 1.1rem;
        }
        .beta-spotlight__progress span {
            flex: 1 1 0;
            height: 3px;
            border-radius: 999px;
            background: color-mix(in srgb, var(--border, #e7dfd4) 82%, transparent);
        }
        .beta-spotlight__progress span.is-on {
            background: var(--accent-strong, #6f4a2e);
        }
        .beta-spotlight__kicker {
            margin: 0 0 0.75rem;
            color: var(--muted, #6d6258);
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }
        .beta-spotlight__icon {
            width: 3.5rem;
            height: 3.5rem;
            margin: 0 auto 0.9rem;
            display: grid;
            place-items: center;
            border-radius: 999px;
            background: color-mix(in srgb, var(--accent, #8b5e3c) 14%, var(--surface, #fff));
            color: var(--accent-strong, #6f4a2e);
            font-size: 1.35rem;
        }
        .beta-spotlight h1 {
            margin: 0 0 0.55rem;
            font-family: var(--font-auth-serif, "Source Serif 4", Georgia, serif);
            font-size: clamp(1.45rem, 3vw, 1.75rem);
            font-weight: 400;
            letter-spacing: -0.02em;
            line-height: 1.25;
        }
        .beta-spotlight__body {
            margin: 0 auto 1.25rem;
            max-width: 34ch;
            color: var(--muted, #6d6258);
            font-size: 0.98rem;
            line-height: 1.55;
        }
        .beta-spotlight__error {
            margin: 0 0 0.85rem;
            color: var(--danger-strong, #9a4336);
            font-size: 0.92rem;
        }
        .beta-spotlight__actions {
            display: grid;
            gap: 0.45rem;
        }
        .beta-spotlight__next,
        .beta-spotlight__back,
        .beta-spotlight__skip {
            font: inherit;
            cursor: pointer;
        }
        .beta-spotlight__next {
            display: block;
            width: 100%;
            min-height: 48px;
            border: 0;
            border-radius: 12px;
            background: var(--accent-strong, #6f4a2e);
            color: #fffdfb;
            font-size: 1rem;
            font-weight: 700;
        }
        .beta-spotlight__back,
        .beta-spotlight__skip {
            display: block;
            width: 100%;
            min-height: 44px;
            border: 0;
            background: transparent;
            color: var(--muted, #6d6258);
            font-size: 0.92rem;
        }
        .beta-spotlight__next:focus-visible,
        .beta-spotlight__back:focus-visible,
        .beta-spotlight__skip:focus-visible {
            outline: 2px solid var(--accent-strong, #6f4a2e);
            outline-offset: 2px;
        }
        @media (max-width: 640px) {
            .beta-spotlight {
                width: calc(100% - 1rem);
                margin-top: 0.85rem;
                padding: 1.2rem 1rem 1rem;
            }
        }
    </style>
@endsection
