<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury;

use App\Domain\Intelligence\Liquidity\Position;
use App\Models\EnterpriseRestriction;

/** One account of one company in one currency, as its bank or payer tells it and as people marked it. */
final readonly class Holding
{
    /** A statement brought in as a table beside an account at a bank: it may be the same money a second time. */
    public const BY_FILE = 'by_file';

    /** Somebody decided that others speak for the bank. */
    public const DECIDED = 'decided';

    /** It came after somebody decided who speaks. It is another account and its balance counts, its movements not yet. */
    public const LATER = 'later';

    /**
     * @param  list<EnterpriseRestriction>  $marks  those that hold today
     * @param  self::*|null  $leftOut  why something of it is not counted
     */
    public function __construct(public int $company, public int $source, public string $name, public string $provider, public bool $isWithAPayer, public Position $position, public array $marks = [], public ?string $leftOut = null) {}

    /** Whether its balance is in the sums. */
    public function isCounted(): bool
    {
        return in_array($this->leftOut, [null, self::LATER], true);
    }

    /** How many days ago the balance was told. */
    public function age(string $today): ?int
    {
        return $this->position->day === null ? null : (int) date_diff(date_create($this->position->day), date_create($today))->format('%r%a');
    }
}
