<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Gov;

use App\Domain\Ai\Privacy\Classification;
use App\Models\WorkforcePolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SetPolicyRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'act' => ['required', 'string', 'max:32'],
            'rule' => ['required', Rule::in(WorkforcePolicy::RULES)],
            'data' => ['nullable', Rule::in([Classification::PUBLIC, Classification::INTERNAL, Classification::CONFIDENTIAL, Classification::RESTRICTED])],
            'department' => ['nullable', 'integer', 'min:1'],
            'brand' => ['nullable', 'integer', 'min:1'],
            'activity' => ['nullable', 'string', 'max:80'],
            'because' => ['required', 'string', 'max:1000'],
        ];
    }
}
