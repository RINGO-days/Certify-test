<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * アプリ内通知(database)+ メールの共通基底。通知種別ごとに `payload()` だけを実装する。
 *
 * - 同期送信(`ShouldQueue` は実装しない)。送信と失敗時のログは NotificationDispatchService が担う
 * - `data` は通知一覧 Blade(`notifications/_partials/notification-row`)が読むキーに合わせる:
 *   `notification_type`(アイコン出し分け)/ `title` / `message`
 *   加えて `url`(クリック時の遷移先。アプリ内の相対パスのみ)を持つ
 */
abstract class AppNotification extends Notification
{
    /**
     * @return array{notification_type: string, title: string, message: string, url: string}
     */
    abstract public function payload(): array;

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * @return array{notification_type: string, title: string, message: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        return $this->payload();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $payload = $this->payload();

        return (new MailMessage)
            ->subject('【Certify LMS】'.$payload['title'])
            ->greeting(($notifiable->name ?? '').' さん')
            ->line($payload['message'])
            ->action('画面を開く', url($payload['url']))
            ->line('このメールは Certify LMS からの自動通知です。')
            ->salutation('Certify LMS 運営チーム');
    }
}
