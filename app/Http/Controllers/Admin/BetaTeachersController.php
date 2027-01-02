<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\TeacherBeta\BetaTeacherDirectory;
use App\Support\TeacherBeta;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class BetaTeachersController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->can('access-admin'), 403);
        if (! app()->environment('local', 'testing') && ! TeacherBeta::enforced($request)) {
            return redirect()->away('https://'.TeacherBeta::host().'/admin/beta-teachers');
        }

        return response()->view('admin.beta-teachers', ['directoryAuth' => [
            'api_url' => route('admin.beta-teachers.data'), 'locale' => app()->getLocale(),
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function data(Request $request, BetaTeacherDirectory $directory)
    {
        abort_unless($request->user()?->can('access-admin'), 403);
        abort_unless(app()->environment('local', 'testing') || TeacherBeta::enforced($request), 404);
        $input = $request->validate([
            'search' => ['nullable', 'string', 'max:200'],
            'filter' => ['sometimes', Rule::in(['all', 'unregistered', 'no_students', 'no_homework', 'homework'])],
            'sort' => ['sometimes', Rule::in(['registered_at', 'last_login_at', 'last_active_at'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
        ]);

        return response()->json($directory->listing($input))->header('Cache-Control', 'private, no-store');
    }
}
