<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\TeacherBeta;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TeacherBetaController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user !== null && $user->can('access-admin'), 403);
        abort_unless(TeacherBeta::enforced() && TeacherBeta::isBetaAdministrator($user), 404);

        return response()
            ->view('admin.teacher-beta.index', [
                'betaAuth' => [
                    'check' => true,
                    'id' => (int) $user->id,
                    'email' => $user->email,
                    'name' => $user->name,
                    'locale' => $user->locale ?? 'en',
                    'csrf_token' => csrf_token(),
                    'api_url' => url('/api/admin/teacher-beta'),
                    'dashboard_url' => route('admin.dashboard'),
                    'feedback_url' => route('admin.feedback.index'),
                ],
            ])
            ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate');
    }
}