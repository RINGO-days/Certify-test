<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Avatar;

use App\Models\User;
use App\UseCases\Avatar\DestroyAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DestroyActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_clears_avatar_url_and_leaves_files_outside_avatar_directory(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('section-images/keep.png', 'x');
        $user = User::factory()->create([
            'avatar_url' => Storage::disk('public')->url('section-images/keep.png'),
        ]);

        app(DestroyAction::class)($user);

        $this->assertNull($user->fresh()->avatar_url);
        Storage::disk('public')->assertExists('section-images/keep.png');
    }
}
