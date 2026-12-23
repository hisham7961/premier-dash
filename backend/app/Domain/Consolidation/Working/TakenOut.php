<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Reporting\Statements\AccountBalance;
use Brick\Math\BigDecimal;

/** What the verified pairs took off the accounts of customers and suppliers, and what they could not. */
final class TakenOut
{
    /** @var array<string, BigDecimal> */
    private array $sums = [];

    /** @var list<array{company: int, other: int, amount: string, currency: string}> open on the documents, and no longer on the accounts of the two */
    public array $notMatched = [];

    /** @var array<string, true> company:other:account of the group, where something the one earned from the other or spent on it was taken out */
    public array $dealtOn = [];

    public function add(int $company, string $with, AccountBalance $account, BigDecimal $net): void
    {
        $key = self::keyOf($company, $with, $account);
        $this->sums[$key] = ($this->sums[$key] ?? BigDecimal::zero())->plus($net);
    }

    /** Of one account with one contact, debit less credit in the currency of the books. */
    public function of(int $company, string $with, AccountBalance $account): BigDecimal
    {
        return $this->sums[self::keyOf($company, $with, $account)] ?? BigDecimal::zero();
    }

    private static function keyOf(int $company, string $with, AccountBalance $account): string
    {
        return implode('|', [$company, $with, $account->key()]);
    }
}
