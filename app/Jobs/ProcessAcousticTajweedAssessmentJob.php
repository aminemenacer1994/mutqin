<?php

namespace App\Jobs;

use App\Models\MemorisationAssessment;
use App\Services\TajweedAcoustic\AcousticTajweedAssessmentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ProcessAcousticTajweedAssessmentJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public readonly int $memorisationAssessmentId) {}

    public function handle(AcousticTajweedAssessmentService $service): void
    {
        $assessment = MemorisationAssessment::query()->find($this->memorisationAssessmentId);
        if ($assessment === null || (int) $assessment->user_id < 1) {
            return;
        }

        $service->process($this->memorisationAssessmentId);
    }
}
