<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingPack;

use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 面談パック管理の全エンドポイントが admin 専用であること（student / coach は 403、未ログインはログインへ）を検証する。
 */
class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<array{0: string, 1: string, 2: bool}> [HTTP メソッド, ルート名, パック指定の有無]
     */
    private function endpoints(): array
    {
        return [
            ['get', 'admin.meeting-packs.index', false],
            ['get', 'admin.meeting-packs.create', false],
            ['post', 'admin.meeting-packs.store', false],
            ['get', 'admin.meeting-packs.show', true],
            ['get', 'admin.meeting-packs.edit', true],
            ['patch', 'admin.meeting-packs.update', true],
            ['delete', 'admin.meeting-packs.destroy', true],
            ['post', 'admin.meeting-packs.publish', true],
            ['post', 'admin.meeting-packs.archive', true],
            ['post', 'admin.meeting-packs.unarchive', true],
        ];
    }

    public function test_student_and_coach_get_403_on_every_endpoint(): void
    {
        $pack = MeetingPack::factory()->draft()->create();

        foreach (['student', 'coach'] as $role) {
            $user = User::factory()->{$role}()->create();

            foreach ($this->endpoints() as [$method, $name, $needsPack]) {
                $url = $needsPack ? route($name, $pack) : route($name);

                $this->actingAs($user)->{$method}($url)->assertForbidden();
            }
        }

        $this->assertDatabaseCount('meeting_packs', 1);
        $this->assertSame('draft', $pack->fresh()->status->value);
    }

    public function test_guest_is_redirected_to_login_on_every_endpoint(): void
    {
        $pack = MeetingPack::factory()->draft()->create();

        foreach ($this->endpoints() as [$method, $name, $needsPack]) {
            $url = $needsPack ? route($name, $pack) : route($name);

            $this->{$method}($url)->assertRedirect(route('login'));
        }
    }
}
