<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Exceptions\Mentoring\MeetingOutOfAvailabilityException;
use App\Models\Certification;
use App\Models\CoachAvailability;
use App\Models\GoogleCredential;
use App\Models\User;
use App\Services\GoogleCalendar\FakeGoogleCalendarGateway;
use App\Services\MeetingAvailabilityService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 空き枠への Google カレンダー反映(S-A-01)。
 */
class MeetingAvailabilityServiceGoogleTest extends TestCase
{
    use RefreshDatabase;

    private FakeGoogleCalendarGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gateway = app(FakeGoogleCalendarGateway::class);
    }

    private function coachOf(Certification $certification, bool $connected): User
    {
        $coach = User::factory()->coach()->create();
        $certification->coaches()->attach($coach->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => User::factory()->admin()->create()->id,
            'assigned_at' => now(),
            'unassigned_at' => null,
        ]);
        CoachAvailability::factory()->forCoach($coach)->onDay(1)->timeRange('09:00:00', '12:00:00')->create();
        if ($connected) {
            GoogleCredential::factory()->forCoach($coach)->create();
        }

        return $coach;
    }

    /**
     * @return list<string>
     */
    private function times(Certification $certification): array
    {
        return app(MeetingAvailabilityService::class)
            ->slotsForCertification($certification, Carbon::parse('2026-06-01')) // 月曜
            ->map(fn (array $s) => $s['slot_start']->format('H:i'))
            ->all();
    }

    private function busy(string $start, string $end): array
    {
        return ['start' => Carbon::parse($start), 'end' => Carbon::parse($end)];
    }

    public function test_slot_overlapping_google_event_is_removed(): void
    {
        $certification = Certification::factory()->published()->create();
        $this->coachOf($certification, connected: true);
        $this->gateway->withBusy([$this->busy('2026-06-01 10:30', '2026-06-01 11:00')]);

        // 10:30〜11:00 は 10:00 スロットと重なる
        $this->assertSame(['09:00', '11:00'], $this->times($certification));
    }

    public function test_event_ending_exactly_at_slot_start_does_not_block(): void
    {
        $certification = Certification::factory()->published()->create();
        $this->coachOf($certification, connected: true);
        $this->gateway->withBusy([$this->busy('2026-06-01 09:30', '2026-06-01 10:00')]);

        // 09:30〜10:00 は 09:00 スロットとだけ重なり、10:00 ちょうど開始のスロットは空いている
        $this->assertSame(['10:00', '11:00'], $this->times($certification));
    }

    public function test_unconnected_coach_is_unaffected(): void
    {
        $certification = Certification::factory()->published()->create();
        $this->coachOf($certification, connected: false);
        $this->gateway->withBusy([$this->busy('2026-06-01 09:00', '2026-06-01 12:00')]);

        $this->assertSame(['09:00', '10:00', '11:00'], $this->times($certification));
        $this->assertSame(0, $this->gateway->busyCalls);
    }

    public function test_google_failure_falls_back_to_regular_availability(): void
    {
        $certification = Certification::factory()->published()->create();
        $this->coachOf($certification, connected: true);
        $this->gateway->failing();

        $this->assertSame(['09:00', '10:00', '11:00'], $this->times($certification));
    }

    public function test_available_coach_count_drops_only_for_busy_coach(): void
    {
        $certification = Certification::factory()->published()->create();
        $this->coachOf($certification, connected: true);
        $this->coachOf($certification, connected: false);
        $this->gateway->withBusy([$this->busy('2026-06-01 10:00', '2026-06-01 11:00')]);

        $slots = app(MeetingAvailabilityService::class)
            ->slotsForCertification($certification, Carbon::parse('2026-06-01'))
            ->keyBy(fn (array $s) => $s['slot_start']->format('H:i'));

        $this->assertSame(2, $slots['09:00']['available_coach_count']);
        $this->assertSame(1, $slots['10:00']['available_coach_count']);
    }

    public function test_slot_disappears_when_every_coach_is_busy(): void
    {
        $certification = Certification::factory()->published()->create();
        $this->coachOf($certification, connected: true);
        $this->coachOf($certification, connected: true);
        $this->gateway->withBusy([$this->busy('2026-06-01 10:00', '2026-06-01 11:00')]);

        $this->assertSame(['09:00', '11:00'], $this->times($certification));
    }

    public function test_google_calls_are_per_connected_coach_not_per_slot(): void
    {
        $certification = Certification::factory()->published()->create();
        $this->coachOf($certification, connected: true);
        $this->coachOf($certification, connected: true);
        $this->coachOf($certification, connected: false);

        $this->times($certification);

        $this->assertSame(2, $this->gateway->busyCalls);
    }

    public function test_coach_without_availability_that_day_is_not_queried(): void
    {
        $certification = Certification::factory()->published()->create();
        $coach = $this->coachOf($certification, connected: true);
        CoachAvailability::query()->where('coach_id', $coach->id)->delete();

        $this->assertSame([], $this->times($certification));
        $this->assertSame(0, $this->gateway->busyCalls);
    }

    public function test_validate_slot_rejects_google_busy_slot(): void
    {
        $certification = Certification::factory()->published()->create();
        $this->coachOf($certification, connected: true);
        $this->gateway->withBusy([$this->busy('2026-06-01 10:00', '2026-06-01 11:00')]);

        $this->expectException(MeetingOutOfAvailabilityException::class);

        app(MeetingAvailabilityService::class)->validateSlot($certification, Carbon::parse('2026-06-01 10:00'));
    }

    public function test_without_google_busy_coaches_filters_only_busy_ones(): void
    {
        $certification = Certification::factory()->published()->create();
        $busy = $this->coachOf($certification, connected: true);
        $free = $this->coachOf($certification, connected: false);
        $this->gateway->withBusy([$this->busy('2026-06-01 10:00', '2026-06-01 11:00')]);

        $result = app(MeetingAvailabilityService::class)->withoutGoogleBusyCoaches(
            collect([$busy->fresh(), $free->fresh()]),
            Carbon::parse('2026-06-01 10:00'),
        );

        $this->assertSame([$free->id], $result->pluck('id')->all());
    }

    public function test_query_count_does_not_grow_with_number_of_connected_coaches(): void
    {
        $few = Certification::factory()->published()->create();
        $this->coachOf($few, connected: true);
        $many = Certification::factory()->published()->create();
        foreach (range(1, 5) as $_) {
            $this->coachOf($many, connected: true);
        }

        $count = function (Certification $certification): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->times($certification);
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $this->assertSame($count($few), $count($many));
    }
}
