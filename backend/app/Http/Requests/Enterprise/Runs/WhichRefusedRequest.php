<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Runs;

use App\Models\ConnectRefused;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WhichRefusedRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'source' => ['nullable', 'integer', 'min:1'],
            'account' => ['nullable', 'integer', 'min:1'],
            'dataset' => ['nullable', 'string', 'max:64'],
            'state' => ['nullable', Rule::in(ConnectRefused::STATES)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
