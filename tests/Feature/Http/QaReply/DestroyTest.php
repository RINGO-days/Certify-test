<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaReply;

use App\Models\QaReply;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\QaBoardTestHelpers;
use Tests\TestCase;

/**
 * `DELETE /qa-board/{thread}/replies/{reply}`: 回答の削除は投稿者本人のみ(管理者は admin ルート側)。
 */
class DestroyTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_author_can_delete_own_reply(): void
    {
        $author = $this->makeStudent();
        $reply = QaReply::factory()->create(['user_id' => $author->id]);

        $this->actingAs($author)
            ->delete(route('qa-board.replies.destroy', [$reply->thread, $reply]))
            ->assertRedirect(route('qa-board.show', $reply->thread));

        $this->assertDatabaseMissing('qa_replies', ['id' => $reply->id]);
        $this->assertDatabaseHas('qa_threads', ['id' => $reply->qa_thread_id]);
    }

    public function test_others_cannot_delete_reply(): void
    {
        $reply = QaReply::factory()->create();

        $this->actingAs($this->makeStudent())
            ->delete(route('qa-board.replies.destroy', [$reply->thread, $reply]))
            ->assertForbidden();

        $this->assertDatabaseHas('qa_replies', ['id' => $reply->id]);
    }

    public function test_admin_cannot_use_public_delete_route(): void
    {
        $reply = QaReply::factory()->create();

        $this->actingAs($this->makeAdmin())
            ->delete(route('qa-board.replies.destroy', [$reply->thread, $reply]))
            ->assertForbidden();

        $this->assertDatabaseHas('qa_replies', ['id' => $reply->id]);
    }
}
