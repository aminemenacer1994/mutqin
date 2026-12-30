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

        $reason = (string) ($decision['reason'] ?? ($decision['recognised'] ? 'feature_unavailable' : 'denied'));
        $legacyReason = match ($reason) {
            'quota_exhausted' => 'daily_limit',
            'capacity_exhausted' => 'capacity_exhausted',
            'denied' => 'denied',
            default => 'plan_required',
        };
        $message = match ($reason) {
            'quota_exhausted' => __('billing.daily_limit', ['limit' => (int) ($decision['limit'] ?? 0)]),
            'capacity_exhausted' => __('billing.saved_sessions_limit'),
            default => __('billing.plan_required', ['tier' => 'Premium']),
        };

        if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
            return response()->json([
                'available' => false,
                'reason' => $legacyReason,
                'denial' => $reason,
                'message' => $message,
                'feature' => $decision['feature'],
                'upgrade' => $decision['upgrade_prompt'],
                'upgrade_plans' => $decision['upgrade_plans'] ?? [],
            ], $reason === 'quota_exhausted' ? 429 : 403);
        }

        abort(403, $message);
    }
}
