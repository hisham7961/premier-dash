<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Runs;

use Illuminate\Foundation\Http\FormRequest;

final class PlayRefusedRequest extends FormRequest
{
    public const MOST_ROWS = 100;

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MOST_ROWS],
            'ids.*' => ['integer', 'min:1', 'distinct'],
        ];
    }
}
