<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Office;

use Illuminate\Foundation\Http\FormRequest;

/** What a page was shown last: the number of the office and the name of the answer. */
final class WhatChangedRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['after' => ['required', 'integer', 'min:0', 'max:999999999999999'], 'known' => ['required', 'string', 'regex:/^[0-9a-f]{32}$/D']];
    }
}
