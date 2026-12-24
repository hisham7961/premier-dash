<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Chances;

use App\Domain\Strategy\Chances\ChanceType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** An opportunity somebody thought of. */
final class BeginOpportunityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(ChanceType::ALL)],
            'scope' => ['required', Rule::in(ChanceType::SCOPES)],
            'title' => ['required_without:title_ar', 'nullable', 'string', 'min:3', 'max:250'],
            'title_ar' => ['required_without:title', 'nullable', 'string', 'min:3', 'max:250'],
            'country' => ['sometimes', 'nullable', 'string', 'regex:/^[A-Z]{2}$/D'],
            'offer_keys' => ['sometimes', 'array', 'max:20'],
            'offer_keys.*' => ['string', 'max:80', 'distinct'],
            'because' => ['required', 'string', 'min:3', 'max:2000'],
            'owner_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}
