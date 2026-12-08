<?php

namespace Database\Seeders;

use App\Enums\AccountRole;
use App\Enums\UserSessionStatus;
use App\Models\AiReciteAttempt;
use App\Models\MemorisationAssessment;
use App\Models\MemorisationProgress;
use App\Models\MemorisationWeakSpot;
use App\Models\User;
use App\Models\UserSession;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

/**
 * Local preview history so an empty individual account shows the live layout.
 * It never runs outside local, and it leaves accounts that already have practice alone.
 */
class IndividualShowcaseSeeder extends Seeder
{
    private const MARK = 'individual-preview';

    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $users = User::query()
            ->where('account_role', AccountRole::Individual->value)
            ->get();

        foreach ($users as $user) {
            $this->seed($user);
        }

        Cache::flush();
    }

    private function seed(User $user): void
    {
        $hasRealPractice = UserSession::query()
            ->where('user_id', $user->id)
            ->where(function ($query) {
                $query->whereNull('metadata->showcase')
                    ->orWhere('metadata->showcase', '!=', self::MARK);
            })
            ->exists()
            || MemorisationProgress::query()
                ->where('user_id', $user->id)
                ->where(function ($query) {
                    $query->whereNull('metadata->showcase')
                        ->orWhere('metadata->showcase', '!=', self::MARK);
                })
                ->exists();

        if ($hasRealPractice) {
            return;
        }

        $this->clearPreview($user);

        $this->progress($user, 1, range(1, 5), now()->subDay());
        $this->progress($user, 112, range(1, 4), now()->subDays(6));
        $this->progress($user, 114, range(1, 3), now()->subDays(11));

        $this->session($user, 1, 1, 5, 'beginner', UserSessionStatus::Completed, now()->subDay(), 18 * 60);
        $this->session($user, 1, 1, 5, 'revision', UserSessionStatus::Completed, now()->subDays(4), 11 * 60);
        $this->session($user, 112, 1, 4, 'beginner', UserSessionStatus::Completed, now()->subDays(6), 14 * 60);
        $this->session($user, 112, 1, 4, 'revision', UserSessionStatus::Completed, now()->subDays(14), 8 * 60);
        $this->session($user, 114, 1, 3, 'beginner', UserSessionStatus::Completed, now()->subDays(11), 9 * 60);
        $this->session($user, 1, 6, 7, 'beginner', UserSessionStatus::Active, now()->subHours(3), 6 * 60);

        $this->check($user, 1, 1, 5, 74, 'mixed', now()->subDays(9), 1);
        $this->check($user, 1, 1, 5, 83, 'strong', now()->subDay(), 2);
        $this->check($user, 112, 1, 4, 91, 'strong', now()->subDays(2), 3);

        MemorisationWeakSpot::query()->updateOrCreate(
            ['user_id' => $user->id, 'spot_key' => '1:1:2'],
            [
                'spot_type' => MemorisationWeakSpot::TYPE_WORD,
                'surah_number' => 1,
                'ayah_number' => 1,
                'word_index' => 2,
                'verse_key' => '1:1',
                'severity' => 'moderate',
                'status' => MemorisationWeakSpot::STATUS_ACTIVE,
                'trend' => 'stable',
                'affected_attempt_count' => 2,
                'first_identified_at' => now()->subDays(9),
                'last_identified_at' => now()->subDay(),
                'metadata' => ['showcase' => self::MARK, 'word' => 'الرحمن'],
            ],
        );
    }

    /**
     * @param  list<int>  $ayahs
     */
    private function progress(User $user, int $surah, array $ayahs, $at): void
    {
        foreach ($ayahs as $ayah) {
            $row = MemorisationProgress::query()->updateOrCreate(
                [
                    'user_id' => $user->id,
                    'surah_number' => $surah,
                    'ayah_number' => $ayah,
                ],
                [
                    'status' => 'memorised',
                    'mastery_level' => 2,
                    'repetitions' => 4,
                    'completed_at' => $at,
                    'metadata' => ['showcase' => self::MARK],
                ],
            );
            $row->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
        }
    }

    private function session(User $user, int $surah, int $from, int $to, string $mode, UserSessionStatus $status, $at, int $seconds): void
    {
        $row = UserSession::query()->create([
            'user_id' => $user->id,
            'surah_number' => $surah,
            'ayah_number' => $from,
            'memorisation_mode' => $mode,
            'status' => $status,
            'is_onboarding_example' => false,
            'session_duration_seconds' => $status === UserSessionStatus::Completed ? $seconds : 0,
            'started_at' => $at->copy()->subMinutes(20),
            'ended_at' => $status === UserSessionStatus::Completed ? $at : null,
            'last_activity_at' => $at,
            'metadata' => [
                'showcase' => self::MARK,
                'config' => [
                    'chapterId' => $surah,
                    'rangeStart' => $from,
                    'rangeEnd' => $to,
                    'sessionGoal' => $mode === 'revision' ? 'revise' : 'memorise',
                ],
            ],
        ]);
        $row->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
    }

    private function clearPreview(User $user): void
    {
        $previewAttemptIds = AiReciteAttempt::query()
            ->where('user_id', $user->id)
            ->where('plan_snapshot->showcase', self::MARK)
            ->pluck('memorisation_assessment_id');

        AiReciteAttempt::query()->where('user_id', $user->id)->where('plan_snapshot->showcase', self::MARK)->delete();
        MemorisationAssessment::query()->where('user_id', $user->id)->whereIn('id', $previewAttemptIds)->delete();
        MemorisationAssessment::query()
            ->where('user_id', $user->id)
            ->where('model_version', 'words-v1')
            ->where('assessment_type', MemorisationAssessment::TYPE_DASHBOARD_AI_RECITE)
            ->whereNotIn('id', AiReciteAttempt::query()->where('user_id', $user->id)->whereNotNull('memorisation_assessment_id')->pluck('memorisation_assessment_id'))
            ->delete();
        MemorisationWeakSpot::query()->where('user_id', $user->id)->where('metadata->showcase', self::MARK)->delete();
        UserSession::query()->where('user_id', $user->id)->where('metadata->showcase', self::MARK)->delete();
        MemorisationProgress::query()->where('user_id', $user->id)->where('metadata->showcase', self::MARK)->delete();
    }

    private function check(User $user, int $surah, int $from, int $to, int $accuracy, string $band, $at, int $number): void
    {
        $assessment = MemorisationAssessment::query()->create([
            'user_id' => $user->id,
            'surah_number' => $surah,
            'start_ayah' => $from,
            'end_ayah' => $to,
            'status' => MemorisationAssessment::STATUS_COMPLETED,
            'overall_accuracy' => $accuracy,
            'model_version' => 'words-v1',
            'algorithm_version' => 'words-v1',
            'assessment_type' => MemorisationAssessment::TYPE_DASHBOARD_AI_RECITE,
        ]);
        $assessment->forceFill(['created_at' => $at, 'updated_at' => $at])->save();

        $attempt = AiReciteAttempt::query()->create([
            'user_id' => $user->id,
            'memorisation_assessment_id' => $assessment->id,
            'attempt_number' => $number,
            'accuracy_percent' => $accuracy,
            'band' => $band,
            'duration_ms' => 42000,
            'ayah_range' => ['surah' => $surah, 'from' => $from, 'to' => $to],
            'plan_snapshot' => ['showcase' => self::MARK],
            'word_statuses' => [
                ['text' => 'بِسْمِ', 'status' => 'matched'],
                ['text' => 'اللَّهِ', 'status' => 'matched'],
                ['text' => 'الرَّحْمَٰنِ', 'status' => $accuracy < 80 ? 'uncertain' : 'matched'],
            ],
        ]);
        $attempt->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
    }
}
