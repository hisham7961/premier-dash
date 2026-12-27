<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Trust;

use App\Domain\Fabric\Datasets\Datasets;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What is to be expected of one kind of data of a company. What is left out is not agreed on, and then no share of it is told. */
final class ProposeTargetRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            // Something has to be expected: from what day all is there, how fresh it is, or how far two may differ.
            'dataset' => ['required', 'string', Rule::in(array_keys(Datasets::all()))], 'whole_from' => ['required_without_all:fresh_minutes,tolerance_percent', 'nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:today'], 'whole_percent' => ['nullable', 'decimal:0,2', 'min:1', 'max:100', 'prohibited_if:whole_from,null'],
            'fresh_minutes' => ['nullable', 'integer', 'min:5', 'max:525600'], 'tolerance_percent' => ['nullable', 'decimal:0,2', 'min:0', 'max:50'], 'because' => ['required', 'string', 'min:10', 'max:2000'],
        ];
    }

    /** @return array{whole_from: ?string, whole_percent: ?string, fresh_minutes: ?int, tolerance_percent: ?string} */
    public function expected(): array
    {
        $given = $this->validated();

        return [
            'whole_from' => $given['whole_from'] ?? null, 'whole_percent' => isset($given['whole_percent']) ? (string) $given['whole_percent'] : null,
            'fresh_minutes' => isset($given['fresh_minutes']) ? (int) $given['fresh_minutes'] : null, 'tolerance_percent' => isset($given['tolerance_percent']) ? (string) $given['tolerance_percent'] : null,
        ];
    }
}
