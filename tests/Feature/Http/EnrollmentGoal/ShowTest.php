<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentGoal;

use App\Models\EnrollmentGoal;
use Illuminate\Support\Facades\DB;

/**
 * 受講登録詳細画面(enrollments.show)での個人目標の閲覧・表示順・操作 UI の出し分け。
 */
class ShowTest extends GoalTestCase
{
    public function test_owner_sees_goals_with_form_and_actions(): void
    {
        EnrollmentGoal::factory()->forEnrollment($this->enrollment)->create(['title' => '未達成の目標']);
        EnrollmentGoal::factory()->forEnrollment($this->enrollment)->achieved()->create(['title' => '達成済みの目標']);

        $response = $this->actingAs($this->student)->get(route('enrollments.show', $this->enrollment));

        $response->assertOk();
        $response->assertSee('未達成の目標');
        $response->assertSee('達成済みの目標');
        $response->assertSee('目標を追加');
        $response->assertSee('line-through', false);
    }

    public function test_assigned_coach_and_admin_see_goals_read_only(): void
    {
        $goal = EnrollmentGoal::factory()->forEnrollment($this->enrollment)->create(['title' => '閲覧専用の目標']);

        foreach ([$this->assignedCoach, $this->admin] as $viewer) {
            $response = $this->actingAs($viewer)->get(route('enrollments.show', $this->enrollment));

            $response->assertOk();
            $response->assertSee('閲覧専用の目標');
            $response->assertDontSee('目標を追加');
            $response->assertDontSee(route('enrollment-goals.edit', $goal), false);
            $response->assertDontSee(route('enrollment-goals.destroy', $goal), false);
            $response->assertDontSee(route('enrollment-goals.markAchieved', $goal), false);
        }
    }

    public function test_unassigned_coach_and_other_student_cannot_reach_goals(): void
    {
        EnrollmentGoal::factory()->forEnrollment($this->enrollment)->create(['title' => '見えない目標']);

        foreach ([$this->otherCoach, $this->otherStudent] as $viewer) {
            $this->actingAs($viewer)
                ->get(route('enrollments.show', $this->enrollment))
                ->assertForbidden();
        }
    }

    public function test_goals_are_ordered_unachieved_first_then_nearest_date_then_newest(): void
    {
        $make = fn (string $title, ?string $date, bool $achieved, string $createdAt) => EnrollmentGoal::factory()
            ->forEnrollment($this->enrollment)
            ->create([
                'title' => $title,
                'target_date' => $date,
                'achieved_at' => $achieved ? now() : null,
                'created_at' => $createdAt,
            ]);

        $make('達成-早い期日', '2030-01-01', true, '2029-01-01 00:00:00');
        $make('未達成-期日なし', null, false, '2029-01-02 00:00:00');
        $make('未達成-遠い期日', '2030-06-01', false, '2029-01-03 00:00:00');
        $make('未達成-近い期日-古い', '2030-02-01', false, '2029-01-04 00:00:00');
        $make('未達成-近い期日-新しい', '2030-02-01', false, '2029-01-05 00:00:00');

        $titles = $this->enrollment->goals()->pluck('title')->all();

        $this->assertSame([
            '未達成-近い期日-新しい',
            '未達成-近い期日-古い',
            '未達成-遠い期日',
            '未達成-期日なし',
            '達成-早い期日',
        ], $titles);
    }

    public function test_show_query_count_does_not_grow_with_goal_count(): void
    {
        EnrollmentGoal::factory()->forEnrollment($this->enrollment)->create();
        $this->actingAs($this->student);

        // 初回リクエスト固有のクエリ(キャッシュ未充填など)を除くためウォームアップしてから計測する
        $this->get(route('enrollments.show', $this->enrollment))->assertOk();

        DB::enableQueryLog();
        $this->get(route('enrollments.show', $this->enrollment))->assertOk();
        $few = count(DB::getQueryLog());

        EnrollmentGoal::factory()->count(10)->forEnrollment($this->enrollment)->create();
        DB::flushQueryLog();
        $this->get(route('enrollments.show', $this->enrollment))->assertOk();
        $many = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($few, $many);
    }
}
