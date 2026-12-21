<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentNote;

use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 受講生メモ HTTP テスト共通の下ごしらえ(本人 / 担当コーチ 2 名 / 担当外コーチ / admin / 他受講生)。
 */
abstract class NoteTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $student;

    protected User $otherStudent;

    protected User $assignedCoach;

    protected User $colleagueCoach;

    protected User $otherCoach;

    protected User $admin;

    protected Enrollment $enrollment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->student()->inProgress()->create();
        $this->otherStudent = User::factory()->student()->inProgress()->create();
        $this->assignedCoach = User::factory()->coach()->create(['name' => '担当コーチ太郎']);
        $this->colleagueCoach = User::factory()->coach()->create(['name' => '同僚コーチ花子']);
        $this->otherCoach = User::factory()->coach()->create();
        $this->admin = User::factory()->admin()->create();

        $certification = Certification::factory()->published()->create();
        foreach ([$this->assignedCoach, $this->colleagueCoach] as $coach) {
            CertificationCoachAssignment::create([
                'id' => (string) Str::ulid(),
                'certification_id' => $certification->id,
                'user_id' => $coach->id,
                'assigned_by_user_id' => $this->admin->id,
                'assigned_at' => now(),
            ]);
        }

        $this->enrollment = Enrollment::factory()->for($this->student)->for($certification)->create();
    }

    protected function noteBy(User $author, string $body = '元の本文'): EnrollmentNote
    {
        return EnrollmentNote::factory()->forEnrollment($this->enrollment)->by($author)->create(['body' => $body]);
    }

    protected function unassign(User $coach): void
    {
        CertificationCoachAssignment::query()->where('user_id', $coach->id)->delete();
    }
}
