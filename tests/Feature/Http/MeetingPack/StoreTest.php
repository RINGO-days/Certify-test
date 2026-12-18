<?php

declare(strict_types=1);

namespace Tests\Feature\Http\MeetingPack;

use App\Models\MeetingPack;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $override = []): array
    {
        return array_merge([
            'name' => '3 回パック',
            'description' => '説明文',
            'meeting_count' => 3,
            'price' => 7000,
            'stripe_price_id' => 'price_123',
            'sort_order' => 40,
        ], $override);
    }

    public function test_create_screen_is_displayed(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.meeting-packs.create'))->assertOk();
    }

    public function test_admin_creates_pack_as_draft_and_redirects_to_show(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.meeting-packs.store'), $this->validPayload());

        $pack = MeetingPack::query()->firstOrFail();
        $response->assertRedirect(route('admin.meeting-packs.show', $pack));
        $this->assertSame('draft', $pack->status->value);
        $this->assertSame('3 回パック', $pack->name);
        $this->assertSame(3, $pack->meeting_count);
        $this->assertSame(7000, $pack->price);
        $this->assertSame('price_123', $pack->stripe_price_id);
        $this->assertSame(40, $pack->sort_order);
        $this->assertSame($admin->id, $pack->created_by_user_id);
        $this->assertSame($admin->id, $pack->updated_by_user_id);
    }

    public function test_optional_fields_can_be_omitted(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.meeting-packs.store'), [
            'name' => '最小パック',
            'meeting_count' => 1,
            'price' => 0,
        ])->assertRedirect();

        $pack = MeetingPack::query()->firstOrFail();
        $this->assertNull($pack->description);
        $this->assertNull($pack->stripe_price_id);
        $this->assertSame(0, $pack->sort_order);
    }

    public function test_status_in_request_is_ignored(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.meeting-packs.store'), $this->validPayload(['status' => 'published']));

        $this->assertSame('draft', MeetingPack::query()->firstOrFail()->status->value);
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
            'meeting_count required' => [['meeting_count' => ''], 'meeting_count'],
            'meeting_count zero' => [['meeting_count' => 0], 'meeting_count'],
            'meeting_count over max' => [['meeting_count' => 101], 'meeting_count'],
            'meeting_count not integer' => [['meeting_count' => 1.5], 'meeting_count'],
            'price required' => [['price' => ''], 'price'],
            'price negative' => [['price' => -1], 'price'],
            'price over max' => [['price' => 1000001], 'price'],
            'price not integer' => [['price' => 'abc'], 'price'],
            'stripe_price_id too long' => [['stripe_price_id' => str_repeat('a', 256)], 'stripe_price_id'],
            'sort_order negative' => [['sort_order' => -1], 'sort_order'],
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
            ->post(route('admin.meeting-packs.store'), $this->validPayload($override))
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('meeting_packs', 0);
    }

    public function test_boundary_values_are_accepted(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.meeting-packs.store'), $this->validPayload([
            'name' => str_repeat('あ', 100),
            'description' => str_repeat('あ', 2000),
            'meeting_count' => 100,
            'price' => 1000000,
            'stripe_price_id' => str_repeat('a', 255),
            'sort_order' => 9999,
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('meeting_packs', 1);
    }
}
