<?php

declare(strict_types=1);

namespace Tests\Feature\Http\AiChat;

use App\Enums\AiChatMessageStatus;
use App\Models\AiChatConversation;
use App\Models\AiChatDailyUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\AiChatTestHelpers;
use Tests\TestCase;

/**
 * POST /ai-chat/conversations/{conversation}/messages: 質問の保存と AI 応答の同期取得、失敗時の挙動、日次上限、API キー未設定。
 * AI クライアントはフェイク(phpunit.xml の AI_CHAT_DRIVER=fake)。
 */
class SendMessageTest extends TestCase
{
    use AiChatTestHelpers;
    use RefreshDatabase;

    public function test_sending_saves_both_messages_and_returns_them(): void
    {
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student);

        $this->actingAs($student)
            ->postJson(route('ai-chat.conversations.messages.store', $conversation), ['content' => '二分探索木とは?'])
            ->assertOk()
            ->assertJsonPath('user_message.role', 'user')
            ->assertJsonPath('user_message.content', '二分探索木とは?')
            ->assertJsonPath('assistant_message.role', 'assistant')
            ->assertJsonPath('assistant_message.status', 'completed')
            ->assertJsonPath('conversation.id', $conversation->id)
            ->assertJsonStructure(['assistant_message' => ['id', 'content', 'model', 'response_time_ms', 'output_tokens', 'created_at']]);

