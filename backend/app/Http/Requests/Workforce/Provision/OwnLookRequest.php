<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Provision;

use Illuminate\Foundation\Http\FormRequest;

/** How somebody is drawn, chosen by themselves. */
final class OwnLookRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'look' => ['required', 'array:cast,cloth,accent'],
            'look.cast' => ['required', 'string', 'max:24'],
            'look.cloth' => ['required', 'string', 'max:24'],
            'look.accent' => ['required', 'string', 'max:24'],
        ];
    }
}
