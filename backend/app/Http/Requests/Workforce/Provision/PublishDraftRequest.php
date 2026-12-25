<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Provision;

use Illuminate\Foundation\Http\FormRequest;

/** The draft becomes the house. `seen` is the number of a version somebody else published in between and this person has looked at. */
final class PublishDraftRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'seen' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
