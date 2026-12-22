<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\AiChatConversationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * AI 相談の会話。受講生(owner)1 人に属し、教材(Section)や受講中の資格(Enrollment)を文脈として持てる。
 * section_id が NULL の会話は「教材によらない会話」。同じ Section の会話は (user_id, section_id) で 1 件に保つ。
 *
 * 関連: User(owner) / Enrollment(文脈の資格) / Section(文脈の教材) / AiChatMessage(やり取り)
 */
class AiChatConversation extends Model
{
    /** @use HasFactory<AiChatConversationFactory> */
    use HasFactory, HasUlids;

    public const DEFAULT_TITLE = '新しい相談';

    protected $fillable = [
        'user_id',
        'enrollment_id',
        'section_id',
        'title',
        'title_edited_at',
        'last_message_at',
    ];

    protected $casts = [
        'title_edited_at' => 'datetime',
        'last_message_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Enrollment, $this>
     */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /**
     * @return HasMany<AiChatMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(AiChatMessage::class, 'conversation_id')->orderBy('created_at')->orderBy('id');
    }

    /**
     * 画面(JS)へ返す会話の JSON 表現。
     *
     * @return array<string, mixed>
     */
    public function toChatPayload(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'section_id' => $this->section_id,
            'enrollment_id' => $this->enrollment_id,
            'last_message_at' => $this->last_message_at?->toIso8601String(),
        ];
    }
}
