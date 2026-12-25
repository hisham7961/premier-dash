<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\Book;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Closing\FiscalAnchor;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Filings\FilingFigures;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\DigitalServices;
use App\Domain\Legal\Tax\FiledTax;
use App\Domain\Legal\Tax\OutstandingTax;
use App\Domain\Legal\Tax\ProfitTaxPlaces;
use App\Domain\Legal\Tax\RatesInForce;
use App\Domain\Legal\Tax\RegisteredPlace;
use App\Domain\Legal\Tax\RegisteredPlaces;
use App\Domain\Legal\Tax\SalesTaxByPlace;
use App\Domain\Legal\Tax\TaxBalance;
use App\Domain\Legal\Tax\TaxCountedOnce;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxEntryToday;
use App\Domain\Legal\Tax\TaxesOnRecord;
use App\Domain\Legal\Tax\TaxLedgerRest;
use App\Domain\Legal\Tax\TaxOnRecord;
use App\Domain\Legal\Tax\TaxRecordKind;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Money\Money;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalTaxLiabilityEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;

/**
 * What one entity owes on each tax for each period, what was paid of it and what is left.
 *
 * What is due is what the authority set it at, or else what the return that was handed in says. Where
 * there is neither, it is what the approved rules work out to, and it is marked as that. The three are
 * never mixed: a row says which it is.
 *
 * A row is one tax of one place for one period. The periods are the ones on record: a filing duty, a
 * return, a payment, a claim, an entry of the books or an event about the liability. A tax with none of
 * these is shown for the days that were asked about.
 *
 * Whether the tax register is turned on is not asked here. What is owed is owed.
 *
 * The books are those of one company on Odoo, or those an entity keeps itself where it has none there.
 */
