<?php

declare(strict_types=1);

namespace App\Notifications\Announcement;

use App\Models\Announcement;
use App\Notifications\AppNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * 管理者お知らせを受講生へ届ける通知。
 *
 * - 遷移先は通知詳細ページ。URL に通知 ID を含むため、`payload()` は ID 採番後(送信時)に呼ぶ
 * - `body` は通知詳細ページで全文を表示するために持つ(一覧は要約の `message`)
 * - メールは全文をプレーンテキストのまま改行を保って送る。`MailMessage::line()` は改行を空白にまとめ、
 *   Markdown として解釈するため、専用のビューを使う
 */
final class AdminAnnouncementNotification extends AppNotification
{
    public function __construct(private readonly Announcement $announcement) {}

    /**
     * @return array{notification_type: string, title: string, message: string, body: string, url: string}
     */
    public function payload(): array
    {
        return [
            'notification_type' => 'admin_announcement',
            'title' => $this->announcement->title,
            'message' => Str::limit(Str::squish($this->announcement->body), 80),
            'body' => $this->announcement->body,
            'url' => route('notifications.show', $this->id, false),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $payload = $this->payload();

        return (new MailMessage)
            ->subject('【Certify LMS】'.$payload['title'])
            ->view(['emails.announcement', 'emails.announcement-text'], [
                'recipientName' => $notifiable->name ?? '',
                'title' => $payload['title'],
                'body' => $payload['body'],
                'url' => url($payload['url']),
            ]);
    }
}
