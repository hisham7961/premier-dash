<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Presence;

use App\Http\Requests\Strategy\PublicPage;
use Illuminate\Foundation\Http\FormRequest;

/** A page of somebody else, given by hand to be read once. */
final class NameAPageRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'address' => ['required', 'string', 'max:2048', new PublicPage],
        ];
    }
}
