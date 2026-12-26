<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Wire;

use Illuminate\Foundation\Http\FormRequest;

/** Whether a server may be asked. Who may say so is on the route. */
final class DecideHostRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['approve' => ['required', 'boolean']];
    }
}
