<?php

namespace App\Services\Profile;

use App\Models\User;
use App\Support\Images\UserRasterImage;
use App\Support\ProfileAvatar;
use App\Support\ProfileAvatarDisk;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProfileAvatarService
{
    private const OUTPUT_SIZE = 512;

    private const WEBP_QUALITY = 85;

    /**
     * @param  array{crop_x?: mixed, crop_y?: mixed, crop_size?: mixed}  $crop
     * @return array<string, mixed>
     */
    public function upload(User $user, UploadedFile $file, array $crop = []): array
    {
        if ($file->getSize() > ProfileAvatar::UPLOAD_MAX_BYTES) {
            throw ValidationException::withMessages([
                'avatar' => [__('profile.avatar_too_large')],
            ]);
        }

        $mime = $this->detectMime($file);
        if (! in_array($mime, ProfileAvatar::UPLOAD_MIMES, true)) {
            throw ValidationException::withMessages([
                'avatar' => [__('profile.avatar_invalid_type')],
            ]);
        }

        $image = $this->loadImage($file->getPathname(), $mime);
        if ($image === null) {
            throw ValidationException::withMessages([
                'avatar' => [__('profile.avatar_invalid_type')],
            ]);
        }

        $cropped = $this->applySquareCrop($image, $crop);
        imagedestroy($image);

        $resized = $this->resizeSquare($cropped, self::OUTPUT_SIZE);
        imagedestroy($cropped);

        $binary = $this->encodeWebp($resized);
        imagedestroy($resized);

        if ($binary === null || $binary === '') {
            throw ValidationException::withMessages([
                'avatar' => [__('profile.avatar_process_failed')],
            ]);
        }

        $filename = Str::lower(Str::uuid()->toString()).'.webp';
        $path = ProfileAvatarDisk::pathForUser((int) $user->id, $filename);

        DB::transaction(function () use ($user, $path, $binary) {
            $this->deleteStoredUpload($user);
            ProfileAvatarDisk::disk()->put($path, $binary);
            $user->forceFill([
                'avatar_upload_path' => $path,
                'avatar_preset_key' => null,
                'avatar' => null,
            ])->save();
        });

        return ProfileAvatar::payload($user->fresh());
    }

    /**
     * @return array<string, mixed>
     */
    public function setPreset(User $user, string $presetKey): array
    {
        if (! in_array($presetKey, ProfileAvatar::PRESET_KEYS, true)) {
            throw ValidationException::withMessages([
                'preset_key' => [__('profile.avatar_preset_invalid')],
            ]);
        }

        DB::transaction(function () use ($user, $presetKey) {
            $this->deleteStoredUpload($user);
            $user->forceFill([
                'avatar_preset_key' => $presetKey,
                'avatar_upload_path' => null,
                'avatar' => null,
            ])->save();
        });

        return ProfileAvatar::payload($user->fresh());
    }

    /**
     * @return array<string, mixed>
     */
    public function remove(User $user, bool $clearExternal = false): array
    {
        DB::transaction(function () use ($user, $clearExternal) {
            $this->deleteStoredUpload($user);
            $payload = [
                'avatar_upload_path' => null,
                'avatar_preset_key' => null,
            ];
            if ($clearExternal) {
                $payload['avatar'] = null;
            }
            $user->forceFill($payload)->save();
        });

        return ProfileAvatar::payload($user->fresh());
    }

    public function deleteStoredUpload(User $user): void
    {
        $path = trim((string) $user->avatar_upload_path);
        if ($path === '') {
            return;
        }

        $disk = ProfileAvatarDisk::disk();
        if ($disk->exists($path)) {
            $disk->delete($path);
        }
    }

    public function streamBody(User $user): ?string
    {
        $path = trim((string) $user->avatar_upload_path);
        if ($path === '') {
            return null;
        }

        $disk = ProfileAvatarDisk::disk();
        if (! $disk->exists($path)) {
            return null;
        }

        return $disk->get($path);
    }

    public function streamBodySized(User $user, int $width): ?string
    {
        $width = ProfileAvatar::normaliseDeliveryWidth($width);
        if ($width >= self::OUTPUT_SIZE) {
            return $this->streamBody($user);
        }

        $stored = $this->streamBody($user);
        if ($stored === null || $stored === '') {
            return null;
        }

        $image = UserRasterImage::imageFromWebpBinary($stored);
        if ($image === null) {
            return $stored;
        }

        $resized = UserRasterImage::resizeSquare($image, $width);
        imagedestroy($image);
        if ($resized === null) {
            return $stored;
        }

        $quality = $width <= 128 ? 80 : self::WEBP_QUALITY;
        $binary = UserRasterImage::encodeWebp($resized, $quality);
        imagedestroy($resized);

        return $binary !== null && $binary !== '' ? $binary : $stored;
    }

    /**
     * @return list<array{key: string, label_key: string, url: string}>
     */
    public function presetCatalog(): array
    {
        return collect(ProfileAvatar::PRESET_KEYS)
            ->map(function (string $key) {
                $url = ProfileAvatar::presetAssetUrl($key);

                return $url === null ? null : [
                    'key' => $key,
                    'label_key' => 'profile.avatar_preset_'.$key,
                    'url' => $url,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    private function detectMime(UploadedFile $file): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file->getPathname());

        return is_string($mime) ? strtolower($mime) : '';
    }

    /**
     * @return resource|\GdImage|null
     */
    private function loadImage(string $path, string $mime)
    {
        return match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null,
            default => null,
        };
    }

    /**
     * @param  resource|\GdImage  $image
     * @param  array{crop_x?: mixed, crop_y?: mixed, crop_size?: mixed}  $crop
     * @return resource|\GdImage
     */
    private function applySquareCrop($image, array $crop)
    {
        $width = imagesx($image);
        $height = imagesy($image);

        $cropX = $this->normaliseCropFraction($crop['crop_x'] ?? null, 0.0);
        $cropY = $this->normaliseCropFraction($crop['crop_y'] ?? null, 0.0);
        $cropSize = $this->normaliseCropFraction($crop['crop_size'] ?? null, 1.0);
        $cropSize = max(0.1, min(1.0, $cropSize));

        $size = (int) round(min($width, $height) * $cropSize);
        $size = max(1, min($size, min($width, $height)));

        $maxX = max(0, $width - $size);
        $maxY = max(0, $height - $size);
        $srcX = (int) round($maxX * $cropX);
        $srcY = (int) round($maxY * $cropY);

        $canvas = imagecreatetruecolor($size, $size);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefill($canvas, 0, 0, $transparent);

        imagecopyresampled($canvas, $image, 0, 0, $srcX, $srcY, $size, $size, $size, $size);

        return $canvas;
    }

    /**
     * @param  resource|\GdImage  $image
     * @return resource|\GdImage
     */
    private function resizeSquare($image, int $target)
    {
        $source = imagesx($image);
        $canvas = imagecreatetruecolor($target, $target);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefill($canvas, 0, 0, $transparent);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $target, $target, $source, $source);

        return $canvas;
    }

    /**
     * @param  resource|\GdImage  $image
     */
    private function encodeWebp($image): ?string
    {
        if (! function_exists('imagewebp')) {
            return null;
        }

        return UserRasterImage::encodeWebp($image, self::WEBP_QUALITY);
    }

    private function normaliseCropFraction(mixed $value, float $default): float
    {
        if (! is_numeric($value)) {
            return $default;
        }

        $float = (float) $value;

        return max(0.0, min(1.0, $float));
    }
}