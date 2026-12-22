<?php

declare(strict_types=1);

namespace Tests\Feature\Commands;

use App\Models\Meeting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SendMeetingRemindersCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-21 14:00:00');
    }

    public function test_eve_window_sends_reminders_for_tomorrow(): void
    {
        Meeting::factory()->reserved()->create(['scheduled_at' => '2026-12-22 10:00:00']);

        $this->artisan('notifications:send-meeting-reminders --window=eve')->assertExitCode(0);

        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_one_hour_before_window_sends_reminders_for_imminent_meetings(): void
    {
        Meeting::factory()->reserved()->create(['scheduled_at' => '2026-12-21 15:00:00']);

        $this->artisan('notifications:send-meeting-reminders --window=one_hour_before')->assertExitCode(0);

        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_missing_or_unknown_window_fails_without_sending(): void
    {
        Meeting::factory()->reserved()->create(['scheduled_at' => '2026-12-22 10:00:00']);

        $this->artisan('notifications:send-meeting-reminders')->assertExitCode(2);
        $this->artisan('notifications:send-meeting-reminders --window=week')->assertExitCode(2);

        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_both_windows_are_scheduled(): void
    {
        $expressions = collect(app(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'send-meeting-reminders'))
            ->mapWithKeys(fn ($event): array => [str($event->command)->after('--window=')->toString() => $event->expression]);

        $this->assertSame(['eve' => '0 18 * * *', 'one_hour_before' => '*/5 * * * *'], $expressions->all());
    }
}
