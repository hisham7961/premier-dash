<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Hub;

use App\Models\ConnectHook;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class MoveDoorRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'state' => ['required', Rule::in([ConnectHook::OPEN, ConnectHook::PAUSED, ConnectHook::CLOSED])],
            'lock_version' => ['required', 'integer', 'min:1'],
        ];
    }
}
