<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Office;

use App\Domain\Strategy\Office\BriefKinds;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListBriefsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['sometimes', Rule::in(BriefKinds::ALL)],
            'slot' => ['sometimes', 'string', 'max:80', 'regex:/^[0-9a-z:_-]+$/'],
            'from' => ['sometimes', 'string', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'string', 'date_format:Y-m-d'],
            'answered' => ['sometimes', Rule::in(['no', 'any'])],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
