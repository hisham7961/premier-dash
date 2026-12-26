<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Runs;

use Illuminate\Foundation\Http\FormRequest;

final class PlayRefusedRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'min:1', 'distinct'],
        ];
    }
}
