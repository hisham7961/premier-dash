<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\Book;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Tax\RegisteredPlaces;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxOnRecord;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Quality\TaxAgreement;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The tax of each set of books for the data quality page: what is recorded, what the rules come to and
 * what is on the register, out of the workings the tax pages show.
 *
 * Of each tax the period that ended last is looked at, and before it those of about a year that have a
 * return, an assessment or an entry on record.
 */
final class TaxInThreePlaces implements TaxAgreement
{
    /**
     * How many are worked out for one answer, over every set of books in view: each takes the time of a tax
     * page. The last period of each tax comes before an earlier one of any, and a tax there was no room
     * for is counted.
     */
    private const MOST = 24;

    /** The part of the legal centre a tax is shown in, where that is not the one of the other taxes. */
    private const PART = [TaxType::VAT => 'taxPosition', TaxType::GST => 'taxPosition', TaxType::SALES => 'taxPosition'];

    public function __construct(
        private readonly ReadableBooks $books,
        private readonly TaxBalances $balances,
        private readonly TaxSideBySide $beside,
        private readonly CapabilityStates $parts,
        private readonly EntityClock $clock,
        private readonly CompanyContext $companies,
        private readonly AuthorityInView $authority,
    ) {}

    public function mayBeToldTo(User $reader): bool
    {
        $may = TaxDisclosure::visibleTo($reader);

        return $may->recorded && $may->modelled && $reader->hasPermission(Permissions::LEGAL_VIEW);
    }

    public function compared(array $companyIds): array
    {
        $taxes = [];
        $without = [];
        $companies = 0;
        $turnedOff = 0;
        $withheld = 0;

        foreach (LegalEntity::query()->registered()->live()->with('jurisdiction')->orderBy('id')->get() as $entity) {
            foreach ($this->books->sets($entity) as $book) {
                // Books in other accounts are another page's. A company without any is on every page.
                if ($book instanceof Company && ! in_array((int) $book->id, $companyIds, true)) {
                    continue;
                }

                if (! $this->areOpen($book)) {
                    $withheld++;

                    continue;
                }

                ['taxes' => $found, 'turned_off' => $off] = $this->taxesOf($entity, $book);
                $turnedOff += $off ? 1 : 0;

                if ($found === [] && $off) {
                    continue;
                }

                $companies++;
                array_push($taxes, ...$found);

                if ($found === []) {
                    $because = $book instanceof LegalEntity && ! OwnBooks::areKept($book) ? EntityBooks::whyThereAreNone()->explained() : null;
                    $without[] = ['company' => self::nameOf($entity), 'company_id' => $book instanceof Company ? (int) $book->id : null, 'because' => $because];
                }
            }
        }

        $this->setBesideEachOther($taxes);
        $looked = array_filter($taxes, static fn (array $tax): bool => $tax['told'] !== null);

        return [
            'companies' => $companies,
            'turned_off' => $turnedOff,
            'withheld' => $withheld,
            'taxes' => array_values(array_map(self::told(...), $looked)),
            'without' => $without,
            'left_out' => count($taxes) - count($looked),
        ];
    }

    /**
     * Whether the reader may be told the tax of these books, and have it in a file where one is being written.
     *
     * The page is asked about the companies that were chosen. What was given for one of them says nothing of
     * books no company stands behind, and those are on every page.
     */
    private function areOpen(Company|LegalEntity $book): bool
    {
        $reader = $this->companies->user();

        return $reader !== null && $this->authority->about(
            Book::of($book)->companyIds(), fn (): bool => $this->mayBeToldTo($reader) && $reader->mayReadFiguresOf(self::PERMISSION),
        );
    }

    /**
     * The taxes of one set of books with the periods to look at, and whether one is missing because the part
     * of the centre that shows it is turned off for the entity.
     *
     * @return array{
     *     taxes: list<array{entity: LegalEntity, book: Company|LegalEntity, periods: list<non-empty-list<TaxOnRecord>>, places: Collection<int, Jurisdiction>, told: null}>,
     *     turned_off: bool,
     * }
     */
    private function taxesOf(LegalEntity $entity, Company|LegalEntity $book): array
    {
        $on = array_filter(['taxPosition', 'otherTaxes'], fn (string $part): bool => $this->parts->isOn($part, (int) $entity->id));

        // Without any books there is one thing to say, and it is not said again for every tax.
        if ($on === [] || ($book instanceof LegalEntity && ! OwnBooks::areKept($book))) {
            return ['taxes' => [], 'turned_off' => $on === []];
        }

        $all = $this->books->opened(Book::of($book)->companyIds(), fn (): array => $this->balances->ofPeriodsThatEnded($entity, $book, $this->clock->date($entity)));
        $rows = array_filter($all, static fn (TaxOnRecord $row): bool => in_array(self::PART[$row->tax] ?? 'otherTaxes', $on, true));
        $places = Jurisdiction::query()->whereKey(array_unique(array_map(static fn (TaxOnRecord $row): int => $row->place, $rows)))->get()->keyBy('id');
        $taxes = [];

        foreach ($rows as $row) {
            // What one country calls a tax on value added another calls goods and services tax, and it is one tax.
            $tax = in_array($row->tax, TaxType::VALUE_ADDED, true) ? TaxType::VAT : $row->tax;
            $taxes[$tax.'|'.strtoupper((string) $places[$row->place]->country_code)][$row->from.'|'.$row->to][] = $row;
        }

        return ['turned_off' => count($rows) < count($all), 'taxes' => array_values(array_map(static fn (array $periods): array => [
            'entity' => $entity, 'book' => $book, 'places' => $places, 'told' => null,
            'periods' => array_slice(array_values(array_filter(
                array_values($periods),
                static fn (array $of, int $at): bool => $at === 0 || array_filter($of, static fn (TaxOnRecord $row): bool => $row->isRecorded()) !== [],
                ARRAY_FILTER_USE_BOTH,
            )), 0, self::PERIODS_AT_MOST),
        ], $taxes))];
    }

