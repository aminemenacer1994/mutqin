<?php

namespace App\Http\Controllers\Api\Billing;

use App\Http\Controllers\Controller;
use App\Services\Billing\AccessResolver;
use App\Services\Billing\EntitlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EntitlementController extends Controller
{
    public function show(Request $request, EntitlementService $entitlements, AccessResolver $resolver): JsonResponse
    {
        return response()->json([
            'entitlements' => $entitlements->snapshot($request->user()),
            'access' => $resolver->resolve($request->user()),
        ]);
    }
}
