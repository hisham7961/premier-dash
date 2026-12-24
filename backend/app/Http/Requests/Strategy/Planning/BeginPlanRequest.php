<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Planning;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A plan is begun with a name; everything else can be written later. */
final class BeginPlanRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:200'],
            'language' => ['required', Rule::in(['en', 'ar'])],
            'instead_of' => ['nullable', 'integer', 'min:1'],
            ...SavePlanRequest::same(),
        ];
    }
}
