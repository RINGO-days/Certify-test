<?php

declare(strict_types=1);

namespace App\Services\GoogleCalendar;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Google カレンダーの予定(events.list の要素を配列化したもの)から、
 * 面談の空き判定で「埋まっている」とみなす時間帯だけを取り出す純粋なフィルタ。
 *
 * 無視する予定: キャンセル済み(status=cancelled) / 空き時間(transparency=transparent) /
 * 自分が辞退した予定(attendees の self が declined) / 終日予定(start.date のみで dateTime なし)。
 *
 * 入力の形: ['status' => ?string, 'transparency' => ?string,
 *           'start' => ['dateTime' => ?string, 'date' => ?string], 'end' => [同左],
 *           'attendees' => [['self' => ?bool, 'responseStatus' => ?string], ...]]
 */
final class BusyEventFilter
{
    /**
     * @param iterable<array<string, mixed>> $events
     *
     * @return list<array{start: CarbonInterface, end: CarbonInterface}>
     */
    public function intervals(iterable $events): array
    {
        $intervals = [];

        foreach ($events as $event) {
            if (! $this->isBusy($event)) {
                continue;
            }

            $start = $event['start']['dateTime'];
            $end = $event['end']['dateTime'] ?? null;
            if (! is_string($start) || ! is_string($end)) {
                continue;
            }

            $intervals[] = [
                'start' => Carbon::parse($start)->setTimezone(config('app.timezone')),
                'end' => Carbon::parse($end)->setTimezone(config('app.timezone')),
            ];
        }

        return $intervals;
    }

    /**
     * @param array<string, mixed> $event
     */
    private function isBusy(array $event): bool
    {
        if (($event['status'] ?? null) === 'cancelled') {
            return false;
        }

        if (($event['transparency'] ?? null) === 'transparent') {
            return false;
        }

        // 終日予定は dateTime を持たず date のみ
        if (empty($event['start']['dateTime'])) {
            return false;
        }

        foreach ($event['attendees'] ?? [] as $attendee) {
            if (($attendee['self'] ?? false) === true && ($attendee['responseStatus'] ?? null) === 'declined') {
                return false;
            }
        }

        return true;
    }
}
