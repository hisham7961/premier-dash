<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Runs;

use App\Models\ConnectRun;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WhichRunsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'source' => ['nullable', 'integer', 'min:1'],
            'account' => ['nullable', 'integer', 'min:1'],
            'dataset' => ['nullable', 'string', 'max:64'],
            'state' => ['nullable', Rule::in(ConnectRun::STATES)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
