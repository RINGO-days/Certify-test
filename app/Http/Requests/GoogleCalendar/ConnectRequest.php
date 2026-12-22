<?php

declare(strict_types=1);

namespace App\Http\Requests\GoogleCalendar;

use App\Models\GoogleCredential;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Google 連携の開始(認可画面へのリダイレクト)リクエスト。コーチ本人のみ。
 *
 * `redirect_path` は連携完了後に戻る画面。値の安全性(サイト内の相対パスか)は StartConnectionAction で検査する。
 */
class ConnectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('connect', GoogleCredential::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'redirect_path' => ['nullable', 'string', 'max:255'],
        ];
    }
}
