<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Wire;

use Illuminate\Foundation\Http\FormRequest;

/** A server of the company itself, and what it is. */
final class HostRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['host' => ['required', 'string', 'max:253'], 'why' => ['required', 'string', 'max:500']];
    }
}
