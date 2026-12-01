<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

class ProfileAvatarDisk
{
    public static function name(): string
    {
        $disk = (string) config('mutqin.user_files.disk', 'local');

        return $disk !== '' ? $disk : 'local';
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(self::name());
    }

    public static function prefix(): string
    {
        $prefix = trim((string) config('mutqin.user_files.avatar_prefix', 'profile-avatars'), '/');

        return $prefix !== '' ? $prefix : 'profile-avatars';
    }

    public static function pathForUser(int $userId, string $filename): string
    {
        return trim(self::prefix().'/'.$userId.'/'.$filename, '/');
    }
}