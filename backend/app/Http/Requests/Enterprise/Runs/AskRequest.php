<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Runs;

use App\Domain\Fabric\Contracts\Taking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A reading by hand. Days are those of the source, both ends in them. */
final class AskRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            // Going over what was read before has an address of its own.
            'mode' => $this->routeIs('*.replay') ? ['prohibited'] : ['required', Rule::in([Taking::INCREMENTAL, Taking::BACKFILL, Taking::RECONCILE, Taking::FULL])],
            'from' => ['nullable', 'date_format:Y-m-d', 'required_with:to'],
            'to' => ['nullable', 'date_format:Y-m-d', 'required_with:from', 'after_or_equal:from'],
            // Somebody looked, and as much as is missing really is gone.
            'is_believed' => ['sometimes', 'boolean'],
        ];
    }
}
