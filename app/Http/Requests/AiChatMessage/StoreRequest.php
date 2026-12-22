<?php

declare(strict_types=1);

namespace App\Http\Requests\AiChatMessage;

use Illuminate\Foundation\Http\FormRequest;

/**
 * AI 相談のメッセージ送信リクエスト(会話オーナーのみ)。本文は 1〜2000 文字。
 */
class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('sendMessage', $this->route('conversation')) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'content' => '質問',
        ];
    }
}