    /**
     * The last period of every tax first, then the ones before it, as far as there is room.
     *
     * @param  list<array<string, mixed>>  $taxes  each is given what was compared of it
     */
    private function setBesideEachOther(array &$taxes): void
    {
        $left = self::MOST;

        for ($round = 0; $round < self::PERIODS_AT_MOST; $round++) {
            foreach ($taxes as $at => $tax) {
                $rows = $tax['periods'][$round] ?? null;
                $costs = $rows !== null && TaxSideBySide::takesAWorking($rows) ? 1 : 0;

                if ($rows === null || $costs > $left) {
                    continue;
                }

                $left -= $costs;
                $told = $taxes[$at]['told'] ??= new AmountsCompared;
                $this->books->opened(Book::of($tax['book'])->companyIds(), function () use ($tax, $rows, $told): void {
                    $this->beside->of($rows, $tax['places'], $tax['entity'], $tax['book'], $told);
                });
            }
        }
    }

    /**
     * @param  array<string, mixed>  $tax
     * @return array<string, mixed>
     */
    private static function told(array $tax): array
    {
        /** @var TaxOnRecord $row */
        $row = $tax['periods'][0][0];
        $told = $tax['told']->told();
        $shown = $told['apart'][0] ?? $told['open'][0] ?? ['from' => $row->from, 'to' => $row->to];

        return [
            'company' => self::nameOf($tax['entity']),
            'company_id' => $tax['book'] instanceof Company ? (int) $tax['book']->id : null,
            'tax' => ['name' => TaxDomain::label($row->tax), 'name_ar' => TaxDomain::labelAr($row->tax)],
            'place' => AmountsCompared::named(self::placeOf($tax)),
            ...$told,
            'link' => self::page($tax, $row->tax, $shown),
        ];
    }

    /**
     * The one place the tax is about, or the country where several of its places charge it.
     *
     * @param  array<string, mixed>  $tax
     */
    private static function placeOf(array $tax): Jurisdiction
    {
        $named = array_unique(array_map(static fn (TaxOnRecord $row): int => $row->place, array_merge(...$tax['periods'])));
        $place = $tax['places'][$named[0]];

        return count($named) === 1 ? $place
            : Jurisdiction::query()->where('country_code', $place->country_code)->where('level', 'country')->first() ?? $place;
    }

    /**
     * The page that shows both of the amounts, for these books and these days.
     *
     * @param  array<string, mixed>  $tax
     * @param  array{from: string, to: string, what?: string}  $shown
     */
    private static function page(array $tax, string $of, array $shown): string
    {
        $atHome = strtoupper((string) $tax['places'][$tax['periods'][0][0]->place]->country_code) === RegisteredPlaces::homeOf($tax['entity']);
        $path = match (true) {
            in_array($shown['what'] ?? null, [TaxAgreement::RETURNED, TaxAgreement::ASSESSED, TaxAgreement::ENTERED], true) => '/legal/tax-ledger',
            isset(self::PART[$of]) => $atHome ? '/legal/tax-position/reconciliation' : '/legal/tax-position',
            $of === TaxType::WITHHOLDING => '/legal/other-taxes/withholding',
            default => '/legal/tax-ledger',
        };
        $asked = http_build_query(array_filter([
            'company' => $tax['book'] instanceof Company ? $tax['book']->id : null,
            'period' => self::filingPeriod($shown['from'], $shown['to']),
        ]));

        return (string) RecordPage::of($asked === '' ? $path : $path.'?'.$asked, (int) $tax['entity']->id);
    }

    /** The year or the quarter these days are in, as the tax pages name one. */
    private static function filingPeriod(string $from, string $to): ?string
    {
        $quarter = static fn (string $day): int => intdiv((int) substr($day, 5, 2) - 1, 3) + 1;
        $year = substr($from, 0, 4);

        return match (true) {
            substr($to, 0, 4) !== $year => null,
            $quarter($from) === $quarter($to) => $year.'-Q'.$quarter($from),
            default => $year,
        };
    }

    /** @return array{name: string, name_ar: string} */
    private static function nameOf(LegalEntity $entity): array
    {
        return ['name' => $entity->displayName('en'), 'name_ar' => $entity->displayName('ar')];
    }
}
