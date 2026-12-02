<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Profile\ProfileAvatarAccessAuthorizer;
use App\Services\Profile\ProfileAvatarService;
use App\Support\ProfileAvatar;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProfileAvatarDeliveryController extends Controller
{
    public function show(Request $request, User $user, ProfileAvatarService $avatars, ProfileAvatarAccessAuthorizer $access): Response
    {
        $viewer = $request->user();
        abort_unless($access->canView($viewer, $user), Response::HTTP_FORBIDDEN);

        $width = null;
        $rawWidth = $request->query('w');
        if (is_numeric($rawWidth)) {
            $width = ProfileAvatar::normaliseDeliveryWidth((int) $rawWidth);
        }

        $body = $width !== null
            ? $avatars->streamBodySized($user, $width)
            : $avatars->streamBody($user);
        abort_if($body === null || $body === '', Response::HTTP_NOT_FOUND);

        $headers = [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($width !== null) {
            $headers['Vary'] = 'Cookie';
        }

        return response($body, Response::HTTP_OK, $headers);
    }
}