<?php

declare(strict_types=1);

namespace App\Http\Requests\Notification;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Validation\Rule;

/**
 * 通知一覧(全件 / 未読のみのタブ)リクエスト。認証ユーザーなら誰でも自分宛の一覧を開ける。
 */
class IndexRequest extends FormRequest
{
    public const TAB_ALL = 'all';

    public const TAB_UNREAD = 'unread';

    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', DatabaseNotification::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'tab' => ['nullable', 'string', Rule::in([self::TAB_ALL, self::TAB_UNREAD])],
        ];
    }

    /**
     * Blade の `<x-tabs>` が文字列比較で使うため、未指定は全件に正規化する。
     */
    public function tab(): string
    {
        return (string) ($this->validated('tab') ?: self::TAB_ALL);
    }
}
