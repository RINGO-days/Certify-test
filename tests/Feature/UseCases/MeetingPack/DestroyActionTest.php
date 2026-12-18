<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\MeetingPack;

use App\Exceptions\MeetingPack\MeetingPackNotDeletableException;
use App\Models\MeetingPack;
use App\UseCases\MeetingPack\DestroyAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DestroyActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_and_archived_packs_are_physically_deleted(): void
    {
        $draft = MeetingPack::factory()->draft()->create();
        $archived = MeetingPack::factory()->archived()->create();

        app(DestroyAction::class)($draft);
        app(DestroyAction::class)($archived);

        $this->assertDatabaseMissing('meeting_packs', ['id' => $draft->id]);
        $this->assertDatabaseMissing('meeting_packs', ['id' => $archived->id]);
    }

    public function test_published_pack_throws_and_remains(): void
    {
        $published = MeetingPack::factory()->published()->create();

        try {
            app(DestroyAction::class)($published);
            $this->fail('公開中の面談パックは削除できないはず');
        } catch (MeetingPackNotDeletableException) {
            $this->assertDatabaseHas('meeting_packs', ['id' => $published->id]);
        }
    }
}
