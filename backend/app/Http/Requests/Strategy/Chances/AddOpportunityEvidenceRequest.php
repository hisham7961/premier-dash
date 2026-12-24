<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Chances;

use App\Domain\Strategy\Evidence\EvidenceKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What somebody knows that speaks for it, against it or beside it. */
final class AddOpportunityEvidenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'min:3', 'max:2000'],
            'role' => ['required', Rule::in(EvidenceKind::ROLES)],
        ];
    }
}
