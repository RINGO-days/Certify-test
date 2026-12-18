<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Plan;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function validPayload(array $override = []): array
    {
        return array_merge([
            'name' => '3 ヶ月プラン',
            'description' => '説明文',
            'duration_days' => 90,
            'default_meeting_quota' => 12,
            'sort_order' => 40,
        ], $override);
    }

    public function test_create_screen_is_displayed(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.plans.create'))->assertOk();
    }

    public function test_admin_creates_plan_as_draft_and_redirects_to_show(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.plans.store'), $this->validPayload());

        $plan = Plan::query()->firstOrFail();
        $response->assertRedirect(route('admin.plans.show', $plan));
        $this->assertSame('draft', $plan->status->value);
        $this->assertSame('3 ヶ月プラン', $plan->name);
        $this->assertSame(90, $plan->duration_days);
        $this->assertSame(12, $plan->default_meeting_quota);
        $this->assertSame(40, $plan->sort_order);
        $this->assertSame($admin->id, $plan->created_by_user_id);
        $this->assertSame($admin->id, $plan->updated_by_user_id);
    }

    public function test_optional_fields_can_be_omitted(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.plans.store'), [
            'name' => '最小プラン',
            'duration_days' => 1,
            'default_meeting_quota' => 0,
        ])->assertRedirect();

        $plan = Plan::query()->firstOrFail();
        $this->assertNull($plan->description);
        $this->assertSame(0, $plan->sort_order);
    }

    public function test_status_in_request_is_ignored(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.plans.store'), $this->validPayload(['status' => 'published']));

        $this->assertSame('draft', Plan::query()->firstOrFail()->status->value);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function invalidPayloads(): array
    {
        return [
            'name required' => [['name' => ''], 'name'],
            'name too long' => [['name' => str_repeat('あ', 101)], 'name'],
            'description too long' => [['description' => str_repeat('あ', 2001)], 'description'],
            'duration_days required' => [['duration_days' => ''], 'duration_days'],
            'duration_days zero' => [['duration_days' => 0], 'duration_days'],
            'duration_days over max' => [['duration_days' => 3651], 'duration_days'],
            'duration_days not integer' => [['duration_days' => 1.5], 'duration_days'],
            'quota required' => [['default_meeting_quota' => ''], 'default_meeting_quota'],
            'quota negative' => [['default_meeting_quota' => -1], 'default_meeting_quota'],
            'quota over max' => [['default_meeting_quota' => 1001], 'default_meeting_quota'],
            'quota not integer' => [['default_meeting_quota' => 'abc'], 'default_meeting_quota'],
            'sort_order negative' => [['sort_order' => -1], 'sort_order'],
            'sort_order over max' => [['sort_order' => 10000], 'sort_order'],
            'sort_order not integer' => [['sort_order' => 'abc'], 'sort_order'],
        ];
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_input_is_rejected(array $override, string $field): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.plans.store'), $this->validPayload($override))
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('plans', 0);
    }

    public function test_boundary_values_are_accepted(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.plans.store'), $this->validPayload([
            'name' => str_repeat('あ', 100),
            'description' => str_repeat('あ', 2000),
            'duration_days' => 3650,
            'default_meeting_quota' => 1000,
            'sort_order' => 9999,
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('plans', 1);
    }
}
