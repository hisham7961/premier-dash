<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Marketing;

use App\Domain\Enterprise\Marketing\ExperimentDesk;
use App\Models\EnterpriseExperiment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What is tried and what would show it, before it begins. */
final class WriteExperimentRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $words = static fn (int $most): array => ['required', 'string', 'max:'.$most];

        return [
            'title' => $words(160), 'question' => $words(1000), 'expected' => $words(1000), 'changed' => $words(1000), 'place' => ['nullable', 'string', 'max:300'], 'language' => ['required', Rule::in(['ar', 'en'])],
            'starts_on' => ['nullable', 'date_format:Y-m-d'], 'ends_on' => ['nullable', 'date_format:Y-m-d'], 'control' => ['required', Rule::in(EnterpriseExperiment::CONTROLS)], 'control_how' => ['nullable', 'string', 'max:1000'],
            'left_out_percent' => ['nullable', 'integer', 'between:1,99'], 'measure' => ['required', Rule::in(ExperimentDesk::MEASURES)],
            ...($this->isMethod('PUT') ? ['lock_version' => ['required', 'integer', 'min:1']] : []),
        ];
    }

    /** @return array<string, mixed> */
    public function plan(): array
    {
        return array_diff_key($this->validated(), ['lock_version' => 0]) + ['place' => null, 'starts_on' => null, 'ends_on' => null, 'control_how' => null, 'left_out_percent' => null];
    }
}
