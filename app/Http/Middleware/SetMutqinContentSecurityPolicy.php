<?php

namespace App\Http\Middleware;

use App\Support\MutqinDomains;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * App shell needs same-origin + known CDN scripts/styles. Some embedded previews
 * ship a broken {@code script-src 'none'} policy — replace it for HTML only.
 */
class SetMutqinContentSecurityPolicy
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (! $this->isHtmlDocument($request, $response)) {
            return $response;
        }

        $existing = strtolower((string) $response->headers->get('Content-Security-Policy', ''));

        if ($existing !== '' && ! $this->shouldReplacePolicy($existing)) {
            return $response;
        }

        $this->stripMetaContentSecurityPolicyFromBody($response);

        $response->headers->remove('Content-Security-Policy');
        $response->headers->remove('Content-Security-Policy-Report-Only');
        $response->headers->set('Content-Security-Policy', self::buildPolicy($request));

        return $response;
    }

    private function shouldReplacePolicy(string $existing): bool
    {
        if ($existing === '') {
            return true;
        }

        if (app()->environment('local', 'testing')) {
            return true;
        }

        if (str_contains($existing, "script-src 'none'")) {
            return true;
        }

        // default-src 'none' without script-src makes scripts inherit 'none'.
        if (preg_match("/default-src\s+'none'/", $existing) === 1
            && ! str_contains($existing, 'script-src')) {
            return true;
        }

        // Broken or foreign policies that omit same-origin scripts.
        if (! str_contains($existing, "'self'")) {
            return true;
        }

        // App shell bootstrapping uses inline scripts (theme, locale, Mix recovery).
        if (str_contains($existing, 'script-src')
            && ! str_contains($existing, 'unsafe-inline')
            && ! str_contains($existing, 'nonce-')
            && ! str_contains($existing, 'sha256-')) {
            return true;
        }

        return false;
    }

    /**
     * Embedded IDE previews sometimes inject a meta CSP; strip it so the HTTP header is authoritative.
     */
    private function stripMetaContentSecurityPolicyFromBody(Response $response): void
    {
        $content = $response->getContent();
        if (! is_string($content) || $content === '') {
            return;
        }

        $stripped = preg_replace(
            '/<meta\s+http-equiv=["\']Content-Security-Policy(?:-Report-Only)?["\']\s+content=["\'][^"\']*["\']\s*\/?>/i',
            '',
            $content,
            -1,
            $count
        );

        if (! is_string($stripped) || $count < 1) {
            return;
        }

        $response->setContent($stripped);
    }

    public static function buildPolicy(?Request $request = null): string
    {
        $scriptSrc = "'self' 'unsafe-inline' https://www.googletagmanager.com https://www.google-analytics.com https://www.youtube.com https://www.youtube-nocookie.com https://s.ytimg.com https://eu.i.posthog.com https://eu-assets.i.posthog.com";
        if (! app()->isProduction() || config('app.debug')) {
            // Webpack watch/dev lazy chunks and some tooling still rely on eval.
            $scriptSrc .= " 'unsafe-eval'";
        }

        $formAction = self::formActionDirective($request);

        $frameAncestors = ($request instanceof Request && $request->boolean('mutqin_embed'))
            ? "'self'"
            : "'none'";

        return "default-src 'self'; "
            ."base-uri 'self'; "
            ."form-action {$formAction}; "
            ."frame-ancestors {$frameAncestors}; "
            ."object-src 'none'; "
            ."script-src {$scriptSrc}; "
            ."style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com https://fonts.bunny.net; "
            ."font-src 'self' data: https://cdn.jsdelivr.net https://fonts.gstatic.com https://fonts.bunny.net https://verses.quran.foundation; "
            ."img-src 'self' data: blob: https:; "
            ."media-src 'self' blob: data: https:; "
            ."connect-src 'self' https: wss:; "
            ."worker-src 'self' blob:; "
            ."manifest-src 'self'; "
            ."frame-src 'self' https://www.youtube-nocookie.com https://www.youtube.com;";
    }

    /**
     * Allow same-origin forms; in local dev also permit APP_URL when it differs from the
     * browser host (common localhost vs 127.0.0.1 mismatch with absolute form actions).
     */
    private static function formActionDirective(?Request $request): string
    {
        $sources = ["'self'"];

        $candidates = [];
        if ($request instanceof Request) {
            $candidates[] = rtrim($request->getSchemeAndHttpHost(), '/');
        }
        $candidates[] = rtrim((string) config('app.url'), '/');

        if (! app()->environment('local', 'testing')) {
            $candidates[] = rtrim(MutqinDomains::marketingUrl(''), '/');
        } elseif ($request instanceof Request) {
            $scheme = $request->getScheme() ?: 'http';
            $port = (int) $request->getPort();
            $portSuffix = ($port > 0 && ! in_array($port, [80, 443], true)) ? ":{$port}" : '';
            foreach (['localhost', '127.0.0.1', '[::1]'] as $host) {
                $candidates[] = "{$scheme}://{$host}{$portSuffix}";
            }
            foreach ([8000, 8001, 3000, 5173] as $devPort) {
                if ($devPort !== $port) {
                    $candidates[] = "http://localhost:{$devPort}";
                    $candidates[] = "http://127.0.0.1:{$devPort}";
                    $candidates[] = "http://[::1]:{$devPort}";
                }
            }
        } else {
            $candidates[] = 'http://localhost:8000';
            $candidates[] = 'http://127.0.0.1:8000';
            $candidates[] = 'http://[::1]:8000';
        }

        foreach ($candidates as $origin) {
            if ($origin === '' || in_array($origin, $sources, true)) {
                continue;
            }
            // CSP host-source grammar does not accept bracketed IPv6 literals.
            // Same-origin IPv6 remains covered by 'self'.
            if (preg_match('#\Ahttps?://#i', $origin) === 1 && ! str_contains($origin, '[')) {
                $sources[] = $origin;
            }
        }

        // Chrome applies form-action to the whole redirect chain after a POST, but the
        // console cites the form's own action. Checkout and the billing portal 302 to Stripe;
        // Google sign-in 302s to accounts.google.com.
        foreach ([
            'https://checkout.stripe.com',
            'https://billing.stripe.com',
            'https://accounts.google.com',
        ] as $redirectHost) {
            $sources[] = $redirectHost;
        }

        return implode(' ', $sources);
    }

    private function isHtmlDocument(Request $request, Response $response): bool
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return false;
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        if ($contentType !== '' && ! str_contains($contentType, 'text/html')) {
            return false;
        }

        return $request->isMethod('GET') || $request->isMethod('HEAD');
    }
}
