<?php

declare(strict_types=1);

namespace App\Services\AiChat;

/**
 * 生成 AI の応答 1 件(本文 + 運用観測メタデータ)。
 */
final readonly class AiChatReply
{
    public function __construct(
        public string $content,
        public string $model,
        public ?int $inputTokens,
        public ?int $outputTokens,
    ) {}
}
