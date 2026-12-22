<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MeetingStatus;
use App\Exceptions\Mentoring\MeetingOutOfAvailabilityException;
use App\Models\Certification;
use App\Models\CoachAvailability;
use App\Models\Meeting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * 担当コーチ集合の面談可能時間枠を 60 分単位で展開し、空きスロットを集計する Service。
 *
 * 受講生の予約画面が「該当資格の担当コーチ全員の有効枠 Union」を 1 日単位で取得し、
 * 既存予約済時刻 を除外して各スロットの「予約可能なコーチ数」を返す。受講生にコーチ個別は提示せず、
 * 予約確定時にコーチを自動割当する。
 *
 * Google カレンダー連携済のコーチは、Google 側で予定が入っている時刻も埋まっている扱いにする。
 * 未連携 / Google との通信失敗の場合は、従来の空き判定のまま動く(GoogleCalendarService がフォールバックする)。
 */
final class MeetingAvailabilityService
{
    public function __construct(private readonly GoogleCalendarService $googleCalendar) {}

    /**
     * 指定 Certification の担当コーチ集合について、指定日 1 日分の 60 分単位空きスロットを返す。
     *
     * 1 リクエストあたり availability 1 クエリ + meetings 1 クエリ + 連携情報 1 クエリで完結させる。
     * Google への問い合わせは、連携済コーチ 1 人につき 1 日分を 1 回(スロット数には比例しない)。
     *
     * @return Collection<int, array{slot_start: Carbon, slot_end: Carbon, available_coach_count: int}>
     */
    public function slotsForCertification(Certification $certification, Carbon $date): Collection
    {
        $dayStart = $date->copy()->startOfDay();
        $dayEnd = $date->copy()->endOfDay();
        $dayOfWeek = $date->dayOfWeek;

        $coaches = $certification->coaches()->with('googleCredential')->get();
        if ($coaches->isEmpty()) {
            return collect();
        }

        $coachIds = $coaches->pluck('id')->all();

        $availabilities = CoachAvailability::query()
            ->whereIn('coach_id', $coachIds)
            ->where('day_of_week', $dayOfWeek)
            ->where('is_active', true)
            ->get();

        $existingMeetings = Meeting::query()
            ->whereIn('coach_id', $coachIds)
            ->whereBetween('scheduled_at', [$dayStart, $dayEnd])
            ->whereIn('status', [MeetingStatus::Reserved->value, MeetingStatus::Completed->value])
            ->get(['coach_id', 'scheduled_at']);

        // 予約済スロットを (coach_id => Set<H:i>) で索引化
        $bookedByCoach = $existingMeetings
            ->groupBy('coach_id')
            ->map(fn ($rows) => $rows->map(fn (Meeting $m) => $m->scheduled_at->format('H:i'))->all());

        // 連携済コーチの Google カレンダー上の埋まり時間帯(コーチごとに 1 回だけ取得)。null = 未連携 / 取得失敗
        $googleBusyByCoach = [];
        $coachIdsWithAvailability = $availabilities->pluck('coach_id')->unique()->all();
        foreach ($coaches->whereIn('id', $coachIdsWithAvailability) as $coach) {
            $googleBusyByCoach[$coach->id] = $this->googleCalendar->busyIntervals($coach, $dayStart, $dayEnd);
        }

        /** @var array<string, int> $slotCounts スロット開始時刻(H:i) → available coach 数 */
        $slotCounts = [];

        foreach ($availabilities as $availability) {
            $slot = Carbon::parse($date->format('Y-m-d').' '.$availability->start_time);
            $end = Carbon::parse($date->format('Y-m-d').' '.$availability->end_time);

            while ($slot->copy()->addHour() <= $end) {
                $slotKey = $slot->format('H:i');
                $coachId = $availability->coach_id;
                $booked = $bookedByCoach[$coachId] ?? [];

                $googleBusy = $googleBusyByCoach[$coachId] ?? null;
                $busyOnGoogle = $googleBusy !== null && GoogleCalendarService::overlaps($googleBusy, $slot);

                if (! in_array($slotKey, $booked, true) && ! $busyOnGoogle) {
                    $slotCounts[$slotKey] = ($slotCounts[$slotKey] ?? 0) + 1;
                }

                $slot->addHour();
            }
        }

        ksort($slotCounts);

        return collect($slotCounts)->map(function (int $count, string $time) use ($date) {
            $start = Carbon::parse($date->format('Y-m-d').' '.$time);

            return [
                'slot_start' => $start,
                'slot_end' => $start->copy()->addHour(),
                'available_coach_count' => $count,
            ];
        })->values();
    }

    /**
     * 指定 scheduled_at が certification 担当コーチ集合の有効枠内かを検証する。
     * 枠外なら MeetingOutOfAvailabilityException を throw する。
     *
     * @throws MeetingOutOfAvailabilityException
     */
    public function validateSlot(Certification $certification, Carbon $scheduledAt): void
    {
        $slots = $this->slotsForCertification($certification, $scheduledAt->copy()->startOfDay());

        $matched = $slots->contains(
            fn (array $slot) => $slot['slot_start']->equalTo($scheduledAt) && $slot['available_coach_count'] > 0,
        );

        if (! $matched) {
            throw new MeetingOutOfAvailabilityException;
        }
    }

    /**
     * 候補コーチのうち、指定スロットが Google カレンダー上で埋まっていないコーチだけを返す。
     * 未連携 / Google との通信失敗のコーチは、埋まっていない扱いで残す。
     *
     * @param Collection<int, User> $coaches
     *
     * @return Collection<int, User>
     */
    public function withoutGoogleBusyCoaches(Collection $coaches, Carbon $slotStart): Collection
    {
        EloquentCollection::make($coaches)->loadMissing('googleCredential');

        return $coaches->reject(fn (User $coach) => $this->googleCalendar->isBusy($coach, $slotStart))->values();
    }
}
