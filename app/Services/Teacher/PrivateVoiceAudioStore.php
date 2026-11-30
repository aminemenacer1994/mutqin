<?php

namespace App\Services\Teacher;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * One private-disk writer for teacher voice notes: assignment instructions,
 * task messages, feedback segments, word coaching and Mushaf annotations.
 */
final class PrivateVoiceAudioStore
{
    public const DISK = 'user_files';

    public const MAX_BYTES = 8_388_608;

    public const MAX_DURATION_MS = 120_000;

    /** @var list<string> */
    public const ALLOWED_MIMES = [
        'audio/webm',
        'audio/mp4',
        'audio/m4a',
        'audio/x-m4a',
        'audio/ogg',
        'audio/wav',
        'audio/x-wav',
        'audio/wave',
        'audio/mpeg',
        'audio/mp3',
        // Some browsers label an audio-only MediaRecorder file as video/webm.
        'video/webm',
        'video/mp4',
    ];

    /**
     * @return array{audio_disk: string, audio_path: string, audio_mime: string, audio_bytes: int, audio_duration_ms: int|null}|null
     */
    public function store(UploadedFile $file, string $prefix, string $folder, ?int $durationMs = null): ?array
    {
        $mime = $this->normaliseMime($file);
        $contents = $file->get();
        if (! is_string($contents)) {
            return null;
        }
        $bytes = strlen($contents);
        if ($mime === '' || $bytes === 0 || $bytes > self::MAX_BYTES || $folder === '') {
            return null;
        }

        $durationMs = $durationMs && $durationMs > 0
            ? min($durationMs, self::MAX_DURATION_MS)
            : null;
        $path = sprintf(
            '%s/%s/%s.%s',
            trim($prefix, '/'),
            trim($folder, '/'),
            Str::uuid(),
            $this->extensionForMime($mime),
        );

        if (! Storage::disk(self::DISK)->put($path, $contents)) {
            return null;
        }

        return [
            'audio_disk' => self::DISK,
            'audio_path' => $path,
            'audio_mime' => $mime,
            'audio_bytes' => $bytes,
            'audio_duration_ms' => $durationMs,
        ];
    }

    public function exists(?string $disk, ?string $path): bool
    {
        if ($path === null || $path === '') {
            return false;
        }

        try {
            return Storage::disk($disk ?: self::DISK)->exists($path);
        } catch (\Throwable) {
            return false;
        }
    }

    public function delete(?string $disk, ?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        try {
            Storage::disk($disk ?: self::DISK)->delete($path);
        } catch (\Throwable) {
            // The row is cleared even when the file is already gone.
        }
    }

    public function response(?string $disk, ?string $path, ?string $mime, string $downloadName): ?Response
    {
        if (! $this->exists($disk, $path)) {
            return null;
        }

        return Storage::disk($disk ?: self::DISK)->response((string) $path, $downloadName, [
            'Content-Type' => $mime ?: 'application/octet-stream',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function normaliseMime(UploadedFile $file): string
    {
        $mime = strtolower(trim((string) $file->getMimeType()));
        $mime = trim(explode(';', $mime, 2)[0]);
        if (in_array($mime, self::ALLOWED_MIMES, true)) {
            return $mime;
        }

        return '';
    }

    private function extensionForMime(string $mime): string
    {
        return match (true) {
            str_contains($mime, 'mp4'), str_contains($mime, 'm4a') => 'm4a',
            str_contains($mime, 'ogg') => 'ogg',
            str_contains($mime, 'wav'), str_contains($mime, 'wave') => 'wav',
            str_contains($mime, 'mpeg'), str_contains($mime, 'mp3') => 'mp3',
            default => 'webm',
        };
    }
}
