<?php

declare(strict_types=1);

namespace App\Http\Requests\Certificate;

use App\Models\Certificate;
use Illuminate\Foundation\Http\FormRequest;

class DownloadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $certificate = $this->route('certificate');

        return $certificate instanceof Certificate
            && ($this->user()?->can('download', $certificate) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }
}
