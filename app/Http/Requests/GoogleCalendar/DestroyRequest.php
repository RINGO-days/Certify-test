<?php

declare(strict_types=1);

namespace App\Http\Requests\GoogleCalendar;

use App\Models\GoogleCredential;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Google 連携の解除リクエスト。コーチ本人のみ。
 */
class DestroyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('disconnect', GoogleCredential::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }
}
