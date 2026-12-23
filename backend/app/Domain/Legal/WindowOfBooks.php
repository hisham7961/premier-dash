<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\KnownAmount;
use App\Domain\Support\PeriodName;
use App\Domain\Support\ReadOnce;
use App\Models\Invoice;
use App\Models\LegalAccountingImport;
use App\Models\LegalEntity;
use App\Models\OdooCapability;
use App\Models\SyncCheckpoint;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * What the books of an entity on Odoo do not hold of some days.
 *
 * The one place that is asked, for a limit, a duty, a look back, the forecast of a limit and the working of
 * a tax. It gives every reason and not only the first. Whether the books were read at all, and how far
 * back, is asked of {@see EntityBooks::whyNotReadBackTo()}, and leaves no figure; everything here leaves
 * one that is this much or more.
 *
 * What it reads is read once for all the days and figures asked about.
 */
final class WindowOfBooks
{
    /** The documents were read and their lines never. */
    public const LINES_NEVER_READ = 'the_lines_of_these_documents_were_never_read';

    /** Documents with an amount and no line. */
    public const WITHOUT_LINES = 'some_documents_have_no_lines_here';

    /** One of those is a credit note, which takes something away. */
    public const CREDIT_WITHOUT_LINES = 'a_credit_note_has_no_lines_here';

    public const BEGIN_LATER = 'the_books_begin_after_the_company';

    /** The same, where nobody recorded when the company was formed. */
    public const BEGIN_AND_NO_FORMATION = 'the_books_begin_and_no_formation_date_is_recorded';

    /** They were read, and nothing was ever posted in them. */
    public const NOTHING_POSTED = 'nothing_was_ever_posted_in_the_books';

    public const NOT_CONFIRMED = 'a_company_proposed_for_it_is_not_confirmed';

    public const READ_UP_TO = 'the_books_were_not_read_to_the_end_of_it';

    /** @var list<string> */
    public const CODES = [
        self::LINES_NEVER_READ, self::WITHOUT_LINES, self::CREDIT_WITHOUT_LINES, self::BEGIN_LATER,
        self::BEGIN_AND_NO_FORMATION, self::NOTHING_POSTED, self::NOT_CONFIRMED, self::READ_UP_TO,
    ];

    /** A person can say that nothing was sold in those days. */
    public const SETTLED_BY_A_WORD = [self::BEGIN_LATER, self::BEGIN_AND_NO_FORMATION, self::NOTHING_POSTED];

    private const ALWAYS = '0001-01-01';

    private const FOREVER = '9999-12-31';

    /** What is read in steps for each kind of record, the record itself first, with the model Odoo keeps the rest under. */
    private const STEPS = [
        EntityBooks::DOCUMENTS => ['invoices' => null],
        EntityBooks::PAYMENTS => ['payments' => null],
        EntityBooks::LEDGER => ['ledger_lines' => null],
        EntityBooks::PURCHASE_ORDERS => ['purchase_orders' => null, 'purchase_order_lines' => 'purchase.order.line'],
        EntityBooks::SUBSCRIPTIONS => ['sales_orders' => null, 'subscription_plans' => 'sale.subscription.plan'],
    ];

    private const LINES = ['invoice_items' => 'account.move.line'];

    private const TAX_LINES = ['invoice_taxes' => 'account.move.line'];

    private const CREDIT_NOTES = ['out_refund', 'in_refund'];

    /** @var array<int, int>|null the account of each company */
    private ?array $accounts = null;

    private ?int $proposed = null;

    /** @var Collection<int, SyncCheckpoint>|null */
    private ?Collection $readings = null;

    /** @var array<string, string|null> the first day of each kind of record */
    private array $firstDays = [];

    /** @var list<array{0: string, 1: string}>|null the days a person spoke for */
    private ?array $words = null;

    /** @var array{0: string, 1: Collection<int, stdClass>}|null the first day asked about, and the documents without lines since */
    private ?array $without = null;

    /** @param  list<int>  $companies */
    private function __construct(
        private readonly LegalEntity $entity,
        private readonly array $companies,
        private readonly bool $areAll,
    ) {}

    /** @param  list<int>|null  $companies  only the books of these companies of it, and not of the entity as a whole */
    public static function of(LegalEntity $entity, ?array $companies = null): self
    {
        $areAll = $companies === null;
        $companies ??= EntityBooks::verifiedCompanies($entity);

        return ReadOnce::of(
            'what the books of '.$entity->id.' lack in '.($areAll ? 'all' : implode(',', $companies)),
            static fn (): self => new self($entity, $companies, $areAll),
        );
    }

