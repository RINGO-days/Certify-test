<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\MeetingPack;
use App\Models\User;
use App\Policies\MeetingPackPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * MeetingPackPolicy の ability × Role マトリクス検証。全 ability が admin のみ true。
 */
class MeetingPackPolicyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function matrix(): array
    {
        $cases = [];
        foreach (['viewAny', 'view', 'create', 'update', 'delete', 'publish', 'archive', 'unarchive'] as $ability) {
            foreach (['admin' => true, 'coach' => false, 'student' => false] as $role => $expected) {
                $cases["{$ability} / {$role}"] = [$ability, $role, $expected];
            }
        }

        return $cases;
    }

    #[DataProvider('matrix')]
    public function test_ability_is_admin_only(string $ability, string $role, bool $expected): void
    {
        $actor = User::factory()->{$role}()->create();
        $pack = MeetingPack::factory()->create();
        $policy = new MeetingPackPolicy;

        $result = in_array($ability, ['viewAny', 'create'], true)
            ? $policy->{$ability}($actor)
            : $policy->{$ability}($actor, $pack);

        $this->assertSame($expected, $result);
    }
}
