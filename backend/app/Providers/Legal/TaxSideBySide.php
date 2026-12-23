<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Filings\FilingContents;
use App\Domain\Legal\Filings\FilingFigures;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\DocumentsThere;
use App\Domain\Legal\Tax\PostedTax;
use App\Domain\Legal\Tax\RegisteredPlace;
use App\Domain\Legal\Tax\SalesTaxByPlace;
use App\Domain\Legal\Tax\SalesUnderAnotherTax;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\TaxOnRecord;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tax\VatReturn;
use App\Domain\Legal\Tax\WithholdingReturn;
use App\Domain\Legal\Tax\WithholdingSchedule;
use App\Domain\Quality\TaxAgreement;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use Closure;
use Illuminate\Support\Collection;

/**
 * One tax of one country over the same days: what the books recorded, what the approved rules come to and
 * what is on the register, each beside another. Nothing is added to anything, so a liability that is on
 * record twice, as a return and as an entry, is compared with itself and counted nowhere.
 *
 * ## What is not set beside what
 *
 * Tax suppliers charged is not set beside what may be recovered of it. A rule that gives back a share of it
 * leaves the two apart for good and neither is wrong. What purchases bring is in what the return comes to.
 *
 * The figures of an entity's own country take in every document of its books. Where some of them are
 * settled to fall under a registration in another country, what its own rules come to is no measure of
 * what is on record, and the two are left open with that reason.
 */
final class TaxSideBySide
{
    /** Kinds of registration abroad under which a sale can fall. */
    private const ON_SALES = [VatReturn::KIND, SalesTaxByPlace::KIND];

    /** @var array<string, DocumentsThere> found once for each registration, period and set of books */
    private array $documents = [];

    public function __construct(
        private readonly RuleWorkings $workings,
        private readonly TaxBalances $balances,
        private readonly FilingFigures $figures,
        private readonly SalesTaxByPlace $salesTax,
        private readonly RulesInForce $rules,
    ) {}

    /**
     * Whether something has to be worked out for these. A tax the books keep no amount of has nothing to stand
     * beside what the rules come to until something is put on record.
     *
     * @param  non-empty-list<TaxOnRecord>  $rows
     */
    public static function takesAWorking(array $rows): bool
    {
        return in_array($rows[0]->tax, [...TaxType::VALUE_ADDED, TaxType::SALES, TaxType::WITHHOLDING], true)
            || array_filter($rows, static fn (TaxOnRecord $row): bool => $row->isRecorded()) !== [];
    }

    /**
     * @param  non-empty-list<TaxOnRecord>  $rows  one tax of one country over the same days
     * @param  Collection<int, Jurisdiction>  $places  by id
     */
    public function of(array $rows, Collection $places, LegalEntity $entity, Company|LegalEntity $book, AmountsCompared $told): void
    {
        match (true) {
            in_array($rows[0]->tax, TaxType::VALUE_ADDED, true) => $this->onValueAdded($rows, $places, $entity, $book, $told),
            $rows[0]->tax === TaxType::SALES => $this->onSales($rows, $places, $entity, $book, $told),
            $rows[0]->tax === TaxType::WITHHOLDING => $this->heldBack($rows, $places, $entity, $book, $told),
            default => $this->onTheRegister($rows, $places, fn (TaxOnRecord $row): Metric => $this->balances->byTheRules($row, $entity, $book, $places[$row->place]), $told),
        };

        if ($told->isSilentOn($rows[0])) {
            $told->leaveOpen($rows[0], AmountsCompared::because('not_on_record'));
        }
    }

