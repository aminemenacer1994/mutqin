<?php

namespace App\Http\Controllers\Api\Billing;

use App\Http\Controllers\Controller;
use App\Services\Billing\BillingSummaryPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BillingSummaryController extends Controller
{
    public function show(Request $request, BillingSummaryPresenter $presenter): JsonResponse
    {
        return response()->json($presenter->present($request->user()));
    }
}
