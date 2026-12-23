<?php

declare(strict_types=1);

namespace App\Http\Requests\MeetingQuota;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 購入選択画面 / 決済完了画面の表示リクエスト。学習中の受講生のみ。
 * 決済完了画面の `session_id` は Stripe が戻り URL に付けるクエリで、購入内容の表示にだけ使う。
 */
class CheckoutShowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('purchase-meeting-quota') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'session_id' => ['nullable', 'string', 'max:255'],
        ];
    }
}
