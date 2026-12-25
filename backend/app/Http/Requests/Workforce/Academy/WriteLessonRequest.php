<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Academy;

use Illuminate\Foundation\Http\FormRequest;

/** What was recommended, assumed and forecast, and, as far as it is known, what was decided and what came of it. */
final class WriteLessonRequest extends FormRequest
{
    /** A figure as it is written, never through a float. */
    private const FIGURE = '/^-?\d{1,17}(\.\d{1,6})?$/';

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'language' => ['required', 'string', 'in:ar,en'],
            'recommended' => ['required', 'string', 'max:4000'],
            'assumed' => ['nullable', 'array', 'max:10'],
            'assumed.*' => ['string', 'max:300'],
            'order_id' => ['nullable', 'integer', 'min:1'],
            'deliverable_id' => ['nullable', 'integer', 'min:1'],
            'decision_id' => ['nullable', 'integer', 'min:1'],
            'measure' => ['nullable', 'string', 'max:120'],
            'unit' => ['nullable', 'string', 'max:16'],
            'before' => ['nullable', 'regex:'.self::FIGURE],
            'forecast' => ['nullable', 'regex:'.self::FIGURE],
            'observed' => ['nullable', 'regex:'.self::FIGURE],
            'observed_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'decided' => ['nullable', 'string', 'max:2000'],
            'decided_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'came_of_it' => ['nullable', 'string', 'max:2000'],
            'lock_version' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
