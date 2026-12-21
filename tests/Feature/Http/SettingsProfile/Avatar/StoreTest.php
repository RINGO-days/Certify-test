<?php

declare(strict_types=1);

namespace Tests\Feature\Http\SettingsProfile\Avatar;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function acceptedFiles(): array
    {
        return [
            'png' => ['icon.png', 'image/png'],
            'jpg' => ['icon.jpg', 'image/jpeg'],
            'webp' => ['icon.webp', 'image/webp'],
        ];
    }

    /**
     * @dataProvider acceptedFiles
     */
    public function test_user_can_upload_avatar(string $name, string $mime): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('settings.avatar.store'), [
            'avatar' => UploadedFile::fake()->create($name, 2048, $mime),
        ]);

        $response->assertRedirect(route('settings.profile.edit'))->assertSessionHas('success');

        $path = $user->fresh()->avatarPath();
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);
        $this->assertSame(Storage::disk('public')->url($path), $user->fresh()->avatar_url);
    }

    /**
     * @return array<string, array{?UploadedFile}>
     */
    public static function rejectedFiles(): array
    {
        return [
            '未選択' => [null],
            'GIF' => [UploadedFile::fake()->create('icon.gif', 10, 'image/gif')],
            'SVG' => [UploadedFile::fake()->create('icon.svg', 10, 'image/svg+xml')],
            '2MB 超' => [UploadedFile::fake()->create('icon.png', 2049, 'image/png')],
        ];
    }

    /**
     * @dataProvider rejectedFiles
     */
    public function test_invalid_file_is_rejected(?UploadedFile $file): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('settings.profile.edit'))
            ->post(route('settings.avatar.store'), ['avatar' => $file])
            ->assertRedirect(route('settings.profile.edit'))
            ->assertSessionHasErrors('avatar');

        $this->assertNull($user->fresh()->avatar_url);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->post(route('settings.avatar.store'))->assertRedirect('/login');
    }
}
