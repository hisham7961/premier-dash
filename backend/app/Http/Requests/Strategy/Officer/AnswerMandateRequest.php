<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Officer;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The yes or no to a mandate, given to exactly what was read. */
final class AnswerMandateRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'digest' => ['required', 'string', 'size:64'],
            // Whoever refuses says why.
            'note' => [Rule::requiredIf($this->routeIs('*.refuse')), 'nullable', 'string', 'max:1000'],
        ];
    }
}
