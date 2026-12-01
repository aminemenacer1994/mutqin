<?php

namespace App\Support\Widgets;

/**
 * Server-side switch for the native widget API.
 */
final class WidgetFeatures
{
    public static function enabled(): bool
    {
        return (bool) config('widgets.enabled', false);
    }

    public static function abortUnlessEnabled(): void
    {
        if (! self::enabled()) {
            abort(404);
        }
    }
}