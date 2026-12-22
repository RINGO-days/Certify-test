<?php

declare(strict_types=1);

namespace Tests\Feature\Http\AiChat;

use App\Models\AiChatConversation;
use App\Models\AiChatMessage;
use App\Models\Section;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\AiChatTestHelpers;
use Tests\TestCase;

/**
 * 会話の入口・作成・詳細・タイトル更新・削除(GET /ai-chat, POST/GET/PATCH/DELETE /ai-chat/conversations)。
 */
class ConversationTest extends TestCase
{
    use AiChatTestHelpers;
    use RefreshDatabase;

    // ---- index ----

    public function test_index_shows_empty_state_without_conversations(): void
    {
        $this->actingAs($this->makeStudent())
            ->get(route('ai-chat.index'))
            ->assertOk()
            ->assertSee('まだ相談履歴はありません');
    }

    public function test_index_redirects_to_latest_conversation(): void
    {
        $student = $this->makeStudent();
        $this->makeConversation($student, ['title' => '古い相談', 'last_message_at' => now()->subDays(3)]);
        $latest = $this->makeConversation($student, ['title' => '新しい相談です', 'last_message_at' => now()->subMinute()]);
        $this->makeConversation($this->makeStudent(), ['last_message_at' => now()]); // 他人の会話は対象外

        $this->actingAs($student)
            ->get(route('ai-chat.index'))
            ->assertRedirect(route('ai-chat.conversations.show', $latest));
    }

    public function test_index_tells_the_student_when_api_key_is_missing(): void
    {
        config(['ai-chat.driver' => 'gemini', 'ai-chat.gemini.api_key' => null]);

        $this->actingAs($this->makeStudent())
            ->get(route('ai-chat.index'))
            ->assertOk()
            ->assertSee('API キーが設定されていません');
    }

    // ---- store ----

    public function test_store_creates_general_conversation_with_default_enrollment_and_redirects(): void
    {
        $student = $this->makeStudent();
        [$enrollment] = $this->enrollWithSection($student);
        $student->update(['default_enrollment_id' => $enrollment->id]);

        $response = $this->actingAs($student)->post(route('ai-chat.conversations.store'), ['source' => 'full-screen']);

        $conversation = AiChatConversation::query()->firstOrFail();
        $response->assertRedirect(route('ai-chat.conversations.show', $conversation));
        $this->assertSame($student->id, $conversation->user_id);
        $this->assertSame($enrollment->id, $conversation->enrollment_id);
        $this->assertNull($conversation->section_id);
        $this->assertSame(AiChatConversation::DEFAULT_TITLE, $conversation->title);
        $this->assertDatabaseCount('ai_chat_messages', 0);
    }

    public function test_store_without_enrollment_creates_context_free_conversation(): void
    {
        $this->actingAs($this->makeStudent())
            ->postJson(route('ai-chat.conversations.store'), ['source' => 'widget'])
            ->assertCreated()
            ->assertJsonPath('conversation.section_id', null)
            ->assertJsonPath('conversation.enrollment_id', null);
    }

    public function test_store_from_section_binds_section_and_enrollment_and_reuses_it_next_time(): void
    {
        $student = $this->makeStudent();
        [$enrollment, $section] = $this->enrollWithSection($student);

        $first = $this->actingAs($student)
            ->postJson(route('ai-chat.conversations.store'), ['source' => 'widget', 'section_id' => $section->id])
            ->assertCreated()
            ->assertJsonPath('conversation.section_id', $section->id);

        $conversation = AiChatConversation::query()->firstOrFail();
        $this->assertSame($enrollment->id, $conversation->enrollment_id);
        $this->assertSame($section->title, $conversation->title);

        // 同じ教材から再度開いても、会話は増えず既存の会話が再開される
        $this->actingAs($student)
            ->postJson(route('ai-chat.conversations.store'), ['source' => 'widget', 'section_id' => $section->id])
            ->assertOk()
            ->assertJsonPath('conversation.id', $first->json('conversation.id'));

        $this->assertDatabaseCount('ai_chat_conversations', 1);
    }

