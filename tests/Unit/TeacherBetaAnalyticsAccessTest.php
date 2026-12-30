<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\TeacherBeta;
use Tests\TestCase;

class TeacherBetaAnalyticsAccessTest extends TestCase
{
    public function test_only_primary_operator_may_view_admin_analytics(): void
    {
        $owner = User::factory()->make([
            'email' => 'menacer72@gmail.com',
            'email_verified_at' => now(),
        ]);
        $otherAdmin = User::factory()->make([
            'email' => 'ops@example.com',
            'email_verified_at' => now(),
            'is_admin' => true,
        ]);
        $unverifiedOwner = User::factory()->make([
            'email' => 'menacer72@gmail.com',
            'email_verified_at' => null,
        ]);

        $this->assertTrue(TeacherBeta::canViewAdminAnalytics($owner));
        $this->assertFalse(TeacherBeta::canViewAdminAnalytics($otherAdmin));
        $this->assertFalse(TeacherBeta::canViewAdminAnalytics($unverifiedOwner));
        $this->assertFalse(TeacherBeta::canViewAdminAnalytics(null));
    }
}