<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\NotificationRecipientService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationRecipientServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_eligibility_by_role_and_status(): void
    {
        $service = new NotificationRecipientService;

        $this->assertTrue($service->isEligible(User::factory()->student()->inProgress()->create()));
        $this->assertFalse($service->isEligible(User::factory()->student()->invited()->create()));
        $this->assertFalse($service->isEligible(User::factory()->student()->graduated()->create()));
        $this->assertFalse($service->isEligible(User::factory()->student()->withdrawn()->create()));
        $this->assertTrue($service->isEligible(User::factory()->coach()->inProgress()->create()));
        $this->assertFalse($service->isEligible(User::factory()->admin()->inProgress()->create()));
    }

    public function test_filter_drops_ineligible_and_duplicates(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $admin = User::factory()->admin()->inProgress()->create();
        $graduated = User::factory()->student()->graduated()->create();

        $filtered = (new NotificationRecipientService)->filter([$student, $admin, $coach, $graduated, $student]);

        $this->assertSame([$student->id, $coach->id], $filtered->pluck('id')->all());
    }
}
