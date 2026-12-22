<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiChatMessageRole;
use App\Enums\AiChatMessageStatus;
use Database\Factories\AiChatMessageFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * AI 相談の 1 メッセージ(受講生の質問 or AI の応答)。
 * AI 応答には運用観測メタデータ(model / input_tokens / output_tokens / response_time_ms)を残す。
 * 応答生成に失敗した場合は status=error・content は空で、原因を error_detail に残す(受講生の質問は消さない)。
 *
 * 関連: AiChatConversation(親)
 */
class AiChatMessage extends Model
{
    /** @use HasFactory<AiChatMessageFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'conversation_id',
        'role',
        'status',
        'content',
        'error_detail',
        'model',
        'input_tokens',
        'output_tokens',
        'response_time_ms',
    ];

    protected $casts = [
        'role' => AiChatMessageRole::class,
        'status' => AiChatMessageStatus::class,
        'input_tokens' => 'integer',
        'output_tokens' => 'integer',
        'response_time_ms' => 'integer',
    ];

    /**
     * @return BelongsTo<AiChatConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiChatConversation::class, 'conversation_id');
    }

    /**
     * エラー応答を受講生へ見せる案内文。error_detail に含まれる上流ステータスで出し分ける
     * (Blade の message-bubble と同じ分岐)。エラーでなければ null。
     */
    public function errorMessage(): ?string
    {
        if ($this->status !== AiChatMessageStatus::Error) {
            return null;
        }

        $detail = (string) $this->error_detail;

        return match (true) {
            str_contains($detail, '429') => 'Gemini API のリクエスト制限に達しました。1 分ほど待って再試行してください。',
            str_contains($detail, '500') || str_contains($detail, '502') || str_contains($detail, '503') => 'Gemini API が一時的に応答していません。少し待って再試行してください。',
            default => 'AI が応答できませんでした。しばらく時間をおいて再試行してください。',
        };
    }

    /**
     * 画面(JS)へ返すメッセージの JSON 表現。エラー応答は content が空のため、案内文を入れて返す。
     *
     * @return array<string, mixed>
     */
    public function toChatPayload(): array
    {
        return [
            'id' => $this->id,
            'role' => $this->role->value,
            'content' => $this->status === AiChatMessageStatus::Error ? $this->errorMessage() : $this->content,
            'status' => $this->status->value,
            'model' => $this->model,
            'response_time_ms' => $this->response_time_ms,
            'output_tokens' => $this->output_tokens,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
