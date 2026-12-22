<?php

declare(strict_types=1);

namespace App\Http\Requests\AiChatConversation;

use Illuminate\Foundation\Http\FormRequest;

/**
 * AI 相談の会話タイトル更新リクエスト(会話オーナーのみ)。
 */
class UpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('conversation')) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'タイトル',
        ];
    }
}
