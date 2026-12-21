<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;
use App\Policies\EnrollmentNotePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class EnrollmentNotePolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_abilities_by_role_and_authorship(): void
    {
        $policy = new EnrollmentNotePolicy;
        $admin = User::factory()->admin()->create();
        $author = User::factory()->coach()->create();
        $colleague = User::factory()->coach()->create();
        $outsider = User::factory()->coach()->create();
        $student = User::factory()->student()->inProgress()->create();

        $certification = Certification::factory()->published()->create();
        foreach ([$author, $colleague] as $coach) {
            CertificationCoachAssignment::create([
                'id' => (string) Str::ulid(),
                'certification_id' => $certification->id,
                'user_id' => $coach->id,
                'assigned_by_user_id' => $admin->id,
                'assigned_at' => now(),
            ]);
        }
        $enrollment = Enrollment::factory()->for($student)->for($certification)->create();
        $note = EnrollmentNote::factory()->forEnrollment($enrollment)->by($author)->create();

        // [操作者, 閲覧・追加できるか, このメモを編集・削除できるか]
        $expectations = [
            [$admin, true, true],
            [$author, true, true],
            [$colleague, true, false],
            [$outsider, false, false],
            [$student, false, false],
        ];

        foreach ($expectations as [$user, $canAccess, $canManage]) {
            $this->assertSame($canAccess, $policy->viewAny($user, $enrollment->fresh()));
            $this->assertSame($canAccess, $policy->create($user, $enrollment->fresh()));
            $this->assertSame($canManage, $policy->update($user, $note->fresh()));
            $this->assertSame($canManage, $policy->delete($user, $note->fresh()));
        }

        $enrollment->delete();

        foreach ($expectations as [$user]) {
            $this->assertFalse($policy->viewAny($user, $enrollment));
            $this->assertFalse($policy->create($user, $enrollment));
            $this->assertFalse($policy->update($user, $note->fresh()));
            $this->assertFalse($policy->delete($user, $note->fresh()));
        }
    }
}
