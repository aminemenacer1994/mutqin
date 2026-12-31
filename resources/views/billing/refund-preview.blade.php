@extends('layouts.app')

@section('content')
    <section class="billing-page shell" data-refund-preview>
        <div class="billing-hero">
            <div>
                <span class="billing-kicker">{{ __('billing.kicker') }}</span>
                <h1>{{ __('billing.refund_preview_title') }}</h1>
                <p>{{ __('billing.refund_preview_body', ['days' => $preview['window_days']]) }}</p>
            </div>
        </div>

        @if (! empty($preview['eligible']))
            <dl class="billing-confirmation__details">
                <div>
                    <dt>{{ __('billing.confirmation_plan') }}</dt>
                    <dd>{{ $preview['plan_label'] }}</dd>
                </div>
                <div>
                    <dt>{{ __('billing.confirmation_amount') }}</dt>
                    <dd>{{ $preview['amount_label'] }}</dd>
                </div>
                <div>
                    <dt>{{ __('billing.refund_paid_on') }}</dt>
                    <dd>{{ $preview['paid_at'] }}</dd>
                </div>
            </dl>
            <p>{{ __('billing.refund_preview_access') }}</p>
            <form method="POST" action="{{ route('billing.refund.confirm') }}" data-refund-preview-form>
                @csrf
                <button type="submit" class="billing-primary-btn">{{ __('billing.refund_confirm') }}</button>
            </form>
            <script>
                document.querySelector('[data-refund-preview-form]')?.addEventListener('submit', function (event) {
                    if (this.dataset.busy === '1') {
                        event.preventDefault();
                        return;
                    }
                    this.dataset.busy = '1';
                    var button = this.querySelector('button[type="submit"]');
                    if (button) button.disabled = true;
                });
            </script>
        @else
            <p>{{ __('billing.refund_unavailable') }}</p>
        @endif
        <p><a href="{{ route('profile.show', ['tab' => 'profile', 'section' => 'subscription']) }}">{{ __('billing.plan_change_cancel') }}</a></p>
    </section>
@endsection
