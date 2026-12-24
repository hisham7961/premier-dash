<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Board;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ResearchReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['required', 'string', 'date_format:Y-m-d'],
            'to' => ['required', 'string', 'date_format:Y-m-d', 'after_or_equal:from'],
            'format' => ['required', Rule::in(['csv', 'xlsx', 'pdf'])],
        ];
    }
}
