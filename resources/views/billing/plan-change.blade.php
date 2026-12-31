@extends('layouts.app')

@section('content')
    <section class="billing-page shell" data-plan-change-preview>
        <div class="billing-hero">
            <div>
                <span class="billing-kicker">{{ __('billing.kicker') }}</span>
                <h1>{{ __('billing.plan_change_preview_title') }}</h1>
                <p>{{ __('billing.plan_change_preview_body') }}</p>
            </div>
        </div>

        <dl class="billing-confirmation__details">
            <div>
                <dt>{{ __('billing.plan_change_direction') }}</dt>
                <dd>{{ ($preview['direction'] ?? '') === 'cadence' ? __('billing.plan_change_cadence') : (($preview['direction'] ?? '') === 'downgrade' ? __('billing.plan_change_downgrade') : __('billing.plan_change_upgrade')) }}</dd>
            </div>
            <div>
                <dt>{{ __('billing.confirmation_plan') }}</dt>
                <dd>{{ $preview['current_plan'] }} → {{ $preview['target_plan'] }}</dd>
            </div>
            <div>
                <dt>{{ __('billing.confirmation_billing') }}</dt>
                <dd>{{ ($preview['interval'] ?? '') === 'year' ? __('billing.confirmation_frequency_yearly') : __('billing.confirmation_frequency_monthly') }}</dd>
            </div>
            <div>
                <dt>{{ __('billing.plan_change_amount') }}</dt>
                <dd>{{ $preview['amount_due'] }}</dd>
            </div>
            @if (! empty($preview['later_charge']))
            <div>
                <dt>{{ __('billing.checkout_preview_amount') }}</dt>
                <dd>{{ $preview['later_charge'] }}</dd>
            </div>
            @endif
            <div>
                <dt>{{ __('billing.checkout_preview_payment_method') }}</dt>
                <dd>{{ __('billing.checkout_preview_payment_method_required') }}</dd>
            </div>
            <div>
                <dt>{{ __('billing.plan_change_proration') }}</dt>
                <dd>{{ $preview['proration'] === 'none' ? __('billing.plan_change_proration_none') : __('billing.plan_change_proration_upgrade') }}</dd>
            </div>
            <div>
                <dt>{{ __('billing.plan_change_effective') }}</dt>
                <dd>
                    @if (($preview['effective'] ?? '') === 'period_end')
                        {{ __('billing.plan_change_effective_period_end', ['date' => $preview['effective_at'] ? \Illuminate\Support\Carbon::parse($preview['effective_at'])->timezone(config('app.timezone'))->format('j M Y, H:i T') : '—']) }}
                    @else
                        {{ __('billing.plan_change_effective_immediate') }}
                    @endif
                </dd>
            </div>
        </dl>

        @if (! empty($preview['restriction_note']))
            <p>{{ $preview['restriction_note'] }}</p>
        @endif
        <p>{{ __('billing.plan_change_data_retained') }}</p>
        <p>{{ __('billing.plan_change_portal_note') }}</p>

        <form method="POST" action="{{ route('billing.plan-change.confirm') }}">
            @csrf
            <input type="hidden" name="plan" value="{{ $planKey }}">
            <input type="hidden" name="confirm" value="1">
            <button type="submit" class="billing-primary-btn">{{ __('billing.plan_change_confirm') }}</button>
        </form>
        <p><a href="{{ route('pricing') }}">{{ __('billing.plan_change_cancel') }}</a></p>
    </section>
@endsection