    public function test_store_with_first_message_saves_exchange_before_redirect(): void
    {
        $student = $this->makeStudent();

        $this->actingAs($student)
            ->post(route('ai-chat.conversations.store'), ['source' => 'full-screen', 'message' => '二分探索木とは?'])
            ->assertRedirect();

        $conversation = AiChatConversation::query()->firstOrFail();
        $this->assertSame(2, $conversation->messages()->count());
        $this->assertNotSame(AiChatConversation::DEFAULT_TITLE, $conversation->title);
    }

    public function test_store_rejects_section_the_student_is_not_enrolled_in(): void
    {
        $student = $this->makeStudent();
        $other = $this->makeStudent();
        [, $section] = $this->enrollWithSection($other);

        $this->actingAs($student)
            ->postJson(route('ai-chat.conversations.store'), ['section_id' => $section->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('section_id');

        $this->assertDatabaseCount('ai_chat_conversations', 0);
    }

    public function test_store_rejects_unpublished_or_unknown_section(): void
    {
        $student = $this->makeStudent();
        [, $section] = $this->enrollWithSection($student);
        $section->update(['status' => 'draft']);

        $this->actingAs($student)
            ->postJson(route('ai-chat.conversations.store'), ['section_id' => $section->id])
            ->assertJsonValidationErrors('section_id');
        $this->actingAs($student)
            ->postJson(route('ai-chat.conversations.store'), ['section_id' => (string) Str::ulid()])
            ->assertJsonValidationErrors('section_id');
    }

    public function test_store_rejects_too_long_first_message(): void
    {
        $this->actingAs($this->makeStudent())
            ->postJson(route('ai-chat.conversations.store'), ['message' => str_repeat('あ', 2001)])
            ->assertJsonValidationErrors('message');

        $this->assertDatabaseCount('ai_chat_conversations', 0);
    }

    public function test_store_with_message_does_not_leave_empty_conversation_when_daily_limit_is_reached(): void
    {
        config(['ai-chat.daily_limit' => 0]);

        $this->actingAs($this->makeStudent())
            ->postJson(route('ai-chat.conversations.store'), ['message' => 'こんにちは'])
            ->assertStatus(429);

        $this->assertDatabaseCount('ai_chat_conversations', 0);
    }

    public function test_store_with_message_is_refused_without_api_key(): void
    {
        config(['ai-chat.driver' => 'gemini', 'ai-chat.gemini.api_key' => null]);

        $this->actingAs($this->makeStudent())
            ->postJson(route('ai-chat.conversations.store'), ['message' => 'こんにちは'])
            ->assertStatus(503);

        $this->assertDatabaseCount('ai_chat_conversations', 0);
    }

    // ---- show ----

    public function test_show_renders_history_and_error_bubble(): void
    {
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student, ['title' => '二分探索の相談']);
        AiChatMessage::factory()->inConversation($conversation)->create(['content' => '二分探索木の計算量は?']);
        AiChatMessage::factory()->inConversation($conversation)->fromAssistant()->create(['content' => 'O(log n) です']);
        AiChatMessage::factory()->inConversation($conversation)->create(['content' => 'もう一度教えて']);
        AiChatMessage::factory()->inConversation($conversation)->failed('HTTP 503: down')->create();

        $this->actingAs($student)
            ->get(route('ai-chat.conversations.show', $conversation))
            ->assertOk()
            ->assertSee('二分探索の相談')
            ->assertSee('二分探索木の計算量は?')
            ->assertSee('O(log n) です')
            ->assertSee('一時的に応答していません');
    }

    public function test_show_json_returns_messages_in_order_with_error_text(): void
    {
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student);
        AiChatMessage::factory()->inConversation($conversation)->create(['content' => '質問']);
        AiChatMessage::factory()->inConversation($conversation)->failed('HTTP 429: x')->create();

        $this->actingAs($student)
            ->getJson(route('ai-chat.conversations.show', $conversation))
            ->assertOk()
            ->assertJsonPath('conversation.id', $conversation->id)
            ->assertJsonPath('messages.0.role', 'user')
            ->assertJsonPath('messages.0.content', '質問')
            ->assertJsonPath('messages.1.status', 'error')
            ->assertJsonPath('messages.1.content', 'Gemini API のリクエスト制限に達しました。1 分ほど待って再試行してください。');
    }

