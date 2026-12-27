<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Center\NamedCompanies;
use App\Models\LegalEntity;
use App\Models\User;

/** Of whom a scenario is, over which days its facts are taken and in which currency everything in it stands. All of it was judged at the door. */
final readonly class Asked
{
    /**
     * @param  non-empty-list<int>  $companies
     * @param  array<string, string>  $of  what the ground is narrowed to, by the choices the ground offers
     * @param  list<int>  $from  scenarios of single areas that a scenario of the group takes in
     */
    public function __construct(public User $reader, public array $companies, public DateRange $days, public string $currency, public array $of = [], public array $from = []) {}

    /** @return array<int, LegalEntity> */
    public function named(): array
    {
        return NamedCompanies::of($this->companies)->keyBy(static fn (LegalEntity $one): int => (int) $one->id)->all();
    }

    public function has(string ...$permissions): bool
    {
        return array_all($permissions, $this->reader->hasPermission(...));
    }

    public function over(DateRange $days): self
    {
        return new self($this->reader, $this->companies, $days, $this->currency, $this->of, $this->from);
    }
}
