<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use App\Services\NotificationDestinationResolver;
use Illuminate\Notifications\DatabaseNotification;

/**
 * 通知 1 件を既読にし、クリック後の遷移先(アプリ内の相対パス)を返すユースケース。
 *
 * 認可(自分宛か)は FormRequest 側で判定済みの前提。既読済みの通知を再度押しても既読時刻は上書きしない。
 * 遷移先の決定(オープンリダイレクト対策を含む)は NotificationDestinationResolver に委ねる。
 */
final class MarkAsReadAction
{
    public function __construct(private readonly NotificationDestinationResolver $destination) {}

    public function __invoke(DatabaseNotification $notification): string
    {
        $notification->markAsRead();

        return $this->destination->resolve($notification);
    }
}