    public function test_show_query_count_does_not_grow_with_conversations_or_messages(): void
    {
        $student = $this->makeStudent();
        [$enrollment, $section] = $this->enrollWithSection($student);
        $conversation = $this->makeConversation($student, ['enrollment_id' => $enrollment->id, 'section_id' => $section->id]);
        $this->actingAs($student);
        $this->get(route('ai-chat.conversations.show', $conversation))->assertOk(); // ウォームアップ

        DB::enableQueryLog();
        $this->get(route('ai-chat.conversations.show', $conversation))->assertOk();
        $queriesFew = count(DB::getQueryLog());
        DB::flushQueryLog();

        for ($i = 0; $i < 8; $i++) {
            [$e, $s] = $this->enrollWithSection($student, "資格{$i}", "教材{$i}");
            $other = $this->makeConversation($student, ['enrollment_id' => $e->id, 'section_id' => $s->id]);
            AiChatMessage::factory()->count(2)->inConversation($other)->create();
        }
        AiChatMessage::factory()->count(10)->inConversation($conversation)->create();
        DB::flushQueryLog();

        $this->get(route('ai-chat.conversations.show', $conversation))->assertOk();
        $queriesMany = count(DB::getQueryLog());

        $this->assertSame($queriesFew, $queriesMany);
    }

    // ---- update ----

    public function test_update_changes_title_and_marks_it_as_manually_edited(): void
    {
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student, ['title' => '元のタイトル']);

        $this->actingAs($student)
            ->patch(route('ai-chat.conversations.update', $conversation), ['title' => '整理したタイトル'])
            ->assertRedirect(route('ai-chat.conversations.show', $conversation));

        $conversation->refresh();
        $this->assertSame('整理したタイトル', $conversation->title);
        $this->assertNotNull($conversation->title_edited_at);
    }

    public function test_update_validates_title(): void
    {
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student, ['title' => '元のタイトル']);

        $this->actingAs($student)->patchJson(route('ai-chat.conversations.update', $conversation), ['title' => ''])
            ->assertJsonValidationErrors('title');
        $this->actingAs($student)->patchJson(route('ai-chat.conversations.update', $conversation), ['title' => str_repeat('あ', 101)])
            ->assertJsonValidationErrors('title');
        $this->actingAs($student)->patchJson(route('ai-chat.conversations.update', $conversation), ['title' => str_repeat('あ', 100)])
            ->assertOk();
    }

    // ---- destroy ----

    public function test_destroy_deletes_conversation_with_messages(): void
    {
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student);
        AiChatMessage::factory()->count(3)->inConversation($conversation)->create();
        $keep = $this->makeConversation($student);

        $this->actingAs($student)
            ->delete(route('ai-chat.conversations.destroy', $conversation))
            ->assertRedirect(route('ai-chat.index'));

        $this->assertDatabaseMissing('ai_chat_conversations', ['id' => $conversation->id]);
        $this->assertDatabaseCount('ai_chat_messages', 0);
        $this->assertDatabaseHas('ai_chat_conversations', ['id' => $keep->id]);
    }

    public function test_destroy_json_returns_no_content(): void
    {
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student);

        $this->actingAs($student)
            ->deleteJson(route('ai-chat.conversations.destroy', $conversation))
            ->assertNoContent();
    }

    public function test_section_model_is_untouched_by_conversation_deletion(): void
    {
        $student = $this->makeStudent();
        [, $section] = $this->enrollWithSection($student);
        $conversation = $this->makeConversation($student, ['section_id' => $section->id]);

        $this->actingAs($student)->delete(route('ai-chat.conversations.destroy', $conversation));

        $this->assertNotNull(Section::query()->find($section->id));
    }
}
