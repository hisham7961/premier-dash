<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Presence;

use App\Models\StrategyChannelImport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Statistics of our own channel, as whoever owns it exported them. */
final class BringExportRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in([StrategyChannelImport::FIGURES, StrategyChannelImport::FEEDBACK])],
            'file' => ['required', 'file', 'max:5120'],
            'taken_from' => ['required', 'string', 'min:2', 'max:200'],
        ];
    }
}
