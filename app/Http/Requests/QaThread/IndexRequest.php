<?php

declare(strict_types=1);

namespace App\Http\Requests\QaThread;

use App\Enums\QaThreadStatus;
use App\Models\QaThread;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 質問掲示板一覧の絞り込み(資格 / 解決状態 / キーワード)リクエスト。公開側・管理者側で共用する。
 */
class IndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', QaThread::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'certification_id' => ['nullable', 'string', 'max:26'],
            'status' => ['nullable', 'string', Rule::in(array_column(QaThreadStatus::cases(), 'value'))],
            'keyword' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * Blade が文字列比較で使うため、未指定は空文字に正規化する。
     *
     * @return array{certification_id: string, status: string, keyword: string}
     */
    public function filters(): array
    {
        $validated = $this->validated();

        return [
            'certification_id' => (string) ($validated['certification_id'] ?? ''),
            'status' => (string) ($validated['status'] ?? ''),
            'keyword' => (string) ($validated['keyword'] ?? ''),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'certification_id' => '資格',
            'status' => '解決状態',
            'keyword' => 'キーワード',
        ];
    }
}
