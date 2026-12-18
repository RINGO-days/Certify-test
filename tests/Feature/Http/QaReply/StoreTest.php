<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaReply;

use App\Models\QaReply;
use App\Models\QaThread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\QaBoardTestHelpers;
use Tests\TestCase;

/**
 * `POST /qa-board/{thread}/replies`: 回答の投稿は受講生・コーチ(コーチは担当資格のみ)。管理者は不可。
 */
class StoreTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_student_can_reply(): void
    {
        $student = $this->makeStudent();
        $thread = QaThread::factory()->create();

        $this->actingAs($student)
            ->post(route('qa-board.replies.store', $thread), ['body' => '回答です'])
            ->assertRedirect();

        $reply = QaReply::query()->firstOrFail();
        $this->assertSame($thread->id, $reply->qa_thread_id);
        $this->assertSame($student->id, $reply->user_id);
        $this->assertSame('回答です', $reply->body);
    }

    public function test_assigned_coach_can_reply(): void
    {
        $cert = $this->makePublishedCertification();
        $coach = $this->makeCoach();
        $this->assignCoach($coach, $cert);
        $thread = QaThread::factory()->create(['certification_id' => $cert->id]);

        $this->actingAs($coach)
            ->post(route('qa-board.replies.store', $thread), ['body' => 'コーチの回答'])
            ->assertRedirect();

        $this->assertDatabaseHas('qa_replies', ['qa_thread_id' => $thread->id, 'user_id' => $coach->id]);
    }

    public function test_unassigned_coach_cannot_reply(): void
    {
        $thread = QaThread::factory()->create();

        $this->actingAs($this->makeCoach())
            ->post(route('qa-board.replies.store', $thread), ['body' => '担当外の回答'])
            ->assertForbidden();

        $this->assertDatabaseCount('qa_replies', 0);
    }

    public function test_admin_cannot_reply(): void
    {
        $thread = QaThread::factory()->create();

        $this->actingAs($this->makeAdmin())
            ->post(route('qa-board.replies.store', $thread), ['body' => '管理者の回答'])
            ->assertForbidden();

        $this->assertDatabaseCount('qa_replies', 0);
    }

    public function test_cannot_reply_to_thread_of_unpublished_certification(): void
    {
        $thread = QaThread::factory()->create(['certification_id' => $this->makeDraftCertification()->id]);

        $this->actingAs($this->makeStudent())
            ->post(route('qa-board.replies.store', $thread), ['body' => '回答'])
            ->assertForbidden();

        $this->assertDatabaseCount('qa_replies', 0);
    }

    public function test_body_is_required_and_limited_to_5000_chars(): void
    {
        $student = $this->makeStudent();
        $thread = QaThread::factory()->create();

        $this->actingAs($student)->post(route('qa-board.replies.store', $thread), ['body' => ''])
            ->assertSessionHasErrors('body');
        $this->actingAs($student)->post(route('qa-board.replies.store', $thread), ['body' => str_repeat('あ', 5001)])
            ->assertSessionHasErrors('body');
        $this->actingAs($student)->post(route('qa-board.replies.store', $thread), ['body' => str_repeat('あ', 5000)])
            ->assertSessionDoesntHaveErrors();

        $this->assertDatabaseCount('qa_replies', 1);
    }

    public function test_reply_touches_thread_last_activity(): void
    {
        $thread = QaThread::factory()->create(['updated_at' => now()->subDays(10)]);

        $this->actingAs($this->makeStudent())->post(route('qa-board.replies.store', $thread), ['body' => '回答']);

        $this->assertTrue($thread->fresh()->updated_at->isToday());
    }
}
