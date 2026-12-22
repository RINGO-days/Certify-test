<?php

declare(strict_types=1);

namespace App\UseCases\Meeting;

use App\Console\Commands\Mentoring\SendMeetingRemindersCommand;
use App\Enums\MeetingReminderWindow;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\MeetingReminderDelivery;
use App\Models\User;
use App\Notifications\Meeting\MeetingReminderNotification;
use App\Services\NotificationDispatchService;
use App\Services\NotificationRecipientService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * 予約済み面談の当事者へ、前日 / 1 時間前のリマインダー(アプリ内 + メール)を送る。
 *
 * 受信者 × チャネルごとに「送信済み記録の INSERT → 送信」を 1 トランザクションで行う。
 *
 * - 多重起動: 後発は UNIQUE 制約で先行のコミットを待ち、重複としてスキップする
 * - 送信失敗: 記録がロールバックされるため、対象期間内の次回実行で失敗分だけが再送される
 *
 * @see SendMeetingRemindersCommand
 */
final class SendRemindersAction
{
    public function __construct(
        private readonly NotificationDispatchService $dispatcher,
        private readonly NotificationRecipientService $recipients,
    ) {}

    /**
     * @return array{sent: int, failed: int} 受信者 × チャネル単位の件数
     */
    public function __invoke(MeetingReminderWindow $window): array
    {
        $result = ['sent' => 0, 'failed' => 0];

        $this->targetMeetings($window)
            ->with([
                'coach',
                'student',
                'reminderDeliveries' => fn ($query) => $query->where('window', $window->value),
            ])
            ->chunkById(100, function ($meetings) use ($window, &$result): void {
                foreach ($meetings as $meeting) {
                    $this->remind($meeting, $window, $result);
                }
            });

        return $result;
    }

    /**
     * @return Builder<Meeting>
     */
    private function targetMeetings(MeetingReminderWindow $window): Builder
    {
        $query = Meeting::query()->where('status', MeetingStatus::Reserved->value);

        return match ($window) {
            MeetingReminderWindow::Eve => $query->whereBetween('scheduled_at', [
                now()->addDay()->startOfDay(),
                now()->addDay()->endOfDay(),
            ]),
            MeetingReminderWindow::OneHourBefore => $query
                ->where('scheduled_at', '>', now())
                ->where('scheduled_at', '<=', now()->addHour()),
        };
    }

    /**
     * @param array{sent: int, failed: int} $result
     */
    private function remind(Meeting $meeting, MeetingReminderWindow $window, array &$result): void
    {
        $delivered = $meeting->reminderDeliveries
            ->mapWithKeys(fn (MeetingReminderDelivery $d): array => [$d->user_id.':'.$d->channel => true]);

        // 論理削除されたユーザーはリレーションが null になるため除外する
        $users = $this->recipients->filter(array_filter([$meeting->student, $meeting->coach]));

        foreach ($users as $user) {
            foreach (NotificationDispatchService::CHANNELS as $channel) {
                if ($delivered->has($user->id.':'.$channel)) {
                    continue;
                }

                $this->deliver($meeting, $window, $user, $channel, $result);
            }
        }
    }

    /**
     * @param array{sent: int, failed: int} $result
     */
    private function deliver(Meeting $meeting, MeetingReminderWindow $window, User $user, string $channel, array &$result): void
    {
        try {
            DB::transaction(function () use ($meeting, $window, $user, $channel): void {
                MeetingReminderDelivery::create([
                    'meeting_id' => $meeting->id,
                    'user_id' => $user->id,
                    'window' => $window,
                    'channel' => $channel,
                ]);

                $notification = new MeetingReminderNotification($meeting, $window);

                if (! $this->dispatcher->sendOnChannel($user, $notification, $channel)) {
                    // 送信済み記録を取り消して、次回実行の再送対象に残す(原因は送信側でログ済み)
                    throw new RuntimeException('面談リマインダーの送信に失敗しました。');
                }
            });

            $result['sent']++;
        } catch (UniqueConstraintViolationException) {
            // 並行して起動した実行が送信済み
        } catch (Throwable $e) {
            // 1 件の失敗で残りの面談・受信者を止めない
            $result['failed']++;
            Log::error('面談リマインダーの配信に失敗しました。', [
                'meeting_id' => $meeting->id,
                'user_id' => $user->id,
                'window' => $window->value,
                'channel' => $channel,
                'exception' => $e,
            ]);
        }
    }
}
