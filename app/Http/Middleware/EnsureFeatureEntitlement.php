<?php

namespace App\Http\Middleware;

use App\Services\Billing\EntitlementService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate one catalog feature. Unknown features are denied.
 * Demo and unrestricted host flags match EnsureSubscriptionTier.
 */
class EnsureFeatureEntitlement
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    public function handle(Request $request, Closure $next, string $feature = ''): Response
    {
        $user = $request->user();

        if (! $user) {
            abort(401);
        }

        if (config('app.show_demo_accounts') || config('mutqin.unrestricted_subscription')) {
            return $next($request);
        }

        $decision = $this->entitlements->decision($user, $feature);
        if ($decision['allowed']) {
            return $next($request);
        }

        $exhausted = $decision['recognised']
            && $decision['limit'] !== null
            && $decision['limit'] > 0;
        $reason = $decision['recognised']
            ? ($exhausted ? 'daily_limit' : 'plan_required')
            : 'denied';
        $message = $reason === 'denied'
            ? __('billing.plan_required', ['tier' => 'premium'])
            : __('billing.plan_required', ['tier' => 'premium']);

        if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
            return response()->json([
                'available' => false,
                'reason' => $reason,
                'message' => $message,
                'feature' => $decision['feature'],
                'upgrade' => $decision['upgrade_prompt'],
            ], 403);
        }

        abort(403, $message);
    }
}
