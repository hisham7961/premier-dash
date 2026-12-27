<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury;

use App\Domain\Intelligence\Liquidity\Position;
use App\Models\EnterpriseRestriction;

/** One account of one company in one currency, as its bank or payer tells it and as people marked it. */
final readonly class Holding
{
    /** @param  list<EnterpriseRestriction>  $marks  those that hold today */
    public function __construct(public int $company, public int $source, public string $name, public string $provider, public bool $isWithAPayer, public Position $position, public array $marks = []) {}

    /** How many days ago the balance was told. */
    public function age(string $today): ?int
    {
        return $this->position->day === null ? null : (int) date_diff(date_create($this->position->day), date_create($today))->format('%r%a');
    }
}