    /**
     * @param  non-empty-list<TaxOnRecord>  $rows
     * @param  Collection<int, Jurisdiction>  $places
     */
    private function onValueAdded(array $rows, Collection $places, LegalEntity $entity, Company|LegalEntity $book, AmountsCompared $told): void
    {
        [$row] = $rows;
        $place = $places[$row->place];
        $working = $this->working(VatReturn::KIND, $place, $entity, $book, $row);
        [$sales, $purchases] = $this->fallingAbroad($place, $entity, $book, $row, self::ON_SALES);

        // Settled by a rule of this country, they are in both halves or in neither, and the two are alike again.
        if ($working instanceof TaxComputation && $working->abroad(SalesUnderAnotherTax::UNSETTLED) === []) {
            $sales = 0;
        }

        $elsewhere = $sales + $purchases > 0 ? self::fallsAbroad($sales + $purchases) : null;
        $due = $elsewhere ?? ($working instanceof Metric ? $working : self::dueOf($working, $working->figure(VatReturn::NET)));
        $net = FilingContents::POSITION.'net_tax_recorded';

        $this->onTheRegister($rows, $places, static fn (): Metric => $due, $told, $elsewhere !== null ? null
            : fn (TaxOnRecord $one): Metric => $this->figures->of([$net], $book, $one->from, $one->to, $places[$one->place])['figures'][$net]);

        if ($working instanceof Metric || self::saysNothing($working)) {
            $told->leaveOpen($row, $working instanceof Metric ? $working : $working->figure(VatReturn::NET));

            return;
        }

        $sales > 0 && $elsewhere !== null
            ? $told->leaveOpen($row, $elsewhere)
            : $told->pair(
                TaxAgreement::SALES, TaxAgreement::BY_THE_RULES, $working->figure('sales:recorded'), self::onTheSameSales($working), $row,
                roundings: fn (): int => $this->linesOfTax(VatReturn::KIND, $place, $entity, $book, $row),
            );
    }

    /**
     * What the rules come to on the sales whose recorded tax stands beside it, or why they give no amount.
     *
     * A return draws up no difference where nothing was sold. There the tax is nought by the rules, unless
     * sales are left that may fall under the place.
     */
    private static function onTheSameSales(TaxComputation $working): Metric
    {
        $difference = $working->figure('sales:difference');
        [$kept, $more] = [$working->figure('sales:recorded')->money(), $difference->money()];

        return match (true) {
            $kept !== null && $more !== null => Metric::ok($kept->plus($more)),
            $difference->reason !== Unavailable::NOTHING_TO_COMPARE => $difference,
            default => self::firstOpen($working, 'sales:') ?? $working->line('sales:none')?->amount ?? $difference,
        };
    }

    /**
     * Every place of the country that charges it is in the one total, and each has a return of its own.
     *
     * @param  non-empty-list<TaxOnRecord>  $rows
     * @param  Collection<int, Jurisdiction>  $places
     */
    private function onSales(array $rows, Collection $places, LegalEntity $entity, Company|LegalEntity $book, AmountsCompared $told): void
    {
        [$row] = $rows;
        $place = $places[$row->place];
        $working = $this->working(SalesTaxByPlace::KIND, $place, $entity, $book, $row);

        $this->onTheRegister($rows, $places, fn (TaxOnRecord $one): Metric => match (true) {
            $working instanceof Metric => $working,
            $this->abroad(SalesTaxByPlace::KIND, $place, $entity, $row) !== null => self::dueOf($working, $working->figure(SalesTaxByPlace::TOTAL)),
            default => self::dueOf($working, SalesTaxByPlace::chargedBy($working, $places[$one->place]), $places[$one->place]->code.':'),
        }, $told);

        // An entity's own books are refused above, with the reason, so these are a company's on Odoo.
        if ($working instanceof Metric || self::saysNothing($working) || ! $book instanceof Company) {
            $told->leaveOpen($row, $working instanceof Metric ? $working : $working->figure(SalesTaxByPlace::TOTAL));

            return;
        }

        [$sales] = $this->fallingAbroad($place, $entity, $book, $row, self::ON_SALES);
        $registered = $this->abroad(SalesTaxByPlace::KIND, $place, $entity, $row);

        $sales > 0
            ? $told->leaveOpen($row, self::fallsAbroad($sales))
            : $told->pair(
                TaxAgreement::SALES, TaxAgreement::BY_THE_RULES,
                $registered instanceof RegisteredPlace
                    ? $this->salesTax->recorded($book, $registered->seen($entity), $row->from, $row->to, $this->documentsIn($registered, $entity, $book))
                    : $this->salesTax->recorded($book, $entity, $row->from, $row->to),
                self::dueOf($working, $working->figure(SalesTaxByPlace::TOTAL)), $row,
                roundings: fn (): int => $this->linesOfTax(SalesTaxByPlace::KIND, $place, $entity, $book, $row),
            );
    }

