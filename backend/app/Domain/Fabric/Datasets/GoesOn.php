<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Datasets;

/** Of a thing that lasts, as a subscription or a dispute: while it is in one of these states it is not over, and it is as old as its end. */
final readonly class GoesOn
{
    /**
     * @param  string  $field  that says how it stands
     * @param  list<string>  $states  in which it is not over
     * @param  list<string>  $ends  fields that say when it was over, the first that was told
     */
    public function __construct(public string $field, public array $states, public array $ends) {}

    /** @param  array<string, mixed>  $body */
    public function isOn(array $body): bool
    {
        return in_array($body[$this->field] ?? null, $this->states, true);
    }

    /** @param  array<string, mixed>  $body  @return ?string a day or a moment */
    public function endOf(array $body): ?string
    {
        return array_find(array_map(static fn (string $field): ?string => $body[$field] ?? null, $this->ends), static fn (?string $one): bool => $one !== null);
    }
}
