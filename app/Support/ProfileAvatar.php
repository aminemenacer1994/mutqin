<?php

namespace App\Support;

use App\Models\User;

class ProfileAvatar
{
    public const UPLOAD_MAX_BYTES = 2_097_152;

    /** @var list<string> */
    public const UPLOAD_MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    /** @var list<string> */
    public const PRESET_KEYS = ['sage', 'clay', 'indigo', 'rose', 'sand', 'teal'];

    /** @var list<int> */
    public const DELIVERY_WIDTHS = [48, 64, 96, 128, 192, 256, 512];

    public static function initials(User $user): string
    {
        $name = trim((string) $user->name);
        $parts = preg_split('/\s+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = collect($parts)
            ->filter(fn (string $part) => (bool) preg_match('/\p{L}/u', $part))
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->take(2)
            ->implode('');

        if ($letters !== '') {
            return $letters;
        }

        $email = trim((string) $user->email);

        return $email !== '' ? mb_strtoupper(mb_substr($email, 0, 1)) : '?';
    }

    public static function hasCustomUpload(?User $user): bool
    {
        return $user !== null && filled($user->avatar_upload_path);
    }

    public static function hasPreset(?User $user): bool
    {
        return $user !== null
            && filled($user->avatar_preset_key)
            && in_array((string) $user->avatar_preset_key, self::PRESET_KEYS, true);
    }

    public static function externalUrl(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        $url = filter_var((string) $user->avatar, FILTER_VALIDATE_URL);

        return is_string($url) && $url !== '' ? $url : null;
    }

    public static function presetAssetUrl(string $key): ?string
    {
        if (! in_array($key, self::PRESET_KEYS, true)) {
            return null;
        }

        $path = public_path('img/avatars/presets/'.$key.'.svg');
        if (! is_file($path)) {
            return null;
        }

        return '/img/avatars/presets/'.$key.'.svg';
    }

    public static function displayUrl(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        if (self::hasCustomUpload($user)) {
            return self::uploadDeliveryUrl($user);
        }

        if (self::hasPreset($user)) {
            return self::presetAssetUrl((string) $user->avatar_preset_key);
        }

        return self::externalUrl($user);
    }

    public static function uploadDeliveryUrl(User $user, ?int $width = null): string
    {
        $url = route('profile.avatar.show', ['user' => $user->id], false);
        $query = [];
        $version = $user->updated_at?->getTimestamp();
        if ($version) {
            $query['v'] = (string) $version;
        }
        if ($width !== null) {
            $query['w'] = (string) self::normaliseDeliveryWidth($width);
        }
        if ($query === []) {
            return $url;
        }

        return $url.'?'.http_build_query($query);
    }

    public static function normaliseDeliveryWidth(int $width): int
    {
        $width = max(1, min(self::OUTPUT_MAX_WIDTH, $width));
        foreach (self::DELIVERY_WIDTHS as $allowed) {
            if ($width <= $allowed) {
                return $allowed;
            }
        }

        return self::OUTPUT_MAX_WIDTH;
    }

    public const OUTPUT_MAX_WIDTH = 512;

    public static function uploadSrcset(?User $user): ?string
    {
        if ($user === null || ! self::hasCustomUpload($user)) {
            return null;
        }

        $parts = [];
        foreach (self::DELIVERY_WIDTHS as $allowed) {
            $parts[] = self::uploadDeliveryUrl($user, $allowed).' '.$allowed.'w';
        }

        return implode(', ', $parts);
    }

    /**
     * @return array{
     *     initials: string,
     *     avatar_url: ?string,
     *     avatar_srcset: ?string,
     *     avatar_preset_key: ?string,
     *     has_upload: bool,
     *     kind: string
     * }
     */
    public static function payload(?User $user): array
    {
        if ($user === null) {
            return [
                'initials' => '?',
                'avatar_url' => null,
                'avatar_srcset' => null,
                'avatar_preset_key' => null,
                'has_upload' => false,
                'kind' => 'initials',
            ];
        }

        $kind = 'initials';
        if (self::hasCustomUpload($user)) {
            $kind = 'upload';
        } elseif (self::hasPreset($user)) {
            $kind = 'preset';
        } elseif (self::externalUrl($user) !== null) {
            $kind = 'external';
        }

        return [
            'initials' => self::initials($user),
            'avatar_url' => self::displayUrl($user),
            'avatar_srcset' => self::hasCustomUpload($user) ? self::uploadSrcset($user) : null,
            'avatar_preset_key' => self::hasPreset($user) ? (string) $user->avatar_preset_key : null,
            'has_upload' => self::hasCustomUpload($user),
            'kind' => $kind,
        ];
    }

    public static function mergeIntoUserArray(array $row, ?User $user): array
    {
        $avatar = self::payload($user);
        $row['avatar_url'] = $avatar['avatar_url'];
        $row['avatar_initials'] = $avatar['initials'];
        $row['avatar_kind'] = $avatar['kind'];

        return $row;
    }

    public static function photoSettingsUrl(?User $user): string
    {
        if ($user === null) {
            return route('profile.show').'#profile-photo';
        }

        if ($user->isTeacher()) {
            return route('teacher.dashboard').'?view=settings&account_section=photo';
        }

        if ($user->isAdmin()) {
            return route('profile.show').'#profile-photo';
        }

        return route('dashboard').'?tab=settings&settings_section=photo';
    }
}