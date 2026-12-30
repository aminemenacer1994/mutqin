@extends('layouts.app')

@section('content')
    <section class="billing-page shell" data-checkout-preview>
        <div class="billing-hero">
            <div>
                <span class="billing-kicker">{{ __('billing.kicker') }}</span>
                <h1>{{ __('billing.checkout_preview_title') }}</h1>
                <p>{{ __('billing.checkout_preview_body') }}</p>
            </div>
        </div>

        <dl class="billing-confirmation__details">
            <div>
                <dt>{{ __('billing.confirmation_plan') }}</dt>
                <dd>{{ $planLabel }}</dd>
            </div>
            <div>
                <dt>{{ __('billing.confirmation_billing') }}</dt>
                <dd>{{ $intervalLabel }}</dd>
            </div>
            <div>
                <dt>{{ __('billing.checkout_preview_amount') }}</dt>
                <dd>{{ $amount }}{{ $interval === 'year' ? ' '.__('billing.billed_yearly') : '' }}</dd>
            </div>
            <div>
                <dt>{{ __('billing.plan_change_amount') }}</dt>
                <dd>{{ $amountDueNow }}</dd>
            </div>
            <div>
                <dt>{{ __('billing.checkout_preview_charge_date') }}</dt>
                <dd>{{ $chargeAt->timezone(config('app.timezone'))->format('j M Y, H:i T') }}</dd>
            </div>
            <div>
                <dt>{{ __('billing.checkout_preview_payment_method') }}</dt>
                <dd>{{ $paymentMethodRequired ? __('billing.checkout_preview_payment_method_required') : __('billing.checkout_preview_payment_method_optional') }}</dd>
            </div>
        </dl>

        @if ($offerTrial)
            <p>{{ __('billing.trial_checkout_disclosure', ['days' => $trialDays, 'amount' => $amount, 'interval' => $interval === 'year' ? __('billing.per_year_word') : __('billing.per_month_word')]) }}</p>
        @else
            <p>{{ __('billing.checkout_preview_paid_note') }}</p>
        @endif
        <p>{{ __('billing.checkout_preview_redirect_note') }}</p>

        <form method="POST" action="{{ route('checkout') }}" data-checkout-preview-form>
            @csrf
            <input type="hidden" name="plan" value="{{ $planKey }}">
            <button type="submit" class="btn">{{ $offerTrial ? __('billing.upgrade_cta_trial') : __('billing.checkout_preview_continue') }}</button>
        </form>
        <script>
            document.querySelector('[data-checkout-preview-form]')?.addEventListener('submit', function (event) {
                if (this.dataset.busy === '1') {
                    event.preventDefault();
                    return;
                }
                this.dataset.busy = '1';
                var button = this.querySelector('button[type="submit"]');
                if (button) button.disabled = true;
            });
        </script>
        <p><a href="{{ route('pricing') }}">{{ __('billing.plan_change_cancel') }}</a></p>
    </section>
@endsection
