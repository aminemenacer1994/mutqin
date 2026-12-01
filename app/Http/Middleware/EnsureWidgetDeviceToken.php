<?php

namespace App\Http\Middleware;

use App\Services\Widgets\WidgetDeviceService;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Data endpoints accept widget-scoped bearer tokens only (no shared cookie session
 * on production home screens).
 */
class EnsureWidgetDeviceToken
{
    public function __construct(private readonly WidgetDeviceService $devices) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $this->resolveAccessToken($request);

        if (! $token instanceof PersonalAccessToken) {
            if (app()->environment(['local', 'testing']) && $request->user() !== null && $request->bearerToken() === null) {
                return $next($request);
            }

            return response()->json(['message' => 'Widget bearer token required.'], 403);
        }

        $ability = (string) config('widgets.abilities.read', 'widget:read');
        if (! $token->can($ability) && ! $token->can('*')) {
            return response()->json(['message' => 'Invalid widget token.'], 403);
        }

        $this->devices->touchFromToken($token);

        return $next($request);
    }

    private function resolveAccessToken(Request $request): ?PersonalAccessToken
    {
        $current = $request->user()?->currentAccessToken();
        if ($current instanceof PersonalAccessToken) {
            return $current;
        }

        $bearer = $request->bearerToken();
        if ($bearer === null || $bearer === '') {
            return null;
        }

        return PersonalAccessToken::findToken($bearer);
    }
}