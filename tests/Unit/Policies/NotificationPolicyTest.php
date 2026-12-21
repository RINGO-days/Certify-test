<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\User;
use App\Policies\NotificationPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\NotificationTestHelpers;
use Tests\TestCase;

class NotificationPolicyTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    public function test_any_authenticated_user_can_view_own_list(): void
    {
        $policy = new NotificationPolicy;

        foreach ([User::factory()->student(), User::factory()->coach(), User::factory()->admin()] as $factory) {
            $this->assertTrue($policy->viewAny($factory->create()));
        }
    }

    public function test_only_owner_can_mark_as_read(): void
    {
        $owner = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $notification = $this->makeNotification($owner);
        $policy = new NotificationPolicy;

        $this->assertTrue($policy->markAsRead($owner, $notification));
        $this->assertFalse($policy->markAsRead($other, $notification));
    }

    public function test_only_owner_can_view_detail(): void
    {
        $owner = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $notification = $this->makeNotification($owner);
        $policy = new NotificationPolicy;

        $this->assertTrue($policy->view($owner, $notification));
        $this->assertFalse($policy->view($other, $notification));
    }
}
