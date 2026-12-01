<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Profile\ProfileAvatarAccessAuthorizer;
use App\Services\Profile\ProfileAvatarService;
use App\Support\ProfileAvatar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class ProfileAvatarController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $this->resolveManagedUser($request);

        return response()->json([
            'avatar' => ProfileAvatar::payload($user),
            'presets' => app(ProfileAvatarService::class)->presetCatalog(),
            'can_manage_children' => $request->user()->isParent(),
        ]);
    }

    public function store(Request $request, ProfileAvatarService $avatars): JsonResponse
    {
        $user = $this->resolveManagedUser($request);

        $validated = $request->validate([
            'avatar' => ['required', 'file', 'max:2048'],
            'crop_x' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'crop_y' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'crop_size' => ['nullable', 'numeric', 'min:0.1', 'max:1'],
        ]);

        $payload = $avatars->upload(
            $user,
            $validated['avatar'],
            [
                'crop_x' => $validated['crop_x'] ?? null,
                'crop_y' => $validated['crop_y'] ?? null,
                'crop_size' => $validated['crop_size'] ?? null,
            ],
        );

        return response()->json(['avatar' => $payload]);
    }

    public function storePreset(Request $request, ProfileAvatarService $avatars): JsonResponse
    {
        $user = $this->resolveManagedUser($request);

        $validated = $request->validate([
            'preset_key' => ['required', 'string', Rule::in(ProfileAvatar::PRESET_KEYS)],
        ]);

        return response()->json([
            'avatar' => $avatars->setPreset($user, (string) $validated['preset_key']),
        ]);
    }

    public function destroy(Request $request, ProfileAvatarService $avatars): JsonResponse
    {
        $user = $this->resolveManagedUser($request);
        $clearExternal = $request->boolean('clear_external');

        return response()->json([
            'avatar' => $avatars->remove($user, $clearExternal),
        ]);
    }

    private function resolveManagedUser(Request $request): User
    {
        $actor = $request->user();
        $managedId = $request->integer('managed_user_id');
        if ($managedId <= 0 || $managedId === (int) $actor->id) {
            return $actor;
        }

        $subject = User::query()->findOrFail($managedId);
        $authorizer = app(ProfileAvatarAccessAuthorizer::class);
        abort_unless($authorizer->canManage($actor, $subject), Response::HTTP_FORBIDDEN);

        return $subject;
    }
}