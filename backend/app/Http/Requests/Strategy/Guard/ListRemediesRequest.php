<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Guard;

use App\Models\StrategyRemedy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListRemediesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'state' => ['sometimes', 'required', 'string', Rule::in(['going', 'all', ...StrategyRemedy::STATES])],
            'whose' => ['sometimes', 'required', 'string', Rule::in(['mine'])],
            'per_page' => ['sometimes', 'required', 'integer', 'between:10,100'],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:1000'],
        ];
    }
}
