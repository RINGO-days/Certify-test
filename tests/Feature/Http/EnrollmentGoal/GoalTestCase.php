<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 個人目標 HTTP テスト共通の下ごしらえ(本人 / 担当コーチ / 担当外コーチ / admin / 他受講生)。
 */
abstract class GoalTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $student;

    protected User $otherStudent;

    protected User $assignedCoach;

    protected User $otherCoach;

    protected User $admin;

    protected Enrollment $enrollment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->student()->inProgress()->create();
        $this->otherStudent = User::factory()->student()->inProgress()->create();
        $this->assignedCoach = User::factory()->coach()->create();
        $this->otherCoach = User::factory()->coach()->create();
        $this->admin = User::factory()->admin()->create();

        $certification = Certification::factory()->published()->create();
        CertificationCoachAssignment::create([
            'id' => (string) Str::ulid(),
            'certification_id' => $certification->id,
            'user_id' => $this->assignedCoach->id,
            'assigned_by_user_id' => $this->admin->id,
            'assigned_at' => now(),
        ]);

        $this->enrollment = Enrollment::factory()->for($this->student)->for($certification)->create();
    }
}
