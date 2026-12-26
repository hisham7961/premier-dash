<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise;

use Illuminate\Foundation\Http\FormRequest;

/** Somebody who asked to be forgotten, by what the sources know them by. It is used once and kept nowhere. */
final class ForgetPersonRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['kind' => ['required', 'string', 'in:email,phone,account,number'], 'value' => ['required', 'string', 'min:2', 'max:191']];
    }
}
