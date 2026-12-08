<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

/**
 * Sanctum only starts the session when the Referer or Origin matches a stateful
 * domain. Same-origin teacher calls sometimes omit both (referrer policy, GET
 * XHR). The browser-controlled Sec-Fetch-Site header still proves the call is
 * first-party. Cross-site calls stay stateless so a foreign page cannot ride
 * the session cookie.
 */
class EnsureFirstPartySpaRequestsAreStateful extends EnsureFrontendRequestsAreStateful
{
    public static function fromFrontend($request)
    {
        if (parent::fromFrontend($request)) {
            return true;
        }

        if (! $request instanceof Request) {
            return false;
        }

        $site = strtolower(trim((string) $request->headers->get('Sec-Fetch-Site', '')));
        if ($site === 'cross-site') {
            return false;
        }

        if (in_array($site, ['same-origin', 'same-site'], true)) {
            return true;
        }

        if ($site !== '' && $site !== 'none') {
            return false;
        }

        $origin = $request->headers->get('Origin');
        if (is_string($origin) && $origin !== '' && ! self::originMatchesHost($request, $origin)) {
            return false;
        }

        $cookie = (string) config('session.cookie');

        return $cookie !== '' && $request->cookies->has($cookie);
    }

    private static function originMatchesHost(Request $request, string $origin): bool
    {
        $host = parse_url($origin, PHP_URL_HOST);

        return is_string($host) && $host !== '' && strcasecmp($host, $request->getHost()) === 0;
    }
}
