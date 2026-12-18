<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\QaReply;
use App\Models\QaThread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\QaBoardTestHelpers;
use Tests\TestCase;

/**
 * QaThread の可視範囲スコープ・絞り込みスコープ・関連の検証。
 */
class QaThreadTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_visible_to_scope_by_role(): void
    {
        $published = $this->makePublishedCertification();
        $draft = $this->makeDraftCertification();
        $coach = $this->makeCoach();
        $this->assignCoach($coach, $published);
        $other = $this->makePublishedCertification('担当外');

        $visible = QaThread::factory()->create(['certification_id' => $published->id]);
        $draftThread = QaThread::factory()->create(['certification_id' => $draft->id]);
        $otherThread = QaThread::factory()->create(['certification_id' => $other->id]);

        $this->assertEqualsCanonicalizing(
            [$visible->id, $draftThread->id, $otherThread->id],
            QaThread::query()->visibleTo($this->makeAdmin())->pluck('id')->all(),
        );
        $this->assertEqualsCanonicalizing(
            [$visible->id, $otherThread->id],
            QaThread::query()->visibleTo($this->makeStudent())->pluck('id')->all(),
        );
        $this->assertSame(
            [$visible->id],
            QaThread::query()->visibleTo($coach)->pluck('id')->all(),
        );
    }

    public function test_replies_are_ordered_oldest_first(): void
    {
        $thread = QaThread::factory()->create();
        $newer = QaReply::factory()->create(['qa_thread_id' => $thread->id, 'created_at' => now()]);
        $older = QaReply::factory()->create(['qa_thread_id' => $thread->id, 'created_at' => now()->subDay()]);

        $this->assertSame([$older->id, $newer->id], $thread->replies->pluck('id')->all());
    }

    public function test_deleting_thread_cascades_to_replies(): void
    {
        $thread = QaThread::factory()->create();
        QaReply::factory()->count(2)->create(['qa_thread_id' => $thread->id]);

        $thread->delete();

        $this->assertDatabaseCount('qa_replies', 0);
    }

    public function test_is_resolved(): void
    {
        $this->assertFalse(QaThread::factory()->make()->isResolved());
        $this->assertTrue(QaThread::factory()->resolved()->make()->isResolved());
    }
}
