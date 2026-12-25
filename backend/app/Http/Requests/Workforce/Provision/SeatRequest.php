<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Provision;

use Illuminate\Foundation\Http\FormRequest;

/** Somebody by their key in the layout, and the desk they get. Without a desk the office chooses again. */
final class SeatRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'who' => ['required', 'string', 'regex:/^[du][1-9]\d{0,17}$/D'],
            'seat' => ['present', 'nullable', 'string', 'max:64'],
        ];
    }
}
