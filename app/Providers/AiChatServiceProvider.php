<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\AiChat\FakeAiChatClient;
use App\Services\AiChat\GeminiAiChatClient;
use App\Services\Contracts\AiChatClient;
use Illuminate\Support\ServiceProvider;

/**
 * AI 相談の依存登録を担う ServiceProvider。
 *
 * 生成 AI クライアント(AiChatClient)の実装を `config('ai-chat.driver')` で切り替える。
 * 'fake' なら実 API に接続しないフェイク、それ以外は Gemini。呼び出し側(Action / Service)は実装を知らない。
 */
final class AiChatServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AiChatClient::class, fn (): AiChatClient => config('ai-chat.driver') === 'fake'
            ? new FakeAiChatClient
            : new GeminiAiChatClient);
    }
}