    /**
     * What these days lack for one of the figures of a rule.
     *
     * @param  bool  $isAPart  whether it is kept to one part of the trade, which only the lines tell apart
     * @return list<BooksLack>
     */
    public function ofFigure(string $figure, string $from, string $to, bool $isAPart = false): array
    {
        $declared = DerivedFigure::catalogue()[$figure] ?? null;
        $what = DealingFigure::madeOf($figure);

        return $this->lacking(
            $from, $to, $what,
            linesOf: match (true) {
                $what !== EntityBooks::DOCUMENTS => [],
                // How much tax was charged is asked of the tax lines, which have a check of their own.
                $declared !== null => $declared['from_tax_rows'] ? [] : ($declared['customer'] ? Invoice::CUSTOMER_TYPES : Invoice::SUPPLIER_TYPES),
                DealingFigure::isALimit($figure) => $isAPart ? Invoice::CUSTOMER_TYPES : [],
                $isAPart || DealingFigure::isOfTrade($figure) => Invoice::SUPPLIER_TYPES,
                default => [],
            },
            ofTaxes: (bool) ($declared['from_tax_rows'] ?? false),
            isOfADay: DealingFigure::isOfADay($figure),
        );
    }

    /**
     * What these days lack, whatever is asked about them.
     *
     * @param  string  $what  what the figure is made of: {@see EntityBooks::DOCUMENTS} or another of the five there
     * @param  list<string>  $linesOf  the kinds of document whose lines are added up
     * @param  bool  $ofTaxes  whether tax lines are
     * @param  bool  $isOfADay  whether it says how things stand on a day, and not what happened over some
     * @return list<BooksLack> in the order in which somebody would look at them
     */
    public function lacking(string $from, string $to, string $what = EntityBooks::DOCUMENTS, array $linesOf = [], bool $ofTaxes = false, bool $isOfADay = false): array
    {
        if ($this->companies === []) {
            return [];
        }

        $formed = $this->entity->formation_date?->toDateString();
        $from = max($from, (string) $formed);

        if ($from > $to) {
            return [];
        }

        $further = [...($linesOf === [] ? [] : self::LINES), ...($ofTaxes ? self::TAX_LINES : [])];
        $steps = self::STEPS[$what] + $further;
        $lacks = array_filter([
            $this->neverRead($steps),
            $this->notConfirmed(),
            $this->readUpTo(array_keys($steps)),
        ]);

        return array_values(array_filter(
            [...$lacks, ...($linesOf === [] ? [] : $this->withoutLines($from, $linesOf)), ...($isOfADay ? [] : $this->beforeTheyBegin($from, $to, $what, $formed))],
            static fn (BooksLack $one): bool => $one->from <= $to && $one->to >= $from,
        ));
    }

    /**
     * Why nothing is worked out over these days, for whoever cannot use an amount that may be short: they
     * were never read, not read back so far, or lack something. Null where they are whole.
     *
     * @param  list<string>  $linesOf  as {@see self::lacking()} takes them
     */
    public function whyNotWhole(string $from, string $to, string $what = EntityBooks::DOCUMENTS, array $linesOf = [], bool $ofTaxes = false): ?Metric
    {
        return $this->companies === [] ? null
            : EntityBooks::whyNotReadBackTo($this->companies, $from, $what) ?? self::why($this->lacking($from, $to, $what, $linesOf, $ofTaxes));
    }

    /**
     * An amount with what its days lack beside it.
     *
     * @param  list<BooksLack>  $lacks
     */
    public static function told(KnownAmount $known, array $lacks): KnownAmount
    {
        if ($lacks === [] || ! $known->isKnown()) {
            return $known;
        }

        $unknown = array_find($lacks, static fn (BooksLack $one): bool => $one->isUnknown);

        return $unknown === null
            ? KnownAmount::orMore($known->amount, $lacks[0]->code)
            : KnownAmount::unknown(self::why([$unknown]), $unknown->code);
    }

    /**
     * The same as the answer to a figure that is not given where it may be short, or null where nothing is.
     *
     * @param  list<BooksLack>  $lacks
     */
    public static function why(array $lacks): ?Metric
    {
        if ($lacks === []) {
            return null;
        }

        $said = self::said($lacks);

        return Metric::unavailable(
            match ($lacks[0]->code) {
                self::LINES_NEVER_READ, self::READ_UP_TO => Unavailable::NEVER_SYNCED,
                self::BEGIN_LATER, self::BEGIN_AND_NO_FORMATION, self::NOTHING_POSTED => Unavailable::BEFORE_COVERAGE,
                default => Unavailable::DATA_NOT_AVAILABLE,
            },
            implode(' ', array_column($said, 'en')), [], implode(' ', array_column($said, 'ar')),
        );
    }

