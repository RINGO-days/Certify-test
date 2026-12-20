<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

/**
 * 通知テスト共通のデータ作成ヘルパー(アプリ内通知の直接投入)。
 */
trait NotificationTestHelpers
{
    /**
     * @param array<string, mixed> $data 通知の `data`(未指定項目は既定値で補う)
     */
    protected function makeNotification(User $user, array $data = [], bool $read = false, ?\DateTimeInterface $createdAt = null): DatabaseNotification
    {
        $createdAt ??= now();

        return DatabaseNotification::query()->create([
            'id' => strtolower((string) Str::ulid()),
            'type' => 'App\\Notifications\\Chat\\ChatMessageReceivedNotification',
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->getKey(),
            'data' => array_merge([
                'notification_type' => 'chat_message_received',
                'title' => 'テスト通知',
                'message' => 'テスト通知の本文',
                'url' => '/chat-rooms/dummy',
            ], $data),
            'read_at' => $read ? $createdAt : null,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}
