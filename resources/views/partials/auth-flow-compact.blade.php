{{-- Shared compact layout for registration and teacher classroom setup. --}}
<style>
    .auth-page--compact {
        align-content: start;
        justify-items: center;
        padding-block: max(0.75rem, env(safe-area-inset-top, 0px))
            max(1rem, env(safe-area-inset-bottom, 0px));
    }
    .auth-page--compact .auth-panel {
        width: min(100%, 32rem);
        max-width: 640px;
        gap: 0.7rem;
        padding: 1rem 1.05rem 0.9rem;
    }
    .auth-page--compact .auth-greeting {
        gap: 0.28rem;
        margin-bottom: 0;
    }
    .auth-page--compact .auth-greeting__arabic,
    .auth-page--compact .auth-greeting__kicker {
        line-height: 1.25;
    }
    .auth-page--compact .auth-lede {
        line-height: 1.4;
    }
    .auth-page--compact .auth-form {
        gap: 0.65rem;
        margin-top: 0;
    }
    .auth-page--compact .auth-role__legend {
        margin-bottom: 0.4rem;
    }
    .auth-page--compact .auth-role__options {
        gap: 0.4rem;
    }
    .auth-page--compact .auth-role__option {
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        column-gap: 0.65rem;
        padding: 0.55rem 0.7rem;
        border-radius: 14px;
        transition: border-color 160ms ease, background-color 160ms ease, box-shadow 160ms ease;
    }
    .auth-page--compact .auth-role__option input {
        position: absolute;
        width: 1px;
        height: 1px;
        margin: -1px;
        padding: 0;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
        opacity: 1;
        pointer-events: auto;
    }
    .auth-page--compact .auth-role__icon {
        width: 2rem;
        height: 2rem;
        border-radius: 10px;
        font-size: 1rem;
    }
    .auth-role__mark {
        width: 1.05rem;
        height: 1.05rem;
        justify-self: end;
        border-radius: 999px;
        border: 1.5px solid color-mix(in srgb, var(--accent) 50%, var(--border));
        background: transparent;
        box-shadow: inset 0 0 0 3px transparent;
    }
    .auth-page--compact .auth-role__option:has(input:checked) {
        border-color: color-mix(in srgb, var(--accent) 70%, var(--border));
        background: color-mix(in srgb, var(--accent-light) 82%, var(--surface-strong));
        box-shadow: 0 0 0 1px color-mix(in srgb, var(--accent) 35%, transparent);
    }
    .auth-page--compact .auth-role__option:has(input:checked) .auth-role__mark {
        border-color: var(--accent-strong);
        background: var(--accent);
        box-shadow: inset 0 0 0 3px var(--surface-strong);
    }
    .auth-page--compact .auth-role__option:has(input:focus-visible) {
        outline: none;
        box-shadow: var(--ring);
    }
    .auth-page--compact .auth-submit {
        margin-top: 0.1rem;
        min-height: 44px;
    }
    .auth-progress {
        display: flex;
        gap: 0.35rem;
        width: min(10rem, 70%);
        margin: 0.05rem auto 0;
    }
    .auth-progress span {
        flex: 1 1 0;
        height: 3px;
        border-radius: 999px;
        background: color-mix(in srgb, var(--border) 82%, transparent);
    }
    .auth-progress span.is-on {
        background: var(--accent);
    }
    .auth-footer--quiet {
        margin-top: 0.05rem;
    }
    .auth-footer--quiet .auth-link {
        color: var(--text-muted);
        font-size: 0.8rem;
        font-weight: 500;
        padding: 0.2rem 0.35rem;
    }
    .teacher-onboarding__roster {
        display: flex;
        flex-direction: column;
        gap: 0.55rem;
        margin: 0.1rem 0 0.65rem;
        padding: 0;
        list-style: none;
    }
    .teacher-onboarding__roster li,
    .teacher-onboarding__field {
        min-width: 0;
    }
    .teacher-onboarding__field {
        margin-bottom: 0.55rem;
    }
    .teacher-onboarding__field input,
    .teacher-onboarding__field textarea,
    .teacher-onboarding__field select,
    .teacher-onboarding__roster input {
        width: 100%;
        max-width: 100%;
    }
    .teacher-onboarding__flag {
        margin: 0.25rem 0 0;
        color: var(--danger, #8a3b2b);
        font-size: 0.85rem;
    }
    .teacher-onboarding__footer {
        display: flex;
        justify-content: center;
        flex-wrap: wrap;
        gap: 0.35rem 1rem;
        margin-top: 0.05rem;
    }
    .teacher-onboarding__footer .auth-link {
        color: var(--text-muted);
        font-size: 0.8rem;
        font-weight: 500;
        padding: 0.25rem 0.3rem;
    }
    [data-theme="dark"] .auth-page--compact .auth-role__option:has(input:checked) .auth-role__mark {
        box-shadow: inset 0 0 0 3px #1a1714;
    }
    @media (max-width: 640px) {
        .auth-page--compact {
            padding-inline: max(0.75rem, env(safe-area-inset-left, 0px))
                max(0.75rem, env(safe-area-inset-right, 0px));
        }
        .auth-page--compact .auth-panel {
            width: 100%;
            padding: 0.9rem 0.8rem 0.85rem;
            border-radius: 16px;
        }
        .auth-page--compact .auth-role__option {
            min-height: 2.75rem;
        }
        .teacher-onboarding__footer .auth-link,
        .auth-footer--quiet .auth-link {
            min-height: 44px;
            padding-inline: 0.65rem;
        }
    }
    @media (prefers-reduced-motion: reduce) {
        .auth-page--compact .auth-role__option,
        .auth-page--compact .auth-submit,
        .auth-progress span {
            transition: none;
        }
    }
</style>
