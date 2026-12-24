<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Spend;

use App\Domain\Research\Limits\Unit;
use Illuminate\Foundation\Http\FormRequest;

/** What every company may read for nothing, for each unit and window. */
final class FreeLimitsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = ['limits' => ['required', 'array:'.implode(',', Unit::IN_KIND)]];

        foreach (Unit::IN_KIND as $unit) {
            $rules['limits.'.$unit] = ['required', 'array:'.implode(',', Unit::WINDOWS)];
            $rules['limits.'.$unit.'.run'] = ['required', 'integer', 'min:0', 'lte:limits.'.$unit.'.day'];
            $rules['limits.'.$unit.'.day'] = ['required', 'integer', 'min:0', 'lte:limits.'.$unit.'.month'];
            $rules['limits.'.$unit.'.month'] = ['required', 'integer', 'min:0', 'max:1000000000000'];
        }

        return $rules;
    }

    /** @return array<string, array<string, int>> */
    public function limits(): array
    {
        return array_map(static fn (array $windows): array => array_map(intval(...), $windows), $this->validated('limits'));
    }
}