final readonly class TaxBalances implements OutstandingTax
{
    public const ASSESSED = 'assessed';

    public const FILED = 'filed';

    public const WORKED_OUT = 'worked_out';

    public const NOT_KNOWN = 'not_known';

    /** Why what is left of a tax is not worked out. */
    public const NOT_BEGUN = 'not_begun';

    public const PAYMENT_NOT_RECORDED = 'payment_not_recorded';

    public const ESTIMATE_STOPPED = 'estimate_stopped';

    /** What is owed does not lapse with the years, so everything on record is looked at. */
    private const SINCE_EVER = '1900-01-01';

    /** How far back a period with no day of its own is still worked out, in days: a year of monthly returns. */
    private const LOOKED_BACK = 400;

    public function __construct(
        private FilingFigures $figures,
        private TaxesOnRecord $records,
        private TaxLedgerRest $rest,
        private DigitalServices $online,
        private RulesInForce $rules,
    ) {}

    /**
     * @param  ?string  $only  one tax, where the question is about one
     * @param  ?string  $asOf  an earlier day: what was on record by then, and nothing that happened after it
     * @return list<array<string, mixed>>
     */
    public function of(LegalEntity $entity, Company|LegalEntity $book, string $from, string $to, User $reader, ?string $only = null, ?string $asOf = null): array
    {
        $rows = self::withTheOnesCharged(
            $this->records->of($entity, Book::of($book), $from, $to, $this->named($entity, $from, $to), $asOf), $this->charged($entity, $from, $to), $from, $to,
        );
        $rows = array_values(array_filter($rows, static fn (TaxOnRecord $row): bool => $only === null || $row->tax === $only));
        $this->rest->mark($entity, $rows, $asOf);

        foreach ($rows as $row) {
            $row->leftOpen = self::stopped($row);
        }

        // Which entry of which account it is concerns the statement of cash and no reader.
        return array_map(static fn (array $row): array => array_diff_key($row, ['entry' => true]), $this->told($rows, $entity, $book, $reader));
    }

    /**
     * The taxes a statement over some days has to know of: what falls due in them, and everything of
     * earlier days that is on record as owed and not on record as over.
     *
     * Only a period on record has a day. A tax a rule charges with no filing duty behind it has none
     * and is left to the balances. What falls due later is not among them, and three are named without
     * being worked out: a period that has not begun, one nobody estimates any more, and an estimate of
     * earlier days that nobody recorded anything about, because what is left of it is not known either way.
     *
     * @param  ?User  $reader  null where the books themselves are being recorded and nobody is reading
     * @return list<array<string, mixed>>
     */
    public function fallingDue(LegalEntity $entity, Company|LegalEntity $book, string $from, string $to, ?User $reader): array
    {
        $since = CarbonImmutable::parse($from)->subDays(self::LOOKED_BACK)->toDateString();
        $rows = array_values($this->records->of(
            $entity, Book::of($book), self::SINCE_EVER, $to, $this->named($entity, $since, $to),
        ));
        $this->rest->mark($entity, $rows);

        foreach ($rows as $row) {
            $row->leftOpen = self::stopped($row) ?? match (true) {
                $row->from > $from && ! $row->isRecorded() => self::notBegun(),
                ! $row->isSilent() => null,
                $row->dueOn !== null && $row->dueOn < $from => self::nobodySaid(),
                $row->dueOn === null && $row->to < $since => self::noDayAndNobodySaid(),
                default => null,
            };
        }

        $told = $this->told($rows, $entity, $book, $reader);
        $last = [];

        foreach ($told as $row) {
            $tax = $row['place']['id'].'|'.$row['tax'];
            $last[$tax] = max($last[$tax] ?? '', $row['period']['from']);
        }

        // Which period takes in which, and which is the last, is settled before the ones that fall due later leave.
        return array_values(array_filter(
            array_map(static fn (array $row): array => [...$row, 'followed' => $last[$row['place']['id'].'|'.$row['tax']] > $row['period']['to']], $told),
            static fn (array $row): bool => $row['owed_on'] === null || $row['owed_on'] <= $to,
        ));
    }

    /**
     * Every tax some record says is owed, of whatever year, with what is left of it. An estimate is not
     * among them, and neither is a tax that is over.
     *
     * @return list<array<string, mixed>>
     */
    public function recorded(LegalEntity $entity, Company|LegalEntity $book, string $to, User $reader): array
    {
        $rows = array_filter(
            $this->records->of($entity, Book::of($book), self::SINCE_EVER, $to, $this->named($entity, $to, $to)),
            static fn (TaxOnRecord $row): bool => $row->isRecorded() || $row->isCharged(),
        );
        $owed = [];

        foreach ($this->told(array_values($rows), $entity, $book, $reader) as $row) {
            $row = match ($row['kind']['key']) {
                // The tax itself is only estimated. What was charged on it is on record and stays owed.
                TaxRecordKind::ESTIMATED_OBLIGATION => $row['charge'] === null ? null : [
                    ...$row, 'kind' => TaxRecordKind::named(TaxRecordKind::RECORDED_LIABILITY), 'outstanding' => $row['charge'],
                    'counted' => $row['charge'], 'owed_on' => $row['charged_due_on'] ?? $row['due_on'], 'is_the_charge' => true,
                ],
                TaxRecordKind::SETTLED_LIABILITY, TaxRecordKind::OWED_BACK => null,
                default => $row,
            };

            if ($row !== null) {
                $owed[] = array_diff_key($row, ['entry' => true]);
            }
        }

        return $owed;
    }

    /**
     * How much of what was charged on an estimated tax is a recorded liability by itself, or null where the
     * tax is on record and the charge is a part of it.
     *
     * @param  array<string, mixed>  $row
     */
    public static function chargeOf(array $row): ?Metric
    {
        return match (true) {
            in_array($row['basis'], [self::ASSESSED, self::FILED], true) || $row['due']->reason === Unavailable::NOT_PERMITTED => null,
            // What was paid for these days came off the longer period, and the charge is in neither.
            $row['counted_how'] === TaxCountedOnce::IN_A_LONGER_PERIOD => $row['counted'],
            ($row['in_books']['stands'] ?? null) === TaxEntryToday::OPEN => $row['beyond_books'],
            default => self::chargeStillOwed($row),
        };
    }

    /**
     * How much of what was charged on an estimated tax is certainly still owed.
     *
     * @param  array<string, mixed>  $row
     */
    private static function chargeStillOwed(array $row): ?Metric
    {
        $charged = $row['charged']->money();
        $left = $row['outstanding']->money();

        if ($charged === null) {
            return null;
        }

        if ($left === null) {
            // What the tax comes to is not known. Unless something was paid, the charge itself is.
            return $row['paid']->isAvailable() || $row['removed']->isAvailable() ? null : Metric::ok($charged);
        }

        return match (true) {
            $left->currency !== $charged->currency || ! $left->isPositive() => null,
            $left->compareTo($charged) < 0 => Metric::ok($left),
            default => Metric::ok($charged),
        };
    }

    /**
     * The taxes of the periods that are over, for whoever sets what is on record of each beside what the
     * rules make of it. Nothing is worked out here.
     *
     * Every period of about the last year with something on record about it, and of a tax a rule charges
     * that has none the calendar quarter that ended last, or the last year of the company's own where the
     * tax is on its profit. One nobody estimates any more is left out.
     *
     * @return list<TaxOnRecord> the period that ended last first
     */
    public function ofPeriodsThatEnded(LegalEntity $entity, Company|LegalEntity $book, CarbonImmutable $today): array
    {
        $since = $today->subDays(self::LOOKED_BACK)->toDateString();
        $yesterday = $today->subDay()->toDateString();
        $quarter = $today->startOfQuarter()->subDay();
        [$opened, $ended] = [$quarter->startOfQuarter()->toDateString(), $quarter->toDateString()];
        // Where nobody recorded when its year opens, the calendar's: nothing is worked out for either.
        $year = ClosingScope::yearBefore($today, FiscalAnchor::ofEntity((int) $entity->id, $today));
        [$first, $last] = [($year['start'] ?? $today->subYear()->startOfYear())->toDateString(), ($year['end'] ?? $today->subYear()->endOfYear())->toDateString()];

        $rows = array_filter(
            $this->records->of($entity, Book::of($book), $since, $yesterday, $this->named($entity, $since, $yesterday)),
            static fn (TaxOnRecord $row): bool => $row->to <= $yesterday,
        );
        $rows = self::withTheOnesCharged($rows, $this->chargedOnTrade($entity, $opened, $ended), $opened, $ended);
        $rows = array_values(self::withTheOnesCharged($rows, self::chargedOnProfit($entity, $last), $first, $last));
        $this->rest->mark($entity, $rows);
        $rows = array_values(array_filter($rows, static fn (TaxOnRecord $row): bool => $row->stopped === null));
        usort($rows, static fn (TaxOnRecord $one, TaxOnRecord $other): int => [$other->to, $other->from, $one->place, $one->tax] <=> [$one->to, $one->from, $other->place, $other->tax]);

        return $rows;
    }

    /**
     * What is due on a tax by the approved rules, whatever is on record of it, or why they give no amount.
     * Whether its reader may see that is for whoever asks.
     */
    public function byTheRules(TaxOnRecord $row, LegalEntity $entity, Company|LegalEntity $book, Jurisdiction $place): Metric
    {
        $names = FiledTax::DUE[$row->tax] ?? [];

        return match (true) {
            $names !== [] => $this->figures->of([$names[0]], $book, $row->from, $row->to, $place)['figures'][$names[0]],
            $row->tax !== TaxType::DIGITAL_SERVICES => self::notWorkedOut($row->tax),
            default => $this->suppliedOnline($entity, $book, $row, $place),
        };
    }

    /**
     * The rows and, for each of these taxes that is not among them, one of its own over these days.
     *
     * @param  array<array-key, TaxOnRecord>  $rows
     * @param  list<array{0: int, 1: string}>  $charged
     * @return array<array-key, TaxOnRecord>
     */
    private static function withTheOnesCharged(array $rows, array $charged, string $from, string $to): array
    {
        foreach ($charged as [$place, $tax]) {
            if (array_filter($rows, static fn (TaxOnRecord $row): bool => $row->place === $place && $row->tax === $tax) === []) {
                $row = new TaxOnRecord($place, $tax, $from, $to);
                $rows[$row->key()] = $row;
            }
        }

        return $rows;
    }

    /**
     * The taxes a period that begins after a day would be estimated for: the ones a duty on record or an
     * approved rule asks for, each once.
     *
     * @return list<TaxOnRecord> one for each tax and place, for the day after
     */
    public function estimatedAfter(LegalEntity $entity, Company|LegalEntity $book, string $day): array
    {
        $next = CarbonImmutable::parse($day)->addDay()->toDateString();
        $until = CarbonImmutable::parse($day)->addDays(self::LOOKED_BACK)->toDateString();
        $asked = array_map(
            static fn (TaxOnRecord $row): array => [$row->place, $row->tax],
            array_values(array_filter($this->records->of($entity, Book::of($book), $next, $until, $this->named($entity, $next, $until)), static fn (TaxOnRecord $row): bool => ! $row->isRecorded())),
        );
        $found = [];

        foreach ([...$asked, ...$this->charged($entity, $next, $until)] as [$place, $tax]) {
            $found[$place.'|'.$tax] ??= new TaxOnRecord($place, $tax, $next, $next);
        }

        return array_values($found);
    }

    public function left(LegalEntity $entity, Book|int $book, int $jurisdictionId, string $tax, string $from, string $to, User $reader): Metric
    {
        return $this->one($entity, $book, $jurisdictionId, $tax, $from, $to, $reader)['outstanding'];
    }

    public function inAll(LegalEntity $entity, Book|int $book, int $jurisdictionId, string $tax, string $from, string $to, User $reader): Metric
    {
        $row = $this->one($entity, $book, $jurisdictionId, $tax, $from, $to, $reader);
        $due = $row['due']->money();

        if ($due === null) {
            return $row['due'];
        }

        foreach (['charged' => 'plus', 'removed' => 'minus'] as $what => $how) {
            $amount = $row[$what]->money();

            if ($amount !== null && $amount->currency !== $due->currency) {
                return $row['outstanding'];
            }

            $due = $amount === null ? $due : $due->{$how}($amount);
        }

        return $row['due']->isEstimated() ? Metric::estimated($due, (string) $row['due']->basis, [], $row['due']->basisAr) : Metric::ok($due);
    }

    /** @return array<string, mixed> one tax with its figures, whether anything is on record of it or not */
    private function one(LegalEntity $entity, Book|int $book, int $jurisdictionId, string $tax, string $from, string $to, User $reader): array
    {
        $asked = Book::of($book);
        /** @var Company|LegalEntity $book */
        $book = $asked->isOwn() ? $entity : Company::query()->findOrFail($asked->companyId);
        $found = array_filter(
            $this->records->of($entity, $asked, $from, $to, $this->named($entity, $from, $to)),
            static fn (TaxOnRecord $row): bool => $row->isAbout($jurisdictionId, $tax, $from, $to),
        );

        return $this->told([array_values($found)[0] ?? new TaxOnRecord($jurisdictionId, $tax, $from, $to)], $entity, $book, $reader)[0];
    }

    /**
     * Whether something is known to be left of a tax. What is not known is not nothing, and is not this.
     *
     * @param  array<string, mixed>  $row  one of the balances above
     */
    public static function isOwed(array $row): bool
    {
        return $row['outstanding']->isAvailable() && $row['outstanding']->money()?->isPositive() === true;
    }

    /**
     * The rows with their figures, in the order of their periods.
     *
     * @param  list<TaxOnRecord>  $records
     * @return list<array<string, mixed>>
     */
    private function told(array $records, LegalEntity $entity, Company|LegalEntity $book, ?User $reader): array
    {
        $places = Jurisdiction::query()->whereKey(array_unique(array_map(static fn (TaxOnRecord $row): int => $row->place, $records)))->get()->keyBy('id');
        $currency = EntityBooks::currencyOf($book);
        $worked = array_map(function (TaxOnRecord $record) use ($entity, $book, $places, $reader, $currency): array {
            [$due, $basis] = $this->due($record, $entity, $book, $places[$record->place], $reader);
            // What the books show as paid of an entry is the tax itself, for whoever may read that.
            $paid = $due->reason === Unavailable::NOT_PERMITTED ? null : $record->entry?->paid();

            return [
                'record' => $record, 'basis' => $basis,
                'balance' => TaxBalance::of($due, $record->payments, $record->claims, $currency, $record->events, $paid),
            ];
        }, $records);

        $told = array_map(
            static fn (array $one, array $counted): array => self::withItsCharge(self::row($one['record'], $one['basis'], $one['balance'], $counted, $places[$one['record']->place])),
            $worked, TaxCountedOnce::of($worked),
        );

        usort($told, static fn (array $one, array $other): int => [$one['period']['to'], $one['place']['name'], $one['tax'], $one['period']['from']]
            <=> [$other['period']['to'], $other['place']['name'], $other['tax'], $other['period']['from']]);

        return $told;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function withItsCharge(array $row): array
    {
        return [...$row, 'charge' => self::chargeOf($row)];
    }

    /**
     * @param  array<string, Metric>  $balance
     * @param  array{counted: ?Metric, how: string, overlaps: bool}  $counted
     * @return array<string, mixed>
     */
    private static function row(TaxOnRecord $record, string $basis, array $balance, array $counted, Jurisdiction $place): array
    {
        $kind = $record->kind($balance);

        return [
            'place' => ['id' => (int) $place->id, 'name' => (string) $place->name, 'name_ar' => $place->name_ar],
            'tax' => $record->tax,
            'label' => TaxDomain::label($record->tax),
            'label_ar' => TaxDomain::labelAr($record->tax),
            'period' => ['from' => $record->from, 'to' => $record->to],
            'due_on' => $record->dueOn,
            // The day what is left of it has to be paid, which an assessment or a penalty can move.
            'owed_on' => self::owedOn($record, $balance),
            'charged_due_on' => self::chargedDueOn($record),
            // The filing duty the day comes from, whether it is settled that it applies, and whether it is
            // of an earlier period that nothing is recorded about, which is not one that was late.
            'duty' => $record->duty === null ? null : [...$record->duty, 'untold' => $record->duty['untold'] && $record->isSilent()],
            'basis' => $basis,
            'kind' => TaxRecordKind::named($kind),
            'in_books' => $record->tie === null ? null : [
                ...$record->tie->named(),
                'stands' => $record->entry?->stands,
                'said' => $record->entry?->said() === null ? null : ['en' => $record->entry->said()[0], 'ar' => $record->entry->said()[1]],
            ],
            'filing' => $record->filed === null ? null : self::described(
                $record->filed['filing'], FiledTax::dayOf($record->filed['submission'], $record->filed['filing']), $record->filed['submission']->submission_reference,
            ),
            'assessment' => $record->assessed === null ? null : [
                'id' => (int) $record->assessed->id,
                'happened_on' => $record->assessed->happened_on->toDateString(),
                'due_on' => $record->assessed->due_on?->toDateString(),
                'reference' => $record->assessed->reference,
            ],
            // That return was refused, and nothing has taken its place.
            'turned_down' => $record->turnedDown,
            'waiting' => count($record->waiting),
            // On an earlier day: some of what is told here was written down only after it.
            'known_later' => $record->knownLater,
            'left_open' => self::whyLeftOpen($record),
            ...$balance,
            'counted' => $counted['counted'],
            'counted_how' => $counted['how'],
            'overlaps' => $counted['overlaps'],
            'beyond_books' => self::beyondTheBooks($record, $counted['counted'], $balance['charged']->money()),
            'entry' => $record->tie === null || ! $record->tie->counts() ? null : (int) $record->tie->odoo_connection_id.':'.(int) $record->tie->move_odoo_id,
        ];
    }

    /**
     * What is due on a tax, and where that comes from.
     *
     * @return array{0: Metric, 1: string}
     */
    private function due(TaxOnRecord $row, LegalEntity $entity, Company|LegalEntity $book, Jurisdiction $place, ?User $reader): array
    {
        if ($row->leftOpen instanceof Metric) {
            return [$row->leftOpen, self::NOT_KNOWN];
        }

        $names = FiledTax::DUE[$row->tax] ?? [];
        [$stated, $basis] = match (true) {
            $row->assessed !== null => [Metric::ok($row->assessed->money()), self::ASSESSED],
            ($row->filed['due'] ?? null)?->isAvailable() === true => [$row->filed['due'], self::FILED],
            default => [null, $row->filed === null ? self::NOT_KNOWN : self::FILED],
        };

        // Work done for nobody is kept from it by a ceiling alone, and what the rules say costs more than what is on record.
        $shut = $reader !== null ? null : array_find(
            [...TaxDisclosure::RECORDED, ...$stated === null ? TaxDisclosure::MODELLED : []],
            static fn (string $one): bool => ! app(AuthorityCeiling::class)->allows($one),
        );

        if ($shut !== null) {
            return [TaxDisclosure::withheld($shut), $basis];
        }

        // A tax with no figure of its own here is read off an assessment, and costs what every recorded tax does.
        if ($reader !== null && ($names === []
            ? $stated !== null && ! TaxDisclosure::opens($reader, TaxDisclosure::RECORDED)
            : ! $this->figures->mayRead($reader, $names))) {
            return [$this->withheld($reader, $names), $basis];
        }

        if ($stated !== null) {
            return [$stated, $basis];
        }

        // No report shows what is due on services online, so nothing above has asked whether its reader may see it.
        $due = $row->tax === TaxType::DIGITAL_SERVICES && $reader !== null && ! ($may = TaxDisclosure::visibleTo($reader))->modelled
            ? $may->withheldFromTheEstimate()
            : $this->byTheRules($row, $entity, $book, $place);

        return [$due, $due->isAvailable() ? self::WORKED_OUT : self::NOT_KNOWN];
    }

    private function suppliedOnline(LegalEntity $entity, Company|LegalEntity $book, TaxOnRecord $row, Jurisdiction $place): Metric
    {
        $found = $this->online->of($entity, Book::of($book)->companyIds(), $row->from, $row->to, EntityBooks::currencyOf($book));

        // Sales nobody has placed yet may be this country's, so its own part is not the whole of it.
        if (! $found['base']->isAvailable()) {
            return $found['base'];
        }

        foreach ($found['places'] as $one) {
            if ((int) $one['jurisdiction']['id'] === (int) $place->id) {
                return $one['estimated'];
            }
        }

        return Metric::unavailable(
            Unavailable::NOTHING_TO_COMPARE, 'Nothing was supplied online there in this period.', [], 'لم تُقدَّم خدمات عبر الإنترنت هناك في هذه الفترة.',
        );
    }

    /** @param list<string> $names */
    private function withheld(User $reader, array $names): Metric
    {
        foreach ($this->figures->reportsBehind($names) as $report) {
            if (($missing = ReportCatalogue::get($report)->whatIsMissing($reader)) !== null) {
                return TaxDisclosure::withheld($missing, $reader);
            }
        }

        return TaxDisclosure::visibleTo($reader)->withheldFromTheRecord();
    }

    /**
     * The day what is left has to be paid: the assessment's where there is one, else the duty's. Where
     * the tax itself is paid and only what was charged on it is left, the day that was charged for.
     *
     * @param  array<string, Metric>  $balance
     */
    private static function owedOn(TaxOnRecord $record, array $balance): ?string
    {
        $own = $record->assessed?->due_on?->toDateString() ?? $record->dueOn;
        [$left, $charged] = [$balance['outstanding']->money(), $balance['charged']->money()];

        if ($left === null || $charged === null || $left->currency !== $charged->currency || $left->compareTo($charged) > 0) {
            return $own;
        }

        return self::chargedDueOn($record) ?? $own;
    }

    /** The first day something that was charged on it has to be paid. */
    private static function chargedDueOn(TaxOnRecord $record): ?string
    {
        $days = array_filter(array_map(
            static fn (LegalTaxLiabilityEvent $event): ?string => $event->kind === LegalTaxLiabilityEvent::PENALTY ? $event->due_on?->toDateString() : null, $record->events,
        ));

        return $days === [] ? null : min($days);
    }

    /**
     * What a return or an assessment comes to beyond the open entry the tax was tied to, or null.
     *
     * An entry the books hold open is counted among what is owed to suppliers, so only the rest is left
     * to count. An estimate adds nothing to an entry but what was charged on it: what somebody posted
     * says more than a rule does, and a penalty is on record by itself.
     */
    private static function beyondTheBooks(TaxOnRecord $record, ?Metric $counted, ?Money $charged): ?Metric
    {
        $carried = $record->entry?->stands === TaxEntryToday::OPEN ? $record->entry->open : null;
        $owed = $counted?->money();
        $isStated = $record->filed !== null || $record->assessed !== null;

        if ($carried === null || $owed === null || $owed->currency !== $carried->currency || (! $isStated && $charged?->currency !== $owed->currency)) {
            return null;
        }

        $beyond = $owed->minus($carried);

        if (! $isStated && $charged !== null && $beyond->compareTo($charged) > 0) {
            $beyond = $charged;
        }

        return match (true) {
            ! $beyond->isPositive() => null,
            $isStated && $counted->isEstimated() => Metric::estimated(
                $beyond, 'What is owed beyond the entry the books hold open.', [], 'ما يزيد من المستحق على القيد المفتوح في الدفاتر.',
            ),
            default => Metric::ok($beyond),
        };
    }

    private static function whyLeftOpen(TaxOnRecord $record): ?string
    {
        return match (true) {
            ! $record->leftOpen instanceof Metric => null,
            $record->stopped !== null => self::ESTIMATE_STOPPED,
            $record->leftOpen->reason === Unavailable::NOBODY_RECORDED_IT => self::PAYMENT_NOT_RECORDED,
            default => self::NOT_BEGUN,
        };
    }

    private static function stopped(TaxOnRecord $record): ?Metric
    {
        return $record->stopped === null ? null : Metric::missing(Unavailable::NOTHING_TO_COMPARE, $record->stopped[0], $record->stopped[1]);
    }

    private static function nobodySaid(): Metric
    {
        return Metric::unavailable(
            Unavailable::NOBODY_RECORDED_IT, 'It has fallen due and nobody recorded whether it was paid, so what is left of it is not known.', [],
            'حلّ موعدها ولم يسجّل أحد ما إذا كانت قد سُدِّدت، فلا يُعرف ما بقي منها.',
        );
    }

    private static function noDayAndNobodySaid(): Metric
    {
        return Metric::unavailable(
            Unavailable::NOBODY_RECORDED_IT, 'Its period ended more than a year ago, and nobody recorded when it fell due or whether it was paid.', [],
            'انتهت فترتها منذ أكثر من سنة، ولم يسجّل أحد متى حلّ موعدها ولا ما إذا كانت قد سُدِّدت.',
        );
    }

    private static function notBegun(): Metric
    {
        return Metric::unavailable(
            Unavailable::NOTHING_TO_COMPARE, 'Its period has not begun, so nothing in the books is taxed in it yet.', [],
            'لم تبدأ فترتها بعد، فلا شيء في الدفاتر خاضع لها حتى الآن.',
        );
    }

    private static function notWorkedOut(string $tax): Metric
    {
        $why = TaxType::whyNotEstimable($tax);

        return Metric::unavailable(
            Unavailable::BASE_NOT_MIRRORED,
            $why['reason'] ?? 'What is due on this tax is not worked out here.', [],
            $why['reason_ar'] ?? 'لا يُحتسب هنا المستحق من هذه الضريبة.',
        );
    }

    /**
     * What the rules of a place call its tax on value added in these days, asked once of each.
     *
     * @return Closure(int): string
     */
    private function named(LegalEntity $entity, string $from, string $to): Closure
    {
        $said = [];

        return function (int $place) use ($entity, $from, $to, &$said): string {
            $where = $place === (int) $entity->jurisdiction_id ? null : Jurisdiction::query()->find($place);
            $isAbroad = $where !== null && strtoupper((string) $where->country_code) !== RegisteredPlaces::homeOf($entity);

            return $said[$isAbroad ? $place : 0] ??= RatesInForce::onValueAdded(
                $this->rules, $isAbroad ? (new RegisteredPlace($where, TaxType::VAT, $from, $to))->seen($entity) : $entity, $from, $to,
            )[0];
        };
    }

    /**
     * Where an approved rule charges the entity which tax in these days.
     *
     * @return list<array{0: int, 1: string}>
     */
    private function charged(LegalEntity $entity, string $from, string $to): array
    {
        return [...$this->chargedOnTrade($entity, $from, $to), ...self::chargedOnProfit($entity, $to)];
    }

    /** @return list<array{0: int, 1: string}> */
    private static function chargedOnProfit(LegalEntity $entity, string $on): array
    {
        return $entity->jurisdiction instanceof Jurisdiction
            ? array_map(static fn (int $place): array => [$place, TaxType::CORPORATE_INCOME], ProfitTaxPlaces::of($entity, $on)->ids())
            : [];
    }

    /** @return list<array{0: int, 1: string}> on what is sold, bought and paid */
    private function chargedOnTrade(LegalEntity $entity, string $from, string $to): array
    {
        $home = $entity->jurisdiction;

        if (! $home instanceof Jurisdiction) {
            return [];
        }

        // Both are the entity's own country's, and each is owed where a rule of these days states a rate.
        $charged = array_map(static fn (string $tax): array => [(int) $home->id, $tax], array_values(array_filter(
            [$this->named($entity, $from, $to)((int) $home->id), TaxType::WITHHOLDING],
            fn (string $tax): bool => RatesInForce::over($this->rules, $entity, $tax, $from, $to)->listed() !== [],
        )));

        foreach ((new SalesTaxByPlace($this->rules))->placesCharging($home, $from, $to) as $place) {
            $charged[] = [(int) $place->id, TaxType::SALES];
        }

        return [...$charged, ...$this->chargedAbroad($entity, $from, $to)];
    }

    /**
     * The same for the places abroad where the entity is registered, each by its own rules.
     *
     * @return list<array{0: int, 1: string}>
     */
    private function chargedAbroad(LegalEntity $entity, string $from, string $to): array
    {
        $charged = [];

        foreach ([TaxType::VAT, TaxType::WITHHOLDING, TaxType::SALES] as $tax) {
            foreach (RegisteredPlaces::abroad($entity, $tax, $from, $to) as $place) {
                [$called, $rates] = match ($tax) {
                    TaxType::VAT => RatesInForce::onValueAdded($this->rules, $place->seen($entity), $from, $to),
                    // Charged by a place itself, and not by what it is a part of.
                    TaxType::SALES => [$tax, RatesInForce::in($this->rules, $place->id(), $tax, $from, $to)],
                    default => [$tax, RatesInForce::over($this->rules, $place->seen($entity), $tax, $from, $to)],
                };

                if ($rates->listed() !== []) {
                    $charged[] = [$place->id(), $called];
                }
            }
        }

        return $charged;
    }

    /** @return array<string, mixed> */
    private static function described(LegalFiling $filing, string $submittedOn, ?string $reference): array
    {
        $said = LegalFiling::describe((string) $filing->status);

        return [
            'id' => (int) $filing->id,
            'status' => (string) $filing->status,
            'label' => $said['en'],
            'label_ar' => $said['ar'],
            'submitted_on' => $submittedOn,
            'reference' => $reference,
        ];
    }
}
