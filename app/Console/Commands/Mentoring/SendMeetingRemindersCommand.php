<?php

declare(strict_types=1);

namespace App\Console\Commands\Mentoring;

use App\Enums\MeetingReminderWindow;
use App\UseCases\Meeting\SendRemindersAction;
use Illuminate\Console\Command;

/**
 * 予約済み面談のリマインダー通知を配信する Schedule Command。
 *
 * - `--window=eve`: 翌日の面談が対象(毎日 18:00)
 * - `--window=one_hour_before`: 開始まで 60 分以内の面談が対象(5 分間隔)
 *
 * 再実行しても送信済みの分は送らない(冪等)。
 */
class SendMeetingRemindersCommand extends Command
{
    protected $signature = 'notifications:send-meeting-reminders {--window= : 配信タイミング(eve / one_hour_before)}';

    protected $description = '予約済の面談の当事者へ、前日 / 1 時間前のリマインダー通知を配信する';

    public function handle(SendRemindersAction $action): int
    {
        $window = MeetingReminderWindow::tryFrom((string) $this->option('window'));

        if ($window === null) {
            $this->error('--window には eve か one_hour_before を指定してください。');

            return self::INVALID;
        }

        $result = $action($window);

        $this->info("面談リマインダーを {$result['sent']} 件送信しました(失敗 {$result['failed']} 件)。");

        return self::SUCCESS;
    }
}