    /**
     * What suppliers' documents show as held back. A business that holds it back when it pays shows nothing
     * there, and that is no difference.
     *
     * @param  non-empty-list<TaxOnRecord>  $rows
     * @param  Collection<int, Jurisdiction>  $places
     */
    private function heldBack(array $rows, Collection $places, LegalEntity $entity, Company|LegalEntity $book, AmountsCompared $told): void
    {
        [$row] = $rows;
        $place = $places[$row->place];
        $registered = $this->abroad(WithholdingReturn::KIND, $place, $entity, $row);
        [, $purchases] = $this->fallingAbroad($place, $entity, $book, $row, [WithholdingReturn::KIND]);

        $this->onTheRegister($rows, $places, fn (TaxOnRecord $one): Metric => $purchases > 0
            ? self::fallsAbroad($purchases)
            : $this->balances->byTheRules($one, $entity, $book, $places[$one->place]), $told);

        if ($registered instanceof Metric || $purchases > 0) {
            $told->leaveOpen($row, $registered instanceof Metric ? $registered : self::fallsAbroad($purchases));

            return;
        }

        $schedule = WithholdingSchedule::of(
            $this->rules, $registered?->seen($entity) ?? $entity, $book instanceof Company ? [(int) $book->id] : [], $row->from, $row->to,
            EntityBooks::currencyOf($book), $registered !== null && $book instanceof Company ? $this->documentsIn($registered, $entity, $book) : null,
        );
        [$shown, $byTheRules] = [$schedule->withheldOnDocuments(asTaxed: true), $schedule->estimated()];

        if ($shown->money()?->isZero() !== true || $byTheRules->money()?->isZero() !== false) {
            $told->pair(TaxAgreement::WITHHELD, TaxAgreement::BY_THE_RULES, $shown, $byTheRules, $row, roundings: static fn (): int => count($schedule->lines));
        } elseif ($told->isSilentOn($row)) {
            $told->leaveOpen($row, AmountsCompared::because('held_back_on_paying'));
        }
    }

    /**
     * What an authority set each of them at, or else what the return that was handed in says, beside what the
     * rules come to, and the entry in the books beside either.
     *
     * @param  non-empty-list<TaxOnRecord>  $rows
     * @param  Collection<int, Jurisdiction>  $places
     * @param  Closure(TaxOnRecord): Metric  $due  by the rules, asked only where something is on record
     * @param  (Closure(TaxOnRecord): Metric)|null  $inTheBooks  what the books come to, where the rules give no amount
     */
    private function onTheRegister(array $rows, Collection $places, Closure $due, AmountsCompared $told, ?Closure $inTheBooks = null): void
    {
        foreach ($rows as $row) {
            if (! $row->isRecorded()) {
                continue;
            }

            $of = count($rows) > 1 ? $places[$row->place] : null;
            [$beside, $other] = [TaxAgreement::BY_THE_RULES, $due($row)];
            [$what, $stated] = match (true) {
                $row->assessed !== null => [TaxAgreement::ASSESSED, Metric::ok($row->assessed->money())],
                $row->filed !== null => [TaxAgreement::RETURNED, $row->filed['due']],
                default => [null, null],
            };

            if ($stated !== null) {
                if (! $other->isAvailable() && ($books = $inTheBooks === null ? null : $inTheBooks($row))?->isAvailable() === true) {
                    $told->pair($what, TaxAgreement::IN_THE_BOOKS, $stated, $books, $row, $of);
                } else {
                    $told->pair($what, $beside, $stated, $other, $row, $of);
                }

                // A return that states no such amount leaves the entry beside what the rules come to.
                [$beside, $other] = $stated->isAvailable() ? [$what, $stated] : [$beside, $other];
            }

            if ($row->entry?->carriesIt() === true && $row->entry->whole !== null) {
                $told->pair(TaxAgreement::ENTERED, $beside, Metric::ok($row->entry->whole), $other, $row, $of);
            }
        }
    }

