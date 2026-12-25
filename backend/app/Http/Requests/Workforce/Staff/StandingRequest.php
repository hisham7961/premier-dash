<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Staff;

use App\Models\WorkforcePerson;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** How somebody says they stand, and until when. */
final class StandingRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'standing' => ['required', Rule::in(WorkforcePerson::STANDINGS)],
            'until' => ['nullable', 'date', 'after:now'],
        ];
    }
}
