<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Profile;

use App\Models\User;
use App\UseCases\Profile\UpdateAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_updates_meeting_url_for_coach(): void
    {
        $coach = User::factory()->coach()->create();

        app(UpdateAction::class)($coach, ['name' => 'コーチ', 'meeting_url' => 'https://meet.example.com/new']);

        $this->assertSame('https://meet.example.com/new', $coach->fresh()->meeting_url);
    }

    public function test_ignores_meeting_url_for_student(): void
    {
        $student = User::factory()->student()->create(['bio' => '変更しない']);

        app(UpdateAction::class)($student, ['name' => '受講生', 'meeting_url' => 'https://meet.example.com/new']);

        $this->assertNull($student->fresh()->meeting_url);
        $this->assertSame('変更しない', $student->fresh()->bio);
    }
}
