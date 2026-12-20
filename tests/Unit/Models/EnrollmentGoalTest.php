<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\EnrollmentGoal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentGoalTest extends TestCase
{
    use RefreshDatabase;

    public function test_is_achieved_reflects_achieved_at(): void
    {
        $this->assertFalse(EnrollmentGoal::factory()->create()->isAchieved());
        $this->assertTrue(EnrollmentGoal::factory()->achieved()->create()->isAchieved());
    }

    public function test_belongs_to_enrollment(): void
    {
        $goal = EnrollmentGoal::factory()->create();

        $this->assertSame($goal->enrollment_id, $goal->enrollment->id);
        $this->assertTrue($goal->enrollment->goals->contains($goal));
    }
}
