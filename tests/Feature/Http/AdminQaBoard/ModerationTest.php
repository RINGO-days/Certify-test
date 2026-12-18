<?php

declare(strict_types=1);

namespace Tests\Feature\Http\AdminQaBoard;

use App\Models\QaReply;
use App\Models\QaThread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\QaBoardTestHelpers;
use Tests\TestCase;

/**
 * `/admin/qa-board`: 管理者は公開停止中を含む全資格のスレッドを閲覧でき、スレッド・回答を削除できる(編集 / 解決代行は不可)。
 */
class ModerationTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_admin_sees_threads_of_all_certifications_including_unpublished(): void
    {
        $published = $this->makePublishedCertification('公開中資格');
        $draft = $this->makeDraftCertification('下書き資格');
        QaThread::factory()->create(['certification_id' => $published->id, 'title' => '公開中の質問']);
        QaThread::factory()->create(['certification_id' => $draft->id, 'title' => '公開停止中の質問']);

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.qa-board.index'))
            ->assertOk()
            ->assertSee('公開中の質問')
            ->assertSee('公開停止中の質問');
    }

    public function test_admin_index_supports_filters(): void
    {
        $cert = $this->makePublishedCertification();
        QaThread::factory()->create(['certification_id' => $cert->id, 'title' => '未解決の質問']);
        QaThread::factory()->resolved()->create(['certification_id' => $cert->id, 'title' => '解決済の質問']);

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.qa-board.index', ['status' => 'resolved']))
            ->assertSee('解決済の質問')
            ->assertDontSee('未解決の質問');
    }

    public function test_admin_can_view_thread_of_unpublished_certification_without_reply_form(): void
    {
        $thread = QaThread::factory()->create([
            'certification_id' => $this->makeDraftCertification()->id,
            'title' => '停止中の詳細',
        ]);
        QaReply::factory()->create(['qa_thread_id' => $thread->id, 'body' => '既存の回答']);

        $this->actingAs($this->makeAdmin())
            ->get(route('admin.qa-board.show', $thread))
            ->assertOk()
            ->assertSee('停止中の詳細')
            ->assertSee('既存の回答')
            ->assertDontSee(route('qa-board.replies.store', $thread), false)
            ->assertDontSee(route('qa-board.edit', $thread), false)
            ->assertDontSee(route('qa-board.resolve', $thread), false);
    }

    public function test_admin_can_delete_any_thread_even_with_replies(): void
    {
        $thread = QaThread::factory()->create();
        $reply = QaReply::factory()->create(['qa_thread_id' => $thread->id]);

        $this->actingAs($this->makeAdmin())
            ->delete(route('admin.qa-board.destroy', $thread))
            ->assertRedirect(route('admin.qa-board.index'));

        $this->assertDatabaseMissing('qa_threads', ['id' => $thread->id]);
        $this->assertDatabaseMissing('qa_replies', ['id' => $reply->id]);
    }

    public function test_admin_can_delete_any_reply_but_keeps_the_thread(): void
    {
        $reply = QaReply::factory()->create();

        $this->actingAs($this->makeAdmin())
            ->delete(route('admin.qa-board.replies.destroy', [$reply->thread, $reply]))
            ->assertRedirect(route('admin.qa-board.show', $reply->thread));

        $this->assertDatabaseMissing('qa_replies', ['id' => $reply->id]);
        $this->assertDatabaseHas('qa_threads', ['id' => $reply->qa_thread_id]);
    }

    public function test_non_admin_cannot_access_admin_routes(): void
    {
        $cert = $this->makePublishedCertification();
        $coach = $this->makeCoach();
        $this->assignCoach($coach, $cert);
        $reply = QaReply::factory()->create(['qa_thread_id' => QaThread::factory()->create(['certification_id' => $cert->id])->id]);
        $thread = $reply->thread;

        foreach ([$this->makeStudent(), $coach] as $user) {
            $this->actingAs($user)->get(route('admin.qa-board.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.qa-board.show', $thread))->assertForbidden();
            $this->actingAs($user)->delete(route('admin.qa-board.destroy', $thread))->assertForbidden();
            $this->actingAs($user)->delete(route('admin.qa-board.replies.destroy', [$thread, $reply]))->assertForbidden();
        }

        $this->assertDatabaseHas('qa_threads', ['id' => $thread->id]);
        $this->assertDatabaseHas('qa_replies', ['id' => $reply->id]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.qa-board.index'))->assertRedirect('/login');
    }
}
