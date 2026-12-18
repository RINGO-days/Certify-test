<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\MeetingPack;

use App\Enums\MeetingPackStatus;
use App\Exceptions\MeetingPack\MeetingPackInvalidTransitionException;
use App\Models\MeetingPack;
use App\Models\User;
use App\UseCases\MeetingPack\ArchiveAction;
use App\UseCases\MeetingPack\PublishAction;
use App\UseCases\MeetingPack\UnarchiveAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransitionActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_lifecycle_draft_to_published_to_archived_and_back_to_draft(): void
    {
        $admin = User::factory()->admin()->create();
        $pack = MeetingPack::factory()->draft()->create();

        $pack = app(PublishAction::class)($pack, $admin);
        $this->assertSame(MeetingPackStatus::Published, $pack->status);

        $pack = app(ArchiveAction::class)($pack, $admin);
        $this->assertSame(MeetingPackStatus::Archived, $pack->status);

        $pack = app(UnarchiveAction::class)($pack, $admin);
        $this->assertSame(MeetingPackStatus::Draft, $pack->status);
    }

    public function test_publish_from_non_draft_throws(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(MeetingPackInvalidTransitionException::class);

        app(PublishAction::class)(MeetingPack::factory()->archived()->create(), $admin);
    }

    public function test_archive_from_non_published_throws(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(MeetingPackInvalidTransitionException::class);

        app(ArchiveAction::class)(MeetingPack::factory()->draft()->create(), $admin);
    }

    public function test_unarchive_from_non_archived_throws(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(MeetingPackInvalidTransitionException::class);

        app(UnarchiveAction::class)(MeetingPack::factory()->published()->create(), $admin);
    }
}