    /** The working for this place, or why there is none: another country has one only where the entity is registered there. */
    private function working(string $kind, Jurisdiction $place, LegalEntity $entity, Company|LegalEntity $book, TaxOnRecord $row): TaxComputation|Metric
    {
        $registered = $this->abroad($kind, $place, $entity, $row);

        return match (true) {
            $registered instanceof Metric => $registered,
            $registered === null => $this->workings->of($kind, $book, $row->from, $row->to),
            default => $this->workings->in(
                $registered, $kind, $book, $row->from, $row->to, there: $book instanceof Company ? $this->documentsIn($registered, $entity, $book) : null,
            ),
        };
    }

    private function abroad(string $kind, Jurisdiction $place, LegalEntity $entity, TaxOnRecord $row): RegisteredPlace|Metric|null
    {
        return RuleWorkings::registeredIn($place, $kind, $entity, $row->from, $row->to);
    }

    /**
     * How many documents of these days, among those the entity's own country takes in, are settled to fall
     * under a registration in another. None for a place abroad, which takes in its own alone.
     *
     * @param  list<string>  $kinds
     * @return array{0: int, 1: int} what was sold, and what was bought
     */
    private function fallingAbroad(Jurisdiction $place, LegalEntity $entity, Company|LegalEntity $book, TaxOnRecord $row, array $kinds): array
    {
        $sales = $purchases = [];

        if ($book instanceof Company && $this->abroad($kinds[0], $place, $entity, $row) === null) {
            foreach ($kinds as $kind) {
                foreach (RuleWorkings::placesAbroad($kind, $entity, $row->from, $row->to) as $registered) {
                    $there = $this->documentsIn($registered, $entity, $book);
                    $sales += array_flip($there->sales);
                    $purchases += array_flip($there->purchases);
                }
            }
        }

        return [count($sales), count($purchases)];
    }

    private function documentsIn(RegisteredPlace $registered, LegalEntity $entity, Company $book): DocumentsThere
    {
        return $this->documents[implode('|', [$entity->id, $book->id, $registered->id(), $registered->tax, $registered->from, $registered->to])]
            ??= $this->workings->documentsIn($registered, $entity, $book);
    }

    /** How many lines of tax were posted on what was sold. Each was rounded by itself. */
    private function linesOfTax(string $kind, Jurisdiction $place, LegalEntity $entity, Company|LegalEntity $book, TaxOnRecord $row): int
    {
        if (! $book instanceof Company) {
            return 0;
        }

        $registered = $this->abroad($kind, $place, $entity, $row);

        return PostedTax::named(PostedTax::rows(
            [(int) $book->id], $row->from, $row->to, onSales: true, documents: $registered instanceof RegisteredPlace ? $this->documentsIn($registered, $entity, $book)->sales : null,
        ))['count'];
    }

    /**
     * What is due, or the reason of the first line that has no figure: a total alone says only that there is one.
     *
     * @param  string  $of  how the keys of the lines the total is made of begin
     */
    private static function dueOf(TaxComputation $working, Metric $total, string $of = ''): Metric
    {
        return $total->isAvailable() ? $total : self::firstOpen($working, $of) ?? $total;
    }

    /** Of the lines whose keys begin like this, the first that has no figure. */
    private static function firstOpen(TaxComputation $working, string $of): ?Metric
    {
        foreach ($working->lines as $line) {
            if ($line->isUnsettled() && str_starts_with($line->key, $of)) {
                return $line->amount;
            }
        }

        return null;
    }

    private static function saysNothing(TaxComputation $working): bool
    {
        return $working->refused !== null || $working->notApplicable !== null;
    }

    private static function fallsAbroad(int $documents): Metric
    {
        return AmountsCompared::because('falls_abroad', count: $documents);
    }
}
