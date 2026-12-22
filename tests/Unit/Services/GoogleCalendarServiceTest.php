<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\GoogleCredential;
use App\Models\Meeting;
use App\Models\User;
use App\Services\GoogleCalendar\FakeGoogleCalendarGateway;
use App\Services\GoogleCalendarService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class GoogleCalendarServiceTest extends TestCase
{
    use RefreshDatabase;

    private FakeGoogleCalendarGateway $gateway;

    private GoogleCalendarService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gateway = app(FakeGoogleCalendarGateway::class);
        $this->service = app(GoogleCalendarService::class);
    }

    private function connectedCoach(array $credential = []): User
    {
        $coach = User::factory()->coach()->create();
        GoogleCredential::factory()->forCoach($coach)->create($credential);

        return $coach->fresh();
    }

    private function interval(string $start, string $end): array
    {
        return ['start' => Carbon::parse($start), 'end' => Carbon::parse($end)];
    }

    public function test_unconnected_coach_returns_null_and_never_calls_google(): void
    {
        $coach = User::factory()->coach()->create();

        $result = $this->service->busyIntervals($coach, Carbon::parse('2026-06-01'), Carbon::parse('2026-06-02'));

        $this->assertNull($result);
        $this->assertSame(0, $this->gateway->busyCalls);
        $this->assertFalse($this->service->isBusy($coach, Carbon::parse('2026-06-01 20:00')));
    }

    public function test_connected_coach_returns_busy_intervals(): void
    {
        $coach = $this->connectedCoach();
        $this->gateway->withBusy([$this->interval('2026-06-01 10:00', '2026-06-01 11:30')]);

        $result = $this->service->busyIntervals($coach, Carbon::parse('2026-06-01'), Carbon::parse('2026-06-02'));

        $this->assertCount(1, $result);
    }

    public function test_is_busy_detects_one_minute_overlap_but_not_adjacent(): void
    {
        $coach = $this->connectedCoach();
        // 10:59〜11:30 の予定。10:00 スロット(10:00〜11:00)とは 1 分重なる。9:00 スロットとは重ならない
        $this->gateway->withBusy([$this->interval('2026-06-01 10:59', '2026-06-01 11:30')]);

        $this->assertTrue($this->service->isBusy($coach, Carbon::parse('2026-06-01 10:00')));
        $this->assertFalse($this->service->isBusy($coach, Carbon::parse('2026-06-01 09:00')));
        // 11:30 に終わる予定は 11:30 開始扱いのスロットとは重ならない(終了時刻ちょうどは空き)
        $this->assertFalse($this->service->isBusy($coach, Carbon::parse('2026-06-01 11:30')));
    }

    public function test_google_failure_falls_back_to_null_and_logs(): void
    {
        Log::spy();
        $coach = $this->connectedCoach();
        $this->gateway->failing();

        $result = $this->service->busyIntervals($coach, Carbon::parse('2026-06-01'), Carbon::parse('2026-06-02'));

        $this->assertNull($result);
        $this->assertFalse($this->service->isBusy($coach, Carbon::parse('2026-06-01 20:00')));
        Log::shouldHaveReceived('warning')->atLeast()->once();
    }

    public function test_expired_token_is_refreshed_and_saved(): void
    {
        $coach = $this->connectedCoach(['refresh_token' => 'keep-me']);
        $coach->googleCredential->update(['expires_at' => now()->subMinute(), 'access_token' => 'old-token']);
        $coach = $coach->fresh();

        $this->service->busyIntervals($coach, Carbon::parse('2026-06-01'), Carbon::parse('2026-06-02'));

        $this->assertSame(['keep-me'], $this->gateway->refreshedWith);
        $credential = $coach->googleCredential->fresh();
        $this->assertNotSame('old-token', $credential->access_token);
        $this->assertTrue($credential->expires_at->isFuture());
        $this->assertSame('keep-me', $credential->refresh_token);
    }

    public function test_valid_token_is_not_refreshed(): void
    {
        $coach = $this->connectedCoach();

        $this->service->busyIntervals($coach, Carbon::parse('2026-06-01'), Carbon::parse('2026-06-02'));

        $this->assertSame([], $this->gateway->refreshedWith);
    }

    public function test_revoked_refresh_token_removes_credential_and_falls_back(): void
    {
        $coach = $this->connectedCoach();
        $coach->googleCredential->update(['expires_at' => now()->subMinute()]);
        $coach = $coach->fresh();
        $this->gateway->revoked();

        $result = $this->service->busyIntervals($coach, Carbon::parse('2026-06-01'), Carbon::parse('2026-06-02'));

        $this->assertNull($result);
        $this->assertDatabaseMissing('google_credentials', ['user_id' => $coach->id]);
    }

    public function test_transient_refresh_failure_keeps_credential(): void
    {
        $coach = $this->connectedCoach();
        $coach->googleCredential->update(['expires_at' => now()->subMinute()]);
        $coach = $coach->fresh();
        $this->gateway->failing();

        $result = $this->service->busyIntervals($coach, Carbon::parse('2026-06-01'), Carbon::parse('2026-06-02'));

        $this->assertNull($result);
        $this->assertDatabaseHas('google_credentials', ['user_id' => $coach->id]);
    }

    public function test_create_meeting_event_registers_event_and_stores_id(): void
    {
        $coach = $this->connectedCoach(['calendar_id' => 'coach@example.test']);
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->create([
            'scheduled_at' => Carbon::parse('2026-06-01 10:00'),
            'topic' => '学習計画の相談',
            'meeting_url_snapshot' => 'https://meet.example.com/room',
        ]);

        $this->service->createMeetingEvent($meeting->fresh());

        $this->assertCount(1, $this->gateway->createdEvents);
        $created = $this->gateway->createdEvents[0];
        $this->assertSame('coach@example.test', $created['calendar_id']);
        $this->assertSame('2026-06-01 10:00', $created['start']->format('Y-m-d H:i'));
        $this->assertSame('2026-06-01 11:00', $created['end']->format('Y-m-d H:i'));
        $this->assertStringContainsString('LMS', $created['summary']);
        $this->assertStringContainsString('学習計画の相談', $created['description']);
        $this->assertStringContainsString('https://meet.example.com/room', $created['description']);
        $this->assertSame($created['id'], $meeting->fresh()->google_event_id);
    }

    public function test_create_meeting_event_skips_unconnected_coach(): void
    {
        $coach = User::factory()->coach()->create();
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->create();

        $this->service->createMeetingEvent($meeting->fresh());

        $this->assertSame([], $this->gateway->createdEvents);
        $this->assertNull($meeting->fresh()->google_event_id);
    }

    public function test_create_meeting_event_failure_is_swallowed(): void
    {
        $coach = $this->connectedCoach();
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->create();
        $this->gateway->failing();

        $this->service->createMeetingEvent($meeting->fresh());

        $this->assertNull($meeting->fresh()->google_event_id);
    }

    public function test_delete_meeting_event_removes_event_and_clears_id(): void
    {
        $coach = $this->connectedCoach(['calendar_id' => 'coach@example.test']);
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->create(['google_event_id' => 'evt-1']);

        $this->service->deleteMeetingEvent($meeting->fresh());

        $this->assertCount(1, $this->gateway->deletedEvents);
        $this->assertSame('evt-1', $this->gateway->deletedEvents[0]['event_id']);
        $this->assertSame('coach@example.test', $this->gateway->deletedEvents[0]['calendar_id']);
        $this->assertNull($meeting->fresh()->google_event_id);
    }

    public function test_delete_meeting_event_skips_when_no_event_id_or_credential(): void
    {
        $connected = $this->connectedCoach();
        $withoutId = Meeting::factory()->reserved()->forCoach($connected)->create(['google_event_id' => null]);
        $unconnected = User::factory()->coach()->create();
        $withoutCredential = Meeting::factory()->reserved()->forCoach($unconnected)->create(['google_event_id' => 'evt-2']);

        $this->service->deleteMeetingEvent($withoutId->fresh());
        $this->service->deleteMeetingEvent($withoutCredential->fresh());

        $this->assertSame([], $this->gateway->deletedEvents);
    }

    public function test_delete_meeting_event_failure_is_swallowed_and_keeps_id(): void
    {
        $coach = $this->connectedCoach();
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->create(['google_event_id' => 'evt-3']);
        $this->gateway->failing();

        $this->service->deleteMeetingEvent($meeting->fresh());

        $this->assertSame('evt-3', $meeting->fresh()->google_event_id);
    }
}
