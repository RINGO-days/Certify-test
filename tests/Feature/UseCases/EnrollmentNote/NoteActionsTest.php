<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\EnrollmentNote;

use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;
use App\UseCases\EnrollmentNote\DestroyAction;
use App\UseCases\EnrollmentNote\StoreAction;
use App\UseCases\EnrollmentNote\UpdateAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NoteActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_creates_note_with_author(): void
    {
        $enrollment = Enrollment::factory()->create();
        $coach = User::factory()->coach()->create();

        $note = app(StoreAction::class)($enrollment, $coach, ['body' => '本文']);

        $this->assertDatabaseHas('enrollment_notes', [
            'id' => $note->id,
            'enrollment_id' => $enrollment->id,
            'author_id' => $coach->id,
            'body' => '本文',
        ]);
    }

    public function test_update_changes_body_only(): void
    {
        $note = EnrollmentNote::factory()->create(['body' => '前']);
        $authorId = $note->author_id;

        app(UpdateAction::class)($note, ['body' => '後']);

        $this->assertSame('後', $note->fresh()->body);
        $this->assertSame($authorId, $note->fresh()->author_id);
    }

    public function test_destroy_removes_record(): void
    {
        $note = EnrollmentNote::factory()->create();

        app(DestroyAction::class)($note);

        $this->assertDatabaseMissing('enrollment_notes', ['id' => $note->id]);
    }
}
