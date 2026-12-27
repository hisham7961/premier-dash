<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

use App\Domain\Access\Permissions as P;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;

/** One thing that is bound already: an order, a bill, a rent, a tax day, or money a payer owes. It has its paper and its day. */
final readonly class Commitment
{
    public const ORDER = 'order';

    public const BILL = 'bill';

    /** What is rented by the month and goes on: servers, seats, names, licences. */
    public const SERVICE = 'service';

    /** What the books show to come back again and again. */
    public const RENT = 'rent';

    public const TAX = 'tax';

    public const LEGAL = 'legal';

    /** What a payer still owes this company. It comes in, and is taken off no budget. */
    public const PAYOUT = 'payout';

    public const KINDS = [self::ORDER, self::BILL, self::SERVICE, self::RENT, self::TAX, self::LEGAL, self::PAYOUT];

    /** The rights a reader needs to be told of one of these. */
    public const NEEDS = [
        self::ORDER => [P::PURCHASES_VIEW, P::PURCHASES_VIEW_SUPPLIER_PRICING], self::BILL => [P::FINANCE_VIEW_PAYABLES], self::SERVICE => [P::ENTERPRISE_VIEW_TECHNOLOGY], self::RENT => [P::FINANCE_VIEW_EXPENSES],
        self::TAX => [P::FINANCE_VIEW_TAX, P::LEGAL_VIEW], self::LEGAL => [P::LEGAL_VIEW, P::LEGAL_VIEW_FINANCIAL_EXPOSURE], self::PAYOUT => [P::ENTERPRISE_VIEW_TREASURY],
    ];

    /**
     * @param  Said  $what  the paper: its number, or what it is for
     * @param  ?string  $on  the day it falls due, or the goods come. Null where nobody says one.
     * @param  Money  $amount  what is left of it, as it will be paid
     * @param  ?Money  $withoutTax  the same without tax, where the paper says it
     * @param  array<string, string>  $places  the part of the company it belongs to, by dimension
     * @param  bool  $isToldTwice  the books show it to come back, and a source tells of the same bill itself. It is counted there.
     * @param  bool  $isAssumed  it goes on as before, and nobody signed the next one yet
     */
    public function __construct(
        public string $key, public string $kind, public int $company, public Said $what, public ?string $who, public ?string $on, public Money $amount, public ?Money $withoutTax = null, public array $places = [], public bool $isAssumed = false, public ?string $link = null, public ?int $book = null, public bool $isToldTwice = false,
    ) {}

    /** @return list<string> the rights a reader needs to be told of it: what a kind of expense is kept for stays with those who may see it */
    public function needs(): array
    {
        $kind = $this->places['expense_category'] ?? null;

        return array_values(array_filter([...self::NEEDS[$this->kind], $kind === null ? null : ExpenseCategory::permissionFor($kind)]));
    }

    public function comesIn(): bool
    {
        return $this->kind === self::PAYOUT;
    }

    public function isLate(string $today): bool
    {
        return $this->on !== null && $this->on < $today;
    }
}
