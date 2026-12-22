<?php

declare(strict_types=1);

namespace App\Exceptions\AiChat;

use RuntimeException;
use Throwable;

/**
 * 生成 AI(Gemini)との通信に失敗したときの例外。タイムアウト・接続失敗・上流のエラー応答・空応答を表す。
 * HTTP レスポンスへは Action が 502 + upstream_status に変換するため、HttpException は継承しない。
 */
final class AiChatUpstreamException extends RuntimeException
{
    /**
     * @param int|null $upstreamStatus 上流の HTTP ステータス(通信自体が失敗した場合は null)
     */
    public function __construct(
        string $message,
        public readonly ?int $upstreamStatus = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * ai_chat_messages.error_detail に残す文字列。ステータスコードを含める(Blade が 429 / 5xx を見て案内文を出し分ける)。
     */
    public function detail(): string
    {
        $prefix = $this->upstreamStatus !== null ? 'HTTP '.$this->upstreamStatus.': ' : '';

        return mb_substr($prefix.$this->getMessage(), 0, 500);
    }
}
