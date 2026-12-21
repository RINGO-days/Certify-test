<?php

declare(strict_types=1);

namespace Tests\Feature\Http\SettingsProfile\Profile;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_update_name_and_bio_but_not_protected_attributes(): void
    {
        $student = User::factory()->student()->create(['email' => 'before@example.test']);
        $other = User::factory()->student()->create(['name' => '他人']);

        $response = $this->actingAs($student)->patch(route('settings.profile.update'), [
            'id' => $other->id,
            'name' => '新しい氏名',
            'bio' => '新しい自己紹介',
            'email' => 'after@example.test',
            'role' => UserRole::Admin->value,
            'status' => UserStatus::Graduated->value,
            'meeting_url' => 'https://meet.example.com/ignored',
        ]);

        $response->assertRedirect(route('settings.profile.edit'))->assertSessionHas('success');

        $student->refresh();
        $this->assertSame('新しい氏名', $student->name);
        $this->assertSame('新しい自己紹介', $student->bio);
        $this->assertSame('before@example.test', $student->email);
        $this->assertSame(UserRole::Student, $student->role);
        $this->assertSame(UserStatus::InProgress, $student->status);
        $this->assertNull($student->meeting_url);
        $this->assertSame('他人', $other->fresh()->name);
    }

    public function test_admin_cannot_set_meeting_url(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->patch(route('settings.profile.update'), [
            'name' => '管理者',
            'meeting_url' => 'https://meet.example.com/ignored',
        ])->assertSessionHasNoErrors();

        $this->assertNull($admin->fresh()->meeting_url);
    }

    public function test_graduated_student_can_update_profile(): void
    {
        $user = User::factory()->graduated()->create();

        $this->actingAs($user)->patch(route('settings.profile.update'), ['name' => '修了後の氏名', 'bio' => ''])
            ->assertRedirect(route('settings.profile.edit'));

        $this->assertSame('修了後の氏名', $user->fresh()->name);
        $this->assertNull($user->fresh()->bio);
    }

    public function test_coach_can_update_meeting_url(): void
    {
        $coach = User::factory()->coach()->create();

        $this->actingAs($coach)->patch(route('settings.profile.update'), [
            'name' => 'コーチ',
            'meeting_url' => 'https://zoom.example.com/room',
        ])->assertSessionHasNoErrors();

        $this->assertSame('https://zoom.example.com/room', $coach->fresh()->meeting_url);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidMeetingUrls(): array
    {
        return [
            '空' => [''],
            'URL でない' => ['not-a-url'],
            'http(s) 以外' => ['ftp://example.com/room'],
            '500 文字超' => ['https://example.com/'.str_repeat('a', 500)],
        ];
    }

    /**
     * @dataProvider invalidMeetingUrls
     */
    public function test_coach_meeting_url_is_validated(string $url): void
    {
        $coach = User::factory()->coach()->create(['meeting_url' => 'https://meet.example.com/before']);

        $this->actingAs($coach)
            ->from(route('settings.profile.edit'))
            ->patch(route('settings.profile.update'), ['name' => 'コーチ', 'meeting_url' => $url])
            ->assertRedirect(route('settings.profile.edit'))
            ->assertSessionHasErrors('meeting_url');

        $this->assertSame('https://meet.example.com/before', $coach->fresh()->meeting_url);
    }

    public function test_name_and_bio_are_validated(): void
    {
        $user = User::factory()->create(['name' => '変更前']);

        $this->actingAs($user)->patch(route('settings.profile.update'), ['name' => ''])
            ->assertSessionHasErrors('name');
        $this->actingAs($user)->patch(route('settings.profile.update'), [
            'name' => str_repeat('あ', 51),
            'bio' => str_repeat('あ', 1001),
        ])->assertSessionHasErrors(['name', 'bio']);

        $this->assertSame('変更前', $user->fresh()->name);
    }

    public function test_bio_line_breaks_are_counted_as_one_character(): void
    {
        $user = User::factory()->create();
        $bio = str_repeat('a', 499)."\r\n".str_repeat('b', 500);

        $this->actingAs($user)->patch(route('settings.profile.update'), ['name' => '氏名', 'bio' => $bio])
            ->assertSessionHasNoErrors();

        $this->assertSame(1000, mb_strlen($user->fresh()->bio));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->patch(route('settings.profile.update'), ['name' => 'x'])->assertRedirect('/login');
    }

    public function test_fortify_profile_information_route_is_not_available(): void
    {
        $user = User::factory()->create(['email' => 'before@example.test']);

        $this->actingAs($user)->put('/user/profile-information', [
            'name' => '氏名',
            'email' => 'after@example.test',
        ])->assertNotFound();

        $this->assertSame('before@example.test', $user->fresh()->email);
    }
}
