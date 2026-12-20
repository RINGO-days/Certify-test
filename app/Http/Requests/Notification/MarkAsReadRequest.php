<?php

declare(strict_types=1);

namespace App\Http\Requests\Notification;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Notifications\DatabaseNotification;

/**
 * 通知 1 件の既読化リクエスト。自分宛の通知のみ(他人宛は 403)。
 */
class MarkAsReadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $notification = $this->route('notification');

        return $notification instanceof DatabaseNotification
            && ($this->user()?->can('markAsRead', $notification) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }
}
