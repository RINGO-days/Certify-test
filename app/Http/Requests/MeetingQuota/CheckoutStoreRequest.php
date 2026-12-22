<?php

declare(strict_types=1);

namespace App\Http\Requests\MeetingQuota;

use App\Enums\MeetingPackStatus;
use App\Models\MeetingPack;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 面談パックの購入開始リクエスト。購入できるのは学習中の受講生が「公開中」のパックを選んだときだけ。
 * 下書き / アーカイブ / 存在しないパックは、URL（フォーム値）を直接指定されても 422 で拒否する。
 */
class CheckoutStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('purchase-meeting-quota') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'meeting_pack_id' => [
                'required',
                'string',
                Rule::exists('meeting_packs', 'id')->where('status', MeetingPackStatus::Published->value),
            ],
        ];
    }

    public function meetingPack(): MeetingPack
    {
        return MeetingPack::query()->published()->findOrFail($this->validated('meeting_pack_id'));
    }
}
