<?php

declare(strict_types=1);

namespace Tests\Feature\Http\GoogleCalendar;

use App\Models\GoogleCredential;
use App\Models\User;
use App\Services\GoogleCalendar\FakeGoogleCalendarGateway;
use App\UseCases\GoogleCalendar\StartConnectionAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoogleCalendarConnectionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 連携開始 → Google のコールバック URL を取り出す(fake は認可画面を経由せず自アプリの callback へ戻す)。
     */
    private function startConnection(User $coach, ?string $redirectPath = null): string
    {
        $query = $redirectPath === null ? [] : ['redirect_path' => $redirectPath];

        $response = $this->actingAs($coach)->get(route('settings.google-calendar.redirect', $query));
        $response->assertRedirect();

        return $response->headers->get('Location');
    }

    public function test_connect_redirects_to_authorization_with_state(): void
    {
        $coach = User::factory()->coach()->create();

        $location = $this->startConnection($coach);

        $session = session(StartConnectionAction::SESSION_KEY);
        $this->assertNotEmpty($session['state']);
        $this->assertSame($coach->id, $session['user_id']);
        $this->assertStringContainsString('state='.$session['state'], $location);
    }

    public function test_full_flow_stores_credential_and_returns_to_settings(): void
    {
        $coach = User::factory()->coach()->create();

        $location = $this->startConnection($coach);
        $response = $this->actingAs($coach)->get($location);

        $response->assertRedirect('/settings/availability');
        $response->assertSessionHas('success');
        $credential = GoogleCredential::query()->where('user_id', $coach->id)->first();
        $this->assertNotNull($credential);
        $this->assertSame('fake-coach@example.test', $credential->calendar_id);
        $this->assertNotEmpty($credential->access_token);
        $this->assertNotEmpty($credential->refresh_token);
        $this->assertNotNull($credential->connected_at);
        // 解決済みの state は使い捨て
        $this->assertNull(session(StartConnectionAction::SESSION_KEY));
    }

    public function test_settings_page_shows_connected_state(): void
    {
        $coach = User::factory()->coach()->create();
        $location = $this->startConnection($coach);
        $this->actingAs($coach)->get($location);

        $this->actingAs($coach)->get(route('settings.availability.index'))
            ->assertOk()
            ->assertSee('連携中')
            ->assertSee('連携を解除する')
            ->assertSee('fake-coach@example.test');
    }

    public function test_reconnecting_keeps_a_single_credential(): void
    {
        $coach = User::factory()->coach()->create();
        GoogleCredential::factory()->forCoach($coach)->create(['refresh_token' => 'old-refresh']);

        $this->actingAs($coach)->get($this->startConnection($coach));

        $this->assertSame(1, GoogleCredential::query()->where('user_id', $coach->id)->count());
    }

    public function test_redirect_path_returns_to_given_internal_path(): void
    {
        $coach = User::factory()->coach()->create();

        $location = $this->startConnection($coach, '/settings/availability?tab=meeting');
        $response = $this->actingAs($coach)->get($location);

        $response->assertRedirect('/settings/availability?tab=meeting');
    }

    /**
     * @dataProvider unsafePaths
     */
    public function test_external_redirect_path_is_never_followed(string $unsafe): void
    {
        $coach = User::factory()->coach()->create();

        $location = $this->startConnection($coach, $unsafe);
        $response = $this->actingAs($coach)->get($location);

        $response->assertRedirect('/settings/availability');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafePaths(): array
    {
        return [
            'absolute url' => ['https://evil.example.com/steal'],
            'protocol relative' => ['//evil.example.com'],
            'backslash trick' => ['/\\evil.example.com'],
            'no leading slash' => ['evil.example.com'],
            'javascript scheme' => ['javascript:alert(1)'],
        ];
    }

    public function test_safe_path_helper(): void
    {
        $this->assertSame('/settings/availability', StartConnectionAction::safePath(null));
        $this->assertSame('/settings/availability', StartConnectionAction::safePath(''));
        $this->assertSame('/meetings', StartConnectionAction::safePath('/meetings'));
        $this->assertSame('/settings/availability', StartConnectionAction::safePath("/ok\r\nLocation: x"));
    }

    public function test_callback_with_wrong_state_is_rejected(): void
    {
        $coach = User::factory()->coach()->create();
        $this->startConnection($coach);

        $response = $this->actingAs($coach)->get(route('settings.google-calendar.callback', [
            'code' => 'fake-code',
            'state' => 'forged-state',
        ]));

        $response->assertRedirect(route('settings.availability.index'));
        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('google_credentials', ['user_id' => $coach->id]);
    }

    public function test_callback_without_state_is_rejected(): void
    {
        $coach = User::factory()->coach()->create();
        $this->startConnection($coach);

        $response = $this->actingAs($coach)->get(route('settings.google-calendar.callback', ['code' => 'fake-code']));

        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('google_credentials', ['user_id' => $coach->id]);
    }

    public function test_callback_without_prior_start_is_rejected(): void
    {
        $coach = User::factory()->coach()->create();

        $response = $this->actingAs($coach)->get(route('settings.google-calendar.callback', [
            'code' => 'fake-code',
            'state' => 'anything',
        ]));

        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('google_credentials', ['user_id' => $coach->id]);
    }

    public function test_state_issued_for_another_user_is_rejected(): void
    {
        $coach = User::factory()->coach()->create();
        $other = User::factory()->coach()->create();
        $location = $this->startConnection($coach);

        // 別コーチのセッションへ state を持ち込んで callback を踏ませる(セッション固定 / 他人の連携の乗っ取り)
        $this->flushSession();
        $this->actingAs($other)->withSession([
            StartConnectionAction::SESSION_KEY => [
                'state' => 'the-state',
                'user_id' => $coach->id,
                'redirect_path' => '/settings/availability',
            ],
        ]);
        $response = $this->get(route('settings.google-calendar.callback', ['code' => 'fake-code', 'state' => 'the-state']));

        $response->assertSessionHas('error');
        $this->assertDatabaseMissing('google_credentials', ['user_id' => $other->id]);
        $this->assertDatabaseMissing('google_credentials', ['user_id' => $coach->id]);
        $this->assertNotEmpty($location);
    }

    public function test_state_cannot_be_replayed(): void
    {
        $coach = User::factory()->coach()->create();
        $location = $this->startConnection($coach);
        $this->actingAs($coach)->get($location);
        GoogleCredential::query()->delete();

        $response = $this->actingAs($coach)->get($location);

        $response->assertSessionHas('error');
        $this->assertDatabaseCount('google_credentials', 0);
    }

    public function test_denied_authorization_does_not_connect(): void
    {
        $coach = User::factory()->coach()->create();
        $this->startConnection($coach);

        $response = $this->actingAs($coach)->get(route('settings.google-calendar.callback', ['error' => 'access_denied']));

        $response->assertRedirect(route('settings.availability.index'));
        $response->assertSessionHas('error');
        $this->assertDatabaseCount('google_credentials', 0);
        $this->assertNull(session(StartConnectionAction::SESSION_KEY));
    }

    public function test_google_failure_during_token_exchange_does_not_connect(): void
    {
        $coach = User::factory()->coach()->create();
        $location = $this->startConnection($coach);
        app(FakeGoogleCalendarGateway::class)->failing();

        $response = $this->actingAs($coach)->get($location);

        $response->assertRedirect(route('settings.availability.index'));
        $response->assertSessionHas('error');
        $this->assertDatabaseCount('google_credentials', 0);
    }

    public function test_reconnect_without_new_refresh_token_keeps_existing_one(): void
    {
        $coach = User::factory()->coach()->create();
        GoogleCredential::factory()->forCoach($coach)->create(['refresh_token' => 'old-refresh']);
        $location = $this->startConnection($coach);
        app(FakeGoogleCalendarGateway::class)->withoutRefreshToken();

        $this->actingAs($coach)->get($location);

        $this->assertSame('old-refresh', GoogleCredential::query()->where('user_id', $coach->id)->value('refresh_token'));
    }

    public function test_disconnect_deletes_credential(): void
    {
        $coach = User::factory()->coach()->create();
        GoogleCredential::factory()->forCoach($coach)->create();

        $response = $this->actingAs($coach)->delete(route('settings.google-calendar.destroy'));

        $response->assertRedirect(route('settings.availability.index'));
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('google_credentials', ['user_id' => $coach->id]);
        // 次のリクエストは新しい User インスタンスで処理される(読み込み済みのリレーションを持ち越さない)
        $this->actingAs($coach->fresh())->get(route('settings.availability.index'))
            ->assertSee('未連携')
            ->assertSee('Googleカレンダーと連携する');
    }

    public function test_disconnect_when_not_connected_is_harmless(): void
    {
        $coach = User::factory()->coach()->create();

        $this->actingAs($coach)->delete(route('settings.google-calendar.destroy'))
            ->assertRedirect(route('settings.availability.index'));
    }

    public function test_disconnect_only_affects_own_credential(): void
    {
        $coach = User::factory()->coach()->create();
        $other = User::factory()->coach()->create();
        GoogleCredential::factory()->forCoach($coach)->create();
        GoogleCredential::factory()->forCoach($other)->create();

        $this->actingAs($coach)->delete(route('settings.google-calendar.destroy'));

        $this->assertDatabaseHas('google_credentials', ['user_id' => $other->id]);
    }

    /**
     * @dataProvider nonCoachRoles
     */
    public function test_non_coach_cannot_use_any_route(string $factoryState): void
    {
        $user = User::factory()->{$factoryState}()->create();

        $this->actingAs($user)->get(route('settings.google-calendar.redirect'))->assertForbidden();
        $this->actingAs($user)->get(route('settings.google-calendar.callback', ['code' => 'x', 'state' => 'y']))->assertForbidden();
        $this->actingAs($user)->delete(route('settings.google-calendar.destroy'))->assertForbidden();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonCoachRoles(): array
    {
        return ['student' => ['student'], 'admin' => ['admin']];
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('settings.google-calendar.redirect'))->assertRedirect(route('login'));
        $this->get(route('settings.google-calendar.callback'))->assertRedirect(route('login'));
        $this->delete(route('settings.google-calendar.destroy'))->assertRedirect(route('login'));
    }
}
