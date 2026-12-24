<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Planning;

use App\Domain\Strategy\Planning\AnalysisDrawn;
use App\Models\StrategyAnalysis;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Which analysis, what it is called and, for some, what it is drawn between. */
final class OpenAnalysisRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(StrategyAnalysis::KINDS)],
            'name' => ['required', 'string', 'min:3', 'max:200'],
            'plan_id' => ['nullable', 'integer', 'min:1'],
            ...self::frame(),
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function frame(): array
    {
        return [
            'frame' => ['sometimes', 'array:countries,axes,lines,by'],
            'frame.countries' => ['sometimes', 'array', 'max:8'], 'frame.countries.*' => ['string', 'regex:/^[A-Z]{2}$/', 'distinct'],
            'frame.axes' => ['sometimes', 'array', 'size:2'], 'frame.axes.*' => ['array:name,low,high'], 'frame.axes.*.name' => ['required', 'string', 'max:80'], 'frame.axes.*.low' => ['nullable', 'string', 'max:80'], 'frame.axes.*.high' => ['nullable', 'string', 'max:80'],
            'frame.lines' => ['sometimes', 'array:growth,share'], 'frame.lines.growth' => ['sometimes', 'string', 'regex:/^-?\d{1,3}(\.\d{1,2})?$/'], 'frame.lines.share' => ['sometimes', 'string', 'regex:/^\d{1,2}(\.\d{1,2})?$/'],
            'frame.by' => ['sometimes', Rule::in(AnalysisDrawn::BY)],
        ];
    }
}
