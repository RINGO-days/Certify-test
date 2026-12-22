<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AiChatConversation;
use App\Models\User;

/**
 * AI 相談の認可ポリシー。利用できるのは「学習中(in_progress)の受講生」だけで、会話はオーナー本人のみが操作できる。
 *
 * ルートの `active-learning` ミドルウェアは現状 in_progress 以外を弾かないため、状態の検証はここで必ず行う。
 * コーチ・管理者・修了者・退会者、および他の受講生の会話は、閲覧・更新・削除・メッセージ送信のいずれも不可。
 */
class AiChatConversationPolicy
{
    public function viewAny(User $auth): bool
    {
        return $this->canUseAiChat($auth);
    }

    public function create(User $auth): bool
    {
        return $this->canUseAiChat($auth);
    }

    public function view(User $auth, AiChatConversation $conversation): bool
    {
        return $this->isOwner($auth, $conversation);
    }

    public function update(User $auth, AiChatConversation $conversation): bool
    {
        return $this->isOwner($auth, $conversation);
    }

    public function delete(User $auth, AiChatConversation $conversation): bool
    {
        return $this->isOwner($auth, $conversation);
    }

    public function sendMessage(User $auth, AiChatConversation $conversation): bool
    {
        return $this->isOwner($auth, $conversation);
    }

    private function canUseAiChat(User $auth): bool
    {
        return $auth->role === UserRole::Student && $auth->status === UserStatus::InProgress;
    }

    private function isOwner(User $auth, AiChatConversation $conversation): bool
    {
        return $this->canUseAiChat($auth) && $conversation->user_id === $auth->id;
    }
}
