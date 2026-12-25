<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Work;

use Illuminate\Foundation\Http\FormRequest;

final class MethodsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['to' => ['sometimes', 'regex:/^d[1-9][0-9]{0,14}$/D']];
    }
}
