<?php

namespace App\Http\Middleware;

use App\Enums\PlatformContext;
use App\Models\User;
use App\Support\PlatformContextResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Parent API calls may name their workspace. A declared role is checked
 * for this request only and is not written back onto the shared session,
 * so another tab cannot be pulled into the parent workspace.
 */
class EnsureParentPlatformHeader
{
    public const HEADER = 'X-Mutqin-Platform';

    public function handle(Request $request, Closure $next): Response
    {
        $declared = strtolower(trim((string) $request->headers->get(self::HEADER, '')));
        if ($declared === '') {
            return $next($request);
        }

        $context = PlatformContext::tryFrom($declared);
        $user = $request->user();
        abort_unless(
            $context === PlatformContext::Parent
                && $user instanceof User
                && PlatformContextResolver::userCanUsePlatform($user, $context),
            403,
        );

        $request->attributes->set(PlatformContextResolver::SESSION_KEY, $context->value);

        return $next($request);
    }
}
