<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Announcement;

use App\Models\Certification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateTest extends TestCase
{
    use RefreshDatabase;

    public function test_form_offers_non_draft_certifications_and_in_progress_students(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $published = Certification::factory()->published()->create();
        $archived = Certification::factory()->archived()->create();
        Certification::factory()->draft()->create();
        $student = User::factory()->student()->inProgress()->create();
        User::factory()->student()->graduated()->create();
        User::factory()->coach()->inProgress()->create();

        $response = $this->actingAs($admin)->get(route('admin.announcements.create'))->assertOk();

        $this->assertEqualsCanonicalizing(
            [$published->id, $archived->id],
            $response->viewData('certifications')->pluck('id')->all(),
        );
        $this->assertSame([$student->id], $response->viewData('students')->pluck('id')->all());
    }

    public function test_non_admin_is_forbidden(): void
    {
        foreach ([User::factory()->student(), User::factory()->coach()] as $factory) {
            $this->actingAs($factory->inProgress()->create())
                ->get(route('admin.announcements.create'))
                ->assertForbidden();
        }
    }
}
