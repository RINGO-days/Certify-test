<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Models\User;
use App\UseCases\Notification\IndexAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\NotificationTestHelpers;
use Tests\TestCase;

/**
 * `GET /notifications`: 認証ユーザーが自分宛の通知一覧(全件 / 未読のみ・ページネーション)を開く。
 */
class IndexTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
    }

    public function test_student_and_coach_can_open_the_index(): void
    {
        foreach ([User::factory()->student()->inProgress()->create(), User::factory()->coach()->inProgress()->create()] as $user) {
            $this->actingAs($user)->get(route('notifications.index'))->assertOk()->assertSee('通知');
        }
    }

    public function test_lists_only_own_notifications_newest_first(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $this->makeNotification($student, ['title' => '古い通知'], createdAt: now()->subDay());
        $this->makeNotification($student, ['title' => '新しい通知'], createdAt: now());
        $this->makeNotification($other, ['title' => '他人宛の通知']);

        $response = $this->actingAs($student)->get(route('notifications.index'));

        $response->assertOk()
            ->assertSeeInOrder(['新しい通知', '古い通知'])
            ->assertDontSee('他人宛の通知');
    }

    public function test_unread_tab_shows_only_unread_and_unread_count(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $this->makeNotification($student, ['title' => '未読A']);
        $this->makeNotification($student, ['title' => '未読B']);
        $this->makeNotification($student, ['title' => '既読C'], read: true);

        $all = $this->actingAs($student)->get(route('notifications.index'));
        $all->assertSee('未読A')->assertSee('既読C');
        $this->assertSame(2, $all->viewData('unreadCount'));
        $this->assertSame('all', $all->viewData('tab'));

        $unread = $this->actingAs($student)->get(route('notifications.index', ['tab' => 'unread']));
        $unread->assertSee('未読A')->assertSee('未読B')->assertDontSee('既読C');
        $this->assertSame('unread', $unread->viewData('tab'));
    }

    public function test_invalid_tab_is_rejected(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($student)
            ->from(route('notifications.index'))
            ->get(route('notifications.index', ['tab' => 'bogus']))
            ->assertSessionHasErrors('tab');
    }

    public function test_shows_empty_state_when_no_notifications(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($student)->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('通知はありません');
    }

    public function test_paginates_and_keeps_tab_query(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        for ($i = 0; $i < IndexAction::PER_PAGE + 3; $i++) {
            $this->makeNotification($student, createdAt: now()->subMinutes($i));
        }

        $first = $this->actingAs($student)->get(route('notifications.index', ['tab' => 'unread']));
        $this->assertCount(IndexAction::PER_PAGE, $first->viewData('notifications'));
        $first->assertSee('tab=unread', false);

        $second = $this->actingAs($student)->get(route('notifications.index', ['tab' => 'unread', 'page' => 2]));
        $this->assertCount(3, $second->viewData('notifications'));
    }

    public function test_query_count_does_not_grow_with_notification_count(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $this->makeNotification($student);
        $this->actingAs($student);
        $this->get(route('notifications.index'))->assertOk(); // セッション・キャッシュ等のウォームアップ

        DB::enableQueryLog();
        $this->get(route('notifications.index'))->assertOk();
        $queriesWithOne = count(DB::getQueryLog());
        DB::flushQueryLog();

        for ($i = 0; $i < 12; $i++) {
            $this->makeNotification($student);
        }
        DB::flushQueryLog();
        $this->get(route('notifications.index'))->assertOk();
        $queriesWithMany = count(DB::getQueryLog());

        $this->assertSame($queriesWithOne, $queriesWithMany);
    }
}
