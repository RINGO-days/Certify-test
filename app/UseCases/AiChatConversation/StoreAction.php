<?php

declare(strict_types=1);

namespace App\UseCases\AiChatConversation;

use App\Exceptions\AiChat\AiChatDailyLimitExceededException;
use App\Exceptions\AiChat\AiChatUnavailableException;
use App\Models\AiChatConversation;
use App\Models\Section;
use App\Models\User;
use App\Services\AiChat\StoreConversationResult;
use App\Services\AiChatContextService;
use App\Services\Contracts\AiChatClient;
use App\UseCases\AiChatMessage\StoreAction as SendMessageAction;

/**
 * AI 相談の会話を新規作成する(または既存の会話を再開する)ユースケース。
 *
 * - section_id 付き(教材から開始): 同じ Section の会話が既にあれば新規作成せずそれを返す(会話の乱立を防ぐ)
 * - section_id なし: 常に新規作成。文脈は受講中の資格(デフォルト受講登録)
 * - message 付き(新規会話モーダル): 会話を用意したあと最初の質問を送信して AI 応答まで保存する
 */
final class StoreAction
{
    public function __construct(
        private readonly AiChatContextService $context,
        private readonly AiChatClient $client,
        private readonly SendMessageAction $sendMessage,
    ) {}

    /**
     * @param array{section_id?: string|null, message?: string|null, source?: string|null} $validated AiChatConversation/StoreRequest::rules() で検証済
     *
     * @throws AiChatUnavailableException 最初の質問があるのに API キーが未設定
     */
    public function __invoke(User $user, array $validated): StoreConversationResult
    {
        $message = $validated['message'] ?? null;

        // 最初の質問を送れない環境では、会話だけ作って終わりにせず、先に「利用できない」を案内する
        if ($message !== null && ! $this->client->isConfigured()) {
            throw new AiChatUnavailableException;
        }

        [$conversation, $created] = $this->resolveConversation($user, $validated['section_id'] ?? null);

        $sendResult = null;
        if ($message !== null) {
            try {
                $sendResult = ($this->sendMessage)($user, $conversation, $message);
            } catch (AiChatDailyLimitExceededException $e) {
                // 質問を 1 件も保存できなかった(上限超過)ので、今作った空の会話は残さない
                if ($created) {
                    $conversation->delete();
                }

                throw $e;
            }
        }

        return new StoreConversationResult($conversation, $created, $sendResult);
    }

    /**
     * @return array{0: AiChatConversation, 1: bool}
     */
    private function resolveConversation(User $user, ?string $sectionId): array
    {
        if ($sectionId === null) {
            return [AiChatConversation::create([
                'user_id' => $user->id,
                'enrollment_id' => $this->context->defaultEnrollment($user)?->id,
                'title' => AiChatConversation::DEFAULT_TITLE,
                'last_message_at' => now(),
            ]), true];
        }

        $existing = AiChatConversation::query()
            ->where('user_id', $user->id)
            ->where('section_id', $sectionId)
            ->orderByDesc('last_message_at')
            ->first();
        if ($existing !== null) {
            return [$existing, false];
        }

        $section = Section::query()->findOrFail($sectionId);

        return [AiChatConversation::create([
            'user_id' => $user->id,
            'enrollment_id' => $this->context->enrollmentForSection($user, $section)?->id,
            'section_id' => $section->id,
            'title' => $section->title,
            'last_message_at' => now(),
        ]), true];
    }
}
