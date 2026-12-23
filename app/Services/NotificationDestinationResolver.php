<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Notifications\DatabaseNotification;

/**
 * 通知クリック後の遷移先(アプリ内の相対パス)を決める。Web の既読化と JSON API で同じ判定を使う。
 *
 * `data.url` が無い / アプリ外を指す(`//host` や絶対 URL)場合は、オープンリダイレクトを避けて通知一覧へ戻す。
 */
final class NotificationDestinationResolver
{
    public function resolve(DatabaseNotification $notification): string
    {
        $url = is_array($notification->data) ? ($notification->data['url'] ?? null) : null;

        if (is_string($url) && str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return $url;
        }

        return route('notifications.index', absolute: false);
    }
}
