<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Provision;

use App\Domain\Workforce\Office\LayoutBody;
use Illuminate\Foundation\Http\FormRequest;

/** The whole layout. What stands in it is read by {@see LayoutBody}, which refuses what it does not know. */
final class WriteDraftRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'layout' => ['required', 'array'],
            'layout.floors' => ['required', 'array', 'list', 'max:12'],
        ];
    }
}
