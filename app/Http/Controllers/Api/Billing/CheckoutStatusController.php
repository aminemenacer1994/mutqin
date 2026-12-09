<?php

namespace App\Http\Controllers\Api\Billing;

use App\Http\Controllers\Controller;
use App\Services\Billing\CheckoutConfirmationPresenter;
use App\Services\Billing\StripeApi;
use App\Services\Billing\StripeSubscriptionSync;
use App\Support\Billing\EntitlementCache;
use App\Support\Billing\SubscriptionLifecycle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckoutStatusController extends Controller
{
    public function show(
        Request $request,
        StripeApi $stripe,
        CheckoutConfirmationPresenter $presenter,
        EntitlementCache $cache,
    ): JsonResponse {
        $data = $request->validate([
            'session_id' => ['required', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $sessionId = $data['session_id'];
        $session = null;

        try {
            $session = $stripe->get('checkout/sessions/'.$sessionId);
        } catch (\Throwable) {
            return response()->json(['confirmed' => false, 'error' => 'session_unavailable'], 404);
        }

        $ownsSession = ($session['client_reference_id'] ?? null) === (string) $user->id
            || ($session['metadata']['user_id'] ?? null) === (string) $user->id;

        if (! $ownsSession) {
            return response()->json(['confirmed' => false, 'error' => 'forbidden'], 403);
        }

        $confirmed = ($session['status'] ?? '') === 'complete'
            && in_array((string) ($session['payment_status'] ?? ''), ['paid', 'no_payment_required'], true);

        $sync = app(StripeSubscriptionSync::class);

        if ($confirmed && ! $user->hasPaidAccess() && config('services.stripe.secret_key')) {
            if ($sync->isLifetimeCheckout($session)) {
                $sync->applyLifetime($user, $session, time());
            } elseif (! blank($session['subscription'] ?? null)) {
                $subscription = $stripe->get('subscriptions/'.(string) $session['subscription']);
                $sync->apply($user, $subscription, time(), true);
            }
            $user->refresh();
        }

        $presentation = $presenter->present($user->fresh(), $session);

        return response()->json([
            'confirmed' => $user->fresh()->hasPaidAccess(),
            'checkout_confirmed' => $confirmed,
            'lifecycle' => SubscriptionLifecycle::payload($user->fresh()),
            'entitlements_version' => $cache->version($user->fresh()),
            'presentation' => $presentation,
        ]);
    }
}