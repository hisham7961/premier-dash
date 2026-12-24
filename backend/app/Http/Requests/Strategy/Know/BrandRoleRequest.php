<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Know;

use App\Domain\Strategy\Ports\ProofOfARight;
use App\Models\StrategyBrandRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What the company is to a brand, where and for how long, and the paper that shows it. */
final class BrandRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $isNew = ! $this->isMethod('PATCH');

        return [
            'role' => [$isNew ? 'required' : 'prohibited', 'string', Rule::in(StrategyBrandRole::ROLES)],
            'country' => [$isNew ? 'sometimes' : 'prohibited', 'nullable', 'string', 'regex:/^[A-Z]{2}$/'],
            'valid_from' => [$isNew ? 'sometimes' : 'prohibited', 'nullable', 'date_format:Y-m-d'],
            'valid_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'proof_type' => ['sometimes', 'nullable', 'required_with:proof_id', 'string', Rule::in([ProofOfARight::DOCUMENT, ProofOfARight::REGISTRATION])],
            'proof_id' => ['sometimes', 'nullable', 'required_with:proof_type', 'integer'],
            'note' => [$isNew ? 'sometimes' : 'prohibited', 'nullable', 'string', 'max:2000'],
        ];
    }
}
