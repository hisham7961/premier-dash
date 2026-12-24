<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Rivals;

use App\Domain\Strategy\Rivals\SightingKinds;
use App\Http\Requests\Strategy\PublicPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class EnterSightingRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'seen_on' => ['required', 'date_format:Y-m-d'],
            'kind' => ['required', Rule::in(array_keys(SightingKinds::KINDS))],
            'value' => ['required', 'string', 'min:1', 'max:1000', Rule::when($this->input('kind') === 'availability', [Rule::in(SightingKinds::AVAILABILITY)])],
            'item' => ['nullable', 'integer', 'min:1'],
            // What nobody outside can know of them is taken down as their own words, with the page they stand on.
            'topic' => ['required_if:kind,claim', 'prohibited_unless:kind,claim', Rule::in(SightingKinds::TOPICS)],
            'address' => ['required_if:kind,claim', 'nullable', 'string', 'max:2000', new PublicPage],
            'number' => ['nullable', 'string', 'regex:/^-?\d{1,12}(\.\d{1,6})?$/'],
            'unit' => ['nullable', 'string', 'max:32'],
            'sample' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'place' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/'],
            'happened_on' => ['nullable', 'date_format:Y-m-d'],
            'published_on' => ['nullable', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
