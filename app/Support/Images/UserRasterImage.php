<?php

namespace App\Support\Images;

use Illuminate\Http\UploadedFile;

/**
 * GD-based re-encode for user uploads and interface rasters (not Mushaf fonts or page data).
 */
final class UserRasterImage
{
    public const SCREENSHOT_MAX_EDGE = 1920;

    private const JPEG_QUALITY = 82;

    private const WEBP_QUALITY = 82;

    private const PNG_COMPRESSION = 6;

    /**
     * @return list<string>
     */
    public static function allowedScreenshotMimes(): array
    {
        return ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    }

    /**
     * Re-encode a feedback screenshot: strip metadata, cap dimensions, compress when not animated GIF.
     *
     * @return array{0: string, 1: string} Binary payload and storage extension (jpg|png|webp|gif).
     */
    public static function optimiseScreenshot(UploadedFile $file, string $mime): array
    {
        if ($mime === 'image/gif') {
            return [file_get_contents($file->getRealPath()) ?: '', 'gif'];
        }

        $image = self::loadFromPath($file->getRealPath(), $mime);
        if ($image === null) {
            return [file_get_contents($file->getRealPath()) ?: '', self::extensionForMime($mime)];
        }

        $image = self::downscaleToMaxEdge($image, self::SCREENSHOT_MAX_EDGE);

        $binary = match ($mime) {
            'image/png' => self::encodePng($image),
            'image/webp' => self::encodeWebp($image, self::WEBP_QUALITY),
            default => self::encodeJpeg($image, self::JPEG_QUALITY),
        };

        imagedestroy($image);

        if ($binary === null || $binary === '') {
            return [file_get_contents($file->getRealPath()) ?: '', self::extensionForMime($mime)];
        }

        $extension = match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        return [$binary, $extension];
    }

    public static function imageFromWebpBinary(string $binary): ?\GdImage
    {
        if ($binary === '' || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $image = @imagecreatefromstring($binary);

        return $image instanceof \GdImage ? $image : null;
    }

    /**
     * @return \GdImage|resource|null
     */
    public static function loadFromPath(string $path, string $mime)
    {
        return match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path) ?: null,
            'image/png' => @imagecreatefrompng($path) ?: null,
            'image/webp' => function_exists('imagecreatefromwebp') ? (@imagecreatefromwebp($path) ?: null) : null,
            default => null,
        };
    }

    /**
     * @param  \GdImage|resource  $image
     * @return \GdImage|resource
     */
    public static function downscaleToMaxEdge($image, int $maxEdge)
    {
        $width = imagesx($image);
        $height = imagesy($image);
        if ($width <= $maxEdge && $height <= $maxEdge) {
            return $image;
        }

        $scale = min($maxEdge / $width, $maxEdge / $height);
        $targetW = max(1, (int) round($width * $scale));
        $targetH = max(1, (int) round($height * $scale));

        return self::resizeCanvas($image, $targetW, $targetH, $width, $height);
    }

    /**
     * @param  \GdImage|resource  $image
     */
    public static function resizeSquare($image, int $target): ?\GdImage
    {
        $source = imagesx($image);
        if ($source <= 0) {
            return null;
        }

        $canvas = imagecreatetruecolor($target, $target);
        if ($canvas === false) {
            return null;
        }

        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefill($canvas, 0, 0, $transparent);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $target, $target, $source, $source);

        return $canvas;
    }

    /**
     * Write WebP interface variants (marketing/onboarding only).
     *
     * @param  list<int>  $widths
     */
    public static function writeInterfaceWebpVariants(string $sourcePath, string $mime, array $widths, int $quality = 80): int
    {
        $image = self::loadFromPath($sourcePath, $mime);
        if ($image === null) {
            return 0;
        }

        $written = 0;
        $base = preg_replace('/\.(jpe?g|png)$/i', '', $sourcePath) ?: $sourcePath;
        $sourceW = imagesx($image);
        $sourceH = imagesy($image);

        foreach ($widths as $width) {
            $width = max(1, (int) $width);
            if ($sourceW <= $width) {
                $resized = $image;
                $resample = false;
            } else {
                $targetH = max(1, (int) round($sourceH * ($width / $sourceW)));
                $resized = self::resizeCanvas($image, $width, $targetH, $sourceW, $sourceH);
                $resample = true;
            }

            $binary = self::encodeWebp($resized, $quality);
            if ($resample) {
                imagedestroy($resized);
            }
            if ($binary === null || $binary === '') {
                continue;
            }

            $dest = $base.'-'.$width.'w.webp';
            if (file_put_contents($dest, $binary) !== false) {
                $written++;
            }
        }

        imagedestroy($image);

        return $written;
    }

    /**
     * @param  \GdImage|resource  $image
     */
    public static function encodeWebp($image, int $quality): ?string
    {
        if (! function_exists('imagewebp')) {
            return null;
        }

        ob_start();
        $ok = imagewebp($image, null, max(0, min(100, $quality)));
        $data = ob_get_clean();

        return $ok && is_string($data) && $data !== '' ? $data : null;
    }

    /**
     * @param  \GdImage|resource  $image
     */
    public static function encodeJpeg($image, int $quality): ?string
    {
        imagealphablending($image, true);
        imagesavealpha($image, false);

        ob_start();
        $ok = imagejpeg($image, null, max(0, min(100, $quality)));
        $data = ob_get_clean();

        return $ok && is_string($data) && $data !== '' ? $data : null;
    }

    /**
     * @param  \GdImage|resource  $image
     */
    public static function encodePng($image): ?string
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        $ok = imagepng($image, null, self::PNG_COMPRESSION);
        $data = ob_get_clean();

        return $ok && is_string($data) && $data !== '' ? $data : null;
    }

    /**
     * @param  \GdImage|resource  $src
     * @return \GdImage|resource
     */
    private static function resizeCanvas($src, int $targetW, int $targetH, int $sourceW, int $sourceH)
    {
        $canvas = imagecreatetruecolor($targetW, $targetH);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefill($canvas, 0, 0, $transparent);
        imagecopyresampled($canvas, $src, 0, 0, 0, 0, $targetW, $targetH, $sourceW, $sourceH);

        return $canvas;
    }

    private static function extensionForMime(string $mime): string
    {
        return match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            default => 'jpg',
        };
    }
}