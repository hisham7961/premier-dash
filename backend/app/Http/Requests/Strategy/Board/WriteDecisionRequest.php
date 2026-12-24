<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Board;

use Illuminate\Foundation\Http\FormRequest;

final class WriteDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:0'],
            ...ContentOfADecision::rules(),
        ];
    }
}
