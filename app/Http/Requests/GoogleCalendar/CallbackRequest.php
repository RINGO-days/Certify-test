<?php

declare(strict_types=1);

namespace App\Http\Requests\GoogleCalendar;

use App\Models\GoogleCredential;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Google 認可後のコールバックリクエスト。コーチ本人のみ。
 *
 * 認可成功時は code + state、ユーザーが拒否した場合は error(例: access_denied)が付く。
 * state の検証は CompleteConnectionAction が行う。
 */
class CallbackRequest extends FormRequest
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
            'code' => ['nullable', 'string', 'max:2048'],
            'state' => ['nullable', 'string', 'max:255'],
            'error' => ['nullable', 'string', 'max:255'],
        ];
    }
}
