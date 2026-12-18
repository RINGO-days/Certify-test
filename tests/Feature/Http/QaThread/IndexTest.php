<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaThread;

use App\Models\CertificationCoachAssignment;
use App\Models\QaReply;
use App\Models\QaThread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\QaBoardTestHelpers;
use Tests\TestCase;

/**
 * `GET /qa-board` の一覧: 可視範囲(受講生 / コーチ / 公開停止) / 新着順 / ページネーション / 絞り込み / N+1 を検証する。
 */
class IndexTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('qa-board.index'))->assertRedirect('/login');
    }

    public function test_student_sees_threads_of_all_published_certifications(): void
    {
        $student = $this->makeStudent();
        $certA = $this->makePublishedCertification('資格A');
        $certB = $this->makePublishedCertification('資格B');
        QaThread::factory()->create(['certification_id' => $certA->id, 'title' => 'Aの質問']);
        QaThread::factory()->create(['certification_id' => $certB->id, 'title' => 'Bの質問']);

        $this->actingAs($student)
            ->get(route('qa-board.index'))
            ->assertOk()
            ->assertSee('Aの質問')
            ->assertSee('Bの質問');
    }

    public function test_threads_of_unpublished_certification_are_hidden_from_student_and_coach(): void
    {
        $student = $this->makeStudent();
        $coach = $this->makeCoach();
        $draft = $this->makeDraftCertification();
        $this->assignCoach($coach, $draft);
        QaThread::factory()->create(['certification_id' => $draft->id, 'title' => '公開停止中の質問']);

        $this->actingAs($student)->get(route('qa-board.index'))->assertOk()->assertDontSee('公開停止中の質問');
        $this->actingAs($coach)->get(route('qa-board.index'))->assertOk()->assertDontSee('公開停止中の質問');
    }

    public function test_coach_sees_only_threads_of_assigned_certifications(): void
    {
        $coach = $this->makeCoach();
        $assigned = $this->makePublishedCertification('担当資格');
        $other = $this->makePublishedCertification('担当外資格');
        $this->assignCoach($coach, $assigned);
        QaThread::factory()->create(['certification_id' => $assigned->id, 'title' => '担当資格の質問']);
        QaThread::factory()->create(['certification_id' => $other->id, 'title' => '担当外資格の質問']);

        $this->actingAs($coach)
            ->get(route('qa-board.index'))
            ->assertOk()
            ->assertSee('担当資格の質問')
            ->assertDontSee('担当外資格の質問');
    }

    public function test_unassigned_coach_assignment_does_not_grant_visibility(): void
    {
        $coach = $this->makeCoach();
        $cert = $this->makePublishedCertification();
        CertificationCoachAssignment::factory()->unassigned()->create([
            'certification_id' => $cert->id,
            'user_id' => $coach->id,
        ]);
        QaThread::factory()->create(['certification_id' => $cert->id, 'title' => '解除済み担当の質問']);

        $this->actingAs($coach)->get(route('qa-board.index'))->assertOk()->assertDontSee('解除済み担当の質問');
    }

    public function test_admin_cannot_use_public_board_routes(): void
    {
        $this->actingAs($this->makeAdmin())->get(route('qa-board.index'))->assertForbidden();
    }

    public function test_threads_are_ordered_newest_first(): void
    {
        $student = $this->makeStudent();
        $cert = $this->makePublishedCertification();
        QaThread::factory()->create(['certification_id' => $cert->id, 'title' => '古い質問', 'created_at' => now()->subDays(3)]);
        QaThread::factory()->create(['certification_id' => $cert->id, 'title' => '新しい質問', 'created_at' => now()->subHour()]);
        QaThread::factory()->create(['certification_id' => $cert->id, 'title' => '真ん中の質問', 'created_at' => now()->subDay()]);

        $this->actingAs($student)
            ->get(route('qa-board.index'))
            ->assertSeeInOrder(['新しい質問', '真ん中の質問', '古い質問']);
    }

    public function test_pagination_splits_threads_and_keeps_filters_in_links(): void
    {
        $student = $this->makeStudent();
        $cert = $this->makePublishedCertification();
        QaThread::factory()->count(16)->sequence(fn ($seq) => [
            'certification_id' => $cert->id,
            'title' => sprintf('質問%02d', $seq->index + 1),
            'created_at' => now()->subMinutes(100 - $seq->index),
        ])->create();

        $first = $this->actingAs($student)->get(route('qa-board.index', ['status' => 'unresolved']));
        $first->assertOk()->assertSee('質問16')->assertDontSee('質問01');
        $first->assertSee('status=unresolved', false);

        $this->actingAs($student)
            ->get(route('qa-board.index', ['status' => 'unresolved', 'page' => 2]))
            ->assertOk()
            ->assertSee('質問01')
            ->assertDontSee('質問16');
    }

    public function test_filter_by_certification(): void
    {
        $student = $this->makeStudent();
        $certA = $this->makePublishedCertification('資格A');
        $certB = $this->makePublishedCertification('資格B');
        QaThread::factory()->create(['certification_id' => $certA->id, 'title' => 'Aの質問']);
        QaThread::factory()->create(['certification_id' => $certB->id, 'title' => 'Bの質問']);

        $this->actingAs($student)
            ->get(route('qa-board.index', ['certification_id' => $certA->id]))
            ->assertOk()
            ->assertSee('Aの質問')
            ->assertDontSee('Bの質問');
    }

    public function test_filter_by_status(): void
    {
        $student = $this->makeStudent();
        $cert = $this->makePublishedCertification();
        QaThread::factory()->create(['certification_id' => $cert->id, 'title' => '未解決の質問']);
        QaThread::factory()->resolved()->create(['certification_id' => $cert->id, 'title' => '解決済の質問']);

        $this->actingAs($student)->get(route('qa-board.index', ['status' => 'unresolved']))
            ->assertSee('未解決の質問')->assertDontSee('解決済の質問');
        $this->actingAs($student)->get(route('qa-board.index', ['status' => 'resolved']))
            ->assertSee('解決済の質問')->assertDontSee('未解決の質問');
        $this->actingAs($student)->get(route('qa-board.index'))
            ->assertSee('未解決の質問')->assertSee('解決済の質問');
    }

    public function test_filter_by_keyword_matches_title_or_body_partially(): void
    {
        $student = $this->makeStudent();
        $cert = $this->makePublishedCertification();
        QaThread::factory()->create(['certification_id' => $cert->id, 'title' => '二分探索木について', 'body' => '本文は別の内容です']);
        QaThread::factory()->create(['certification_id' => $cert->id, 'title' => '別のタイトル', 'body' => 'ハッシュ表の衝突解決が分かりません']);
        QaThread::factory()->create(['certification_id' => $cert->id, 'title' => '無関係な質問', 'body' => '関係のない本文']);

        $this->actingAs($student)->get(route('qa-board.index', ['keyword' => '探索木']))
            ->assertSee('二分探索木について')->assertDontSee('別のタイトル')->assertDontSee('無関係な質問');
        $this->actingAs($student)->get(route('qa-board.index', ['keyword' => '衝突解決']))
            ->assertSee('別のタイトル')->assertDontSee('二分探索木について');
    }

    public function test_keyword_wildcards_are_treated_literally(): void
    {
        $student = $this->makeStudent();
        $cert = $this->makePublishedCertification();
        QaThread::factory()->create(['certification_id' => $cert->id, 'title' => '普通の質問', 'body' => '普通の本文']);

        $this->actingAs($student)
            ->get(route('qa-board.index', ['keyword' => '%']))
            ->assertOk()
            ->assertDontSee('普通の質問');
    }

    public function test_combined_filters_are_applied_together(): void
    {
        $student = $this->makeStudent();
        $certA = $this->makePublishedCertification('資格A');
        $certB = $this->makePublishedCertification('資格B');
        QaThread::factory()->resolved()->create(['certification_id' => $certA->id, 'title' => '条件に合う質問', 'body' => 'キーワード']);
        QaThread::factory()->create(['certification_id' => $certA->id, 'title' => '未解決なので除外', 'body' => 'キーワード']);
        QaThread::factory()->resolved()->create(['certification_id' => $certB->id, 'title' => '別資格なので除外', 'body' => 'キーワード']);

        $this->actingAs($student)
            ->get(route('qa-board.index', ['certification_id' => $certA->id, 'status' => 'resolved', 'keyword' => 'キーワード']))
            ->assertSee('条件に合う質問')
            ->assertDontSee('未解決なので除外')
            ->assertDontSee('別資格なので除外');
    }

    public function test_invalid_status_is_rejected(): void
    {
        $this->actingAs($this->makeStudent())
            ->from(route('qa-board.index'))
            ->get(route('qa-board.index', ['status' => 'unknown']))
            ->assertSessionHasErrors('status');
    }

    public function test_reply_count_is_shown_per_thread(): void
    {
        $student = $this->makeStudent();
        $cert = $this->makePublishedCertification();
        $thread = QaThread::factory()->create(['certification_id' => $cert->id]);
        QaReply::factory()->count(3)->create(['qa_thread_id' => $thread->id]);

        $this->actingAs($student)->get(route('qa-board.index'))->assertOk()->assertSeeInOrder(['3', '回答']);
    }

    public function test_query_count_does_not_grow_with_number_of_threads(): void
    {
        $student = $this->makeStudent();
        $cert = $this->makePublishedCertification();
        $this->seedThreadsWithReplies($cert->id, 2);

        // レイアウト常駐部品(資格スイッチャー等)は同一ユーザーインスタンスの初回リクエストでのみクエリが走るため、先に温めておく
        $this->actingAs($student)->get(route('qa-board.index'))->assertOk();

        $few = $this->countQueriesForIndex($student);

        $this->seedThreadsWithReplies($cert->id, 12);

        $many = $this->countQueriesForIndex($student);

        $this->assertSame($few, $many, '一覧のクエリ数がスレッド件数に比例して増えています(N+1)');
    }

    private function seedThreadsWithReplies(string $certificationId, int $count): void
    {
        QaThread::factory()->count($count)->create(['certification_id' => $certificationId])
            ->each(fn (QaThread $thread) => QaReply::factory()->count(2)->create(['qa_thread_id' => $thread->id]));
    }

    private function countQueriesForIndex($user): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($user)->get(route('qa-board.index'))->assertOk();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
