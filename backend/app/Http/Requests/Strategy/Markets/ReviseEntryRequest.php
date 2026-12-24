<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use Illuminate\Foundation\Http\FormRequest;

/** A new version of a paper, written on the version its writer had in front of them. */
final class ReviseEntryRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'written_on_version' => ['required', 'integer', 'min:1'],
            ...BeginEntryRequest::same(),
        ];
    }
}
