<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Keep;

use App\Models\EnterpriseEssential;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What somebody says of a thing the company hangs on. What is not sent stays as it is. */
final class ThingRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $isNew = $this->isMethod('POST');

        return [
            'lock_version' => [$isNew ? 'exclude' : 'required', 'integer', 'min:1'], 'kind' => [$isNew ? 'required' : 'exclude', Rule::in(EnterpriseEssential::KINDS)], 'name' => [$isNew ? 'required' : 'sometimes', 'string', 'max:200'],
            'weight' => ['sometimes', 'nullable', Rule::in(EnterpriseEssential::WEIGHTS)], 'share' => ['sometimes', 'nullable', 'decimal:0,3', 'min:0', 'max:100'], 'share_of' => ['sometimes', 'nullable', Rule::in(EnterpriseEssential::SHARES_OF)],
            'bears_minutes' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:5256000'], 'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, mixed> */
    public function said(): array
    {
        $said = array_diff_key($this->validated(), ['lock_version' => true]);

        return isset($said['share']) ? ['share' => (string) $said['share']] + $said : $said;
    }
}
