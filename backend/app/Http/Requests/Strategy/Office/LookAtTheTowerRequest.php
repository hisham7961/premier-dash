<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Office;

use App\Domain\Strategy\Office\Tower;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class LookAtTheTowerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'days' => ['sometimes', 'integer', Rule::in(Tower::DAYS)],
            'again' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
