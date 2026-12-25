<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Provision;

use Illuminate\Foundation\Http\FormRequest;

/** What tells the building of this office from others. */
final class CharacterRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'stone' => ['required_without_all:wood,accent', 'string', 'max:12'],
            'wood' => ['sometimes', 'string', 'max:12'],
            'accent' => ['sometimes', 'string', 'max:12'],
            'seen' => ['required', 'integer', 'min:1', 'max:2147483647'],
        ];
    }
}
