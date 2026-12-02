<?php

namespace App\Console\Commands;

use App\Support\Images\UserRasterImage;
use Illuminate\Console\Command;

/**
 * Generates WebP width variants for marketing/onboarding rasters under public/images.
 * Does not process ayah-markers, Mushaf fonts, or quran corpus files.
 */
class OptimizeInterfaceImagesCommand extends Command
{
    protected $signature = 'mutqin:optimize-interface-images
        {--widths=400,800,1200 : Comma-separated target widths in pixels}
        {--quality=80 : WebP quality}';

    protected $description = 'Build responsive WebP variants for landing and onboarding interface images';

    /** @var list<int> */
    private array $widths = [400, 800, 1200];

    public function handle(): int
    {
        if (! function_exists('imagewebp')) {
            $this->error('GD WebP support is required.');

            return self::FAILURE;
        }

        $this->widths = $this->parseWidths((string) $this->option('widths'));
        $quality = max(1, min(95, (int) $this->option('quality')));

        $directories = [
            public_path('images/landing'),
            public_path('images/onboarding'),
        ];

        $files = 0;
        $variants = 0;

        foreach ($directories as $dir) {
            if (! is_dir($dir)) {
                continue;
            }

            foreach (glob($dir.'/*.{jpg,jpeg,png,JPG,JPEG,PNG}', GLOB_BRACE) ?: [] as $path) {
                if (! is_file($path)) {
                    continue;
                }

                $mime = $this->detectMime($path);
                if ($mime === null) {
                    continue;
                }

                $written = UserRasterImage::writeInterfaceWebpVariants($path, $mime, $this->widths, $quality);
                if ($written > 0) {
                    $files++;
                    $variants += $written;
                    $this->line('  '.basename($path)." → {$written} WebP variant(s)");
                }
            }
        }

        $this->info("Done. {$variants} variant file(s) for {$files} source image(s).");

        return self::SUCCESS;
    }

    /**
     * @return list<int>
     */
    private function parseWidths(string $raw): array
    {
        $parts = array_filter(array_map('trim', explode(',', $raw)));
        $widths = [];
        foreach ($parts as $part) {
            if (is_numeric($part)) {
                $widths[] = max(64, (int) $part);
            }
        }

        return $widths !== [] ? array_values(array_unique($widths)) : [400, 800, 1200];
    }

    private function detectMime(string $path): ?string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($path);

        if (! is_string($mime)) {
            return null;
        }

        $mime = strtolower($mime);

        return match ($mime) {
            'image/jpeg', 'image/png', 'image/webp' => $mime,
            default => null,
        };
    }
}