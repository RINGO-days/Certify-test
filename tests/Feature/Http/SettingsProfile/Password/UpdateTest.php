<?php

declare(strict_types=1);

namespace Tests\Feature\Http\SettingsProfile\Password;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UpdateTest extends TestCase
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
    public function test_every_role_can_change_password(string $state): void
    {
        $user = User::factory()->{$state}()->create();

        $response = $this->actingAs($user)->put(route('settings.password.update'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

        $response->assertRedirect(route('settings.profile.edit', ['tab' => 'password']))
            ->assertSessionHas('success');
        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
        $this->assertTrue(Auth::validate(['email' => $user->email, 'password' => 'new-password']));
    }

    /**
     * @return array<string, array{array<string, string>, string, string}>
     */
    public static function invalidInputs(): array
    {
        $valid = [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ];

        return [
            '現在のパスワードが誤り' => [
                [...$valid, 'current_password' => 'wrong-password'],
                'current_password',
                '現在のパスワードが正しくありません。',
            ],
            '8 文字未満' => [
                [...$valid, 'password' => 'short', 'password_confirmation' => 'short'],
                'password',
                '新しいパスワード',
            ],
            '確認欄の不一致' => [
                [...$valid, 'password_confirmation' => 'different-password'],
                'password',
                '新しいパスワード と確認用の入力が一致しません。',
            ],
        ];
    }

    /**
     * @dataProvider invalidInputs
     *
     * @param array<string, string> $input
     */
    public function test_invalid_input_keeps_password_and_shows_error(array $input, string $field, string $message): void
    {
        $user = User::factory()->create();
        $url = route('settings.profile.edit', ['tab' => 'password']);

        $this->actingAs($user)
            ->from($url)
            ->put(route('settings.password.update'), $input)
            ->assertRedirect($url)
            ->assertSessionHasErrorsIn('updatePassword', $field);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->get($url)->assertSee($message);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->put(route('settings.password.update'))->assertRedirect('/login');
    }
}
