<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\AiChatConversation;
use App\Models\User;
use App\Policies\AiChatConversationPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * AI 相談の認可: 学習中の受講生のみ、会話はオーナーのみ。
 */
class AiChatConversationPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_learning_student_can_use_and_own_conversation(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $conversation = AiChatConversation::factory()->forUser($student)->create();
        $policy = new AiChatConversationPolicy;

        $this->assertTrue($policy->viewAny($student));
        $this->assertTrue($policy->create($student));
        foreach (['view', 'update', 'delete', 'sendMessage'] as $ability) {
            $this->assertTrue($policy->{$ability}($student, $conversation), $ability);
        }
    }

    public function test_other_roles_and_statuses_are_denied_everything(): void
    {
        $owner = User::factory()->student()->inProgress()->create();
        $conversation = AiChatConversation::factory()->forUser($owner)->create();
        $policy = new AiChatConversationPolicy;

        $cannotUseAtAll = [
            User::factory()->coach()->inProgress()->create(),
            User::factory()->admin()->inProgress()->create(),
            User::factory()->student()->graduated()->create(),
            User::factory()->student()->withdrawn()->create(),
        ];
        // 学習中の受講生でも、他人の会話は操作できない(自分の会話を新規作成はできる)
        $otherStudent = User::factory()->student()->inProgress()->create();

        foreach ($cannotUseAtAll as $user) {
            $this->assertFalse($policy->viewAny($user));
            $this->assertFalse($policy->create($user));
        }

        foreach ([...$cannotUseAtAll, $otherStudent] as $user) {
            foreach (['view', 'update', 'delete', 'sendMessage'] as $ability) {
                $this->assertFalse($policy->{$ability}($user, $conversation), "{$user->role->value}/{$user->status->value} {$ability}");
            }
        }
    }

    public function test_graduated_owner_cannot_touch_own_conversation(): void
    {
        $graduated = User::factory()->student()->graduated()->create();
        $conversation = AiChatConversation::factory()->forUser($graduated)->create();

        $this->assertFalse((new AiChatConversationPolicy)->view($graduated, $conversation));
    }
}
