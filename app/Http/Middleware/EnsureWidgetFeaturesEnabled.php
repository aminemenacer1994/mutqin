<?php

namespace App\Http\Middleware;

use App\Support\Widgets\WidgetFeatures;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWidgetFeaturesEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        WidgetFeatures::abortUnlessEnabled();

        return $next($request);
    }
}