    /**
     * Each reason once, in words, with the day or the number it names.
     *
     * @param  list<BooksLack>  $lacks
     * @return list<array{code: string, day: string|null, count: int|null, en: string, ar: string}>
     */
    public static function said(array $lacks): array
    {
        return array_map(static fn (array $one): array => $one + self::sentence($one), self::kept($lacks));
    }

    /**
     * Each reason once, without the words, for what is kept.
     *
     * @param  list<BooksLack>  $lacks
     * @return list<array{code: string, day: string|null, count: int|null}>
     */
    public static function kept(array $lacks): array
    {
        $kept = [];

        foreach ($lacks as $one) {
            $kept[$one->code] ??= [...$one->kept(), 'count' => null];

            if ($one->count !== null) {
                $kept[$one->code]['count'] += $one->count;
            }
        }

        return array_values($kept);
    }

    /**
     * @param  array{code: string, day?: string|null, count?: int|null}  $one
     * @return array{en: string, ar: string}
     */
    public static function sentence(array $one): array
    {
        $in = static fn (string $locale): string => (string) __('legal_books.lack.'.$one['code'], [
            'day' => ($one['day'] ?? null) === null ? '' : PeriodName::day((string) $one['day'], $locale),
            'count' => (string) ($one['count'] ?? ''),
        ], $locale);

        return ['en' => $in('en'), 'ar' => $in('ar')];
    }

    /** The first day something was posted, or null where nothing ever was. */
    public function beginOn(string $what = EntityBooks::DOCUMENTS): ?string
    {
        $isLedger = $what === EntityBooks::LEDGER;
        $kept = $isLedger ? 'ledger' : 'documents';

        if (! array_key_exists($kept, $this->firstDays)) {
            // The day on the document itself, which is the one every figure here is counted by.
            $first = $isLedger
                ? DB::table('accounting_entry_lines')->whereIn('company_id', $this->companies)->whereNull('removed_at')->where('move_state', 'posted')->min('date')
                : DB::table('invoices')->whereIn('company_id', $this->companies)->whereNull('removed_at')->where('state', 'posted')->whereNotNull('invoice_date')->min('invoice_date');
            $this->firstDays[$kept] = $first === null ? null : substr((string) $first, 0, 10);
        }

        return $this->firstDays[$kept];
    }

    /**
     * The days on which there was a company, or may have been, and no books yet.
     *
     * A person's word that nothing was sold settles them month by month. In the month the books begin in
     * it speaks of the days before the first document.
     *
     * @return list<BooksLack>
     */
    private function beforeTheyBegin(string $from, string $to, string $what, ?string $formed): array
    {
        $first = $this->beginOn($what);
        // Of a month that is still running nobody can say yet that nothing was sold in it.
        $until = min($to, CarbonImmutable::parse($first ?? BusinessTime::today()->startOfMonth()->toDateString())->subDay()->toDateString());

        if ($from > $until) {
            return [];
        }

        $this->words ??= LegalAccountingImport::query()->where('legal_entity_id', $this->entity->id)->counts()
            ->where('kind', LegalAccountingImport::NOTHING_BOOKED)->get(['covers_from', 'covers_to'])
            ->map(static fn (LegalAccountingImport $word): array => [$word->covers_from->toDateString(), $word->covers_to->toDateString()])->all();
        $code = match (true) {
            $first === null => self::NOTHING_POSTED,
            $formed === null => self::BEGIN_AND_NO_FORMATION,
            default => self::BEGIN_LATER,
        };
        $lacks = [];

        for ($month = CarbonImmutable::parse($from)->startOfMonth(); $month->toDateString() <= $until; $month = $month->addMonthNoOverflow()) {
            [$opens, $closes] = [$month->toDateString(), $month->endOfMonth()->toDateString()];

            if (! array_any($this->words, static fn (array $word): bool => $word[0] <= $opens && $word[1] >= $closes)) {
                $lacks[] = new BooksLack($code, max($from, $opens), min($until, $closes), day: $first);
            }
        }

        return $lacks;
    }

    /** Companies somebody proposed as this entity's. How many, and never which: not everybody may see them. */
    private function notConfirmed(): ?BooksLack
    {
        $proposed = $this->proposed ??= $this->areAll ? EntityBooks::proposedCompanyCount($this->entity) : 0;

        return $proposed === 0 ? null : new BooksLack(self::NOT_CONFIRMED, self::ALWAYS, self::FOREVER, count: $proposed);
    }

