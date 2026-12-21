<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentNote;

use App\Models\EnrollmentNote;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * 受講登録詳細画面(enrollments.show)でのメモの閲覧・表示順・操作 UI の出し分け。
 */
class ShowTest extends NoteTestCase
{
    public function test_coach_sees_all_notes_newest_first_with_actions_only_on_own(): void
    {
        $own = EnrollmentNote::factory()->forEnrollment($this->enrollment)->by($this->assignedCoach)
            ->create(['body' => '古い自分のメモ', 'created_at' => now()->subDays(2)]);
        $others = EnrollmentNote::factory()->forEnrollment($this->enrollment)->by($this->colleagueCoach)
            ->create(['body' => '新しい同僚のメモ', 'created_at' => now()->subDay()]);

        $response = $this->actingAs($this->assignedCoach)->get(route('enrollments.show', $this->enrollment));

        $response->assertOk();
        $response->assertSeeInOrder(['新しい同僚のメモ', '古い自分のメモ']);
        $response->assertSee('同僚コーチ花子');
        $response->assertSee(route('enrollments.notes.store', $this->enrollment), false);
        $response->assertSee(route('enrollment-notes.edit', $own), false);
        $response->assertSee('action="'.route('enrollment-notes.destroy', $own).'"', false);
        $response->assertDontSee(route('enrollment-notes.edit', $others), false);
        $response->assertDontSee('action="'.route('enrollment-notes.destroy', $others).'"', false);
    }

    public function test_admin_has_actions_on_every_note(): void
    {
        $notes = [$this->noteBy($this->assignedCoach), $this->noteBy($this->colleagueCoach)];

        $response = $this->actingAs($this->admin)->get(route('enrollments.show', $this->enrollment));

        $response->assertOk();
        foreach ($notes as $note) {
            $response->assertSee(route('enrollment-notes.edit', $note), false);
            $response->assertSee('action="'.route('enrollment-notes.destroy', $note).'"', false);
        }
    }

    public function test_student_does_not_see_note_section(): void
    {
        $this->noteBy($this->assignedCoach, '受講生に見せないメモ');

        $response = $this->actingAs($this->student)->get(route('enrollments.show', $this->enrollment));

        $response->assertOk();
        $response->assertDontSee('コーチメモ');
        $response->assertDontSee('受講生に見せないメモ');
    }

    public function test_unassigned_coach_cannot_reach_notes(): void
    {
        $this->noteBy($this->assignedCoach);

        $this->actingAs($this->otherCoach)
            ->get(route('enrollments.show', $this->enrollment))
            ->assertForbidden();
    }

    public function test_name_of_withdrawn_author_is_shown(): void
    {
        $this->noteBy($this->colleagueCoach);
        $this->colleagueCoach->delete();

        $this->actingAs($this->admin)
            ->get(route('enrollments.show', $this->enrollment))
            ->assertOk()
            ->assertSee('同僚コーチ花子');
    }

    public function test_note_section_is_hidden_on_deleted_enrollment(): void
    {
        $this->noteBy($this->assignedCoach, '削除済み配下のメモ');
        $this->enrollment->delete();

        $this->actingAs($this->admin)
            ->get(route('enrollments.show', $this->enrollment->id))
            ->assertOk()
            ->assertDontSee('コーチメモ')
            ->assertDontSee('削除済み配下のメモ');
    }

    public function test_show_query_count_does_not_grow_with_note_count(): void
    {
        foreach ([$this->assignedCoach, $this->admin] as $viewer) {
            EnrollmentNote::query()->delete();
            $this->noteBy($viewer);

            // 初回リクエスト固有のクエリを除くためウォームアップしてから計測する
            $this->countShowQueries($viewer);
            $few = $this->countShowQueries($viewer);

            foreach (range(1, 5) as $ignored) {
                $this->noteBy($viewer);
                $this->noteBy($this->colleagueCoach);
            }

            $this->assertSame($few, $this->countShowQueries($viewer));
        }
    }

    private function countShowQueries(User $viewer): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($viewer->fresh())->get(route('enrollments.show', $this->enrollment->id))->assertOk();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
