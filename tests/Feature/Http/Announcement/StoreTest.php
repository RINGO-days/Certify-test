<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Announcement;

use App\Models\Announcement;
use App\Models\Certification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->inProgress()->create();
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'お知らせ',
            'body' => '本文です',
            'target_type' => 'all_students',
        ], $overrides);
    }

    public function test_admin_dispatches_and_is_redirected_to_detail(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.announcements.store'), $this->payload());

        $announcement = Announcement::query()->sole();
        $response->assertRedirect(route('admin.announcements.show', $announcement))->assertSessionHas('success');
        $this->assertSame($admin->id, $announcement->created_by_user_id);
        $this->assertSame(1, $announcement->dispatched_count);
        $this->assertNotNull($announcement->dispatched_at);
        $this->assertSame(1, $student->notifications()->count());
    }

    public function test_input_for_unselected_target_type_is_ignored(): void
    {
        User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();

        $this->actingAs($this->admin())->post(route('admin.announcements.store'), $this->payload([
            'target_certification_id' => $certification->id,
            'target_user_id' => 'invalid',
        ]))->assertSessionHasNoErrors();

        $announcement = Announcement::query()->sole();
        $this->assertNull($announcement->target_certification_id);
        $this->assertNull($announcement->target_user_id);
    }

    public function test_required_fields_are_validated(): void
    {
        $this->actingAs($this->admin())->post(route('admin.announcements.store'), [])
            ->assertSessionHasErrors(['title', 'body', 'target_type']);

        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_length_limits_and_target_type_are_validated(): void
    {
        $this->actingAs($this->admin())->post(route('admin.announcements.store'), $this->payload([
            'title' => str_repeat('あ', 201),
            'body' => str_repeat('あ', 5001),
            'target_type' => 'coaches',
        ]))->assertSessionHasErrors(['title', 'body', 'target_type']);

        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_crlf_newline_counts_as_one_character(): void
    {
        User::factory()->student()->inProgress()->create();
        $body = str_repeat('あ', 2499)."\r\n".str_repeat('あ', 2500);

        $this->actingAs($this->admin())
            ->post(route('admin.announcements.store'), $this->payload(['body' => $body]))
            ->assertSessionHasNoErrors();

        $this->assertSame(5000, mb_strlen(Announcement::query()->sole()->body));
    }

    public function test_certification_target_requires_non_draft_certification(): void
    {
        $admin = $this->admin();
        $draft = Certification::factory()->draft()->create();

        foreach ([null, $draft->id] as $certificationId) {
            $this->actingAs($admin)->post(route('admin.announcements.store'), $this->payload([
                'target_type' => 'certification',
                'target_certification_id' => $certificationId,
            ]))->assertSessionHasErrors('target_certification_id');
        }

        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_user_target_requires_in_progress_student(): void
    {
        $admin = $this->admin();
        $withdrawn = User::factory()->student()->inProgress()->create();
        $withdrawn->delete();
        $invalidIds = [
            null,
            User::factory()->student()->graduated()->create()->id,
            User::factory()->coach()->inProgress()->create()->id,
            $withdrawn->id,
        ];

        foreach ($invalidIds as $userId) {
            $this->actingAs($admin)->post(route('admin.announcements.store'), $this->payload([
                'target_type' => 'user',
                'target_user_id' => $userId,
            ]))->assertSessionHasErrors('target_user_id');
        }

        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_no_recipient_returns_back_with_error_and_input(): void
    {
        $certification = Certification::factory()->published()->create();

        $this->actingAs($this->admin())
            ->from(route('admin.announcements.create'))
            ->post(route('admin.announcements.store'), $this->payload([
                'target_type' => 'certification',
                'target_certification_id' => $certification->id,
            ]))
            ->assertRedirect(route('admin.announcements.create'))
            ->assertSessionHas('error', '対象となる受講生がいません。')
            ->assertSessionHasInput('title', 'お知らせ');

        $this->assertDatabaseCount('announcements', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_non_admin_is_forbidden_and_guest_is_redirected(): void
    {
        $this->post(route('admin.announcements.store'), $this->payload())->assertRedirect(route('login'));

        foreach ([User::factory()->student(), User::factory()->coach()] as $factory) {
            $this->actingAs($factory->inProgress()->create())
                ->post(route('admin.announcements.store'), $this->payload())
                ->assertForbidden();
        }

        $this->assertDatabaseCount('announcements', 0);
    }
}
