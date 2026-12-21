<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Avatar;

use App\Models\User;
use App\UseCases\Avatar\StoreAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StoreActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_replaces_avatar_and_deletes_old_file(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/old.png', 'x');
        $user = User::factory()->create(['avatar_url' => Storage::disk('public')->url('avatars/old.png')]);

        app(StoreAction::class)($user, UploadedFile::fake()->create('new.png', 10, 'image/png'));

        Storage::disk('public')->assertMissing('avatars/old.png');
        Storage::disk('public')->assertExists($user->fresh()->avatarPath());
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }
}
