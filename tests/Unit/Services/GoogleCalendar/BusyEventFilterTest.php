<?php

declare(strict_types=1);

namespace Tests\Unit\Services\GoogleCalendar;

use App\Services\GoogleCalendar\BusyEventFilter;
use Tests\TestCase;

class BusyEventFilterTest extends TestCase
{
    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function event(array $overrides = []): array
    {
        return array_merge([
            'status' => 'confirmed',
            'transparency' => null,
            'start' => ['dateTime' => '2026-06-01T10:00:00+09:00', 'date' => null],
            'end' => ['dateTime' => '2026-06-01T11:00:00+09:00', 'date' => null],
            'attendees' => [],
        ], $overrides);
    }

    public function test_regular_event_is_busy(): void
    {
        $result = (new BusyEventFilter)->intervals([$this->event()]);

        $this->assertCount(1, $result);
        $this->assertSame('2026-06-01 10:00', $result[0]['start']->format('Y-m-d H:i'));
        $this->assertSame('2026-06-01 11:00', $result[0]['end']->format('Y-m-d H:i'));
    }

    public function test_converts_to_app_timezone(): void
    {
        $result = (new BusyEventFilter)->intervals([$this->event([
            'start' => ['dateTime' => '2026-06-01T01:00:00Z', 'date' => null],
            'end' => ['dateTime' => '2026-06-01T02:00:00Z', 'date' => null],
        ])]);

        $this->assertSame('2026-06-01 10:00', $result[0]['start']->format('Y-m-d H:i'));
    }

    public function test_ignores_all_day_event(): void
    {
        $result = (new BusyEventFilter)->intervals([$this->event([
            'start' => ['dateTime' => null, 'date' => '2026-06-01'],
            'end' => ['dateTime' => null, 'date' => '2026-06-02'],
        ])]);

        $this->assertSame([], $result);
    }

    public function test_ignores_transparent_event(): void
    {
        $this->assertSame([], (new BusyEventFilter)->intervals([$this->event(['transparency' => 'transparent'])]));
    }

    public function test_ignores_cancelled_event(): void
    {
        $this->assertSame([], (new BusyEventFilter)->intervals([$this->event(['status' => 'cancelled'])]));
    }

    public function test_ignores_event_declined_by_self(): void
    {
        $result = (new BusyEventFilter)->intervals([$this->event([
            'attendees' => [
                ['self' => false, 'responseStatus' => 'accepted'],
                ['self' => true, 'responseStatus' => 'declined'],
            ],
        ])]);

        $this->assertSame([], $result);
    }

    public function test_event_declined_by_someone_else_is_still_busy(): void
    {
        $result = (new BusyEventFilter)->intervals([$this->event([
            'attendees' => [
                ['self' => false, 'responseStatus' => 'declined'],
                ['self' => true, 'responseStatus' => 'accepted'],
            ],
        ])]);

        $this->assertCount(1, $result);
    }

    public function test_tentative_event_is_busy(): void
    {
        $result = (new BusyEventFilter)->intervals([$this->event([
            'attendees' => [['self' => true, 'responseStatus' => 'tentative']],
        ])]);

        $this->assertCount(1, $result);
    }
}
