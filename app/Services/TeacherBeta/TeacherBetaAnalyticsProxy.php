<?php

namespace App\Services\TeacherBeta;

use App\Support\TeacherBeta;
use Illuminate\Http\Client\Response as HttpResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TeacherBetaAnalyticsProxy
{
    public function show(?\Illuminate\Http\Request $request = null): JsonResponse
    {
        $query = [];
        if ($request !== null) {
            $query = array_filter([
                'from' => $request->query('from'),
                'to' => $request->query('to'),
            ], static fn ($value) => is_string($value) && $value !== '');
        }

        $path = '/api/internal/teacher-beta';
        if ($query !== []) {
            $path .= '?'.http_build_query($query);
        }

        return $this->forward('get', $path);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function updateSettings(array $payload): JsonResponse
    {
        return $this->forward('put', '/api/internal/teacher-beta/settings', $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function forward(string $method, string $path, array $payload = []): JsonResponse
    {
        $token = TeacherBeta::analyticsProxyToken();
        abort_unless($token !== '' && TeacherBeta::host() !== '', 503);

        try {
            $pending = Http::timeout(12)
                ->acceptJson()
                ->withHeaders([
                    'X-Mutqin-Teacher-Beta-Analytics' => $token,
                ]);

            /** @var HttpResponse $response */
            $response = $method === 'put'
                ? $pending->put(TeacherBeta::analyticsProxyBaseUrl().$path, $payload)
                : $pending->get(TeacherBeta::analyticsProxyBaseUrl().$path);
        } catch (\Throwable $exception) {
            Log::warning('admin.teacher_beta.proxy_failed', [
                'path' => $path,
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'message' => 'Beta analytics is unavailable right now.',
            ], 503);
        }

        if (! $response->successful()) {
            Log::warning('admin.teacher_beta.proxy_rejected', [
                'path' => $path,
                'status' => $response->status(),
            ]);

            return response()->json([
                'message' => 'Beta analytics is unavailable right now.',
            ], $response->status() === 404 ? 503 : 502);
        }

        return response()
            ->json($response->json())
            ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate');
    }
}
