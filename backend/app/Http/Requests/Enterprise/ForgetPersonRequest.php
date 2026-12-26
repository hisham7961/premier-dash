<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise;

use App\Domain\Fabric\Intake\Persons;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** Somebody who asked to be forgotten, by what the sources know them by. It is used once and kept nowhere. */
final class ForgetPersonRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', 'in:email,phone,account,number'],
            'value' => ['required', 'string', 'max:191', function (string $attribute, mixed $value, Closure $fail): void {
                is_string($value) && is_string($kind = $this->input('kind')) && ! Persons::canBe($kind, $value) && $fail(__('enterprise_facts.nobody_by_this'));
            }],
        ];
    }
}
