<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Spend;

use Illuminate\Foundation\Http\FormRequest;

/** An answer to a budget that was asked for: to exactly what was read, by its fingerprint. */
final class AnswerBudgetRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['digest' => ['required', 'string', 'size:64'], 'note' => ['nullable', 'string', 'max:1000']];
    }
}
