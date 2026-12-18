<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaThread;

use App\Models\QaReply;
use App\Models\QaThread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\QaBoardTestHelpers;
use Tests\TestCase;

/**
 * `GET /qa-board/{thread}`: 詳細 + 配下の回答一覧、および資格の公開状態 / コーチ担当による閲覧可否を検証する。
 */
class ShowTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_student_sees_thread_and_its_replies_oldest_first(): void
    {
        $cert = $this->makePublishedCertification('基本情報技術者試験');
        $thread = QaThread::factory()->create(['certification_id' => $cert->id, 'title' => '詳細の質問', 'body' => '詳細の本文']);
        QaReply::factory()->create(['qa_thread_id' => $thread->id, 'body' => '二番目の回答', 'created_at' => now()->subHour()]);
        QaReply::factory()->create(['qa_thread_id' => $thread->id, 'body' => '一番目の回答', 'created_at' => now()->subHours(2)]);
        QaReply::factory()->create(['qa_thread_id' => QaThread::factory()->create(['certification_id' => $cert->id])->id, 'body' => '別スレッドの回答']);

        $this->actingAs($this->makeStudent())
            ->get(route('qa-board.show', $thread))
            ->assertOk()
            ->assertSee('詳細の質問')
            ->assertSee('詳細の本文')
            ->assertSee('基本情報技術者試験')
            ->assertSeeInOrder(['一番目の回答', '二番目の回答'])
            ->assertDontSee('別スレッドの回答');
    }

    public function test_assigned_coach_can_view(): void
    {
        $cert = $this->makePublishedCertification();
        $coach = $this->makeCoach();
        $this->assignCoach($coach, $cert);
        $thread = QaThread::factory()->create(['certification_id' => $cert->id]);

        $this->actingAs($coach)->get(route('qa-board.show', $thread))->assertOk();
    }

    public function test_unassigned_coach_gets_403(): void
    {
        $cert = $this->makePublishedCertification();
        $thread = QaThread::factory()->create(['certification_id' => $cert->id]);

        $this->actingAs($this->makeCoach())->get(route('qa-board.show', $thread))->assertForbidden();
    }

    public function test_unpublished_certification_thread_is_404_for_student_and_coach(): void
    {
        $draft = $this->makeDraftCertification();
        $coach = $this->makeCoach();
        $this->assignCoach($coach, $draft);
        $thread = QaThread::factory()->create(['certification_id' => $draft->id]);

        $this->actingAs($this->makeStudent())->get(route('qa-board.show', $thread))->assertNotFound();
        $this->actingAs($coach)->get(route('qa-board.show', $thread))->assertNotFound();
    }

    public function test_reply_form_is_shown_to_student_and_coach(): void
    {
        $cert = $this->makePublishedCertification();
        $coach = $this->makeCoach();
        $this->assignCoach($coach, $cert);
        $thread = QaThread::factory()->create(['certification_id' => $cert->id]);

        $this->actingAs($this->makeStudent())->get(route('qa-board.show', $thread))
            ->assertSee(route('qa-board.replies.store', $thread), false);
        $this->actingAs($coach)->get(route('qa-board.show', $thread))
            ->assertSee(route('qa-board.replies.store', $thread), false);
    }

    public function test_author_sees_edit_resolve_and_delete_controls_but_others_do_not(): void
    {
        $cert = $this->makePublishedCertification();
        $author = $this->makeStudent();
        $thread = QaThread::factory()->create(['certification_id' => $cert->id, 'user_id' => $author->id]);

        $this->actingAs($author)->get(route('qa-board.show', $thread))
            ->assertSee(route('qa-board.edit', $thread), false)
            ->assertSee(route('qa-board.resolve', $thread), false);

        $this->actingAs($this->makeStudent())->get(route('qa-board.show', $thread))
            ->assertDontSee(route('qa-board.edit', $thread), false)
            ->assertDontSee(route('qa-board.resolve', $thread), false);
    }

    public function test_delete_control_is_hidden_when_thread_has_replies(): void
    {
        $cert = $this->makePublishedCertification();
        $author = $this->makeStudent();
        $withReply = QaThread::factory()->create(['certification_id' => $cert->id, 'user_id' => $author->id]);
        QaReply::factory()->create(['qa_thread_id' => $withReply->id]);
        $noReply = QaThread::factory()->create(['certification_id' => $cert->id, 'user_id' => $author->id]);

        $this->actingAs($author)->get(route('qa-board.show', $withReply))
            ->assertDontSee('この質問を削除しますか', false);
        $this->actingAs($author)->get(route('qa-board.show', $noReply))
            ->assertSee('この質問を削除しますか', false);
    }
}
