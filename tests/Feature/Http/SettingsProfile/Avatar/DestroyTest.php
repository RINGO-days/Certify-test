<?php

declare(strict_types=1);

namespace Tests\Feature\Http\SettingsProfile\Avatar;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DestroyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_user_can_delete_own_avatar_only(): void
    {
        Storage::disk('public')->put('avatars/mine.png', 'x');
        Storage::disk('public')->put('avatars/other.png', 'x');
        $user = User::factory()->graduated()->create([
            'avatar_url' => Storage::disk('public')->url('avatars/mine.png'),
        ]);
        $other = User::factory()->create([
            'avatar_url' => Storage::disk('public')->url('avatars/other.png'),
        ]);

        $response = $this->actingAs($user)->delete(route('settings.avatar.destroy'));

        $response->assertRedirect(route('settings.profile.edit'))->assertSessionHas('success');
        $this->assertNull($user->fresh()->avatar_url);
        $this->assertNotNull($other->fresh()->avatar_url);
        Storage::disk('public')->assertMissing('avatars/mine.png');
        Storage::disk('public')->assertExists('avatars/other.png');
    }

    public function test_deleting_without_avatar_does_not_fail(): void
    {
        $user = User::factory()->create(['avatar_url' => null]);

        $this->actingAs($user)->delete(route('settings.avatar.destroy'))
            ->assertRedirect(route('settings.profile.edit'));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->delete(route('settings.avatar.destroy'))->assertRedirect('/login');
    }
}
