<?php

declare(strict_types=1);

namespace App\Http\Requests\Profile;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 本人のプロフィール更新リクエスト。
 *
 * 固定面談 URL(`meeting_url`)はコーチのみ検証対象にする。それ以外のロールが送っても `validated()` に含まれない。
 * メール / ロール / ステータスはルールに含めないため、この画面からは変更できない。
 */
class UpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:50'],
            'bio' => ['nullable', 'string', 'max:1000'],
        ];

        if ($this->user()->role === UserRole::Coach) {
            $rules['meeting_url'] = ['required', 'string', 'url:http,https', 'max:500'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => '氏名',
            'bio' => '自己紹介',
            'meeting_url' => '固定面談 URL',
        ];
    }

    /**
     * ブラウザは改行を CRLF で送るため、画面の文字数カウンタ(改行 1 文字)と検証の数え方を揃える。
     */
    protected function prepareForValidation(): void
    {
        $bio = $this->input('bio');

        if (is_string($bio)) {
            $this->merge(['bio' => str_replace("\r\n", "\n", $bio)]);
        }
    }
}
