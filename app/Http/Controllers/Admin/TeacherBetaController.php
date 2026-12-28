<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\TeacherBeta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TeacherBetaController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $user->can('access-admin'), 403);
        abort_unless(TeacherBeta::canViewAdminAnalytics($user), 404);

        if (! TeacherBeta::enforced()
            && ! app()->environment('local', 'testing')
            && ! TeacherBeta::shouldProxyAdminAnalytics()
        ) {
            $host = TeacherBeta::host();
            abort_unless($host !== '', 404);

            return redirect()->away('https://'.$host.'/admin/teacher-beta');
        }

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
                    'page_url' => route('admin.teacher-beta.index'),
                    'dashboard_url' => route('admin.dashboard'),
                    'growth_url' => route('admin.growth'),
                ],
            ])
            ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate');
    }
}
