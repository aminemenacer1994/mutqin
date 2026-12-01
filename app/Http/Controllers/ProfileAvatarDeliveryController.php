<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Profile\ProfileAvatarAccessAuthorizer;
use App\Services\Profile\ProfileAvatarService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProfileAvatarDeliveryController extends Controller
{
    public function show(Request $request, User $user, ProfileAvatarService $avatars, ProfileAvatarAccessAuthorizer $access): Response
    {
        $viewer = $request->user();
        abort_unless($access->canView($viewer, $user), Response::HTTP_FORBIDDEN);

        $body = $avatars->streamBody($user);
        abort_if($body === null || $body === '', Response::HTTP_NOT_FOUND);

        return response($body, Response::HTTP_OK, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}