        $this->assertSame(2, $conversation->messages()->count());
    }

    public function test_assistant_message_records_operational_metadata(): void
    {
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student);

        $this->actingAs($student)
            ->postJson(route('ai-chat.conversations.messages.store', $conversation), ['content' => 'こんにちは'])
            ->assertOk();

        $assistant = $conversation->messages()->where('role', 'assistant')->firstOrFail();
        $this->assertSame('fake-model', $assistant->model);
        $this->assertNotNull($assistant->input_tokens);
        $this->assertNotNull($assistant->output_tokens);
        $this->assertNotNull($assistant->response_time_ms);
    }

    public function test_content_is_required_and_limited_to_2000_characters(): void
    {
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student);
        $url = route('ai-chat.conversations.messages.store', $conversation);

        $this->actingAs($student)->postJson($url, ['content' => ''])->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->actingAs($student)->postJson($url, [])->assertUnprocessable();
        $this->actingAs($student)->postJson($url, ['content' => str_repeat('あ', 2001)])->assertUnprocessable();

        $this->assertDatabaseCount('ai_chat_messages', 0);

        $this->actingAs($student)->postJson($url, ['content' => str_repeat('あ', 2000)])->assertOk();
    }

    public function test_ai_failure_keeps_the_question_and_returns_502_with_upstream_status(): void
    {
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student);

        $this->actingAs($student)
            ->postJson(route('ai-chat.conversations.messages.store', $conversation), ['content' => '教えて [fake-503]'])
            ->assertStatus(502)
            ->assertJsonPath('upstream_status', 503)
            ->assertJsonPath('user_message.content', '教えて [fake-503]')
            ->assertJsonPath('assistant_message.status', 'error');

        $this->assertSame(2, $conversation->messages()->count());
        $error = $conversation->messages()->where('role', 'assistant')->firstOrFail();
        $this->assertSame(AiChatMessageStatus::Error, $error->status);
        $this->assertSame('', $error->content);
        $this->assertStringContainsString('503', (string) $error->error_detail);

        // 同じ内容を送り直して再質問できる
        $this->actingAs($student)
            ->postJson(route('ai-chat.conversations.messages.store', $conversation), ['content' => '教えて'])
            ->assertOk();
        $this->assertSame(4, $conversation->messages()->count());
    }

    public function test_connection_failure_returns_502_without_upstream_status(): void
    {
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student);

        $this->actingAs($student)
            ->postJson(route('ai-chat.conversations.messages.store', $conversation), ['content' => '[fake-error]'])
            ->assertStatus(502)
            ->assertJsonPath('upstream_status', null);

        $this->assertSame(2, $conversation->messages()->count());
    }

    public function test_daily_limit_blocks_with_429_and_resets_next_day(): void
    {
        config(['ai-chat.daily_limit' => 2]);
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student);
        $url = route('ai-chat.conversations.messages.store', $conversation);

        $this->actingAs($student)->postJson($url, ['content' => '1 回目'])->assertOk();
        // 失敗した送信も 1 回として数える
        $this->actingAs($student)->postJson($url, ['content' => '2 回目 [fake-503]'])->assertStatus(502);
        $this->actingAs($student)->postJson($url, ['content' => '3 回目'])->assertStatus(429);

        $this->assertSame(4, $conversation->messages()->count()); // 3 回目は何も保存されない

        $this->travel(1)->day();
        $this->actingAs($student)->postJson($url, ['content' => '翌日'])->assertOk();
    }

    public function test_daily_limit_is_per_student_and_not_reset_by_deleting_conversations(): void
    {
        config(['ai-chat.daily_limit' => 1]);
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student);

        $this->actingAs($student)
            ->postJson(route('ai-chat.conversations.messages.store', $conversation), ['content' => 'a'])
            ->assertOk();
        $this->actingAs($student)->deleteJson(route('ai-chat.conversations.destroy', $conversation))->assertNoContent();

        $next = $this->makeConversation($student);
        $this->actingAs($student)
            ->postJson(route('ai-chat.conversations.messages.store', $next), ['content' => 'b'])
            ->assertStatus(429);

        $otherStudent = $this->makeStudent();
        $this->actingAs($otherStudent)
            ->postJson(route('ai-chat.conversations.messages.store', $this->makeConversation($otherStudent)), ['content' => 'c'])
            ->assertOk();
        $this->assertSame(1, AiChatDailyUsage::query()->where('user_id', $student->id)->value('count'));
    }

    public function test_missing_api_key_returns_503_without_saving_or_calling_gemini(): void
    {
        Http::fake();
        config(['ai-chat.driver' => 'gemini', 'ai-chat.gemini.api_key' => null]);
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student);

        $this->actingAs($student)
            ->postJson(route('ai-chat.conversations.messages.store', $conversation), ['content' => 'こんにちは'])
            ->assertStatus(503)
            ->assertJsonPath('message', fn (string $m) => str_contains($m, 'API キー'));

        $this->assertDatabaseCount('ai_chat_messages', 0);
        $this->assertDatabaseCount('ai_chat_daily_usages', 0);
        Http::assertNothingSent();
    }

    public function test_html_post_redirects_back_to_the_conversation(): void
    {
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student);

        $this->actingAs($student)
            ->post(route('ai-chat.conversations.messages.store', $conversation), ['content' => 'こんにちは'])
            ->assertRedirect(route('ai-chat.conversations.show', $conversation));
    }

    public function test_title_is_generated_after_first_reply_but_not_over_a_manual_edit(): void
    {
        $student = $this->makeStudent();
        $auto = $this->makeConversation($student, ['title' => AiChatConversation::DEFAULT_TITLE]);
        $edited = $this->makeConversation($student, ['title' => '自分で付けた題', 'title_edited_at' => now()]);

        $this->actingAs($student)
            ->postJson(route('ai-chat.conversations.messages.store', $auto), ['content' => '二分探索木とは?'])
            ->assertOk()
            ->assertJsonPath('conversation.title', '相談: 二分探索木とは?');
        $this->actingAs($student)
            ->postJson(route('ai-chat.conversations.messages.store', $edited), ['content' => '二分探索木とは?'])
            ->assertOk()
            ->assertJsonPath('conversation.title', '自分で付けた題');

        // 2 回目以降のやり取りでは付け直さない
        $this->actingAs($student)
            ->postJson(route('ai-chat.conversations.messages.store', $auto), ['content' => '別の質問'])
            ->assertJsonPath('conversation.title', '相談: 二分探索木とは?');
    }

    public function test_title_falls_back_to_question_when_generation_is_disabled(): void
    {
        config(['ai-chat.title_generation_enabled' => false]);
        $student = $this->makeStudent();
        $conversation = $this->makeConversation($student, ['title' => AiChatConversation::DEFAULT_TITLE]);

        $this->actingAs($student)
            ->postJson(route('ai-chat.conversations.messages.store', $conversation), ['content' => '二分探索木とは?'])
            ->assertOk()
            ->assertJsonPath('conversation.title', '二分探索木とは?');
    }
}
