<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\TeacherBetaInvitationService;
use App\Support\TeacherBeta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class TeacherBetaInviteController extends Controller
{
    public function show(Request $request, string $token, TeacherBetaInvitationService $invitations): View|RedirectResponse
    {
        abort_unless(TeacherBeta::enforced($request), 404);

        try {
            $invite = $invitations->resolveInviteToken($token);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            abort(404);
        }

        return view('auth.teacher-beta-invite', [
            'token' => $token,
            'email' => $invite['email'],
            'name' => $invite['name'],
            'account' => $request->boolean('account'),
        ]);
    }

    public function store(Request $request, string $token, TeacherBetaInvitationService $invitations): RedirectResponse
    {
        abort_unless(TeacherBeta::enforced($request), 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', Password::defaults()],
            'terms' => ['accepted'],
        ]);

        $user = $invitations->claimInviteToken($token, (string) $validated['password'], (string) $validated['name']);

        auth()->login($user);
        $invitations->markAccepted($user);

        return redirect()->to(\App\Support\AuthRedirect::to($user));
    }
}