<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Group;

use App\Domain\Strategy\Group\CapitalBeside;
use App\Domain\Strategy\Group\CapitalScore;
use App\Http\Requests\Strategy\CurrencyInUse;
use Illuminate\Foundation\Http\FormRequest;

/** By what options of several companies are laid beside one another. */
final class CapitalLaidRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public static function criteria(string $currency = 'required'): array
    {
        $rules = [
            'option_ids' => ['sometimes', 'array', 'max:'.CapitalBeside::MOST],
            'option_ids.*' => ['integer', 'min:1', 'distinct'],
            'currency' => [$currency, 'string', new CurrencyInUse],
            'available' => ['sometimes', 'nullable', 'string', CapitalOptionRequest::AMOUNT],
            // A company east of the server is a day ahead of it.
            'rates_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:tomorrow'],
            'weights' => ['sometimes', 'array:'.implode(',', array_keys(CapitalScore::WEIGHTS))],
            'weights.*' => ['required', 'string', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
        ];

        return $rules;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::criteria();
    }

    /**
     * @param  array<string, mixed>  $said
     * @return array<string, mixed>
     */
    public static function content(array $said): array
    {
        return [
            'option_ids' => array_values(array_map(intval(...), $said['option_ids'] ?? [])), 'currency' => $said['currency'], 'available' => $said['available'] ?? null, 'rates_on' => $said['rates_on'] ?? null,
            // One that weighs nothing is left out of the score.
            'weights' => array_filter($said['weights'] ?? [], static fn (string $one): bool => bccomp($one, '0', 2) > 0),
        ];
    }
}
