<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentNote;

class DestroyTest extends NoteTestCase
{
    public function test_author_can_delete_own_note_physically(): void
    {
        $note = $this->noteBy($this->assignedCoach);

        $this->actingAs($this->assignedCoach)
            ->delete(route('enrollment-notes.destroy', $note))
            ->assertRedirect(route('enrollments.show', $this->enrollment->id))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('enrollment_notes', ['id' => $note->id]);
    }

    public function test_admin_can_delete_any_note(): void
    {
        $note = $this->noteBy($this->assignedCoach);

        $this->actingAs($this->admin)->delete(route('enrollment-notes.destroy', $note))->assertRedirect();

        $this->assertDatabaseMissing('enrollment_notes', ['id' => $note->id]);
    }

    public function test_other_coaches_and_students_cannot_delete(): void
    {
        $note = $this->noteBy($this->assignedCoach);

        foreach ([$this->colleagueCoach, $this->otherCoach, $this->student, $this->otherStudent] as $user) {
            $this->actingAs($user)->delete(route('enrollment-notes.destroy', $note))->assertForbidden();
        }

        $this->assertDatabaseHas('enrollment_notes', ['id' => $note->id]);
    }

    public function test_author_who_was_unassigned_cannot_delete(): void
    {
        $note = $this->noteBy($this->assignedCoach);
        $this->unassign($this->assignedCoach);

        $this->actingAs($this->assignedCoach)->delete(route('enrollment-notes.destroy', $note))->assertForbidden();

        $this->assertDatabaseHas('enrollment_notes', ['id' => $note->id]);
    }

    public function test_deleting_enrollment_keeps_records_and_blocks_deletion(): void
    {
        $note = $this->noteBy($this->assignedCoach);
        $this->enrollment->delete();

        $this->assertDatabaseHas('enrollment_notes', ['id' => $note->id]);
        $this->actingAs($this->admin)->delete(route('enrollment-notes.destroy', $note))->assertForbidden();
        $this->assertDatabaseHas('enrollment_notes', ['id' => $note->id]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $note = $this->noteBy($this->assignedCoach);

        $this->delete(route('enrollment-notes.destroy', $note))->assertRedirect(route('login'));
    }
}
