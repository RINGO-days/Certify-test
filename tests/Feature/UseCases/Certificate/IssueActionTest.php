<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Certificate;

use App\Enums\EnrollmentStatus;
use App\Exceptions\Certification\CertificateAlreadyIssuedException;
use App\Exceptions\Certification\CertificatePdfGenerationException;
use App\Exceptions\Certification\EnrollmentNotPassedException;
use App\Models\Certificate;
use App\Models\Enrollment;
use App\Services\CertificatePdfService;
use App\UseCases\Certificate\IssueAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class IssueActionTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Mockery::close();
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_issues_certificate_for_passed_enrollment(): void
    {
        Storage::fake('private');
        Carbon::setTestNow(Carbon::parse('2026-05-14 10:00:00'));

        $enrollment = Enrollment::factory()->passed()->create();

        $action = $this->app->make(IssueAction::class);
        $certificate = $action($enrollment);

        $this->assertNotNull($certificate);
        $this->assertSame($enrollment->user_id, $certificate->user_id);
        $this->assertSame($enrollment->id, $certificate->enrollment_id);
        $this->assertSame($enrollment->certification_id, $certificate->certification_id);
        $this->assertDatabaseHas('certificates', ['id' => $certificate->id]);
    }

    public function test_stores_a_japanese_pdf_on_private_disk(): void
    {
        Storage::fake('private');

        $enrollment = Enrollment::factory()->passed()->create();

        $certificate = $this->app->make(IssueAction::class)($enrollment);

        Storage::disk('private')->assertExists($certificate->pdf_path);
        $binary = Storage::disk('private')->get($certificate->pdf_path);
        $this->assertStringStartsWith('%PDF', $binary);
        $this->assertGreaterThan(1000, strlen($binary));
    }

    public function test_rolls_back_certificate_and_removes_file_when_pdf_generation_fails(): void
    {
        Storage::fake('private');

        $enrollment = Enrollment::factory()->passed()->create();

        $this->mock(CertificatePdfService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('generateAndStore')->once()->andThrow(new CertificatePdfGenerationException);
            $mock->shouldReceive('delete')->once();
        });

        try {
            $this->app->make(IssueAction::class)($enrollment);
            $this->fail('CertificatePdfGenerationException が送出されるべき');
        } catch (CertificatePdfGenerationException) {
            // expected
        }

        $this->assertDatabaseCount('certificates', 0);
    }

    public function test_pdf_generation_failure_when_font_is_missing_leaves_no_certificate(): void
    {
        Storage::fake('private');
        config(['pdf.font_file' => '/nonexistent/font.ttf']);

        $enrollment = Enrollment::factory()->passed()->create();

        try {
            $this->app->make(IssueAction::class)($enrollment);
            $this->fail('CertificatePdfGenerationException が送出されるべき');
        } catch (CertificatePdfGenerationException) {
            // expected
        }

        $this->assertDatabaseCount('certificates', 0);
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_throws_when_enrollment_not_passed(): void
    {
        $enrollment = Enrollment::factory()->learning()->create();

        $action = $this->app->make(IssueAction::class);

        $this->expectException(EnrollmentNotPassedException::class);

        $action($enrollment);
    }

    public function test_throws_when_passed_status_but_passed_at_is_null(): void
    {
        $enrollment = Enrollment::factory()->create([
            'status' => EnrollmentStatus::Passed->value,
            'passed_at' => null,
        ]);

        $action = $this->app->make(IssueAction::class);

        $this->expectException(EnrollmentNotPassedException::class);

        $action($enrollment);
    }

    public function test_throws_already_issued_on_duplicate_enrollment_call(): void
    {
        Storage::fake('private');

        $enrollment = Enrollment::factory()->passed()->create();

        $action = $this->app->make(IssueAction::class);
        $action($enrollment);

        $this->expectException(CertificateAlreadyIssuedException::class);

        $action($enrollment);
    }

    public function test_only_one_certificate_remains_after_duplicate_call_attempt(): void
    {
        Storage::fake('private');

        $enrollment = Enrollment::factory()->passed()->create();

        $action = $this->app->make(IssueAction::class);
        $action($enrollment);

        try {
            $action($enrollment);
        } catch (CertificateAlreadyIssuedException $e) {
            // expected
        }

        $this->assertSame(1, Certificate::query()->where('enrollment_id', $enrollment->id)->count());
        $this->assertCount(1, Storage::disk('private')->allFiles('certificates'), '二重発行の試行で PDF が増減しない');
    }
}
