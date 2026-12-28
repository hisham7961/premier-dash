<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Ties;

use App\Domain\Fabric\Reconcile\ByHand;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A reason, and what it is about: the case as it was read, or the two that belong together. */
final class DecideRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $side = static fn (string $end, array $kinds): array => [
            $end => ['required', 'array:kind,origin,key'], $end.'.kind' => ['required', 'string', Rule::in($kinds)], $end.'.origin' => ['required', 'string', 'regex:/^(source|odoo):\d{1,18}$/'], $end.'.key' => ['required', 'string', 'max:200'],
        ];

        return ['why' => ['required', 'string', 'max:500'], ...match ($this->route()?->getActionMethod()) {
            'accept' => ['lock_version' => ['required', 'integer', 'min:1']],
            'tie' => [...$side('from', array_keys(ByHand::PAIRS)), ...$side('to', array_values(array_unique(array_merge(...array_values(ByHand::PAIRS)))))],
            default => [],
        }];
    }
}
