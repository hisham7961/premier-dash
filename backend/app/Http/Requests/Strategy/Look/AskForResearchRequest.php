<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Look;

use App\Domain\Strategy\Discovery\Aim;
use App\Domain\Strategy\Discovery\AimKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What a person wants looked for. What of it may leave the installation is decided by the planner. */
final class AskForResearchRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'kind' => ['required', 'string', Rule::in(AimKind::ALL)],
            'about' => ['sometimes', 'array', 'max:20'],
            'about.*' => ['string', 'max:120', 'distinct'],
            'countries' => ['sometimes', 'array', 'max:6'],
            'countries.*' => ['string', 'regex:/^[A-Za-z]{2}$/', 'distinct:ignore_case'],
            'languages' => ['sometimes', 'array', 'min:1', 'max:2'],
            'languages.*' => ['string', Rule::in(['ar', 'en']), 'distinct'],
            'words' => ['sometimes', 'array', 'max:5'],
            'words.*' => ['required', 'string', 'max:300', 'distinct:ignore_case'],
            'addresses' => ['sometimes', 'array', 'max:10'],
            'addresses.*' => ['required', 'string', 'max:2000', 'distinct'],
            'limits' => ['sometimes', 'array:'.implode(',', array_keys(Aim::MOST))],
        ];

        foreach (Aim::MOST as $unit => $most) {
            $rules['limits.'.$unit] = ['sometimes', 'integer', 'min:'.(in_array($unit, ['renders', 'searches'], true) ? 0 : 1), 'max:'.$most];
        }

        return $rules;
    }

    public function aim(): Aim
    {
        $said = $this->validated();

        return new Aim(
            $said['kind'], $said['about'] ?? [], array_map(strtoupper(...), $said['countries'] ?? []), $said['languages'] ?? ['ar', 'en'],
            array_map(trim(...), $said['words'] ?? []), array_map(trim(...), $said['addresses'] ?? []), array_map(intval(...), $said['limits'] ?? []),
        );
    }
}
