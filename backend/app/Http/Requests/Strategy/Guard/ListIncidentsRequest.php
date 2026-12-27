<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Guard;

use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Guard\Guardians;
use App\Models\StrategyIncident;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListIncidentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'state' => ['sometimes', 'required', 'string', Rule::in(['live', 'all', ...StrategyIncident::STATES])],
            'guardian' => ['sometimes', 'required', 'string', Rule::in(Guardians::EVERY)],
            'severity' => ['sometimes', 'required', 'string', Rule::in(Severity::ALL)],
            'whose' => ['sometimes', 'required', 'string', Rule::in(['mine', 'nobody'])],
            'per_page' => ['sometimes', 'required', 'integer', 'between:10,100'],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:1000'],
        ];
    }
}
