<?php

namespace Tests\Unit;

use App\Models\AiReciteAttempt;
use App\Support\ScoredAttemptIdentity;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ScoredAttemptIdentityTest extends TestCase
{
    #[Test]
    public function distinct_assessments_in_one_session_stay_distinct(): void
    {
        $first = new AiReciteAttempt;
        $first->forceFill([
            'id' => 10,
            'user_session_id' => 4,
            'memorisation_assessment_id' => 80,
            'attempt_number' => 1,
            'accuracy_percent' => 91,
            'band' => 'strong',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 3],
        ]);
        $repeat = new AiReciteAttempt;
        $repeat->forceFill([
            'id' => 11,
            'user_session_id' => 4,
            'memorisation_assessment_id' => 81,
            'attempt_number' => 1,
            'accuracy_percent' => 91,
            'band' => 'strong',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 3],
        ]);
        $same = new AiReciteAttempt;
        $same->forceFill([
            'id' => 12,
            'user_session_id' => 9,
            'memorisation_assessment_id' => 80,
            'attempt_number' => 2,
            'accuracy_percent' => 40,
            'band' => 'weak',
            'ayah_range' => ['surah' => 2, 'from' => 1, 'to' => 1],
        ]);

        $this->assertNotSame(ScoredAttemptIdentity::key($first), ScoredAttemptIdentity::key($repeat));
        $this->assertSame(ScoredAttemptIdentity::key($first), ScoredAttemptIdentity::key($same));
        $this->assertSame('assessment:80', ScoredAttemptIdentity::key($first));
    }
}
