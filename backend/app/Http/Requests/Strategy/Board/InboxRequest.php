<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Board;

use App\Domain\Strategy\Center\Inbox;
use App\Domain\Strategy\Contracts\Severity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class InboxRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'whose' => ['sometimes', Rule::in(['mine', 'others', 'all'])],
            'shown' => ['sometimes', Rule::in(Inbox::SHOWN)],
            'severity' => ['sometimes', Rule::in(Severity::ALL)],
            'kind' => ['sometimes', 'string', 'max:64', 'regex:/^[a-z_.]+$/'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
