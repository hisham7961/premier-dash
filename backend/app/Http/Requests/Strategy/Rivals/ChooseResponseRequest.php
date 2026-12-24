<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Rivals;

use App\Domain\Strategy\Rivals\ResponseDesk;
use App\Domain\Strategy\Rivals\Responses;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ChooseResponseRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'change' => ['required_without:outlook', 'prohibits:outlook', 'integer', 'min:1'],
            'outlook' => ['required_without:change', 'integer', 'min:1'],
            'chosen' => ['required', Rule::in(Responses::ALL)],
            'because' => ['required', 'string', 'min:3', 'max:2000'],
            'success' => ['nullable', 'string', 'max:1000'],
            'metric' => ['nullable', Rule::in(ResponseDesk::METRICS)],
            'review_on' => ['required', 'date_format:Y-m-d'],
            ...(new SupposeRequest)->rules(),
        ];
    }
}
