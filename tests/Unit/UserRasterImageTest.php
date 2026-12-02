<?php

namespace Tests\Unit;

use App\Support\Images\UserRasterImage;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class UserRasterImageTest extends TestCase
{
    public function test_screenshot_reencode_strips_to_webp_or_jpeg(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('GD WebP support is required.');
        }

        $file = UploadedFile::fake()->image('screen.jpg', 2400, 1200);
        [$binary, $extension] = UserRasterImage::optimiseScreenshot($file, 'image/jpeg');

        $this->assertNotSame('', $binary);
        $this->assertSame('jpg', $extension);
        $this->assertLessThan($file->getSize(), strlen($binary));
    }
}