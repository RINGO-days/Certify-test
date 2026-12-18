<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaReply;

use App\Models\QaReply;
use App\Models\QaThread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\QaBoardTestHelpers;
use Tests\TestCase;

/**
 * `GET /qa-board/{thread}/replies/{reply}/edit` / `PATCH ...`: 回答の編集は投稿者本人のみ。
 */
class UpdateTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_author_can_edit_own_reply(): void
    {
        $author = $this->makeStudent();
        $reply = QaReply::factory()->create(['user_id' => $author->id, 'body' => '旧回答']);
        $thread = $reply->thread;

        $this->actingAs($author)->get(route('qa-board.replies.edit', [$thread, $reply]))->assertOk()->assertSee('旧回答');

        $this->actingAs($author)
            ->patch(route('qa-board.replies.update', [$thread, $reply]), ['body' => '新回答'])
            ->assertRedirect();

        $this->assertSame('新回答', $reply->fresh()->body);
    }

    public function test_coach_author_can_edit_own_reply(): void
    {
        $cert = $this->makePublishedCertification();
        $coach = $this->makeCoach();
        $this->assignCoach($coach, $cert);
        $thread = QaThread::factory()->create(['certification_id' => $cert->id]);
        $reply = QaReply::factory()->create(['qa_thread_id' => $thread->id, 'user_id' => $coach->id]);

        $this->actingAs($coach)
            ->patch(route('qa-board.replies.update', [$thread, $reply]), ['body' => 'コーチが修正'])
            ->assertRedirect();

        $this->assertSame('コーチが修正', $reply->fresh()->body);
    }

    public function test_others_cannot_edit_reply(): void
    {
        $reply = QaReply::factory()->create(['body' => '元の回答']);
        $thread = $reply->thread;

        $this->actingAs($this->makeStudent())->get(route('qa-board.replies.edit', [$thread, $reply]))->assertForbidden();
        $this->actingAs($this->makeStudent())
            ->patch(route('qa-board.replies.update', [$thread, $reply]), ['body' => '改ざん'])
            ->assertForbidden();
        $this->assertSame('元の回答', $reply->fresh()->body);
    }

    public function test_thread_author_cannot_edit_someone_elses_reply(): void
    {
        $threadAuthor = $this->makeStudent();
        $thread = QaThread::factory()->create(['user_id' => $threadAuthor->id]);
        $reply = QaReply::factory()->create(['qa_thread_id' => $thread->id]);

        $this->actingAs($threadAuthor)
            ->patch(route('qa-board.replies.update', [$thread, $reply]), ['body' => '改ざん'])
            ->assertForbidden();
    }

    public function test_admin_cannot_edit_reply(): void
    {
        $reply = QaReply::factory()->create(['body' => '元の回答']);

        $this->actingAs($this->makeAdmin())
            ->patch(route('qa-board.replies.update', [$reply->thread, $reply]), ['body' => '管理者の編集'])
            ->assertForbidden();
        $this->assertSame('元の回答', $reply->fresh()->body);
    }

    public function test_reply_of_another_thread_is_404(): void
    {
        $author = $this->makeStudent();
        $reply = QaReply::factory()->create(['user_id' => $author->id]);
        $otherThread = QaThread::factory()->create();

        $this->actingAs($author)
            ->patch(route('qa-board.replies.update', [$otherThread, $reply]), ['body' => 'x'])
            ->assertNotFound();
    }

    public function test_body_validation(): void
    {
        $author = $this->makeStudent();
        $reply = QaReply::factory()->create(['user_id' => $author->id]);

        $this->actingAs($author)
            ->patch(route('qa-board.replies.update', [$reply->thread, $reply]), ['body' => ''])
            ->assertSessionHasErrors('body');
        $this->actingAs($author)
            ->patch(route('qa-board.replies.update', [$reply->thread, $reply]), ['body' => str_repeat('あ', 5001)])
            ->assertSessionHasErrors('body');
    }
}
