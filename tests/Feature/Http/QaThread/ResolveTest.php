<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaThread;

use App\Enums\QaThreadStatus;
use App\Models\QaThread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\QaBoardTestHelpers;
use Tests\TestCase;

/**
 * `POST /qa-board/{thread}/resolve` / `unresolve`: 解決済 / 未解決の切り替えは投稿者本人のみ。
 */
class ResolveTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_author_can_resolve_and_unresolve(): void
    {
        $author = $this->makeStudent();
        $thread = QaThread::factory()->create(['user_id' => $author->id]);

        $this->actingAs($author)->post(route('qa-board.resolve', $thread))->assertRedirect(route('qa-board.show', $thread));
        $thread->refresh();
        $this->assertSame(QaThreadStatus::Resolved, $thread->status);
        $this->assertNotNull($thread->resolved_at);

        $this->actingAs($author)->post(route('qa-board.unresolve', $thread))->assertRedirect(route('qa-board.show', $thread));
        $thread->refresh();
        $this->assertSame(QaThreadStatus::Unresolved, $thread->status);
        $this->assertNull($thread->resolved_at);
    }

    public function test_other_student_cannot_toggle(): void
    {
        $thread = QaThread::factory()->create();
        $stranger = $this->makeStudent();

        $this->actingAs($stranger)->post(route('qa-board.resolve', $thread))->assertForbidden();
        $this->assertSame(QaThreadStatus::Unresolved, $thread->fresh()->status);

        $resolved = QaThread::factory()->resolved()->create();
        $this->actingAs($stranger)->post(route('qa-board.unresolve', $resolved))->assertForbidden();
        $this->assertSame(QaThreadStatus::Resolved, $resolved->fresh()->status);
    }

    public function test_coach_and_admin_cannot_toggle(): void
    {
        $cert = $this->makePublishedCertification();
        $coach = $this->makeCoach();
        $this->assignCoach($coach, $cert);
        $thread = QaThread::factory()->create(['certification_id' => $cert->id]);

        $this->actingAs($coach)->post(route('qa-board.resolve', $thread))->assertForbidden();
        $this->actingAs($this->makeAdmin())->post(route('qa-board.resolve', $thread))->assertForbidden();
        $this->assertSame(QaThreadStatus::Unresolved, $thread->fresh()->status);
    }
}
