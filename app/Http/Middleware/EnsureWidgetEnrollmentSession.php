<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Device enrollment and revocation require a full account session (cookie or
 * unrestricted Sanctum token), not a widget-scoped bearer token.
 */
class EnsureWidgetEnrollmentSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $this->resolveAccessToken($request);

        if ($token instanceof PersonalAccessToken) {
            $ability = (string) config('widgets.abilities.read', 'widget:read');
            if ($token->can($ability) && ! $token->can('*')) {
                return response()->json(['message' => 'Use your account session to manage widget devices.'], 403);
            }
        }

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