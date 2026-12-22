<?php

declare(strict_types=1);

namespace App\UseCases\AiChatMessage;

use App\Enums\AiChatMessageRole;
use App\Enums\AiChatMessageStatus;
use App\Exceptions\AiChat\AiChatDailyLimitExceededException;
use App\Exceptions\AiChat\AiChatUnavailableException;
use App\Exceptions\AiChat\AiChatUpstreamException;
use App\Models\AiChatConversation;
use App\Models\AiChatMessage;
use App\Models\User;
use App\Services\AiChat\SendMessageResult;
use App\Services\AiChatContextService;
use App\Services\AiChatDailyUsageService;
use App\Services\Contracts\AiChatClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * 受講生のメッセージを保存し、AI 応答を同期で取得して保存するユースケース。
 *
 * 1. API キー未設定なら外部通信せずに「利用できない」を返す(何も保存しない)
 * 2. 日次上限を確認して質問を保存する(トランザクション。上限超過なら何も保存しない)
 * 3. トランザクションの外で AI を呼ぶ(DB のロックを握ったまま外部通信を待たない)
 * 4. 応答を保存する。失敗しても質問は残し、assistant 側を status=error で保存する(同じ内容を送り直せる)
 * 5. 最初の応答のあと、タイトルの自動付与を試みる(失敗しても応答の成否に影響させない)
 */
final class StoreAction
{
    public function __construct(
        private readonly AiChatClient $client,
        private readonly AiChatContextService $context,
        private readonly AiChatDailyUsageService $dailyUsage,
    ) {}

    /**
     * @throws AiChatUnavailableException API キー未設定
     * @throws AiChatDailyLimitExceededException 1 日の送信上限に到達
     */
    public function __invoke(User $user, AiChatConversation $conversation, string $content): SendMessageResult
    {
        if (! $this->client->isConfigured()) {
            throw new AiChatUnavailableException;
        }

        $userMessage = DB::transaction(function () use ($user, $conversation, $content): AiChatMessage {
            $this->dailyUsage->consume($user);

            $message = $conversation->messages()->create([
                'role' => AiChatMessageRole::User,
                'status' => AiChatMessageStatus::Completed,
                'content' => $content,
            ]);

            $conversation->forceFill(['last_message_at' => now()]);
            if ($conversation->title === AiChatConversation::DEFAULT_TITLE && $conversation->title_edited_at === null) {
                $conversation->title = $this->titleFromQuestion($content);
            }
            $conversation->save();

            return $message;
        });

        [$assistantMessage, $upstreamStatus] = $this->generateReply($conversation, $userMessage);

        if ($assistantMessage->status === AiChatMessageStatus::Completed) {
            $this->assignTitle($conversation, $content, $assistantMessage->content);
        }

        $conversation->forceFill(['last_message_at' => now()])->save();

        return new SendMessageResult($conversation, $userMessage, $assistantMessage, $upstreamStatus);
    }

    /**
     * @return array{0: AiChatMessage, 1: int|null} 保存した assistant メッセージと、失敗時の上流ステータス(通信失敗は null)
     */
    private function generateReply(AiChatConversation $conversation, AiChatMessage $userMessage): array
    {
        $startedAt = hrtime(true);

        try {
            $reply = $this->client->reply(
                $this->context->systemPrompt($conversation),
                $this->historyFor($conversation, $userMessage),
            );
        } catch (AiChatUpstreamException $e) {
            Log::channel('ai-chat')->warning('ai-chat reply failed', [
                'conversation_id' => $conversation->id,
                'upstream_status' => $e->upstreamStatus,
                'detail' => $e->detail(),
            ]);

            $failed = $conversation->messages()->create([
                'role' => AiChatMessageRole::Assistant,
                'status' => AiChatMessageStatus::Error,
                'content' => '',
                'error_detail' => $e->detail(),
                'model' => (string) config('ai-chat.gemini.model'),
                'response_time_ms' => $this->elapsedMs($startedAt),
            ]);

            return [$failed, $e->upstreamStatus];
        }

        $message = $conversation->messages()->create([
            'role' => AiChatMessageRole::Assistant,
            'status' => AiChatMessageStatus::Completed,
            'content' => $reply->content,
            'model' => $reply->model,
            'input_tokens' => $reply->inputTokens,
            'output_tokens' => $reply->outputTokens,
            'response_time_ms' => $this->elapsedMs($startedAt),
        ]);

        Log::channel('ai-chat')->info('ai-chat reply completed', [
            'conversation_id' => $conversation->id,
            'model' => $message->model,
            'input_tokens' => $message->input_tokens,
            'output_tokens' => $message->output_tokens,
            'response_time_ms' => $message->response_time_ms,
        ]);

        return [$message, null];
    }

    /**
     * AI へ渡す直近のやり取り(古い順、末尾が今回の質問)。失敗した応答は含めない。
     *
     * @return array<int, array{role: 'user'|'assistant', content: string}>
     */
    private function historyFor(AiChatConversation $conversation, AiChatMessage $current): array
    {
        $previous = AiChatMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('id', '!=', $current->id)
            ->where('status', AiChatMessageStatus::Completed->value)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit((int) config('ai-chat.history_limit'))
            ->get()
            ->reverse();

        $messages = [];
        foreach ($previous as $message) {
            $messages[] = ['role' => $message->role->value, 'content' => $message->content];
        }
        $messages[] = ['role' => 'user', 'content' => $current->content];

        return $messages;
    }

    /**
     * 最初の AI 応答のあとに会話タイトルを AI で付け直す。無効化スイッチ OFF・受講生が手動編集済みなら何もしない。
     */
    private function assignTitle(AiChatConversation $conversation, string $question, string $answer): void
    {
        if (! (bool) config('ai-chat.title_generation_enabled') || $conversation->title_edited_at !== null) {
            return;
        }

        $completedReplies = $conversation->messages()
            ->where('role', AiChatMessageRole::Assistant->value)
            ->where('status', AiChatMessageStatus::Completed->value)
            ->count();
        if ($completedReplies !== 1) {
            return;
        }

        try {
            $title = $this->client->generateTitle($question, $answer);
        } catch (Throwable $e) {
            Log::channel('ai-chat')->warning('ai-chat title generation failed', [
                'conversation_id' => $conversation->id,
                'detail' => $e->getMessage(),
            ]);

            return;
        }

        if ($title !== '') {
            $conversation->forceFill(['title' => $title])->save();
        }
    }

    private function titleFromQuestion(string $question): string
    {
        $oneLine = trim((string) preg_replace('/\s+/u', ' ', $question));

        return mb_strimwidth($oneLine, 0, 40, '…');
    }

    private function elapsedMs(int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
