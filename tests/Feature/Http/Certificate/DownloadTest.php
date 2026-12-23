<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Certificate;

use App\Models\Certificate;
use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * GET /certificates/{certificate}/download
 * 受講生（本人）/ コーチ（担当資格）/ 管理者（全件）。修了証は永続資産のため受講生のステータスは問わない。
 */
class DownloadTest extends TestCase
{
    use RefreshDatabase;

    private function issueFor(User $student, ?Certification $certification = null, bool $withFile = true): Certificate
    {
        $certification ??= Certification::factory()->published()->create(['name' => '基本情報技術者試験']);
        $enrollment = Enrollment::factory()->for($student)->for($certification)->passed()->create();
        $certificate = Certificate::factory()->forEnrollment($enrollment)->create();

        if ($withFile) {
            Storage::disk('private')->put($certificate->pdf_path, '%PDF-1.4 dummy');
        }

        return $certificate;
    }

    private function assign(Certification $certification, User $coach): void
    {
        CertificationCoachAssignment::factory()->create([
            'certification_id' => $certification->id,
            'user_id' => $coach->id,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
    }

    public function test_student_downloads_own_certificate_as_attachment(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certificate = $this->issueFor($student);

        $response = $this->actingAs($student)->get(route('certificates.download', $certificate));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->streamedContent());
    }

    public function test_graduated_student_downloads_own_certificate(): void
    {
        $graduated = User::factory()->student()->graduated()->create();
        $certificate = $this->issueFor($graduated);

        $this->actingAs($graduated)->get(route('certificates.download', $certificate))->assertOk();
    }

    public function test_student_cannot_download_other_students_certificate(): void
    {
        $owner = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $certificate = $this->issueFor($owner);

        $this->actingAs($other)->get(route('certificates.download', $certificate))->assertForbidden();
    }

    public function test_assigned_coach_downloads_but_unassigned_coach_is_forbidden(): void
    {
        $certification = Certification::factory()->published()->create();
        $assigned = User::factory()->coach()->create();
        $notAssigned = User::factory()->coach()->create();
        $this->assign($certification, $assigned);
        $certificate = $this->issueFor(User::factory()->student()->graduated()->create(), $certification);

        $this->actingAs($assigned)->get(route('certificates.download', $certificate))->assertOk();
        $this->actingAs($notAssigned)->get(route('certificates.download', $certificate))->assertForbidden();
    }

    public function test_admin_downloads_every_certificate(): void
    {
        $admin = User::factory()->admin()->create();
        $first = $this->issueFor(User::factory()->student()->inProgress()->create());
        $second = $this->issueFor(User::factory()->student()->graduated()->create());

        $this->actingAs($admin)->get(route('certificates.download', $first))->assertOk();
        $this->actingAs($admin)->get(route('certificates.download', $second))->assertOk();
    }

    public function test_returns_404_when_pdf_file_is_missing(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certificate = $this->issueFor($student, withFile: false);

        $this->actingAs($student)->get(route('certificates.download', $certificate))->assertNotFound();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $certificate = $this->issueFor(User::factory()->student()->inProgress()->create());

        $this->get(route('certificates.download', $certificate))->assertRedirect(route('login'));
    }

    public function test_unknown_certificate_returns_404(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/certificates/01JZZZZZZZZZZZZZZZZZZZZZZZ/download')->assertNotFound();
    }
}
