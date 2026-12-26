<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Runs;

use Illuminate\Foundation\Http\FormRequest;

/** Something is settled, and why in the words of whoever settles it. */
final class WhyRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'why' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
