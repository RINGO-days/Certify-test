<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaThread;

use App\Enums\QaThreadStatus;
use App\Models\Certification;
use App\Models\QaThread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\QaBoardTestHelpers;
use Tests\TestCase;

/**
 * `GET /qa-board/create` / `POST /qa-board`: 投稿は受講生のみ。資格は公開済必須・文字数制限あり。
 */
class StoreTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_student_can_open_create_form_listing_only_published_certifications(): void
    {
        $this->makePublishedCertification('公開中の資格');
        $this->makeDraftCertification('下書きの資格');

        $this->actingAs($this->makeStudent())
            ->get(route('qa-board.create'))
            ->assertOk()
            ->assertSee('公開中の資格')
            ->assertDontSee('下書きの資格');
    }

    public function test_student_can_post_thread_and_is_redirected_to_detail(): void
    {
        $student = $this->makeStudent();
        $cert = $this->makePublishedCertification();

        $response = $this->actingAs($student)->post(route('qa-board.store'), [
            'certification_id' => $cert->id,
            'title' => '質問のタイトル',
            'body' => '質問の本文です。',
        ]);

        $thread = QaThread::query()->firstOrFail();
        $response->assertRedirect(route('qa-board.show', $thread));
        $this->assertSame($student->id, $thread->user_id);
        $this->assertSame($cert->id, $thread->certification_id);
        $this->assertSame('質問のタイトル', $thread->title);
        $this->assertSame(QaThreadStatus::Unresolved, $thread->status);
        $this->assertNull($thread->resolved_at);
    }

    public function test_student_can_post_to_certification_they_are_not_enrolled_in(): void
    {
        $student = $this->makeStudent();
        $cert = $this->makePublishedCertification();
        $this->assertSame(0, $student->enrollments()->count());

        $this->actingAs($student)->post(route('qa-board.store'), [
            'certification_id' => $cert->id,
            'title' => 't',
            'body' => 'b',
        ])->assertRedirect();

        $this->assertDatabaseCount('qa_threads', 1);
    }

    public function test_certification_is_required(): void
    {
        $this->actingAs($this->makeStudent())
            ->post(route('qa-board.store'), ['title' => 't', 'body' => 'b'])
            ->assertSessionHasErrors('certification_id');

        $this->assertDatabaseCount('qa_threads', 0);
    }

    public function test_title_and_body_are_required(): void
    {
        $cert = $this->makePublishedCertification();

        $this->actingAs($this->makeStudent())
            ->post(route('qa-board.store'), ['certification_id' => $cert->id, 'title' => '', 'body' => ''])
            ->assertSessionHasErrors(['title', 'body']);

        $this->assertDatabaseCount('qa_threads', 0);
    }

    public function test_title_and_body_length_limits(): void
    {
        $student = $this->makeStudent();
        $cert = $this->makePublishedCertification();

        $this->actingAs($student)
            ->post(route('qa-board.store'), [
                'certification_id' => $cert->id,
                'title' => str_repeat('あ', 201),
                'body' => str_repeat('あ', 5001),
            ])
            ->assertSessionHasErrors(['title', 'body']);

        $this->actingAs($student)
            ->post(route('qa-board.store'), [
                'certification_id' => $cert->id,
                'title' => str_repeat('あ', 200),
                'body' => str_repeat('あ', 5000),
            ])
            ->assertSessionDoesntHaveErrors();

        $this->assertDatabaseCount('qa_threads', 1);
    }

    public function test_cannot_post_to_unpublished_or_nonexistent_certification(): void
    {
        $student = $this->makeStudent();
        $draft = $this->makeDraftCertification();
        $archived = Certification::factory()->archived()->create();

        foreach ([$draft->id, $archived->id, 'not-a-real-id'] as $certificationId) {
            $this->actingAs($student)
                ->post(route('qa-board.store'), ['certification_id' => $certificationId, 'title' => 't', 'body' => 'b'])
                ->assertSessionHasErrors('certification_id');
        }

        $this->assertDatabaseCount('qa_threads', 0);
    }

    public function test_coach_and_admin_cannot_post(): void
    {
        $cert = $this->makePublishedCertification();
        $coach = $this->makeCoach();
        $this->assignCoach($coach, $cert);
        $payload = ['certification_id' => $cert->id, 'title' => 't', 'body' => 'b'];

        $this->actingAs($coach)->get(route('qa-board.create'))->assertForbidden();
        $this->actingAs($coach)->post(route('qa-board.store'), $payload)->assertForbidden();
        $this->actingAs($this->makeAdmin())->get(route('qa-board.create'))->assertForbidden();
        $this->actingAs($this->makeAdmin())->post(route('qa-board.store'), $payload)->assertForbidden();

        $this->assertDatabaseCount('qa_threads', 0);
    }

    public function test_guest_cannot_post(): void
    {
        $cert = $this->makePublishedCertification();

        $this->post(route('qa-board.store'), ['certification_id' => $cert->id, 'title' => 't', 'body' => 'b'])
            ->assertRedirect('/login');
    }
}
