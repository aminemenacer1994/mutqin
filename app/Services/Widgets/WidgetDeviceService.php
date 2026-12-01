<?php

namespace App\Services\Widgets;

use App\Models\User;
use App\Models\WidgetDevice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class WidgetDeviceService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function listActive(User $user): array
    {
        return WidgetDevice::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (WidgetDevice $device) => $this->presentDevice($device, includeTokenHint: false))
            ->all();
    }

    /**
     * @return array{device: array<string, mixed>, plain_text_token: string}
     */
    public function register(User $user, string $deviceUuid, string $platform, ?string $label = null): array
    {
        $platform = strtolower(trim($platform));
        $allowed = config('widgets.platforms', []);
        if (! in_array($platform, $allowed, true)) {
            throw ValidationException::withMessages([
                'platform' => ['Unsupported widget platform.'],
            ]);
        }

        if (! Str::isUuid($deviceUuid)) {
            throw ValidationException::withMessages([
                'device_uuid' => ['A valid device UUID is required.'],
            ]);
        }

        $activeCount = WidgetDevice::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->count();

        $max = (int) config('widgets.max_devices_per_user', 8);
        $existing = WidgetDevice::query()
            ->where('user_id', $user->id)
            ->where('device_uuid', $deviceUuid)
            ->first();

        if (! $existing && $activeCount >= $max) {
            throw ValidationException::withMessages([
                'device_uuid' => ['Maximum number of widget devices reached. Revoke an old device first.'],
            ]);
        }

        $ability = (string) config('widgets.abilities.read', 'widget:read');
        $tokenName = (string) config('widgets.sanctum_token_name', 'widget-device');
        $expiryDays = (int) config('widgets.device_token_expiry_days', 180);
        $expiresAt = now()->addDays($expiryDays);

        return DB::transaction(function () use ($user, $deviceUuid, $platform, $label, $existing, $ability, $tokenName, $expiresAt) {
            if ($existing) {
                $this->revokeRecord($existing);
            }

            $issued = $user->createToken($tokenName, [$ability], $expiresAt);
            /** @var PersonalAccessToken $accessToken */
            $accessToken = $issued->accessToken;

            $device = WidgetDevice::query()->create([
                'user_id' => $user->id,
                'device_uuid' => $deviceUuid,
                'platform' => $platform,
                'label' => $label !== null && trim($label) !== '' ? trim($label) : null,
                'personal_access_token_id' => $accessToken->id,
                'last_seen_at' => now(),
            ]);

            return [
                'device' => $this->presentDevice($device, includeTokenHint: true),
                'plain_text_token' => $issued->plainTextToken,
            ];
        });
    }

    public function revoke(User $user, string $deviceUuid): void
    {
        $device = WidgetDevice::query()
            ->where('user_id', $user->id)
            ->where('device_uuid', $deviceUuid)
            ->firstOrFail();

        $this->revokeRecord($device);
    }

    public function touchFromToken(PersonalAccessToken $token): void
    {
        WidgetDevice::query()
            ->where('personal_access_token_id', $token->id)
            ->whereNull('revoked_at')
            ->update(['last_seen_at' => now()]);
    }

    public function revokeAllForUser(User $user): int
    {
        $devices = WidgetDevice::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->get();

        foreach ($devices as $device) {
            $this->revokeRecord($device);
        }

        return $devices->count();
    }

    private function revokeRecord(WidgetDevice $device): void
    {
        if ($device->revoked_at !== null) {
            return;
        }

        DB::transaction(function () use ($device) {
            if ($device->personal_access_token_id) {
                PersonalAccessToken::query()->whereKey($device->personal_access_token_id)->delete();
            }

            $device->forceFill([
                'revoked_at' => now(),
                'personal_access_token_id' => null,
            ])->save();
        });
    }

  /**
     * @return array<string, mixed>
     */
    private function presentDevice(WidgetDevice $device, bool $includeTokenHint): array
    {
        return [
            'device_uuid' => $device->device_uuid,
            'platform' => $device->platform,
            'label' => $device->label,
            'registered_at' => $device->created_at?->toIso8601String(),
            'last_seen_at' => $device->last_seen_at?->toIso8601String(),
            'revoked' => $device->revoked_at !== null,
            'token_expires_hint' => $includeTokenHint
                ? now()->addDays((int) config('widgets.device_token_expiry_days', 180))->toIso8601String()
                : null,
        ];
    }
}