<?php

namespace Tests\Unit;

use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Support\PerformanceCategoryResolver;
use PHPUnit\Framework\TestCase;

class PerformanceCategoryResolverTest extends TestCase
{
    public function test_maps_homework_tracks_to_report_buckets(): void
    {
        $this->assertSame('sabaq', PerformanceCategoryResolver::forReport('hifz', 'sabaq'));
        $this->assertSame('sabaq', PerformanceCategoryResolver::forReport('hifz', null));
        $this->assertSame('sabaq', PerformanceCategoryResolver::forReport('revision', 'sabaq'));
        $this->assertSame('sabqi', PerformanceCategoryResolver::forReport('revision', null));
        $this->assertSame('manzil', PerformanceCategoryResolver::forReport('examination', 'manzil'));
        $this->assertSame('nazra', PerformanceCategoryResolver::forReport('nazra', 'sabaq'));
        $this->assertSame('tajweed', PerformanceCategoryResolver::forReport('tajweed', null));
    }

    public function test_resolves_recipient_assignment(): void
    {
        $assignment = new TeacherAssignment;
        $assignment->forceFill([
            'activity' => 'hifz',
            'hifz_category' => null,
        ]);
        $recipient = new TeacherAssignmentRecipient;
        $recipient->setRelation('assignment', $assignment);

        $this->assertSame('sabaq', PerformanceCategoryResolver::forRecipient($recipient));
    }
}