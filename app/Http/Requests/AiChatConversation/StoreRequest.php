<?php

declare(strict_types=1);

namespace App\Http\Requests\AiChatConversation;

use App\Models\AiChatConversation;
use App\Models\Section;
use App\Services\AiChatContextService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * AI 相談の会話の新規作成(または教材からの再開)リクエスト。
 * section_id は公開済みの Section で、かつ受講生がその資格を受講中のものに限る。
 */
class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', AiChatConversation::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'source' => ['nullable', 'string', Rule::in(['widget', 'full-screen'])],
            'section_id' => ['nullable', 'string', 'size:26'],
            'message' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $sectionId = $this->input('section_id');
            if ($sectionId === null || $validator->errors()->has('section_id')) {
                return;
            }

            $section = Section::query()->published()->find($sectionId);
            if ($section === null || app(AiChatContextService::class)->enrollmentForSection($this->user(), $section) === null) {
                $validator->errors()->add('section_id', '指定された教材は相談の文脈に使えません。');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'section_id' => '教材',
            'message' => '最初の質問',
        ];
    }
}
