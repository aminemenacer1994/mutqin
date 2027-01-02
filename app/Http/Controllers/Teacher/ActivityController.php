<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Services\TeacherBeta\TeacherActivity;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ActivityController extends Controller
{
    public function __invoke(Request $request, TeacherActivity $activity)
    {
        abort_unless($activity->eligible($request), 403);
        abort_if(array_diff(array_keys($request->except('_token')), ['event']) !== [], 422, 'Only an activity event is accepted.');
        $request->validate([
            'event' => ['required', Rule::in(['navigation', 'interaction'])],
        ]);
        $activity->record($request->user());

        return response()->noContent()->header('Cache-Control', 'private, no-store');
    }
}
