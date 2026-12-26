<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Trust;

use App\Domain\Fabric\Authority\Facts;
use App\Domain\Fabric\Authority\Speaks;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Whom a company is to believe for a fact, from which day on. Without an origin it asks for the usual ones again. */
final class ProposeAuthorityRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'fact' => ['required', 'string', Rule::in(array_keys(Facts::ALL))], 'from' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from', 'before:2100-01-01'],
            'origins' => ['present', 'array', 'max:20'], 'origins.*' => ['string', 'distinct', 'regex:/^(source|odoo):[1-9]\d{0,17}$/D'],
            'month' => ['sometimes', 'date_format:Y-m', 'after:2000-01', 'before:2100-01'], 'because' => [Rule::requiredIf(! $this->routeIs('*.preview')), 'string', 'min:10', 'max:2000'],
        ];
    }

    public function asked(int $company): Speaks
    {
        $of = fn (string $kind): array => array_values(array_map(static fn (string $one): int => (int) substr($one, strlen($kind)), array_filter($this->validated('origins'), static fn (string $one): bool => str_starts_with($one, $kind))));

        return new Speaks($company, $this->validated('fact'), $this->validated('from'), $this->validated('to'), $of('source:'), $of('odoo:'), 0);
    }

    /** The month whose figures are compared: the one that was chosen, or that of the first day, and never one that is still to come. */
    public function month(): string
    {
        return $this->validated('month') ?? min(substr($this->validated('from'), 0, 7), CarbonImmutable::now()->format('Y-m'));
    }
}
