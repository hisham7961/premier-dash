<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Office;

use App\Domain\Strategy\Office\BriefKinds;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AskForABriefRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(BriefKinds::WITH_A_RHYTHM)],
            'on' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
        ];
    }
}
