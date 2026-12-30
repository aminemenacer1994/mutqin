<?php

namespace App\Http\Controllers\Api\Billing;

use App\Http\Controllers\Controller;
use App\Services\Billing\AccessResolver;
use App\Services\Billing\BillingHistory;
use App\Services\Billing\BillingRefundService;
use App\Services\Billing\SubscriptionEntitlement;
use App\Support\Billing\Catalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeatureAllowanceController extends Controller
{
    public function show(Request $request, SubscriptionEntitlement $entitlement): JsonResponse
    {
        return response()->json($entitlement->allowanceSnapshot($request->user()));
    }

    public function completeFindAyah(Request $request, SubscriptionEntitlement $entitlement): JsonResponse
    {
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:80'],
            'source' => ['required', 'string', 'in:text,voice'],
        ]);

        $result = $entitlement->consumeSubmittedFindAyah(
            $request->user(),
            (string) $data['idempotency_key'],
        );

        return response()->json([
            'allowed' => $result['allowed'],
            'duplicate' => $result['duplicate'],
            'source' => $data['source'],
            'usage' => $result['usage'],
            'upgrade' => ! $result['allowed'],
            'upgrade_plans' => $result['allowed']
                ? []
                : app(Catalogue::class)->upgradeTargets(
                    'ayah_searches_per_day',
                    app(AccessResolver::class)->effectivePlan($request->user()),
                ),
            'reason' => $result['allowed'] ? null : 'quota_exhausted',
            'pricing_url' => route('pricing'),
            'message' => $result['allowed']
                ? null
                : __('billing.find_ayah_daily_limit', ['limit' => $result['usage']['limit'] ?? 0]),
        ], $result['allowed'] ? 200 : 429);
    }

    public function releaseAiAssessment(Request $request, SubscriptionEntitlement $entitlement): JsonResponse
    {
        $data = $request->validate([
            'allowance_reservation_id' => ['required', 'uuid'],
        ]);

        $released = $entitlement->releaseAiAssessment($request->user(), (string) $data['allowance_reservation_id']);
        if (! $released) {
            $entitlement->releaseAssignedAiAssessment($request->user(), (string) $data['allowance_reservation_id']);
        }

        return response()->json([
            'released' => true,
            'usage' => $entitlement->getRemainingUsage($request->user(), SubscriptionEntitlement::AI_ASSESSMENT),
        ]);
    }

    public function invoices(Request $request, BillingHistory $history, BillingRefundService $refunds): JsonResponse
    {
        return response()->json([
            'invoices' => $history->invoices($request->user()),
            'refund' => $refunds->preview($request->user()),
        ]);
    }
}
