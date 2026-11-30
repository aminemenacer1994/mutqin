<?php

namespace Tests\Unit;

use App\Services\Teacher\ClassLearningPerformanceService;
use PHPUnit\Framework\TestCase;

class ClassLearningPerformanceServiceTest extends TestCase
{
    public function test_distinguishes_insufficient_evidence_from_needs_support(): void
    {
        $service = new ClassLearningPerformanceService;

        $insufficient = $service->learningStatus(
            ['ai_attempts' => 0, 'active_7' => false, 'needs_attention' => false],
            ['type' => 'insufficient_data', 'reason' => 'No scored recitation evidence is available yet.', 'advisory' => true],
        );
        $this->assertSame(ClassLearningPerformanceService::STATUS_INSUFFICIENT_EVIDENCE, $insufficient['key']);

        $support = $service->learningStatus(
            ['revision_overdue' => 2, 'needs_attention' => true],
            ['type' => 'needs_help', 'reason' => '2 scheduled reviews overdue.', 'advisory' => true],
        );
        $this->assertSame(ClassLearningPerformanceService::STATUS_REQUIRES_SUPPORT, $support['key']);
    }

    public function test_summarizes_class_counts(): void
    {
        $service = new ClassLearningPerformanceService;

        $metrics = [
            1 => [
                'recommendation' => ['type' => 'ready_next', 'reason' => 'Ready', 'advisory' => true],
                'active_7' => true,
                'needs_attention' => false,
            ],
            2 => [
                'recommendation' => ['type' => 'insufficient_data', 'reason' => 'Waiting', 'advisory' => true],
                'active_7' => false,
                'needs_attention' => false,
            ],
        ];

        $summary = $service->summarize($metrics);

        $this->assertSame(2, $summary['total']);
        $this->assertSame(1, $summary[ClassLearningPerformanceService::STATUS_ON_TRACK]);
        $this->assertSame(1, $summary[ClassLearningPerformanceService::STATUS_INSUFFICIENT_EVIDENCE]);
    }
}