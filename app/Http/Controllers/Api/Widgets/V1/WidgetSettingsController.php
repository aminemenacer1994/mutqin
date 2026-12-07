<?php

namespace App\Http\Controllers\Api\Widgets\V1;

use App\Enums\PlatformContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Widgets\UpdateWidgetPreferencesRequest;
use App\Models\User;
use App\Services\Widgets\WidgetCatalogService;
use App\Services\Widgets\WidgetPreferencesService;
use App\Services\Widgets\WidgetSnapshotService;
use App\Support\PlatformContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class WidgetSettingsController extends Controller
{
    public function catalog(Request $request, WidgetCatalogService $catalog): JsonResponse
    {
        return response()->json($catalog->forUser($request->user()));
    }

    public function preferences(Request $request, WidgetPreferencesService $preferences): JsonResponse
    {
        return response()->json([
            'preferences' => $preferences->forUser($request->user()),
        ]);
    }

    public function updatePreferences(
        UpdateWidgetPreferencesRequest $request,
        WidgetPreferencesService $preferences,
    ): JsonResponse {
        $validated = $request->validated();
        $updated = $preferences->update($request->user(), $validated);

        return response()->json(['preferences' => $updated]);
    }

    public function preview(Request $request, WidgetSnapshotService $snapshots, WidgetPreferencesService $preferences): JsonResponse
    {
        $user = $request->user();
        $raw = trim((string) $request->query('widgets', ''));
        $only = $raw === '' ? null : array_values(array_filter(array_map('trim', explode(',', $raw))));
        $groupId = $preferences->preferredLearningGroupId($user);
        if ($request->filled('learning_group_id')) {
            $groupId = max(0, (int) $request->query('learning_group_id'));
            $groupId = $groupId > 0 ? $groupId : null;
        }
        $studentId = $request->filled('student_id') ? max(0, (int) $request->query('student_id')) : null;
        if ($studentId === 0) {
            $studentId = null;
        }

        $platform = $this->previewPlatform($request);
        if ($platform !== null && $only !== null) {
            $only = array_values(array_filter(
                $only,
                fn (string $key): bool => $snapshots->widgetPlatform($key) === $platform,
            ));
        }

        $payload = $snapshots->build($user, $only, $groupId, $studentId, $platform);
        $generatedAt = Carbon::parse((string) ($payload['generated_at'] ?? now()->toIso8601String()));
        $ttl = (int) ($payload['ttl_seconds'] ?? config('widgets.cache_ttl_seconds', 120));

        return response()->json([
            ...$payload,
            'preview' => true,
            'client_hints' => $preferences->clientHints($user, $generatedAt, $ttl),
        ]);
    }

    /**
     * Parent and teacher previews stay on the workspace that is open.
     * An explicit platform query wins. Otherwise a session set by opening
     * that workspace is used. Device snapshots without a workspace stay mixed
     * only on the native snapshot route.
     */
    private function previewPlatform(Request $request): ?PlatformContext
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return null;
        }

        $requested = PlatformContext::tryFrom(strtolower(trim((string) $request->query('platform', ''))));
        if ($requested !== null) {
            abort_unless(PlatformContextResolver::userCanUsePlatform($user, $requested), 403);

            return $requested;
        }

        if ($request->hasSession() && $request->session()->has(PlatformContextResolver::SESSION_KEY)) {
            return PlatformContextResolver::current($request);
        }

        return null;
    }
}