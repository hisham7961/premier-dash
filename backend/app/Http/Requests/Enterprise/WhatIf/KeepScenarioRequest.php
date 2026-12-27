<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\WhatIf;

/** The question as it was tried, with the word for the figures it was tried on, and a name. */
final class KeepScenarioRequest extends AskAModelRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...parent::rules(),
            'ground' => ['required', 'string', 'size:64'], 'name' => ['required', 'string', 'max:160'], 'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'shared' => ['sometimes', 'boolean'], 'follows' => ['sometimes', 'nullable', 'integer', 'min:1'], 'model' => ['required', 'string', 'max:32'],
        ];
    }
}
