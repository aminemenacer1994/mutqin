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

        // A sibling subdomain and possession of a cookie are not evidence of
        // a trusted frontend. Those clients must match Sanctum's allowlist.
        return $site === 'same-origin';
    }
}