    /**
     * A later step that never ran, in books whose first one did.
     *
     * No row is written for a step before it begins, so what says it is that the first one has a success and
     * this one none. A model the account does not have is never read, and nothing is missing without it.
     *
     * @param  array<string, string|null>  $steps
     */
    private function neverRead(array $steps): ?BooksLack
    {
        $first = array_key_first($steps);

        foreach ($this->accounts() as $company => $account) {
            if ($this->lastRead($company, $account, $first) === null) {
                continue;
            }

            foreach (array_slice($steps, 1) as $step => $model) {
                if ($this->lastRead($company, $account, $step) === null && ! OdooCapability::query()
                    ->where('odoo_connection_id', $account)->where('model', $model)->where('available', false)->exists()) {
                    return new BooksLack(self::LINES_NEVER_READ, self::ALWAYS, self::FOREVER);
                }
            }
        }

        return null;
    }

    /**
     * The days after the oldest of the last readings, where one is overdue by the interval it is read at.
     *
     * Where nothing says when the books were read nobody can say how old they are, and the records that are
     * there are taken as they were found.
     *
     * @param  list<string>  $steps
     */
    private function readUpTo(array $steps): ?BooksLack
    {
        $oldest = null;

        foreach ($this->accounts() as $company => $account) {
            foreach ($steps as $step) {
                $last = $this->lastRead($company, $account, $step);

                if ($last !== null && $last->isStale() && ($oldest === null || $last->last_success_at->lessThan($oldest))) {
                    $oldest = $last->last_success_at;
                }
            }
        }

        if ($oldest === null) {
            return null;
        }

        $day = CarbonImmutable::parse($oldest)->setTimezone(BusinessTime::zone());
        $today = BusinessTime::today()->toDateString();

        // Nothing is missing of a day that has not come.
        return $day->toDateString() >= $today ? null
            : new BooksLack(self::READ_UP_TO, $day->addDay()->toDateString(), $today, day: $day->toDateString());
    }

    private function lastRead(int $company, int $account, string $step): ?SyncCheckpoint
    {
        $this->readings ??= SyncCheckpoint::query()->with('connection')
            ->whereIn('odoo_connection_id', array_values(array_unique($this->accounts())))
            ->whereIn('step_key', array_unique(array_merge(array_keys(self::LINES), array_keys(self::TAX_LINES), ...array_map(array_keys(...), array_values(self::STEPS)))))
            ->whereNotNull('last_success_at')->get();

        return $this->readings
            // A checkpoint with no company speaks for every company on its account.
            ->filter(static fn (SyncCheckpoint $one): bool => (int) $one->odoo_connection_id === $account && $one->step_key === $step
                && ($one->company_id === null || (int) $one->company_id === $company))
            ->sortByDesc('last_success_at')->first();
    }

    /** @return array<int, int> */
    private function accounts(): array
    {
        return $this->accounts ??= DB::table('companies')->whereIn('id', $this->companies)->whereNotNull('odoo_connection_id')
            ->orderBy('id')->pluck('odoo_connection_id', 'id')->map(intval(...))->all();
    }

    /**
     * @param  list<string>  $types
     * @return list<BooksLack> one for each day that has such documents
     */
    private function withoutLines(string $from, array $types): array
    {
        if ($this->without === null || $from < $this->without[0]) {
            $this->without = [$from, DB::table('invoices as document')
                ->whereIn('document.company_id', $this->companies)
                ->whereNull('document.removed_at')->where('document.state', 'posted')
                ->where('document.invoice_date', '>=', $from)
                ->where('document.amount_untaxed', '!=', 0)
                ->whereNotExists(static fn (Builder $lines) => $lines->from('invoice_items as line')
                    ->whereColumn('line.invoice_id', 'document.id')->whereNull('line.removed_at'))
                ->groupBy('document.invoice_date', 'document.move_type')->orderBy('document.invoice_date')
                ->selectRaw('document.invoice_date as day, document.move_type as type, count(*) as documents')->get()];
        }

        return $this->without[1]
            ->filter(static fn (stdClass $one): bool => in_array($one->type, $types, true))
            ->map(static function (stdClass $one): BooksLack {
                $day = substr((string) $one->day, 0, 10);
                $takesAway = in_array($one->type, self::CREDIT_NOTES, true);

                return new BooksLack($takesAway ? self::CREDIT_WITHOUT_LINES : self::WITHOUT_LINES, $day, $day, $takesAway, count: (int) $one->documents);
            })->values()->all();
    }
}
