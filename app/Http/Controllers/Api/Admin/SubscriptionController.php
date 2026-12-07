<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminSubscriptionService;
use App\Services\Billing\UsageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class SubscriptionController extends Controller
{
    public function overview(Request $request, AdminSubscriptionService $subscriptions): JsonResponse
    {
        $this->admin($request);

        return response()
            ->json($subscriptions->overview())
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $user, AdminSubscriptionService $subscriptions): JsonResponse
    {
        $this->admin($request);

        return response()
            ->json(['subscription' => $subscriptions->show($this->findUser($user))])
            ->header('Cache-Control', 'private, no-store');
    }

    public function grant(Request $request, int $user, AdminSubscriptionService $subscriptions): JsonResponse
    {
        $actor = $this->admin($request);
        $validated = $request->validate([
            'tier' => ['required', 'string', Rule::in(['premium', 'pro'])],
            'until' => ['required', 'date'],
            'confirmed' => ['required', 'accepted'],
        ]);

        $subject = $subscriptions->grantComplimentary(
            $actor,
            $this->findUser($user),
            (string) $validated['tier'],
            Carbon::parse($validated['until'])->utc()->endOfDay(),
            $request->ip(),
        );

        return response()->json([
            'subscription' => $subscriptions->show($subject),
        ]);
    }

    public function updateExpiry(Request $request, int $user, AdminSubscriptionService $subscriptions): JsonResponse
    {
        $actor = $this->admin($request);
        $validated = $request->validate([
            'until' => ['required', 'date'],
            'confirmed' => ['required', 'accepted'],
        ]);

        $subject = $subscriptions->updateComplimentaryExpiry(
            $actor,
            $this->findUser($user),
            Carbon::parse($validated['until'])->utc()->endOfDay(),
            $request->ip(),
        );

        return response()->json([
            'subscription' => $subscriptions->show($subject),
        ]);
    }

    public function revoke(Request $request, int $user, AdminSubscriptionService $subscriptions): JsonResponse
    {
        $actor = $this->admin($request);
        $request->validate([
            'confirmed' => ['required', 'accepted'],
        ]);

        $subject = $subscriptions->revokeComplimentary($actor, $this->findUser($user), $request->ip());

        return response()->json([
            'subscription' => $subscriptions->show($subject),
        ]);
    }

    public function resetAllowance(Request $request, int $user, AdminSubscriptionService $subscriptions): JsonResponse
    {
        $actor = $this->admin($request);
        $validated = $request->validate([
            'features' => ['required', 'array', 'min:1'],
            'features.*' => ['string', Rule::in(UsageService::RESETTABLE_FEATURES)],
            'confirmed' => ['required', 'accepted'],
        ]);

        $rows = $subscriptions->resetAllowances(
            $actor,
            $this->findUser($user),
            $validated['features'],
            $request->ip(),
        );

        return response()->json([
            'reset' => $rows,
            'subscription' => $subscriptions->show($this->findUser($user)->fresh()),
        ]);
    }

    private function admin(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('access-admin'), 403);

        return $user;
    }

    private function findUser(int $id): User
    {
        return User::query()->withTrashed()->findOrFail($id);
    }
}
