<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Cost;

use Illuminate\Foundation\Http\FormRequest;

/** A yes or a no to a budget, given to the very words that were read. */
final class AnswerOfficeBudgetRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['digest' => ['required', 'string', 'size:64'], 'note' => ['nullable', 'string', 'max:1000']];
    }
}
