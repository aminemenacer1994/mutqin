@extends('layouts.app')

@section('content')
    <section class="billing-page shell billing-checkout-launch" data-checkout-preview aria-busy="true" aria-live="polite">
        <div class="billing-hero">
            <div>
                <span class="billing-kicker">{{ __('billing.kicker') }}</span>
                <h1>{{ __('billing.checkout_opening') }}</h1>
                <p>{{ __('billing.checkout_opening_body') }}</p>
            </div>
        </div>

        <form method="POST" action="{{ route('checkout') }}" data-checkout-preview-form>
            @csrf
            <input type="hidden" name="plan" value="{{ $planKey }}">
            <input type="hidden" name="confirm" value="1">
            <button type="submit" class="billing-primary-btn">{{ __('billing.checkout_preview_continue') }}</button>
        </form>
        <script>
            document.querySelector('[data-checkout-preview-form]')?.submit();
        </script>
        <p><a href="{{ route('pricing') }}">{{ __('billing.plan_change_cancel') }}</a></p>
    </section>
@endsection
