<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Meeting;

use App\Enums\MeetingReminderWindow;
use App\Models\Meeting;
use App\Models\MeetingReminderDelivery;
use App\Models\User;
use App\UseCases\Meeting\SendRemindersAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class SendRemindersActionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-21 14:00:00');
    }

    private function meeting(string $scheduledAt, ?User $student = null, ?User $coach = null): Meeting
    {
        return Meeting::factory()->reserved()
            ->forStudent($student ?? User::factory()->student()->create())
            ->forCoach($coach ?? User::factory()->coach()->create())
            ->create(['scheduled_at' => $scheduledAt]);
    }

    /**
     * @return array{sent: int, failed: int}
     */
    private function send(MeetingReminderWindow $window): array
    {
        return app(SendRemindersAction::class)($window);
    }

    private function mailCount(): int
    {
        return app('mailer')->getSymfonyTransport()->messages()->count();
    }

    /**
     * @return array<string, array{MeetingReminderWindow, string, bool}>
     */
    public static function boundaries(): array
    {
        return [
            '前日: 当日の終わり' => [MeetingReminderWindow::Eve, '2026-12-21 23:59:59', false],
            '前日: 翌日の始まり' => [MeetingReminderWindow::Eve, '2026-12-22 00:00:00', true],
            '前日: 翌日の終わり' => [MeetingReminderWindow::Eve, '2026-12-22 23:59:59', true],
            '前日: 翌々日' => [MeetingReminderWindow::Eve, '2026-12-23 00:00:00', false],
            '1時間前: 開始済み' => [MeetingReminderWindow::OneHourBefore, '2026-12-21 14:00:00', false],
            '1時間前: 直前' => [MeetingReminderWindow::OneHourBefore, '2026-12-21 14:00:01', true],
            '1時間前: ちょうど60分後' => [MeetingReminderWindow::OneHourBefore, '2026-12-21 15:00:00', true],
            '1時間前: 60分超' => [MeetingReminderWindow::OneHourBefore, '2026-12-21 15:00:01', false],
        ];
    }

    #[DataProvider('boundaries')]
    public function test_target_period_boundaries(MeetingReminderWindow $window, string $scheduledAt, bool $expected): void
    {
        $this->meeting($scheduledAt);

        $result = $this->send($window);

        $this->assertSame($expected ? 4 : 0, $result['sent']);
    }

    public function test_student_and_coach_receive_in_app_and_mail(): void
    {
        $student = User::factory()->student()->create();
        $coach = User::factory()->coach()->create();
        $meeting = $this->meeting('2026-12-22 10:00:00', $student, $coach);

        $this->send(MeetingReminderWindow::Eve);

        $this->assertSame(2, $this->mailCount());
        foreach ([$student, $coach] as $user) {
            $notification = $user->notifications()->sole();
            $this->assertSame('meeting_reminder', $notification->data['notification_type']);
            $this->assertStringContainsString('2026/12/22 10:00', $notification->data['message']);
            $this->assertSame(route('meetings.show', $meeting->id, false), $notification->data['url']);
        }
    }

    public function test_opening_the_reminder_leads_to_the_meeting(): void
    {
        $student = User::factory()->student()->create();
        $meeting = $this->meeting('2026-12-22 10:00:00', $student);
        $this->send(MeetingReminderWindow::Eve);

        $this->actingAs($student)
            ->post(route('notifications.markAsRead', $student->notifications()->sole()))
            ->assertRedirect(route('meetings.show', $meeting, false));
    }

    public function test_canceled_and_completed_meetings_are_excluded(): void
    {
        Meeting::factory()->canceled()->create(['scheduled_at' => '2026-12-21 14:30:00']);
        Meeting::factory()->completed()->create(['scheduled_at' => '2026-12-21 14:30:00']);

        $this->assertSame(0, $this->send(MeetingReminderWindow::OneHourBefore)['sent']);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_ineligible_student_is_skipped_and_coach_still_receives(): void
    {
        $student = User::factory()->student()->graduated()->create();
        $coach = User::factory()->coach()->create();
        $this->meeting('2026-12-22 10:00:00', $student, $coach);

        $this->send(MeetingReminderWindow::Eve);

        $this->assertCount(0, $student->notifications()->get());
        $this->assertCount(1, $coach->notifications()->get());
        $this->assertSame(1, $this->mailCount());
    }

    public function test_soft_deleted_party_is_skipped(): void
    {
        $coach = User::factory()->coach()->create();
        $this->meeting('2026-12-22 10:00:00', coach: $coach);
        $coach->delete();

        $this->assertSame(['sent' => 2, 'failed' => 0], $this->send(MeetingReminderWindow::Eve));
    }

    public function test_rerun_does_not_send_twice_and_each_window_is_independent(): void
    {
        $this->meeting('2026-12-22 10:00:00');

        $this->send(MeetingReminderWindow::Eve);
        $this->assertSame(0, $this->send(MeetingReminderWindow::Eve)['sent']);
        $this->assertSame(2, $this->mailCount());

        $this->travelTo('2026-12-22 09:00:00');
        $this->assertSame(4, $this->send(MeetingReminderWindow::OneHourBefore)['sent']);
        $this->assertDatabaseCount('notifications', 4);
        $this->assertSame(4, $this->mailCount());
    }

    public function test_only_the_failed_mail_is_resent_on_the_next_run(): void
    {
        $this->meeting('2026-12-21 15:00:00');
        Log::spy();
        Event::listen(MessageSending::class, function (): void {
            throw new RuntimeException('smtp down');
        });

        $this->assertSame(['sent' => 2, 'failed' => 2], $this->send(MeetingReminderWindow::OneHourBefore));
        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame(0, $this->mailCount());
        Log::shouldHaveReceived('error');

        Event::forget(MessageSending::class);

        $this->assertSame(['sent' => 2, 'failed' => 0], $this->send(MeetingReminderWindow::OneHourBefore));
        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame(2, $this->mailCount());
    }

    public function test_one_failure_does_not_stop_the_remaining_deliveries(): void
    {
        $this->meeting('2026-12-22 10:00:00');
        $this->meeting('2026-12-22 11:00:00');
        $failures = 0;
        Event::listen(MessageSending::class, function () use (&$failures): void {
            if ($failures++ === 0) {
                throw new RuntimeException('smtp down');
            }
        });

        $this->assertSame(['sent' => 7, 'failed' => 1], $this->send(MeetingReminderWindow::Eve));
        $this->assertSame(3, $this->mailCount());
    }

    public function test_a_delivery_recorded_by_a_concurrent_run_is_skipped(): void
    {
        $student = User::factory()->student()->create();
        $meeting = $this->meeting('2026-12-22 10:00:00', $student);
        // 対象抽出の後に、別の実行が同じ配信を記録した状況を作る
        DatabaseNotification::creating(function () use ($meeting, $student): void {
            MeetingReminderDelivery::query()->firstOrCreate([
                'meeting_id' => $meeting->id,
                'user_id' => $student->id,
                'window' => MeetingReminderWindow::Eve->value,
                'channel' => 'mail',
            ]);
        });

        $result = $this->send(MeetingReminderWindow::Eve);

        $this->assertSame(['sent' => 3, 'failed' => 0], $result);
        $this->assertSame(1, $this->mailCount());
    }

    public function test_query_count_does_not_grow_with_already_delivered_meetings(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->send(MeetingReminderWindow::Eve);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->meeting('2026-12-22 09:00:00');
        $this->send(MeetingReminderWindow::Eve);
        $withOne = $count();

        foreach (range(10, 14) as $hour) {
            $this->meeting("2026-12-22 {$hour}:00:00");
        }
        $this->send(MeetingReminderWindow::Eve);

        $this->assertSame($withOne, $count());
    }
}
