<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use Illuminate\Notifications\DatabaseNotification;

/**
 * 通知 1 件を既読にし、クリック後の遷移先(アプリ内の相対パス)を返すユースケース。
 *
 * 認可(自分宛か)は FormRequest 側で判定済みの前提。既読済みの通知を再度押しても既読時刻は上書きしない。
 * 遷移先 `data.url` が無い / アプリ外を指す(`//host` や絶対 URL)場合は、オープンリダイレクトを避けて通知一覧へ戻す。
 */
final class MarkAsReadAction
{
    public function __invoke(DatabaseNotification $notification): string
    {
        $notification->markAsRead();

        $url = is_array($notification->data) ? ($notification->data['url'] ?? null) : null;

        if (is_string($url) && str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return $url;
        }

        return route('notifications.index', absolute: false);
    }
}
