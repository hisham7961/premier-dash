<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce;

use App\Models\WorkforceOffice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The state an office is to be in, and why. A pause and a stop say why. */
final class PutOfficeStateRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['state' => ['required', 'string', Rule::in(WorkforceOffice::STATES)], 'reason' => ['nullable', 'string', 'max:1000']];
    }
}
