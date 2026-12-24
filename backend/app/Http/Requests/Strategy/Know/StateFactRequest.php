<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Know;

use App\Domain\Strategy\Profile\Facts\FactShape;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What somebody says about the company. What the parts of it may be is asked by `FactShape`. */
final class StateFactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'section' => ['required', 'string', Rule::in(FactShape::SECTIONS)],
            'key' => ['sometimes', 'nullable', 'string', 'max:96'],
            'is_unknown' => ['sometimes', 'boolean'],
            // A name, a code or a small object. What stands in it is read part by part.
            'value' => ['required_unless:is_unknown,true', 'prohibited_if:is_unknown,true'],
            'value.*' => ['nullable', 'max:2000'],
            'language' => ['sometimes', 'nullable', 'string', 'regex:/^[a-z]{2}$/'],
            'instead_of' => ['sometimes', 'nullable', 'integer'],
            'is_public' => ['sometimes', 'boolean'],
            'paper_id' => ['sometimes', 'nullable', 'integer'],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5000'],
        ];
    }
}
