<?php

namespace App\Services\TeacherBeta;

use App\Models\GroupMembership;
use App\Models\User;
use App\Support\Demo\OrganisationNetworkCatalog;
use App\Support\Demo\PlatformDemoCatalog;
use App\Support\Demo\TeacherDemoCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Read-only registered-teacher fallback: invitation records were removed in December 2026. */
final class BetaTeacherDirectory
{
    public function listing(array $input): array
    {
        $base = $this->teachers();
        $metrics = DB::query()->fromSub(clone $base, 'teachers')->selectRaw(
            'COUNT(*) AS registered, COALESCE(SUM(CASE WHEN student_count > 0 THEN 1 ELSE 0 END), 0) AS added_students, COALESCE(SUM(CASE WHEN homework_count > 0 THEN 1 ELSE 0 END), 0) AS assigned_homework'
        )->first();
        $query = DB::query()->fromSub($base, 'teachers');
        $search = trim($input['search'] ?? '');
        if ($search !== '') {
            // Escape LIKE metacharacters with an explicit, cross-database escape character.
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';
            $query->where(fn ($q) => $q->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$pattern]));
        }
        match ($input['filter'] ?? 'all') {
            'unregistered' => $query->whereRaw('1 = 0'),
            'no_students' => $query->where('student_count', 0),
            'no_homework' => $query->where('student_count', '>', 0)->where('homework_count', 0),
            'homework' => $query->where('homework_count', '>', 0),
            default => null,
        };
        $sort = $input['sort'] ?? 'registered_at';
        $direction = $input['direction'] ?? 'desc';
        $rows = $query->orderByRaw($sort.' IS NULL ASC')->orderBy($sort, $direction)
            ->orderBy('id')->paginate(20, ['*'], 'page', $input['page'] ?? 1);

        return [
            'roster_available' => false,
            'limitation' => 'Registered teachers only. The beta invitation roster is not available in this app; unregistered invitees and the invited total cannot be shown. These accounts are not a verified invitation cohort.',
            'timezone' => config('app.timezone', 'UTC'),
            'metrics' => ['invited' => null, 'registered' => (int) $metrics->registered,
                'added_students' => (int) $metrics->added_students, 'assigned_homework' => (int) $metrics->assigned_homework],
            'data' => collect($rows->items())->map(function ($row) {
                foreach (['registered_at', 'last_login_at', 'last_active_at'] as $field) {
                    $row->$field = $row->$field === null ? null : Carbon::parse($row->$field, 'UTC')->toIso8601String();
                }
                $row->student_count = (int) $row->student_count;
                $row->homework_count = (int) $row->homework_count;
                $row->registered = true;

                return $row;
            }),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(),
                'total' => $rows->total(), 'from' => $rows->firstItem(), 'to' => $rows->lastItem()],
        ];
    }

    private function teachers(): Builder
    {
        // Match StudentAccessAuthorizer: approved shared group, same organisation,
        // current consent given by the student; count each student once across groups.
        $students = DB::table('group_memberships as tm')
            ->join('learning_groups as g', 'g.id', '=', 'tm.learning_group_id')
            ->join('group_memberships as sm', 'sm.learning_group_id', '=', 'g.id')
            ->join('users as s', 's.id', '=', 'sm.user_id')
            ->whereColumn('tm.user_id', 'users.id')->whereColumn('g.organisation_id', 'users.organisation_id')
            ->where('tm.membership_role', 'teacher')->where('tm.status', 'approved')
            ->where('sm.membership_role', 'student')->where('sm.status', 'approved')
            ->where('sm.analytics_consent_status', 'granted')
            ->where('sm.analytics_consent_version', GroupMembership::ANALYTICS_CONSENT_VERSION)
            ->whereColumn('sm.analytics_consent_user_id', 'sm.user_id')
            ->whereColumn('s.id', '!=', 'users.id')->whereNull('s.deleted_at');
        $this->realIdentity($students, 's');
        $students->where(function ($q) {
            $q->where('s.account_role', 'student')->orWhereExists(fn ($r) => $r->selectRaw('1')->from('user_account_roles as sr')->whereColumn('sr.user_id', 's.id')->where('sr.role', 'student'));
            foreach ((array) config('mutqin.teacher_anchor_student_emails', []) as $email) {
                $q->orWhereRaw('LOWER(TRIM(s.email)) = ?', [strtolower(trim($email))]);
            }
        })->selectRaw('COUNT(DISTINCT s.id)');

        // A persisted assignment with a real recipient is published homework.
        // Planning drafts live elsewhere; assignments/recipients are hard-deleted.
        $homework = DB::table('teacher_assignments as a')->whereColumn('a.teacher_id', 'users.id')
            ->where(fn ($q) => $q->whereNull('a.feedback')->orWhere('a.feedback', 'not like', 'Mutqin demo sample%'))
            ->whereExists(function ($q) {
                $q->selectRaw('1')->from('teacher_assignment_recipients as r')->join('users as recipient', 'recipient.id', '=', 'r.student_id')
                    ->whereColumn('r.teacher_assignment_id', 'a.id')->where('r.status', '!=', 'cancelled')->whereNull('recipient.deleted_at');
                $this->realIdentity($q, 'recipient');
            })->selectRaw('COUNT(*)');
        $teachers = User::query()->select(['users.id', 'users.name', 'users.email', 'users.created_at as registered_at', 'users.last_login_at', 'users.last_active_at'])
            ->where(fn ($q) => $q->where('account_role', 'teacher')->orWhereHas('accountRoles', fn ($r) => $r->where('role', 'teacher')))
            ->selectSub($students, 'student_count')->selectSub($homework, 'homework_count')->toBase();
        $this->realIdentity($teachers, 'users');

        return $teachers;
    }

    private function realIdentity(Builder $query, string $alias): void
    {
        $query->whereRaw('LOWER('.$alias.'.email) NOT LIKE ?', ['%'.TeacherBetaEventRecorder::DEMO_STUDENT_EMAIL_SUFFIX]);
        foreach ([TeacherDemoCatalog::MARKER, OrganisationNetworkCatalog::MARKER, PlatformDemoCatalog::MARKER_PREFIX] as $marker) {
            // SUBSTR avoids treating underscores in fixture markers as SQL wildcards.
            $query->where(fn ($q) => $q->whereNull($alias.'.stripe_customer_id')
                ->orWhereRaw('SUBSTR(LOWER(TRIM('.$alias.'.stripe_customer_id)), 1, ?) != ?', [strlen($marker), strtolower($marker)]));
        }
    }
}
