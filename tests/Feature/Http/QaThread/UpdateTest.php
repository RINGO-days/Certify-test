<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaThread;

use App\Models\QaThread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\QaBoardTestHelpers;
use Tests\TestCase;

/**
 * `GET /qa-board/{thread}/edit` / `PATCH /qa-board/{thread}`: 編集は投稿者本人のみ・資格は変更不可。
 */
class UpdateTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_author_can_open_edit_form_and_update_title_and_body(): void
    {
        $author = $this->makeStudent();
        $thread = QaThread::factory()->create(['user_id' => $author->id, 'title' => '旧タイトル', 'body' => '旧本文']);

        $this->actingAs($author)->get(route('qa-board.edit', $thread))->assertOk()->assertSee('旧タイトル');

        $this->actingAs($author)
            ->patch(route('qa-board.update', $thread), ['title' => '新タイトル', 'body' => '新本文'])
            ->assertRedirect(route('qa-board.show', $thread));

        $thread->refresh();
        $this->assertSame('新タイトル', $thread->title);
        $this->assertSame('新本文', $thread->body);
    }

    public function test_certification_cannot_be_changed(): void
    {
        $author = $this->makeStudent();
        $original = $this->makePublishedCertification('元の資格');
        $other = $this->makePublishedCertification('別の資格');
        $thread = QaThread::factory()->create(['user_id' => $author->id, 'certification_id' => $original->id]);

        $this->actingAs($author)
            ->patch(route('qa-board.update', $thread), ['title' => 't', 'body' => 'b', 'certification_id' => $other->id])
            ->assertRedirect();

        $this->assertSame($original->id, $thread->fresh()->certification_id);
    }

    public function test_validation_errors(): void
    {
        $author = $this->makeStudent();
        $thread = QaThread::factory()->create(['user_id' => $author->id]);

        $this->actingAs($author)->patch(route('qa-board.update', $thread), ['title' => '', 'body' => ''])
            ->assertSessionHasErrors(['title', 'body']);
        $this->actingAs($author)
            ->patch(route('qa-board.update', $thread), ['title' => str_repeat('あ', 201), 'body' => str_repeat('あ', 5001)])
            ->assertSessionHasErrors(['title', 'body']);
    }

    public function test_other_student_cannot_edit_or_update(): void
    {
        $thread = QaThread::factory()->create(['title' => '元のタイトル']);
        $stranger = $this->makeStudent();

        $this->actingAs($stranger)->get(route('qa-board.edit', $thread))->assertForbidden();
        $this->actingAs($stranger)->patch(route('qa-board.update', $thread), ['title' => '改ざん', 'body' => 'b'])->assertForbidden();

        $this->assertSame('元のタイトル', $thread->fresh()->title);
    }

    public function test_coach_cannot_edit_thread(): void
    {
        $cert = $this->makePublishedCertification();
        $coach = $this->makeCoach();
        $this->assignCoach($coach, $cert);
        $thread = QaThread::factory()->create(['certification_id' => $cert->id]);

        $this->actingAs($coach)->get(route('qa-board.edit', $thread))->assertForbidden();
        $this->actingAs($coach)->patch(route('qa-board.update', $thread), ['title' => 't', 'body' => 'b'])->assertForbidden();
    }

    public function test_author_cannot_edit_thread_of_unpublished_certification(): void
    {
        $author = $this->makeStudent();
        $thread = QaThread::factory()->create(['user_id' => $author->id, 'certification_id' => $this->makeDraftCertification()->id]);

        $this->actingAs($author)->get(route('qa-board.edit', $thread))->assertForbidden();
    }
}
