<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Academy;

use Illuminate\Foundation\Http\FormRequest;

/** Approving or ending an exercise or a curriculum, on the state that was seen. */
final class SettleRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'act' => ['required', 'string', 'in:approve,end'],
            'lock_version' => ['required', 'integer', 'min:1'],
            'why' => ['nullable', 'required_if:act,end', 'string', 'max:300'],
            'confirm' => ['required', 'accepted'],
        ];
    }
}
