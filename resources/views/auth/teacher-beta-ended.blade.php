@extends('layouts.app')

@section('content')
    <section class="beta-setup">
        <p class="beta-setup__kicker">{{ __('ui.teacher_beta_badge') }}</p>
        <h1>{{ __('ui.teacher_beta_ended_title') }}</h1>
        <p class="beta-setup__lede">{{ __('ui.teacher_beta_ended_body') }}</p>
        <p class="beta-setup__notice">{{ __('ui.teacher_beta_ended_note') }}</p>
        <a class="beta-setup__submit" href="{{ route('login') }}">{{ __('ui.auth_sign_in') }}</a>
    </section>
    <style>
        .beta-setup {
            width: min(36rem, calc(100% - 1.5rem));
            margin: 2rem auto;
            padding: 1.35rem 1.2rem;
            background: var(--surface, #fffdfb);
            color: var(--text, #1f1a17);
            border: 1px solid var(--border, #e7dfd4);
            border-radius: 20px;
            font-family: var(--font-ui, "Plus Jakarta Sans", system-ui, sans-serif);
        }
        .beta-setup__kicker {
            margin: 0 0 0.75rem;
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }
        .beta-setup h1 { margin: 0 0 0.5rem; font-size: 1.7rem; }
        .beta-setup__lede, .beta-setup__notice { line-height: 1.5; }
        .beta-setup__notice {
            padding: 0.75rem 0.85rem;
            border-radius: 12px;
            background: var(--callout-bg, #f3e7d6);
        }
        .beta-setup__submit {
            display: block;
            width: 100%;
            min-height: 48px;
            margin-top: 1rem;
            border-radius: 12px;
            background: var(--accent-strong, #6f4a2e);
            color: #fffdfb;
            text-align: center;
            line-height: 48px;
            text-decoration: none;
            font-weight: 700;
        }
    </style>
@endsection
