<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * 業務イベントの当事者へ、アプリ内通知とメールを同期で送る。
 *
 * - 受信対象外のユーザー(`NotificationRecipientService`)には、どちらのチャネルも送らない
 * - 業務操作のトランザクションに乗っている場合はコミット後に送る(ロールバックされた操作の通知を出さない)
 * - 通知の失敗で業務操作を落とさない: チャネル × 受信者ごとに例外を捕捉し、握りつぶさずログに残す。
 *   アプリ内通知とメールは別々に送るので、メール送信に失敗してもアプリ内通知は残る
 * - 通知 ID は ULID(プロジェクト規約)。受信者ごとに通知を複製して別 ID を採番する
 */
final class NotificationDispatchService
{
    private const CHANNELS = ['database', 'mail'];

    public function __construct(private readonly NotificationRecipientService $recipients) {}

    /**
     * @param iterable<User> $recipients 通知先の候補(受信対象外は内部で除外する)
     */
    public function send(iterable $recipients, AppNotification $notification): void
    {
        $targets = $this->recipients->filter($recipients);

        if ($targets->isEmpty()) {
            return;
        }

        DB::afterCommit(function () use ($targets, $notification): void {
            foreach ($targets as $user) {
                $this->sendTo($user, $notification);
            }
        });
    }

    private function sendTo(User $user, AppNotification $notification): void
    {
        $instance = clone $notification;
        $instance->id = strtolower((string) Str::ulid());

        foreach (self::CHANNELS as $channel) {
            try {
                $user->notifyNow($instance, [$channel]);
            } catch (Throwable $e) {
                Log::error('通知の送信に失敗しました。', [
                    'channel' => $channel,
                    'notification' => $notification::class,
                    'notification_id' => $instance->id,
                    'user_id' => $user->id,
                    'exception' => $e,
                ]);
            }
        }
    }
}
