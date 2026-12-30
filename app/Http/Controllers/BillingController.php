<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Billing\BillingRefundService;
use App\Services\Billing\CheckoutConfirmationPresenter;
use App\Services\Billing\PlanChangePreview;
use App\Services\Billing\StripeSubscriptionSync;
use App\Services\Billing\StripeWebhookInbox;
use App\Services\Billing\SubscriptionPlanChange;
use App\Support\Billing\Catalogue;
use App\Support\Billing\StripeWebhookVerifier;
use App\Support\Billing\TrialEligibility;
use App\Support\BillingIntent;
use App\Support\MutqinDomains;
use App\Support\MutqinLog;
use App\Support\TeacherBeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class BillingController extends Controller
{
    public function index(Request $request)
    {
        return redirect()->route('pricing');
    }

    public function checkoutPreview(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login', ['plan' => $request->query('plan')]);
        }

        $planKey = $request->validate([
            'plan' => ['required', 'string', Rule::in(array_keys($this->purchasablePlans()))],
        ])['plan'];

        if ($this->hasOpenPaidPlan($user) || $this->stripeCustomerHasOpenSubscription($user)) {
            if ($this->shouldChangeExistingPlan($user, $planKey)) {
                return redirect()->route('billing.plan-change', ['plan' => $planKey]);
            }

            return redirect()->route('pricing');
        }

        $plan = config("billing.plans.$planKey");
        $catalogue = app(Catalogue::class);
        $canonical = str_starts_with($planKey, 'premium_plus') || str_starts_with($planKey, 'pro_') ? 'premium_plus' : 'premium';
        $interval = (string) ($plan['interval'] ?? 'month');
        $lifetime = $interval === 'lifetime' || str_contains($planKey, 'lifetime');
        $display = $lifetime
            ? null
            : ($catalogue->uiPayload()['plans'][$canonical]['prices'][$interval === 'year' ? 'year' : 'month'] ?? null);
        $amount = $lifetime
            ? (config('billing.currency_symbol', '£').($plan['display_amount'] ?? ''))
            : (is_array($display) ? $display['formatted'] : (config('billing.currency_symbol', '£').($plan['display_amount'] ?? '')));
        $trialDays = (int) ($plan['trial_days'] ?? 0);
        $offerTrial = ! $lifetime && $trialDays > 0 && TrialEligibility::eligible($user) && app(\App\Services\Billing\BillingSummaryPresenter::class)->trialOperational();
        $chargeAt = $offerTrial ? now()->addDays($trialDays) : now();

        return view('billing.checkout-preview', [
            'planKey' => $planKey,
            'planLabel' => $canonical === 'premium_plus' ? __('billing.premium_plus') : __('billing.premium'),
            'interval' => $lifetime ? 'lifetime' : $interval,
            'intervalLabel' => $lifetime
                ? __('billing.confirmation_frequency_once')
                : ($interval === 'year' ? __('billing.confirmation_frequency_yearly') : __('billing.confirmation_frequency_monthly')),
            'amount' => $amount,
            'offerTrial' => $offerTrial,
            'trialDays' => $offerTrial ? $trialDays : 0,
            'chargeAt' => $chargeAt,
            'paymentMethodRequired' => true,
            'amountDueNow' => $offerTrial
                ? (config('billing.currency_symbol', '£').'0.00')
                : $amount,
        ]);
    }

    public function checkout(Request $request)
    {
        $user = $request->user();

        if (TeacherBeta::blocksBillingFor($user)) {
            abort(404);
        }

        if (! $user) {
            $planKey = BillingIntent::normalize($request->input('plan'));
            if ($planKey) {
                BillingIntent::remember($planKey);
            }

            return redirect()->route('login', $planKey ? ['plan' => $planKey] : []);
        }

        $this->rejectClientBillingOverrides($request);

        $planKey = $request->validate([
            'plan' => ['required', 'string', Rule::in(array_keys($this->purchasablePlans()))],
        ])['plan'];

        BillingIntent::remember($planKey);

        if (! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        if ($this->hasOpenPaidPlan($user) || $this->stripeCustomerHasOpenSubscription($user)) {
            if ($this->shouldChangeExistingPlan($user, $planKey)) {
                if (! $request->boolean('confirm')) {
                    return redirect()->route('billing.plan-change', ['plan' => $planKey]);
                }

                return $this->changeExistingPlan($user, $planKey);
            }

            if ($user->hasBillableStripeCustomer()) {
                return $this->portal($request);
            }

            return redirect()->to(route('profile.show').'#subscription')
                ->with('billing_error', __('billing.already_subscribed'));
        }

        $plan = config("billing.plans.$planKey");
        $priceId = $plan['price_id'] ?? null;

        if (! $priceId || ! config('services.stripe.secret_key')) {
            return $this->redirectStripeFailure();
        }

        $checkoutMode = (string) ($plan['checkout_mode'] ?? 'subscription');
        $isLifetime = $checkoutMode === 'payment';
        $trialDays = (int) ($plan['trial_days'] ?? 0);
        $offerTrial = ! $isLifetime
            && $trialDays > 0
            && TrialEligibility::eligible($user);

        $checkoutData = [
            'mode' => $isLifetime ? 'payment' : 'subscription',
            'success_url' => $this->stripeReturnUrl('/billing/success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $this->stripeReturnUrl('/pricing').'?plan='.rawurlencode($planKey),
            'locale' => $this->stripeLocale(),
            'metadata[plan]' => $planKey,
            'line_items[0][quantity]' => 1,
            'line_items[0][price]' => $priceId,
        ];

        if ($isLifetime) {
            $checkoutData['metadata[type]'] = 'lifetime';
            $checkoutData['metadata[price_id]'] = (string) $priceId;
        } else {
            $checkoutData['subscription_data[metadata][plan]'] = $planKey;
            $checkoutData['payment_method_collection'] = 'always';
        }

        if ($offerTrial) {
            $checkoutData['subscription_data[trial_period_days]'] = $trialDays;
        }

        $lock = Cache::lock('billing-checkout-'.$user->id, 20);
        if (! $lock->get()) {
            return redirect()->route('pricing')->with('billing_error', __('billing.checkout_in_progress'));
        }

        try {
            $this->assertAllowlistedCheckoutPrice($planKey, (string) $priceId);
            $this->assertConfiguredPrice($planKey, (string) $priceId);
            $checkoutData['customer'] = $this->ensureStripeCustomer($user);
            $checkoutData['client_reference_id'] = (string) $user->id;
            $checkoutData['metadata[user_id]'] = (string) $user->id;
            $checkoutData['custom_text[submit][message]'] = $offerTrial
                ? $this->trialDisclosure($plan, $trialDays)
                : $this->checkoutSubmitMessage($plan);
            if ($isLifetime) {
                $checkoutData['payment_intent_data[metadata][plan]'] = $planKey;
                $checkoutData['payment_intent_data[metadata][user_id]'] = (string) $user->id;
                $checkoutData['payment_intent_data[description]'] = __('billing.stripe_lifetime_description');
            } else {
                $checkoutData['subscription_data[metadata][user_id]'] = (string) $user->id;
                $checkoutData['subscription_data[description]'] = __('billing.stripe_subscription_description');
            }

            $session = $this->stripePost('checkout/sessions', $checkoutData, [
                'Idempotency-Key' => 'mutqin-checkout-'.$user->id.'-'.$planKey.'-'.($offerTrial ? 'trial' : 'paid').'-'.now('UTC')->format('YmdHi'),
            ]);
        } catch (\Throwable $e) {
            MutqinLog::warning('billing.checkout.failed', [
                'user_id' => $user->id,
                'plan' => $planKey,
                'status' => $e instanceof HttpException ? $e->getStatusCode() : 502,
                'message' => $e->getMessage(),
            ]);

            if ($e instanceof HttpException && $e->getStatusCode() === 409) {
                return redirect()->route('pricing')->with('billing_error', __('billing.price_mismatch'));
            }

            return $this->redirectStripeFailure();
        } finally {
            $lock->release();
        }

        BillingIntent::forget();

        return redirect()->away($session['url']);
    }

    public function planChangePreview(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }

        $planKey = $request->validate([
            'plan' => ['required', 'string', Rule::in(array_keys($this->purchasablePlans()))],
        ])['plan'];

        if (! $this->shouldChangeExistingPlan($user, $planKey)) {
            return redirect()->route('pricing');
        }

        try {
            $preview = app(PlanChangePreview::class)->preview($user, $planKey);
        } catch (\Throwable $e) {
            MutqinLog::warning('billing.plan_change.preview_failed', [
                'user_id' => $user->id,
                'plan' => $planKey,
                'message' => $e->getMessage(),
            ]);

            return redirect()->to(route('profile.show').'#subscription')
                ->with('billing_error', __('billing.stripe_unavailable'));
        }

        return view('billing.plan-change', [
            'preview' => $preview,
            'planKey' => $planKey,
        ]);
    }

    public function confirmPlanChange(Request $request)
    {
        $request->merge(['confirm' => true]);

        return $this->checkout($request);
    }

    public function success(Request $request)
    {
        $sessionId = (string) $request->query('session_id', '');

        $user = $request->user();

        if (! $user) {
            return redirect()->route('login')->with('status', __('billing.checkout_complete_guest'));
        }

        $session = null;

        if ($sessionId !== '') {
            try {
                $session = $this->stripeGet("checkout/sessions/$sessionId");
                $ownsSession = ($session['client_reference_id'] ?? null) === (string) $user->id
                    || ($session['metadata']['user_id'] ?? null) === (string) $user->id;
                if (! $ownsSession) {
                    $session = null;
                } elseif ($this->checkoutSessionConfirmed($session)) {
                    if (app(StripeSubscriptionSync::class)->isLifetimeCheckout($session)) {
                        app(StripeSubscriptionSync::class)->applyLifetime($user, $session, time());
                    } else {
                        $this->syncSubscriptionFromStripe((string) ($session['subscription'] ?? ''));
                    }
                    $user->refresh();
                }
            } catch (\Throwable $e) {
                MutqinLog::warning('billing.success.verify_failed', [
                    'user_id' => $user->id,
                    'message' => $e->getMessage(),
                ]);
                $session = null;
            }
        }

        $confirmation = app(CheckoutConfirmationPresenter::class)->present($user->fresh(), $session);

        return view('billing.success', [
            'confirmation' => $confirmation,
            'sessionId' => $sessionId,
        ]);
    }

    public function donationCheckout(Request $request)
    {
        $wantsJson = $request->ajax() || $request->wantsJson();

        if (! config('services.stripe.secret_key')) {
            return $this->donationCheckoutFailure($wantsJson, __('donation.stripe_unavailable'));
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:5', 'max:10000'],
            'email' => ['nullable', 'email', 'max:255'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        $amountPence = (int) round(((float) $validated['amount']) * 100);
        if ($amountPence < 500) {
            if ($wantsJson) {
                throw ValidationException::withMessages([
                    'amount' => [__('donation.amount_min', ['amount' => '5'])],
                ]);
            }

            return back()->withInput()->withErrors([
                'amount' => __('donation.amount_min', ['amount' => '5']),
            ]);
        }

        $user = $request->user();
        $email = trim((string) ($validated['email'] ?? ''));
        if ($email === '' && $user) {
            $email = (string) $user->email;
        }

        $checkoutData = [
            'mode' => 'payment',
            'success_url' => $this->stripeReturnUrl('/donate/success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $this->stripeReturnUrl('/donate'),
            'locale' => $this->stripeLocale(),
            'line_items[0][quantity]' => 1,
            'line_items[0][price_data][currency]' => 'gbp',
            'line_items[0][price_data][unit_amount]' => $amountPence,
            'line_items[0][price_data][product_data][name]' => __('donation.product_name'),
            'metadata[type]' => 'donation',
            'custom_text[submit][message]' => __('donation.checkout_note'),
        ];

        if ($user) {
            $checkoutData['client_reference_id'] = (string) $user->id;
            $checkoutData['metadata[user_id]'] = (string) $user->id;
        }

        if ($email !== '') {
            $checkoutData['customer_email'] = $email;
        }

        $message = trim((string) ($validated['message'] ?? ''));
        if ($message !== '') {
            $checkoutData['metadata[donor_message]'] = $message;
        }

        try {
            $session = $this->stripePost('checkout/sessions', $checkoutData);
        } catch (\Throwable $e) {
            MutqinLog::warning('donation.checkout.failed', [
                'user_id' => $user?->id,
                'status' => $e instanceof HttpException ? $e->getStatusCode() : 502,
                'message' => $e->getMessage(),
            ]);

            return $this->donationCheckoutFailure($wantsJson, __('donation.stripe_unavailable'));
        }

        if (empty($session['url'])) {
            return $this->donationCheckoutFailure($wantsJson, __('donation.stripe_unavailable'));
        }

        if ($wantsJson) {
            return response()->json(['url' => (string) $session['url']]);
        }

        return redirect()->away($session['url']);
    }

    private function donationCheckoutFailure(bool $wantsJson, string $message): RedirectResponse|JsonResponse
    {
        if ($wantsJson) {
            return response()->json(['message' => $message], 503);
        }

        return redirect()->route('donate')->with('donation_error', $message);
    }

    public function donationSuccess(Request $request)
    {
        $sessionId = (string) $request->query('session_id', '');

        if ($sessionId !== '') {
            try {
                $session = $this->stripeGet("checkout/sessions/$sessionId");
                if (($session['payment_status'] ?? '') === 'paid' && ($session['metadata']['type'] ?? '') === 'donation') {
                    return redirect()->route('donate')->with('donation_status', __('donation.thank_you'));
                }
            } catch (\Throwable $e) {
                MutqinLog::warning('donation.success.verify_failed', [
                    'session_id' => $sessionId,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return redirect()->route('donate');
    }

    public function portal(Request $request)
    {
        $user = $request->user();

        if (TeacherBeta::blocksBillingFor($user)) {
            abort(404);
        }

        if (! $user->hasBillableStripeCustomer()) {
            return redirect()->to(route('profile.show').'#subscription')
                ->with('billing_error', __('billing.no_stripe_customer'));
        }

        try {
            $portalData = [
                'customer' => $user->stripe_customer_id,
                'return_url' => $this->stripeReturnUrl('/progress').'?tab=profile&section=subscription',
            ];
            $portalConfiguration = trim((string) config('services.stripe.portal_configuration'));
            if ($portalConfiguration !== '') {
                $portalData['configuration'] = $portalConfiguration;
            }

            $session = $this->stripePost('billing_portal/sessions', $portalData);
        } catch (\Throwable $e) {
            MutqinLog::warning('billing.portal.failed', [
                'user_id' => $user->id,
                'status' => $e instanceof HttpException ? $e->getStatusCode() : 502,
                'message' => $e->getMessage(),
            ]);

            if ($e instanceof HttpException && $this->isMissingStripeCustomerError($e)) {
                $user->forceFill(['stripe_customer_id' => null])->save();
            }

            return redirect()->to(route('profile.show').'#subscription')
                ->with('billing_error', __('billing.stripe_unavailable'));
        }

        return redirect()->away($session['url']);
    }

    public function refundPreview(Request $request, BillingRefundService $refunds)
    {
        $user = $request->user();
        if (TeacherBeta::blocksBillingFor($user)) {
            abort(404);
        }

        return view('billing.refund-preview', [
            'preview' => $refunds->preview($user),
        ]);
    }

    public function refund(Request $request, BillingRefundService $refunds): RedirectResponse
    {
        $user = $request->user();
        if (TeacherBeta::blocksBillingFor($user)) {
            abort(404);
        }

        $result = $refunds->refund($user);

        return redirect()
            ->route('progress.dashboard', ['tab' => 'profile', 'section' => 'subscription'])
            ->with('billing_status', __('billing.refund_complete', ['amount' => $result['amount_label']]));
    }

    public function webhook(Request $request)
    {
        $payload = $request->getContent();
        $signature = (string) $request->header('Stripe-Signature', '');
        try {
            $event = app(StripeWebhookVerifier::class)->parse(
                $payload,
                $signature,
                config('services.stripe.webhook_secret'),
            );
            app(StripeWebhookVerifier::class)->assertAccountAndMode($event);
        } catch (HttpException $e) {
            return response($e->getMessage(), $e->getStatusCode());
        }

        $object = $event['data']['object'] ?? [];
        MutqinLog::info('billing.webhook.received', [
            'event_type' => $event['type'] ?? 'unknown',
            'stripe_object_id' => is_array($object) ? ($object['id'] ?? null) : null,
            'stripe_event_id' => $event['id'] ?? null,
        ]);

        app(StripeWebhookInbox::class)->accept($event);

        return response('OK');
    }

    private function purchasablePlans(): array
    {
        return array_filter(
            config('billing.plans'),
            fn ($plan) => is_array($plan) && ! empty($plan['purchasable'])
        );
    }

    private function hasOpenPaidPlan(User $user): bool
    {
        if ($this->hasLifetimeAccess($user)) {
            return true;
        }

        if (blank($user->stripe_subscription_id)) {
            return false;
        }

        return in_array(strtolower((string) $user->subscription_status), [
            'active',
            'trialing',
            'past_due',
            'incomplete',
            'paused',
        ], true);
    }

    private function hasLifetimeAccess(User $user): bool
    {
        $plan = strtolower((string) $user->subscription_plan);

        return in_array($plan, ['pro_lifetime', 'premium_lifetime', 'premium_plus_lifetime'], true)
            && $user->hasPaidAccess();
    }

    private function stripeCustomerHasOpenSubscription(User $user): bool
    {
        if (! $user->hasBillableStripeCustomer() || ! config('services.stripe.secret_key')) {
            return false;
        }

        try {
            $listed = $this->stripeGet('subscriptions?customer='.rawurlencode((string) $user->stripe_customer_id).'&status=all&limit=10');
        } catch (\Throwable) {
            return filled($user->stripe_subscription_id) && $this->hasOpenPaidPlan($user);
        }

        foreach ($listed['data'] ?? [] as $subscription) {
            if (! is_array($subscription)) {
                continue;
            }
            $status = strtolower((string) ($subscription['status'] ?? ''));
            if (in_array($status, ['active', 'trialing', 'past_due', 'unpaid', 'incomplete', 'paused'], true)) {
                if (blank($user->stripe_subscription_id) && ! empty($subscription['id'])) {
                    $user->forceFill(['stripe_subscription_id' => $subscription['id']])->save();
                }

                return true;
            }
        }

        return false;
    }

    /**
     * A checkout return URL is not payment confirmation. Stripe must report a completed, paid session.
     *
     * @param  array<string, mixed>  $session
     */
    private function checkoutSessionConfirmed(array $session): bool
    {
        return ($session['status'] ?? '') === 'complete'
            && in_array((string) ($session['payment_status'] ?? ''), ['paid', 'no_payment_required'], true);
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function trialDisclosure(array $plan, int $trialDays): string
    {
        $interval = ($plan['interval'] ?? '') === 'year'
            ? __('billing.per_year_word')
            : __('billing.per_month_word');

        return __('billing.trial_checkout_disclosure', [
            'days' => $trialDays,
            'amount' => config('billing.currency_symbol', '£').($plan['display_amount'] ?? ''),
            'interval' => $interval,
        ]);
    }

    private function shouldChangeExistingPlan(User $user, string $planKey): bool
    {
        if ($this->hasLifetimeAccess($user) || blank($user->stripe_subscription_id)) {
            return false;
        }

        $status = strtolower((string) $user->subscription_status);
        if (! in_array($status, ['active', 'trialing'], true)) {
            return false;
        }

        if (strtolower((string) $user->subscription_plan) === $planKey) {
            return false;
        }

        $target = config("billing.plans.$planKey");
        if (! is_array($target) || empty($target['purchasable']) || empty($target['price_id'])) {
            return false;
        }

        return ($target['checkout_mode'] ?? 'subscription') === 'subscription';
    }

    private function changeExistingPlan(User $user, string $planKey): RedirectResponse
    {
        $result = app(SubscriptionPlanChange::class)->change($user, $planKey);
        $target = route('profile.show').'#subscription';

        return redirect()->to($target)->with(
            $result['ok'] ? 'billing_status' : 'billing_error',
            __($result['message'])
        );
    }

    private function rejectClientBillingOverrides(Request $request): void
    {
        $errors = [];
        foreach (['price_id', 'price', 'amount', 'tier', 'trial_days', 'allowance', 'customer', 'success_url', 'cancel_url'] as $field) {
            if ($request->exists($field)) {
                $errors[$field] = [__('billing.checkout_override_rejected')];
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function assertAllowlistedCheckoutPrice(string $planKey, string $priceId): void
    {
        $configured = (string) (config("billing.plans.$planKey.price_id") ?? '');
        if ($configured === '' || $configured !== $priceId) {
            abort(409, 'Stripe price does not match the public plan.');
        }

        $row = app(Catalogue::class)->price($priceId);
        $expectedMode = (bool) config('services.stripe.livemode') ? 'live' : 'test';
        if (! is_array($row) || (! in_array(($row['mode'] ?? ''), [$expectedMode, 'configured'], true))) {
            abort(409, 'Stripe price does not match the public plan.');
        }
    }

    private function assertConfiguredPrice(string $planKey, string $priceId): void
    {
        if (! config('billing.verify_price_on_checkout')) {
            return;
        }

        $plan = config("billing.plans.$planKey");
        $price = $this->stripeGet('prices/'.$priceId);
        $amount = (int) ($price['unit_amount'] ?? -1);
        $currency = strtolower((string) ($price['currency'] ?? ''));
        $interval = (string) ($price['recurring']['interval'] ?? '');
        $expectedAmount = (int) ($plan['expected_unit_amount'] ?? -1);
        $expectedCurrency = strtolower((string) ($plan['expected_currency'] ?? 'gbp'));
        $expectedType = (string) ($plan['price_type'] ?? 'recurring');
        $expectedInterval = (string) ($plan['interval'] ?? '');
        $livemode = (bool) ($price['livemode'] ?? false);
        $secretIsLive = (bool) config('services.stripe.livemode');
        $intervalMatches = $expectedType === 'one_time'
            ? $interval === ''
            : $interval === $expectedInterval;

        $matches = ($price['active'] ?? false) === true
            && $amount === $expectedAmount
            && $currency === $expectedCurrency
            && $intervalMatches
            && $livemode === $secretIsLive
            && ($price['type'] ?? '') === $expectedType;

        if ($matches) {
            return;
        }

        MutqinLog::warning('billing.price.mismatch', [
            'plan' => $planKey,
            'currency' => $currency,
            'unit_amount' => $amount,
            'interval' => $interval,
            'livemode' => $livemode,
            'active' => (bool) ($price['active'] ?? false),
            'expected_unit_amount' => $expectedAmount,
            'expected_interval' => $expectedInterval,
        ]);

        abort(409, 'Stripe price does not match the public plan.');
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function checkoutSubmitMessage(array $plan): string
    {
        $tier = (string) ($plan['tier'] ?? '');

        if ($tier === 'pro') {
            return __('billing.stripe_checkout_note_plus');
        }

        if ($tier === 'premium') {
            return __('billing.stripe_checkout_note_premium');
        }

        return __('billing.stripe_checkout_note');
    }

    private function stripeLocale(): string
    {
        return match (app()->getLocale()) {
            'fr' => 'fr',
            'es' => 'es',
            'ar' => 'ar',
            'id' => 'id',
            'tr' => 'tr',
            default => 'auto',
        };
    }

    private function ensureStripeCustomer(User $user): string
    {
        if ($user->hasBillableStripeCustomer()) {
            $existing = $this->stripeTryGet('customers/'.$user->stripe_customer_id);
            if (($existing['id'] ?? null) === $user->stripe_customer_id) {
                return $user->stripe_customer_id;
            }
        }

        $listed = $this->stripeTryGet('customers?email='.rawurlencode((string) $user->email).'&limit=5');
        foreach ($listed['data'] ?? [] as $existingCustomer) {
            if (! is_array($existingCustomer) || empty($existingCustomer['id'])) {
                continue;
            }
            if (strcasecmp((string) ($existingCustomer['email'] ?? ''), (string) $user->email) !== 0) {
                continue;
            }
            $metaUser = (string) ($existingCustomer['metadata']['user_id'] ?? '');
            if ($metaUser !== '' && $metaUser !== (string) $user->id) {
                continue;
            }
            $alreadyAttached = User::query()
                ->where('stripe_customer_id', $existingCustomer['id'])
                ->where('id', '!=', $user->id)
                ->exists();
            if ($alreadyAttached) {
                continue;
            }
            $user->forceFill(['stripe_customer_id' => $existingCustomer['id']])->save();

            return (string) $existingCustomer['id'];
        }

        $customer = $this->stripePost('customers', [
            'email' => $user->email,
            'name' => $user->name,
            'metadata[user_id]' => (string) $user->id,
        ]);

        $user->forceFill(['stripe_customer_id' => $customer['id']])->save();

        return $customer['id'];
    }

    private function syncSubscriptionFromStripe(string $subscriptionId): void
    {
        if ($subscriptionId === '') {
            return;
        }

        $subscription = $this->stripeGet("subscriptions/$subscriptionId");
        $user = $this->resolveUserForSubscription($subscription);
        if ($user) {
            $this->applySubscriptionToUser($user, $subscription, time(), true);
        }
    }

    private function applySubscription(array $subscription): void
    {
        $user = $this->resolveUserForSubscription($subscription);
        if ($user) {
            $this->applySubscriptionToUser($user, $subscription);
        }
    }

    /**
     * Resolve the Mutqin user for a Stripe Checkout session (lifetime / payment).
     * May call Stripe HTTP — never invoke inside an open DB transaction.
     *
     * @param  array<string, mixed>  $session
     */
    private function resolveUserForCheckoutSession(array $session): ?User
    {
        $userId = $session['metadata']['user_id'] ?? $session['client_reference_id'] ?? null;
        $user = $userId ? User::find($userId) : null;
        if ($user) {
            return $user;
        }

        return $this->resolveUserForSubscription($session);
    }

    /**
     * Resolve the Mutqin user for a Stripe subscription payload.
     * May call Stripe HTTP — never invoke inside an open DB transaction.
     */
    private function resolveUserForSubscription(array $subscription): ?User
    {
        $userId = $subscription['metadata']['user_id'] ?? null;
        $customerId = $subscription['customer'] ?? null;
        $user = $userId ? User::find($userId) : null;
        $user ??= $customerId ? User::where('stripe_customer_id', $customerId)->first() : null;

        if (! $user && $customerId) {
            $user = $this->resolveUserByStripeCustomerId((string) $customerId);
        }

        return $user;
    }

    private function applySubscriptionToUser(User $user, array $subscription, ?int $eventCreated = null, bool $authoritative = false): void
    {
        app(StripeSubscriptionSync::class)->apply($user, $subscription, $eventCreated, $authoritative);
    }

    private function resolveUserByStripeCustomerId(string $customerId): ?User
    {
        if ($customerId === '') {
            return null;
        }

        $user = User::where('stripe_customer_id', $customerId)->first();
        if ($user) {
            return $user;
        }

        try {
            $customer = $this->stripeGet("customers/$customerId");
        } catch (\Throwable) {
            return null;
        }

        $email = strtolower(trim((string) ($customer['email'] ?? '')));
        if ($email === '') {
            return null;
        }

        return User::whereRaw('LOWER(email) = ?', [$email])->first();
    }

    private function stripeGet(string $path): array
    {
        return $this->stripeRequest('get', $path);
    }

    private function stripeTryGet(string $path): array
    {
        return $this->stripeRequest('get', $path, abortOnFailure: false);
    }

    private function stripePost(string $path, array $data, array $headers = []): array
    {
        return $this->stripeRequest('post', $path, $data, true, $headers);
    }

    private function stripeRequest(string $method, string $path, array $data = [], bool $abortOnFailure = true, array $headers = []): array
    {
        $secret = config('services.stripe.secret_key');

        abort_unless($secret, 500, 'Stripe secret key is not configured.');

        $pending = Http::timeout(20)
            ->withToken($secret)
            ->acceptJson();

        // GET query strings must stay on the URL. asForm() moves them into the
        // body, and Stripe ignores GET bodies, so filters such as customer/email
        // would be dropped.
        if ($method !== 'get') {
            $pending = $pending->asForm();
        }

        if ($headers !== []) {
            $pending = $pending->withHeaders($headers);
        }

        $url = "https://api.stripe.com/v1/$path";
        // Http::get($url, []) replaces the query string with an empty query.
        $response = $method === 'get' && $data === []
            ? $pending->get($url)
            : $pending->{$method}($url, $data);

        if (! $response->successful()) {
            $message = $response->json('error.message') ?? 'Stripe request failed.';
            if (! $abortOnFailure) {
                return [];
            }
            abort($response->status() ?: 502, $message);
        }

        return $response->json() ?? [];
    }

    private function stripeReturnUrl(string $path): string
    {
        $path = '/'.ltrim($path, '/');

        if (! app()->environment('local', 'testing')) {
            return MutqinDomains::marketingUrl($path);
        }

        $request = request();
        $origin = $request ? rtrim($request->getSchemeAndHttpHost(), '/') : '';
        if ($origin === '') {
            $origin = rtrim((string) config('app.url'), '/');
        }

        $url = $origin.$path;
        $host = parse_url($url, PHP_URL_HOST);
        $allowed = array_filter([
            parse_url((string) config('app.url'), PHP_URL_HOST),
            $request?->getHost(),
        ]);
        if (! is_string($host) || ($allowed !== [] && ! in_array($host, $allowed, true))) {
            abort(400, 'Untrusted billing return URL.');
        }

        return $url;
    }

    private function redirectStripeFailure(): RedirectResponse
    {
        return redirect()->route('pricing')->with('billing_error', __('billing.stripe_unavailable'));
    }

    private function isMissingStripeCustomerError(HttpException $e): bool
    {
        return $e->getStatusCode() === 404
            || str_contains(strtolower($e->getMessage()), 'no such customer');
    }

    private function timestamp(mixed $value): ?Carbon
    {
        return $value ? Carbon::createFromTimestamp((int) $value) : null;
    }
}
