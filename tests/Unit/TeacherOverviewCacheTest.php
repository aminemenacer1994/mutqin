<?php

namespace Tests\Unit;

use App\Support\TeacherOverviewCache;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TeacherOverviewCacheTest extends TestCase
{
    #[Test]
    public function forget_clears_current_overview_versions(): void
    {
        $teacherId = 42;
        foreach ([7, 30, 90] as $days) {
            Cache::put(sprintf('teacher.overview.v9.%d.%d', $teacherId, $days), ['cached' => true], 60);
            Cache::put(sprintf('teacher.overview.v10.%d.%d', $teacherId, $days), ['cached' => true], 60);
            Cache::put(sprintf('teacher.overview.v11.%d.%d', $teacherId, $days), ['cached' => true], 60);
        }

        TeacherOverviewCache::forget($teacherId);

        foreach ([7, 30, 90] as $days) {
            $this->assertNull(Cache::get(sprintf('teacher.overview.v9.%d.%d', $teacherId, $days)));
            $this->assertNull(Cache::get(sprintf('teacher.overview.v10.%d.%d', $teacherId, $days)));
            $this->assertNull(Cache::get(sprintf('teacher.overview.v11.%d.%d', $teacherId, $days)));
        }
    }
}