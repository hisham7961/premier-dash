<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Planning;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A yes or a no to what was read, named by its digest. */
final class AnswerPlanRequest extends FormRequest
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
