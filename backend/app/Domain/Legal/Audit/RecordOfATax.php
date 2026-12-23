<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

use App\Domain\Access\Book;
use App\Domain\Legal\Tax\TaxesOnRecord;
use App\Domain\Legal\Tax\TaxOnRecord;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * What is on record of one tax for exactly some days: what the authority set it at, else what the return
 * that was handed in says, else what the books carry.
 *
 * A record of other days is not set beside them. The three monthly returns of a quarter are of its days,
 * and two of the three are not.
 */
final readonly class RecordOfATax
{
    /** The records are of these days, and each says an amount. */
    public const COMPLETE = 'complete';

    public const NOTHING = 'nothing';

    /** Something is on record, and it is not of these days alone, or not of all of them. */
    public const OF_OTHER_DAYS = 'of_other_days';

    /** It is of these days and says no amount, or amounts in several currencies. */
    public const WITHOUT_AN_AMOUNT = 'without_an_amount';

    /**
     * @param  int  $records  how many it was read from
     * @param  list<int>  $companies  whose books they were recorded for
     */
    private function __construct(
        public string $stands,
        public ?Money $amount = null,
        public int $records = 0,
        public array $companies = [],
    ) {}

    /** @param  list<int>  $places  any of them may be the place the return was made to */
    public static function of(TaxesOnRecord $known, LegalEntity $entity, Book|int $book, array $places, string $tax, string $from, string $to): self
    {
        $companies = Book::of($book)->companyIds();
        // What a place calls its tax on value added is asked for a return that could be of either. None here is.
        $rows = array_values(array_filter(
            $known->of($entity, $book, $from, $to, static fn (): string => TaxType::VAT),
            static fn (TaxOnRecord $row): bool => $row->tax === $tax && in_array($row->place, $places, true) && $row->isRecorded(),
        ));

        if ($rows === []) {
            $own = Book::ofEntity($entity);

            // What was recorded before the business was on Odoo stays over its own books, and is on record still.
            return Book::of($book)->is($own) ? new self(self::NOTHING) : self::of($known, $entity, $own, $places, $tax, $from, $to);
        }

        usort($rows, static fn (TaxOnRecord $one, TaxOnRecord $other): int => $one->from <=> $other->from);
        $next = $from;
        $total = null;

        foreach ($rows as $row) {
            if ($row->from !== $next || $row->to > $to) {
                return new self(self::OF_OTHER_DAYS, records: count($rows), companies: $companies);
            }

            $next = CarbonImmutable::parse($row->to)->addDay()->toDateString();
        }

        if ($next !== CarbonImmutable::parse($to)->addDay()->toDateString()) {
            return new self(self::OF_OTHER_DAYS, records: count($rows), companies: $companies);
        }

        foreach ($rows as $row) {
            $amount = $row->assessed?->money() ?? $row->filed['due'] ?? $row->entry?->whole;
            $amount = $amount instanceof Money || $amount === null ? $amount : $amount->money();

            if ($amount === null || ($total !== null && $total->currency !== $amount->currency)) {
                return new self(self::WITHOUT_AN_AMOUNT, records: count($rows), companies: $companies);
            }

            $total = $total?->plus($amount) ?? $amount;
        }

        return new self(self::COMPLETE, $total, count($rows), $companies);
    }

    /**
     * The records of several companies of one business, which hands in one return for them all or one for
     * each. Which of them have any is kept, so that a difference can be followed. What was recorded before
     * the business was on Odoo is found for each of them: it is one record, and counts where none has its own.
     *
     * @param  list<self>  $each
     */
    public static function together(array $each): self
    {
        $some = array_values(array_filter($each, static fn (self $one): bool => $one->stands !== self::NOTHING));
        $some = array_values(array_filter($some, static fn (self $one): bool => $one->companies !== [])) ?: array_slice($some, 0, 1);

        if ($some === []) {
            return new self(self::NOTHING);
        }

        $records = array_sum(array_map(static fn (self $one): int => $one->records, $some));
        $companies = array_merge(...array_map(static fn (self $one): array => $one->companies, $some));

        foreach ($some as $one) {
            if ($one->amount === null) {
                return new self($one->stands, records: $records, companies: $companies);
            }

            if ($one->amount->currency !== $some[0]->amount?->currency) {
                return new self(self::WITHOUT_AN_AMOUNT, records: $records, companies: $companies);
            }
        }

        $total = $some[0]->amount;

        foreach (array_slice($some, 1) as $one) {
            $total = $total?->plus($one->amount) ?? $one->amount;
        }

        return new self(self::COMPLETE, $total, $records, $companies);
    }

    /**
     * Whether an amount is this one but for the rounding of a return, which states whole units.
     *
     * Less than one unit of the currency for each record it was read from.
     */
    public function agreesWith(Money $other): bool
    {
        return $this->amount !== null && $this->amount->currency === $other->currency
            && $this->amount->minus($other)->abs()->compareTo(Money::of(max(1, $this->records), $other->currency)) < 0;
    }
}
