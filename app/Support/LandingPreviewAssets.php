<?php

namespace App\Support;

use App\Support\Images\UserRasterImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Version-controlled marketing screenshots served only under /preview/assets.
 */
final class LandingPreviewAssets
{
    private const BASE = 'marketing/preview-2.0';

    /**
     * @return list<string> Basenames without extension.
     */
    public static function allowedBasenames(): array
    {
        return [
            'overview',
            'overview-priorities',
            'students',
            'assignments',
            'assignment-create',
            'assignment-detail',
            'learning-plan',
            'reviews',
            'review-detail',
            'parents',
            'messages',
        ];
    }

    public static function resolvePath(string $basename): ?string
    {
        $basename = strtolower(trim($basename));

        if (! in_array($basename, self::allowedBasenames(), true)) {
            return null;
        }

        $path = resource_path(self::BASE.'/'.$basename.'.png');

        return File::isFile($path) ? $path : null;
    }

    public static function stream(string $basename, ?Request $request = null): BinaryFileResponse
    {
        $path = self::resolvePath($basename);

        if ($path === null) {
            abort(404);
        }

        $acceptsWebp = $request !== null
            && str_contains(strtolower((string) $request->header('Accept', '')), 'image/webp');

        if ($acceptsWebp) {
            $webpPath = self::cachedWebpPath($path);
            if ($webpPath !== null && is_file($webpPath)) {
                return response()->file($webpPath, self::responseHeaders('image/webp'));
            }
        }

        return response()->file($path, self::responseHeaders('image/png'));
    }

    /**
     * @return array<string, string>
     */
    private static function responseHeaders(string $contentType): array
    {
        return [
            'Content-Type' => $contentType,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Vary' => 'Accept',
        ];
    }

    private static function cachedWebpPath(string $pngPath): ?string
    {
        if (! function_exists('imagewebp')) {
            return null;
        }

        $mtime = filemtime($pngPath) ?: 0;
        $cacheDir = storage_path('framework/cache/landing-preview-webp');
        if (! is_dir($cacheDir) && ! mkdir($cacheDir, 0755, true) && ! is_dir($cacheDir)) {
            return null;
        }

        $cacheFile = $cacheDir.'/'.hash('sha256', $pngPath.'|'.$mtime).'.webp';
        if (is_file($cacheFile)) {
            return $cacheFile;
        }

        $image = UserRasterImage::loadFromPath($pngPath, 'image/png');
        if ($image === null) {
            return null;
        }

        $binary = UserRasterImage::encodeWebp($image, 86);
        imagedestroy($image);
        if ($binary === null || $binary === '') {
            return null;
        }

        if (file_put_contents($cacheFile, $binary) === false) {
            return null;
        }

        return $cacheFile;
    }
}
