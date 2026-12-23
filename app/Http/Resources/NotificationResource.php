<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\NotificationDestinationResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * 通知ポップオーバー用の通知 1 件の Resource。
 * `data`(JSON)の生の中身は露出せず、画面に必要なキーだけを明示して返す。
 *
 * @mixin DatabaseNotification
 */
class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = is_array($this->data) ? $this->data : [];

        return [
            'id' => $this->id,
            'type' => $data['notification_type'] ?? null,
            'title' => $data['title'] ?? '通知',
            'message' => $data['message'] ?? ($data['body_preview'] ?? ''),
            'url' => app(NotificationDestinationResolver::class)->resolve($this->resource),
            'is_unread' => $this->read_at === null,
            'read_at' => $this->read_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'created_at_human' => $this->created_at?->diffForHumans() ?? '',
        ];
    }
}
