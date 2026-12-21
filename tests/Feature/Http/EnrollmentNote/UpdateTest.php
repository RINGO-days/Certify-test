<?php

declare(strict_types=1);

namespace Tests\Feature\Http\EnrollmentNote;

class UpdateTest extends NoteTestCase
{
    public function test_author_and_admin_can_edit_and_update_keeping_author(): void
    {
        $note = $this->noteBy($this->assignedCoach);

        foreach ([$this->assignedCoach, $this->admin] as $editor) {
            $this->actingAs($editor)
                ->get(route('enrollment-notes.edit', $note))
                ->assertOk()
                ->assertSee($note->fresh()->body);

            $this->actingAs($editor)
                ->patch(route('enrollment-notes.update', $note), ['body' => '更新 '.$editor->id])
                ->assertRedirect(route('enrollments.show', $this->enrollment->id))
                ->assertSessionHas('success');

            $this->assertSame('更新 '.$editor->id, $note->fresh()->body);
            $this->assertSame($this->assignedCoach->id, $note->fresh()->author_id);
        }
    }

    public function test_body_is_validated(): void
    {
        $note = $this->noteBy($this->assignedCoach);

        foreach (['', str_repeat('あ', 2001)] as $body) {
            $this->actingAs($this->assignedCoach)
                ->patch(route('enrollment-notes.update', $note), ['body' => $body])
                ->assertSessionHasErrors('body');
        }

        $this->assertSame('元の本文', $note->fresh()->body);
    }

    public function test_other_coaches_and_students_cannot_edit_or_update(): void
    {
        $note = $this->noteBy($this->assignedCoach);

        foreach ([$this->colleagueCoach, $this->otherCoach, $this->student, $this->otherStudent] as $user) {
            $this->actingAs($user)->get(route('enrollment-notes.edit', $note))->assertForbidden();
            $this->actingAs($user)
                ->patch(route('enrollment-notes.update', $note), ['body' => '不正'])
                ->assertForbidden();
        }

        $this->assertSame('元の本文', $note->fresh()->body);
    }

    public function test_author_who_was_unassigned_cannot_update(): void
    {
        $note = $this->noteBy($this->assignedCoach);
        $this->unassign($this->assignedCoach);

        $this->actingAs($this->assignedCoach)->get(route('enrollment-notes.edit', $note))->assertForbidden();
        $this->actingAs($this->assignedCoach)
            ->patch(route('enrollment-notes.update', $note), ['body' => '不正'])
            ->assertForbidden();
    }

    public function test_nobody_can_edit_note_of_deleted_enrollment(): void
    {
        $note = $this->noteBy($this->assignedCoach);
        $this->enrollment->delete();

        foreach ([$this->assignedCoach, $this->admin] as $user) {
            $this->actingAs($user)->get(route('enrollment-notes.edit', $note))->assertForbidden();
            $this->actingAs($user)
                ->patch(route('enrollment-notes.update', $note), ['body' => '不正'])
                ->assertForbidden();
        }

        $this->assertSame('元の本文', $note->fresh()->body);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $note = $this->noteBy($this->assignedCoach);

        $this->get(route('enrollment-notes.edit', $note))->assertRedirect(route('login'));
        $this->patch(route('enrollment-notes.update', $note), ['body' => 'x'])->assertRedirect(route('login'));
    }
}
