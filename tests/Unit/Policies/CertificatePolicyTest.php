<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Certificate;
use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\Enrollment;
use App\Models\User;
use App\Policies\CertificatePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * CertificatePolicy::download の判定を検証する Unit テスト。
 * 受講生=本人のみ（ステータス不問）/ コーチ=担当資格のみ / 管理者=全件。
 */
class CertificatePolicyTest extends TestCase
{
    use RefreshDatabase;

    private function issuedCertificate(?User $student = null, ?Certification $certification = null): Certificate
    {
        $student ??= User::factory()->student()->inProgress()->create();
        $certification ??= Certification::factory()->published()->create();
        $enrollment = Enrollment::factory()->for($student)->for($certification)->passed()->create();

        return Certificate::factory()->forEnrollment($enrollment)->create();
    }

    private function assignCoach(Certification $certification, User $coach): void
    {
        CertificationCoachAssignment::factory()->create([
            'certification_id' => $certification->id,
            'user_id' => $coach->id,
        ]);
    }

    public function test_admin_can_download_any_certificate(): void
    {
        $admin = User::factory()->admin()->create();

        $this->assertTrue((new CertificatePolicy)->download($admin, $this->issuedCertificate()));
    }

    public function test_student_can_download_only_own_certificate(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $certificate = $this->issuedCertificate($student);
        $policy = new CertificatePolicy;

        $this->assertTrue($policy->download($student, $certificate));
        $this->assertFalse($policy->download($other, $certificate));
    }

    public function test_graduated_student_can_still_download_own_certificate(): void
    {
        $graduated = User::factory()->student()->graduated()->create();

        $this->assertTrue((new CertificatePolicy)->download($graduated, $this->issuedCertificate($graduated)));
    }

    public function test_coach_can_download_only_certificate_of_assigned_certification(): void
    {
        $assigned = User::factory()->coach()->create();
        $notAssigned = User::factory()->coach()->create();
        $certification = Certification::factory()->published()->create();
        $this->assignCoach($certification, $assigned);
        $certificate = $this->issuedCertificate(certification: $certification);
        $policy = new CertificatePolicy;

        $this->assertTrue($policy->download($assigned, $certificate));
        $this->assertFalse($policy->download($notAssigned, $certificate));
    }

    public function test_coach_unassigned_from_certification_cannot_download(): void
    {
        $coach = User::factory()->coach()->create();
        $certification = Certification::factory()->published()->create();
        $this->assignCoach($certification, $coach);
        CertificationCoachAssignment::query()
            ->where('certification_id', $certification->id)
            ->update(['unassigned_at' => now()]);

        $this->assertFalse((new CertificatePolicy)->download($coach, $this->issuedCertificate(certification: $certification)));
    }
}
