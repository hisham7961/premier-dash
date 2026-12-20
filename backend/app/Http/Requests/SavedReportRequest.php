<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Saving a report the way somebody wants it.
 *
 * The shape is checked here; what the chosen report actually offers is checked by
 * `App\Domain\Reporting\SavedReport`, which knows the catalogue. Splitting it that way
 * keeps one authority over what a report may be asked, shared by this endpoint, by the
 * scheduler and by any future caller — rather than a second copy of those rules written as
 * validation rules that would drift.
 */
class SavedReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'shared' => ['sometimes', 'boolean'],

            'report' => ['required', 'string', 'max:64'],
            'dimensions' => ['sometimes', 'array', 'max:3'],
            'dimensions.*' => ['string', 'max:64'],
            'grain' => ['sometimes', 'nullable', 'string', 'max:32'],
            'tax' => ['sometimes', 'nullable', 'string', 'max:32'],
            'sort' => ['sometimes', 'nullable', 'string', 'max:64'],
            'direction' => ['sometimes', 'nullable', 'string', 'max:8'],
            'per_page' => ['sometimes', 'integer'],
            'visualisation' => ['sometimes', 'nullable', 'string', 'max:16'],
            'range' => ['sometimes', 'nullable', 'string', 'max:32'],
            'start' => ['sometimes', 'nullable', 'string', 'max:10'],
            'end' => ['sometimes', 'nullable', 'string', 'max:10'],
        ];
    }

    /**
     * Everything that describes the report itself, for SavedReport to validate properly.
     *
     * @return array<string, mixed>
     */
    public function definitionInput(): array
    {
        return $this->only([
            'report', 'dimensions', 'grain', 'tax', 'sort', 'direction',
            'per_page', 'visualisation', 'range', 'start', 'end',
        ]);
    }
}
