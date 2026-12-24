<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Know;

use App\Domain\Strategy\Profile\Imports\Columns;
use Illuminate\Foundation\Http\FormRequest;

/** Which column of the file says what. */
final class MapColumnsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mapping' => ['required', 'array:'.implode(',', Columns::of($this->route('import')->kind))],
            'mapping.*' => ['nullable', 'integer', 'min:0', 'max:200', 'distinct'],
        ];
    }
}
