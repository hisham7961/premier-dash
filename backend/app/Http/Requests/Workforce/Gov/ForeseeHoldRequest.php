<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Gov;

use App\Models\WorkforceHold;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ForeseeHoldRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'scope' => ['required', Rule::in(WorkforceHold::SCOPES)],
            'target' => ['nullable', 'integer', 'min:1'],
            'kind' => ['nullable', Rule::in([WorkforceHold::PAUSE, WorkforceHold::STOP])],
        ];
    }
}
