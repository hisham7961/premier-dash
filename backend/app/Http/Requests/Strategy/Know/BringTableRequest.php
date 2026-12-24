<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Know;

use App\Models\StrategyEvidenceImport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A table of the company: what it is of, and the file. */
final class BringTableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in(StrategyEvidenceImport::KINDS)],
            'file' => ['required', 'file', 'max:10240'],
        ];
    }
}
