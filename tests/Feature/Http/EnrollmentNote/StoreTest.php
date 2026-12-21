<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentNote;

use App\Models\EnrollmentNote;

class StoreTest extends NoteTestCase
{
    public function test_assigned_coach_and_admin_can_create_note_as_themselves(): void
    {
        foreach ([$this->assignedCoach, $this->admin] as $author) {
            $this->actingAs($author)
                ->post(route('enrollments.notes.store', $this->enrollment), [
                    'body' => '観察メモ '.$author->id,
                    'author_id' => $this->otherCoach->id,
                ])
                ->assertRedirect(route('enrollments.show', $this->enrollment))
                ->assertSessionHas('success');

            $note = EnrollmentNote::query()->where('body', '観察メモ '.$author->id)->sole();
            $this->assertSame($author->id, $note->author_id);
            $this->assertSame($this->enrollment->id, $note->enrollment_id);
        }
    }

    public function test_body_is_required_and_limited_to_2000_chars(): void
    {
        foreach (['', "  \n ", str_repeat('あ', 2001)] as $body) {
            $this->actingAs($this->assignedCoach)
                ->post(route('enrollments.notes.store', $this->enrollment), ['body' => $body])
                ->assertSessionHasErrors('body');
        }

        $this->assertDatabaseCount('enrollment_notes', 0);
    }

    public function test_crlf_line_break_counts_as_one_char(): void
    {
        $body = str_repeat('あ', 1000)."\r\n".str_repeat('い', 999);

        $this->actingAs($this->assignedCoach)
            ->post(route('enrollments.notes.store', $this->enrollment), ['body' => $body])
            ->assertSessionHasNoErrors();

        $this->assertSame(2000, mb_strlen(EnrollmentNote::query()->sole()->body));
    }

    public function test_unassigned_coach_and_students_cannot_create(): void
    {
        foreach ([$this->otherCoach, $this->student, $this->otherStudent] as $user) {
            $this->actingAs($user)
                ->post(route('enrollments.notes.store', $this->enrollment), ['body' => '不正'])
                ->assertForbidden();
        }

        $this->assertDatabaseCount('enrollment_notes', 0);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->post(route('enrollments.notes.store', $this->enrollment), ['body' => 'x'])
            ->assertRedirect(route('login'));
    }

    public function test_cannot_create_on_deleted_enrollment(): void
    {
        $this->enrollment->delete();

        $this->actingAs($this->admin)
            ->post(route('enrollments.notes.store', $this->enrollment->id), ['body' => 'x'])
            ->assertNotFound();
    }
}
