<?php

declare(strict_types=1);

namespace Tests\Feature\Http\SettingsProfile\Profile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EditTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function userStates(): array
    {
        return [
            '受講生' => ['student'],
            'コーチ' => ['coach'],
            '管理者' => ['admin'],
            '修了済受講生' => ['graduated'],
        ];
    }

    /**
     * @dataProvider userStates
     */
    public function test_every_role_can_view_own_profile(string $state): void
    {
        $user = User::factory()->{$state}()->create(['bio' => '自己紹介のテスト文']);

        $response = $this->actingAs($user)->get(route('settings.profile.edit'));

        $response->assertOk()
            ->assertSee($user->name)
            ->assertSee($user->email)
            ->assertSee('自己紹介のテスト文')
            ->assertSee($user->role->label())
            ->assertSee($user->status->label());
    }

    public function test_meeting_url_field_is_shown_only_to_coach(): void
    {
        $coach = User::factory()->coach()->create();
        $student = User::factory()->student()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($coach)->get(route('settings.profile.edit'))
            ->assertSee('name="meeting_url"', false);
        $this->actingAs($student)->get(route('settings.profile.edit'))
            ->assertDontSee('name="meeting_url"', false);
        $this->actingAs($admin)->get(route('settings.profile.edit'))
            ->assertDontSee('name="meeting_url"', false);
    }

    public function test_password_tab_shows_password_form(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('settings.profile.edit', ['tab' => 'password']));

        $response->assertOk()->assertSee('name="current_password"', false);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('settings.profile.edit'))->assertRedirect('/login');
    }
}
