<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Chances;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** As what file. */
final class ExportPaperRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['format' => ['required', Rule::in(['pdf', 'xlsx'])]];
    }
}
