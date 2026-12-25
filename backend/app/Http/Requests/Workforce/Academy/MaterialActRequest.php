<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Academy;

use App\Domain\Workforce\Academy\Materials;
use Illuminate\Foundation\Http\FormRequest;

/** What somebody does with a paper: read it, let it hold from a day on, or end it. */
final class MaterialActRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'act' => ['required', 'string', 'in:read,approve,end'],
            'lock_version' => ['required', 'integer', 'min:1'],
            'text' => ['nullable', 'string', 'max:'.Materials::LONGEST],
            'in_short' => ['nullable', 'string', 'max:4000'],
            'from' => ['nullable', 'required_if:act,approve', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d'],
            'why' => ['nullable', 'required_if:act,end', 'string', 'max:300'],
            'confirm' => ['nullable', 'required_if:act,approve', 'required_if:act,end', 'accepted'],

        ];
    }
}
