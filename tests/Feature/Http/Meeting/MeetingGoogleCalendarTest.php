<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Meeting;

use App\Enums\MeetingStatus;
use App\Models\Certification;
use App\Models\CoachAvailability;
use App\Models\Enrollment;
use App\Models\GoogleCredential;
use App\Models\Meeting;
use App\Models\User;
use App\Services\GoogleCalendar\FakeGoogleCalendarGateway;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * 面談の予約 / キャンセル / 空き枠取得への Google カレンダー連携の反映(S-A-01)。
 */
class MeetingGoogleCalendarTest extends TestCase
{
    use RefreshDatabase;

    private FakeGoogleCalendarGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gateway = app(FakeGoogleCalendarGateway::class);
    }

    /**
     * @return array{student: User, coach: User, enrollment: Enrollment, certification: Certification}
     */
    private function context(bool $connected, string $meetingUrl = 'https://meet.example.com/coach-room'): array
    {
        $student = User::factory()->student()->inProgress()->create(['max_meetings' => 3]);
        $coach = User::factory()->coach()->inProgress()->create(['meeting_url' => $meetingUrl]);
        $certification = Certification::factory()->published()->create();
        $certification->coaches()->attach($coach->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => User::factory()->admin()->create()->id,
            'assigned_at' => now(),
            'unassigned_at' => null,
        ]);
        CoachAvailability::factory()->forCoach($coach)->onDay(1)->timeRange('09:00:00', '18:00:00')->create();
        if ($connected) {
            GoogleCredential::factory()->forCoach($coach)->create(['calendar_id' => 'coach@example.test']);
        }
        $enrollment = Enrollment::factory()->for($student, 'user')->for($certification)->learning()->create();

        return compact('student', 'coach', 'enrollment', 'certification');
    }

    private function nextMonday(int $hour): Carbon
    {
        return now()->startOfDay()->next(Carbon::MONDAY)->setTime($hour, 0);
    }

    private function book(User $student, Enrollment $enrollment, Carbon $at): TestResponse
    {
        return $this->actingAs($student)->post(route('meetings.store', $enrollment), [
            'scheduled_at' => $at->format('Y-m-d\TH:i:s'),
            'topic' => '相談したい',
        ]);
    }

    public function test_booking_registers_google_event_for_connected_coach(): void
    {
        $ctx = $this->context(connected: true);
        $at = $this->nextMonday(10);

        $this->book($ctx['student'], $ctx['enrollment'], $at)->assertRedirect();

        $meeting = Meeting::query()->where('coach_id', $ctx['coach']->id)->firstOrFail();
        $this->assertCount(1, $this->gateway->createdEvents);
        $event = $this->gateway->createdEvents[0];
        $this->assertSame('coach@example.test', $event['calendar_id']);
        $this->assertTrue($event['start']->equalTo($at));
        $this->assertTrue($event['end']->equalTo($at->copy()->addHour()));
        $this->assertStringContainsString('相談したい', $event['description']);
        $this->assertStringContainsString('https://meet.example.com/coach-room', $event['description']);
        $this->assertSame($event['id'], $meeting->google_event_id);
    }

    public function test_booking_does_not_touch_google_for_unconnected_coach(): void
    {
        $ctx = $this->context(connected: false);

        $this->book($ctx['student'], $ctx['enrollment'], $this->nextMonday(10))->assertRedirect();

        $this->assertSame([], $this->gateway->createdEvents);
        $this->assertSame(0, $this->gateway->busyCalls);
        $this->assertNull(Meeting::query()->firstOrFail()->google_event_id);
    }

    public function test_booking_succeeds_even_if_google_event_creation_fails(): void
    {
        $ctx = $this->context(connected: true);
        // 空き取得は通し、予定の登録だけ失敗させたいので、まず全体を失敗にして従来の空き判定にフォールバックさせる
        $this->gateway->failing();

        $this->book($ctx['student'], $ctx['enrollment'], $this->nextMonday(10))->assertRedirect();

        $meeting = Meeting::query()->firstOrFail();
        $this->assertSame(MeetingStatus::Reserved, $meeting->status);
        $this->assertNull($meeting->google_event_id);
    }

    public function test_booking_a_google_busy_slot_is_rejected(): void
    {
        $ctx = $this->context(connected: true);
        $at = $this->nextMonday(10);
        $this->gateway->withBusy([['start' => $at->copy()->addMinutes(30), 'end' => $at->copy()->addMinutes(90)]]);

        $response = $this->actingAs($ctx['student'])
            ->from(route('meetings.create', $ctx['enrollment']))
            ->post(route('meetings.store', $ctx['enrollment']), [
                'scheduled_at' => $at->format('Y-m-d\TH:i:s'),
                'topic' => '相談したい',
            ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseCount('meetings', 0);
        $this->assertSame([], $this->gateway->createdEvents);
    }

    public function test_busy_coach_is_not_assigned_when_another_coach_is_free(): void
    {
        $ctx = $this->context(connected: true);
        $free = User::factory()->coach()->inProgress()->create();
        $ctx['certification']->coaches()->attach($free->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => User::factory()->admin()->create()->id,
            'assigned_at' => now(),
            'unassigned_at' => null,
        ]);
        CoachAvailability::factory()->forCoach($free)->onDay(1)->timeRange('09:00:00', '18:00:00')->create();
        $at = $this->nextMonday(10);
        $this->gateway->withBusy([['start' => $at, 'end' => $at->copy()->addHour()]]);

        $this->book($ctx['student'], $ctx['enrollment'], $at)->assertRedirect();

        $this->assertSame($free->id, Meeting::query()->firstOrFail()->coach_id);
    }

    public function test_availability_endpoint_excludes_google_busy_slot(): void
    {
        $ctx = $this->context(connected: true);
        $at = $this->nextMonday(10);
        $this->gateway->withBusy([['start' => $at, 'end' => $at->copy()->addHour()]]);

        $response = $this->actingAs($ctx['student'])->getJson(route('meetings.availability', [
            'enrollment' => $ctx['enrollment'],
            'date' => $at->toDateString(),
        ]));

        $starts = collect($response->json('slots'))->map(fn ($s) => Carbon::parse($s['slot_start'])->format('H:i'))->all();
        $this->assertNotContains('10:00', $starts);
        $this->assertContains('09:00', $starts);
        $this->assertContains('11:00', $starts);
    }

    public function test_availability_endpoint_falls_back_when_google_fails(): void
    {
        $ctx = $this->context(connected: true);
        $at = $this->nextMonday(10);
        $this->gateway->failing();

        $response = $this->actingAs($ctx['student'])->getJson(route('meetings.availability', [
            'enrollment' => $ctx['enrollment'],
            'date' => $at->toDateString(),
        ]));

        $response->assertOk();
        $starts = collect($response->json('slots'))->map(fn ($s) => Carbon::parse($s['slot_start'])->format('H:i'))->all();
        $this->assertContains('10:00', $starts);
    }

    public function test_cancel_deletes_google_event(): void
    {
        $ctx = $this->context(connected: true);
        $meeting = Meeting::factory()->reserved()->forCoach($ctx['coach'])->forStudent($ctx['student'])->create([
            'scheduled_at' => now()->addDays(3)->startOfHour(),
            'google_event_id' => 'evt-100',
        ]);

        $this->actingAs($ctx['student'])->post(route('meetings.cancel', $meeting))->assertRedirect();

        $this->assertSame(MeetingStatus::Canceled, $meeting->fresh()->status);
        $this->assertCount(1, $this->gateway->deletedEvents);
        $this->assertSame('evt-100', $this->gateway->deletedEvents[0]['event_id']);
        $this->assertSame('coach@example.test', $this->gateway->deletedEvents[0]['calendar_id']);
        $this->assertNull($meeting->fresh()->google_event_id);
    }

    public function test_coach_cancel_also_deletes_google_event(): void
    {
        $ctx = $this->context(connected: true);
        $meeting = Meeting::factory()->reserved()->forCoach($ctx['coach'])->forStudent($ctx['student'])->create([
            'scheduled_at' => now()->addDays(3)->startOfHour(),
            'google_event_id' => 'evt-101',
        ]);

        $this->actingAs($ctx['coach'])->post(route('meetings.cancel', $meeting))->assertRedirect();

        $this->assertCount(1, $this->gateway->deletedEvents);
    }

    public function test_cancel_succeeds_even_if_google_deletion_fails(): void
    {
        $ctx = $this->context(connected: true);
        $meeting = Meeting::factory()->reserved()->forCoach($ctx['coach'])->forStudent($ctx['student'])->create([
            'scheduled_at' => now()->addDays(3)->startOfHour(),
            'google_event_id' => 'evt-102',
        ]);
        $this->gateway->failing();

        $this->actingAs($ctx['student'])->post(route('meetings.cancel', $meeting))->assertRedirect();

        $this->assertSame(MeetingStatus::Canceled, $meeting->fresh()->status);
    }

    public function test_cancel_after_disconnect_does_not_call_google(): void
    {
        $ctx = $this->context(connected: true);
        $meeting = Meeting::factory()->reserved()->forCoach($ctx['coach'])->forStudent($ctx['student'])->create([
            'scheduled_at' => now()->addDays(3)->startOfHour(),
            'google_event_id' => 'evt-103',
        ]);
        $this->actingAs($ctx['coach'])->delete(route('settings.google-calendar.destroy'));

        $this->actingAs($ctx['student'])->post(route('meetings.cancel', $meeting))->assertRedirect();

        $this->assertSame([], $this->gateway->deletedEvents);
        $this->assertSame(MeetingStatus::Canceled, $meeting->fresh()->status);
    }

    public function test_cancel_of_meeting_without_google_event_does_not_call_google(): void
    {
        $ctx = $this->context(connected: true);
        $meeting = Meeting::factory()->reserved()->forCoach($ctx['coach'])->forStudent($ctx['student'])->create([
            'scheduled_at' => now()->addDays(3)->startOfHour(),
            'google_event_id' => null,
        ]);

        $this->actingAs($ctx['student'])->post(route('meetings.cancel', $meeting))->assertRedirect();

        $this->assertSame([], $this->gateway->deletedEvents);
    }
}
