<?php

namespace App\Services\TeacherBeta;

use App\Models\User;
use App\Support\PreviewSandbox;
use App\Support\TeacherBeta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TeacherActivity
{
    public function eligible(Request $request): bool
    {
        $user = $request->user();
        if (! $user instanceof User || ! $request->hasSession() || $user->trashed()
            || ! $user->isTeacher() || $user->hasPersistedAdminRole() || $user->isAdmin()
            || ! TeacherBeta::countsAsProgramTeacher($user)) {
            return false;
        }
        // Preview switching is the app's current impersonation mechanism. Also
        // reject conventional impersonation markers should an admin package use them.
        foreach ([PreviewSandbox::SESSION_ID_KEY, PreviewSandbox::OWNER_USER_ID_KEY, 'impersonated_by', 'impersonator_id', 'impersonating'] as $key) {
            if ($request->session()->has($key)) {
                return false;
            }
        }

        return true;
    }

    public function record(User $teacher): void
    {
        try {
            $at = now('UTC');
            // Atomic compare-and-update: one write per five minutes even across tabs
            // and workers. Query builder deliberately skips updated_at and observers.
            DB::table('users')->where('id', $teacher->id)->whereNull('deleted_at')
                ->where(fn ($q) => $q->whereNull('last_active_at')->orWhere('last_active_at', '<=', $at->copy()->subMinutes(5)))
                ->update(['last_active_at' => $at]);
        } catch (\Throwable) {
            // Best-effort engagement must never interrupt teaching or emit audit noise.
        }
    }
}
