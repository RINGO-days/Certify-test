<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaThread;

use App\Models\QaReply;
use App\Models\QaThread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\QaBoardTestHelpers;
use Tests\TestCase;

/**
 * `DELETE /qa-board/{thread}`: 投稿者本人のみ、回答が 0 件のスレッドに限り削除できる(物理削除)。
 */
class DestroyTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_author_can_delete_thread_without_replies(): void
    {
        $author = $this->makeStudent();
        $thread = QaThread::factory()->create(['user_id' => $author->id]);

        $this->actingAs($author)
            ->delete(route('qa-board.destroy', $thread))
            ->assertRedirect(route('qa-board.index'));

        $this->assertDatabaseMissing('qa_threads', ['id' => $thread->id]);
    }

    public function test_author_cannot_delete_thread_with_replies(): void
    {
        $author = $this->makeStudent();
        $thread = QaThread::factory()->create(['user_id' => $author->id]);
        QaReply::factory()->create(['qa_thread_id' => $thread->id]);

        $this->actingAs($author)->delete(route('qa-board.destroy', $thread))->assertForbidden();

        $this->assertDatabaseHas('qa_threads', ['id' => $thread->id]);
    }

    public function test_other_student_cannot_delete(): void
    {
        $thread = QaThread::factory()->create();

        $this->actingAs($this->makeStudent())->delete(route('qa-board.destroy', $thread))->assertForbidden();

        $this->assertDatabaseHas('qa_threads', ['id' => $thread->id]);
    }

    public function test_coach_cannot_delete(): void
    {
        $cert = $this->makePublishedCertification();
        $coach = $this->makeCoach();
        $this->assignCoach($coach, $cert);
        $thread = QaThread::factory()->create(['certification_id' => $cert->id]);

        $this->actingAs($coach)->delete(route('qa-board.destroy', $thread))->assertForbidden();
    }

    public function test_admin_cannot_use_public_delete_route(): void
    {
        $thread = QaThread::factory()->create();

        $this->actingAs($this->makeAdmin())->delete(route('qa-board.destroy', $thread))->assertForbidden();

        $this->assertDatabaseHas('qa_threads', ['id' => $thread->id]);
    }
}
