<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Announcement;
use App\Models\User;
use App\Policies\AnnouncementPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnnouncementPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_is_allowed(): void
    {
        $announcement = Announcement::factory()->create();
        $policy = new AnnouncementPolicy;
        $cases = [
            [User::factory()->admin()->create(), true],
            [User::factory()->coach()->create(), false],
            [User::factory()->student()->create(), false],
        ];

        foreach ($cases as [$user, $expected]) {
            $this->assertSame($expected, $policy->viewAny($user));
            $this->assertSame($expected, $policy->view($user, $announcement));
            $this->assertSame($expected, $policy->create($user));
        }
    }
}
