<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Quality;

use App\Domain\Workforce\Quality\CheckList;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The checks a result does not hold that are put aside, and why. */
final class SetAsideRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'checks' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'checks.*' => ['string', 'distinct', Rule::in(array_keys(CheckList::after()))],
            'why' => ['required', 'string', 'max:2000'],
            'seen' => ['required', 'integer', 'min:0'],
        ];
    }
}
