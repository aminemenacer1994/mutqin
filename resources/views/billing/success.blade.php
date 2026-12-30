@extends('layouts.app')

@section('content')
    @php
        $confirmed = ($confirmation['state'] ?? '') === 'confirmed';
        $processing = ($confirmation['state'] ?? '') === 'processing';
    @endphp

    <section class="billing-page shell billing-success-page" data-billing-success data-state="{{ $confirmation['state'] ?? 'pending' }}">
        <div class="billing-confirmation billing-confirmation--standalone" role="status" aria-live="polite">
            <div class="billing-confirmation__mark" aria-hidden="true">
                @if ($confirmed)
                    <i class="bi bi-check-circle-fill"></i>
                @elseif ($processing)
                    <i class="bi bi-arrow-repeat billing-confirmation__spinner"></i>
                @else
                    <i class="bi bi-hourglass-split"></i>
                @endif
            </div>
            <div class="billing-confirmation__body">
                <span class="billing-confirmation-kicker">{{ $confirmed ? __('billing.checkout_complete') : __('billing.confirmation_status') }}</span>
                <h1>{{ $confirmation['headline'] ?? __('billing.confirmation_processing_headline') }}</h1>
                <p>{{ $confirmation['subcopy'] ?? '' }}</p>
                <p class="billing-confirmation__retry" data-billing-retry hidden>{{ __('billing.confirmation_retry') }}</p>

                <dl class="billing-confirmation__details">
                    <div>
                        <dt>{{ __('billing.confirmation_plan') }}</dt>
                        <dd>{{ $confirmation['plan_label'] ?? '' }}</dd>
                    </div>
                    @if (! empty($confirmation['amount_paid']))
                        <div>
                            <dt>{{ __('billing.confirmation_amount') }}</dt>
                            <dd>{{ $confirmation['amount_paid'] }}</dd>
                        </div>
                    @endif
                    @if (! empty($confirmation['frequency_label']))
                        <div>
                            <dt>{{ __('billing.confirmation_billing') }}</dt>
                            <dd>{{ $confirmation['frequency_label'] }}</dd>
                        </div>
                    @endif
                    @if (! empty($confirmation['trial_end_label']))
                        <div>
                            <dt>{{ __('billing.confirmation_trial_period') }}</dt>
                            <dd>{{ $confirmation['trial_end_label'] }}</dd>
                        </div>
                    @elseif (! empty($confirmation['next_billing_label']))
                        <div>
                            <dt>{{ __('billing.confirmation_next_charge') }}</dt>
                            <dd>{{ $confirmation['next_billing_label'] }}</dd>
                        </div>
                    @endif
                </dl>

                @if (! empty($confirmation['unlocked_features']))
                    <div class="billing-confirmation__features">
                        <h2>{{ __('billing.confirmation_unlocked') }}</h2>
                        <ul>
                            @foreach ($confirmation['unlocked_features'] as $feature)
                                <li><i class="bi bi-check2" aria-hidden="true"></i>{{ $feature }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>

            <div class="billing-confirmation-actions">
                <a class="billing-primary-btn" href="{{ route('memorisation') }}">
                    <i class="bi bi-arrow-right-circle" aria-hidden="true"></i>
                    {{ __('billing.confirmation_continue') }}
                </a>
                <a class="billing-secondary-btn" href="{{ route('profile.show') }}#subscription">
                    <i class="bi bi-credit-card" aria-hidden="true"></i>
                    {{ __('billing.confirmation_manage') }}
                </a>
            </div>
        </div>

        <p class="billing-success-note">{{ __('billing.confirmation_disclaimer') }}</p>
    </section>

    @if ($sessionId !== '' && $processing)
        <script>
            (function () {
                var attempts = 0;
                var maxAttempts = 12;
                var delayMs = 2000;
                var sessionId = @json($sessionId);
                var statusUrl = @json(route('api.billing.checkout-status', [], false));

                function refreshEntitlements() {
                    if (typeof window.refreshEntitlements === 'function') {
                        window.refreshEntitlements();
                        return;
                    }
                    window.dispatchEvent(new CustomEvent('mutqin:entitlements-refreshed'));
                }

                function poll() {
                    if (attempts >= maxAttempts) {
                        var retry = document.querySelector('[data-billing-retry]');
                        if (retry) retry.hidden = false;
                        return;
                    }
                    attempts += 1;
                    fetch(statusUrl + '?session_id=' + encodeURIComponent(sessionId), {
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    })
                        .then(function (r) { return r.ok ? r.json() : null; })
                        .then(function (payload) {
                            if (!payload) return;
                            if (payload.confirmed) {
                                window.location.reload();
                                return;
                            }
                            window.setTimeout(poll, delayMs);
                        })
                        .catch(function () { window.setTimeout(poll, delayMs); });
                }

                refreshEntitlements();
                window.setTimeout(poll, delayMs);
            })();
        </script>
    @endif
    <style>
        .billing-success-page {
            display: grid;
            place-items: center;
            min-height: min(72vh, 720px);
            padding: clamp(1rem, 4vw, 2.5rem) 1rem;
        }
        .billing-success-page .billing-confirmation {
            display: grid !important;
            grid-template-columns: auto minmax(0, 1fr) !important;
            align-items: start;
            justify-content: stretch;
            width: min(100%, 36rem);
            gap: 0.85rem 1rem;
            padding: clamp(1.35rem, 3vw, 1.85rem);
            border-radius: 1.25rem;
            margin: 0;
            border: 1px solid color-mix(in srgb, var(--accent, #16382f) 16%, var(--border, #d7e3dc));
            background: color-mix(in srgb, var(--surface, #fff) 92%, #e7f0ea);
            box-shadow: 0 18px 40px -28px rgba(16, 36, 31, 0.4);
        }
        .billing-success-page .billing-confirmation__mark {
            grid-column: 1 !important;
            grid-row: 1;
        }
        .billing-success-page .billing-confirmation__body {
            grid-column: 2 !important;
            grid-row: 1;
            min-width: 0;
        }
        .billing-success-page .billing-confirmation-actions {
            grid-column: 1 / -1 !important;
            display: flex !important;
            flex-wrap: wrap;
            gap: 0.65rem;
            width: 100%;
            margin: 0;
        }
        .billing-success-page .billing-confirmation-actions .billing-primary-btn,
        .billing-success-page .billing-confirmation-actions .billing-secondary-btn {
            width: auto;
            flex: 1 1 12rem;
        }
        .billing-confirmation__mark {
            font-size: 2.25rem;
            color: var(--accent);
            line-height: 1;
        }
        .billing-confirmation__spinner {
            display: inline-block;
            animation: billing-spin 0.9s linear infinite;
        }
        @keyframes billing-spin { to { transform: rotate(360deg); } }
        .billing-confirmation--standalone h1 {
            margin: 0.35rem 0 0.5rem;
            font-size: clamp(1.35rem, 3vw, 1.75rem);
        }
        .billing-confirmation__details {
            display: grid;
            gap: 0.65rem;
            margin: 1rem 0 0;
        }
        .billing-confirmation__details div {
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            padding: 0.45rem 0;
            border-bottom: 1px solid color-mix(in srgb, var(--border, #d7e3dc) 80%, transparent);
            font-size: 0.92rem;
        }
        .billing-confirmation__details div:last-child { border-bottom: 0; }
        html[data-theme="dark"] .billing-success-page .billing-confirmation {
            background: color-mix(in srgb, var(--surface, #14332c) 92%, #0d1f1a);
            border-color: color-mix(in srgb, var(--accent, #d7ebe0) 22%, transparent);
        }
        .billing-confirmation__details dt {
            margin: 0;
            color: var(--text-muted, var(--muted));
            font-weight: 500;
        }
        .billing-confirmation__details dd { margin: 0; font-weight: 650; text-align: end; }
        .billing-confirmation__features h2 {
            margin: 0 0 0.5rem;
            font-size: 0.95rem;
        }
        .billing-confirmation__features ul {
            margin: 0;
            padding: 0;
            list-style: none;
            display: grid;
            gap: 0.35rem;
        }
        .billing-confirmation__features li {
            display: flex;
            gap: 0.45rem;
            align-items: baseline;
            font-size: 0.9rem;
        }
        .billing-success-note {
            margin: 1rem auto 0;
            max-width: 42rem;
            text-align: center;
            font-size: 0.82rem;
            color: var(--text-muted, var(--muted));
        }
        @media (max-width: 640px) {
            .billing-success-page .billing-confirmation {
                grid-template-columns: 1fr !important;
            }
            .billing-success-page .billing-confirmation__mark,
            .billing-success-page .billing-confirmation__body,
            .billing-success-page .billing-confirmation-actions {
                grid-column: 1 / -1 !important;
                grid-row: auto;
            }
            .billing-success-page .billing-confirmation-actions .billing-primary-btn,
            .billing-success-page .billing-confirmation-actions .billing-secondary-btn {
                flex-basis: 100%;
            }
        }
    </style>
@endsection