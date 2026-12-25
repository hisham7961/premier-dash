<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\ExchangeRates;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use App\Models\RelatedParty;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * The figures of {@see DealingFigure}, out of what {@see DealingsInTheBooks} answers.
 *
 * Whose books they are, whether they may be added and how far back they were read is settled before
 * this is asked: `DerivedFigures` does that for a rule and `DealingsShown` for a page, both through
 * `EntityBooks`.
 *
 * Sales are read once for the same books and days, however many of the figures are asked for: a rule
 * about each of fifty states asks about one reading of them.
 */
final class Dealings
{
    public const NOT_OPEN = 'the_reader_may_not_see_this_part_of_the_books';

    public const NO_COUNTRY_ON_SOME = 'some_customers_have_no_country_on_record';

    public const NO_STATE_ON_SOME = 'some_customers_have_no_state_on_record';

    public const NO_CHARACTER_ON_SOME = 'odoo_does_not_say_of_some_customers_whether_they_are_businesses';

    public const NO_SUCH_STATE = 'the_state_is_not_on_the_register_of_places';

    public const ONLY_WHAT_WAS_RECORDED = 'only_payments_recorded_in_odoo_are_counted';

    public const NONE_IS_SORTED = 'odoo_does_not_say_which_payments_are_transfers';

    public const NOBODY_NAMED = 'no_other_entity_is_named_among_the_related_parties';

    public const ONLY_THOSE_NAMED = 'only_entities_named_among_the_related_parties_are_counted';

    /** @var array<string, list<array<string, mixed>>|Metric> */
    private array $sales = [];

    /** @param  User|null  $reader  who is to be shown the figure, or null where a rule asks */
    public function __construct(private readonly DealingsInTheBooks $books, private readonly ?User $reader = null, private readonly bool $isShown = false) {}

    /** What each part of the books costs to be shown. */
    public static function permissionFor(string $reads, ?string $side = null): string
    {
        return match (true) {
            $reads !== DealingFigure::FROM_PAYMENTS => Permissions::FINANCE_VIEW,
            $side === 'paid' => Permissions::FINANCE_VIEW_PAYABLES,
            default => Permissions::FINANCE_VIEW_RECEIVABLES,
        };
    }

    /**
     * @param  list<int>  $companies  the entity's verified companies, in one Odoo account
     * @param  string|null  $country  the one a rule names, where the figure is of one country
     * @param  string|null  $state  the code of the one a rule names, where the figure is of one state
     * @param  ExchangeRates|null  $at  the rates each amount is brought in at, where a rule asks for others than those of the books
     */
    public function figure(string $figure, LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?string $country = null, ?string $state = null, ?ExchangeRates $at = null): KnownAmount
    {
        $asked = DealingFigure::catalogue()[$figure];

        if (($this->isShown || $this->reader !== null) && ! app(AuthorityCeiling::class)->opens($this->reader, self::permissionFor($asked['reads'], $asked['side']))) {
            return KnownAmount::unknown(Metric::unavailable(Unavailable::NOT_PERMITTED), self::NOT_OPEN);
        }

        if ($asked['reads'] === DealingFigure::FROM_SALES) {
            return self::outOfSales(
                $this->sales($companies, $from, $to, $currency, $asked['where'] === 'state', at: $at), self::isMeant($asked, $entity, $country, $state), $currency, $asked['takes'] === 'number',
            );
        }

        $isThere = match ($asked['where']) {
            'country' => static fn (?string $where): bool => $where !== null && $where === strtoupper((string) $country),
            'abroad' => self::isAbroadOf($entity),
            default => static fn (?string $where): bool => true,
        };

        return $asked['reads'] === DealingFigure::FROM_PAYMENTS
            ? self::outOfPayments($this->books->payments($companies, $from, $to, $currency, $at), $asked, $isThere, $currency)
            : $this->withOwn($asked, $entity, $companies, $from, $to, $currency, $at);
    }

    /**
     * A figure of sales month by month, or why there is none. A month in which some of the sales may or
     * may not have been there has none, because nothing can be drawn through a figure that is a guess.
     *
     * @param  list<int>  $companies
     * @return array<string, KnownAmount>|Metric by month, for the months with a sale in them
     */
    public function byMonth(string $figure, LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?string $country = null, ?string $state = null, ?ExchangeRates $at = null): array|Metric
    {
        return $this->apart(DealingsInTheBooks::EVERY_MONTH, $figure, $entity, $companies, $from, $to, $currency, $country, $state, $at);
    }

    /**
     * The same day by day, for whoever has to find the day a limit was passed.
     *
     * @param  list<int>  $companies
     * @return array<string, KnownAmount>|Metric by day, for the days with a sale in them
     */
    public function byDay(string $figure, LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?string $country = null, ?string $state = null, ?ExchangeRates $at = null): array|Metric
    {
        return $this->apart(DealingsInTheBooks::EVERY_DAY, $figure, $entity, $companies, $from, $to, $currency, $country, $state, $at);
    }

    /**
     * What was sold into each country and state, by the address of the customer.
     *
     * @param  list<int>  $companies
     * @return list<array{country: string|null, state: string|null, invoices: int, ...}>|Metric
     */
    public function places(array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency): array|Metric
    {
        return $this->sales($companies, $from, $to, $currency, byState: true);
    }

    /**
     * @param  list<int>  $companies
     * @return array<string, KnownAmount>|Metric
     */
    private function apart(string $every, string $figure, LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?string $country, ?string $state, ?ExchangeRates $at): array|Metric
    {
        $asked = DealingFigure::catalogue()[$figure];
        $rows = $this->sales($companies, $from, $to, $currency, $asked['where'] === 'state', $every, $at);

        if ($rows instanceof Metric) {
            return $rows;
        }

        $isMeant = self::isMeant($asked, $entity, $country, $state);
        $apart = [];

        foreach ($rows as $row) {
            $apart[$row['on']][] = $row;
        }

        return array_map(static fn (array $of): KnownAmount => self::outOfSales($of, $isMeant, $currency, $asked['takes'] === 'number'), $apart);
    }

    /**
     * What is too much for one answer, as every day of some years can be, is asked for in halves.
     *
     * @param  list<int>  $companies
     * @return list<array<string, mixed>>|Metric
     */
    private function sales(array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, bool $byState, ?string $every = null, ?ExchangeRates $at = null): array|Metric
    {
        $by = $byState ? DealingsInTheBooks::BY_STATE : DealingsInTheBooks::BY_CUSTOMER;

        // Kept for the rates of the books only: those of an authority are of the place whose rule asks.
        if ($at !== null) {
            return $this->books->sales($companies, $from, $to, $currency, $this->reader, $by, $every, $at);
        }

        $rows = $this->sales[implode('|', [$by, $every, $from->toDateString(), $to->toDateString(), $currency, ...$companies])]
            ??= $this->books->sales($companies, $from, $to, $currency, $this->reader, $by, $every);

        if ($every === null || ! $rows instanceof Metric || $rows->reason !== Unavailable::RESULT_TOO_LARGE || ! $from->lessThan($to)) {
            return $rows;
        }

        $middle = $from->addDays(intdiv((int) $from->diffInDays($to), 2));
        $first = $this->sales($companies, $from, $middle, $currency, $byState, $every);
        $then = $first instanceof Metric ? $first : $this->sales($companies, $middle->addDay(), $to, $currency, $byState, $every);

        return $first instanceof Metric || $then instanceof Metric ? $then : [...$first, ...$then];
    }

    /**
     * Whether a row of sales is part of a figure: yes, no, or why nobody can say.
     *
     * @param  array{where: string, who: string|null, ...}  $asked
     * @return Closure(array<string, mixed>): (bool|string)
     */
    public static function isMeant(array $asked, LegalEntity $entity, ?string $country = null, ?string $state = null): Closure
    {
        $home = strtoupper(trim((string) $entity->country_code));
        $country = strtoupper((string) $country);
        $place = $asked['where'] === 'state' ? StateInTheBooks::of((string) $state) : null;

        $where = static fn (array $row): bool|string => match (true) {
            $asked['where'] === 'any' => true,
            $row['country'] === null => self::NO_COUNTRY_ON_SOME,
            $asked['where'] === 'abroad' => $row['country'] !== $home,
            $asked['where'] === 'country' => $row['country'] === $country,
            $place === null => self::NO_SUCH_STATE,
            $row['country'] !== $place->country => false,
            $row['state'] === null => self::NO_STATE_ON_SOME,
            default => $place->is($row['state']),
        };

        $who = static fn (array $row): bool|string => match (true) {
            $asked['who'] === null => true,
            $row['customer'] === DealingFigure::NOT_KNOWN => self::NO_CHARACTER_ON_SOME,
            default => $row['customer'] === $asked['who'],
        };

        return static function (array $row) use ($where, $who): bool|string {
            [$there, $them] = [$where($row), $who($row)];

            return $there === false || $them === false ? false : ($there === true ? $them : $there);
        };
    }

    /**
     * Whether a country is not the entity's own. One nobody recorded is neither.
     *
     * @return callable(string|null): bool
     */
    public static function isAbroadOf(LegalEntity $entity): callable
    {
        $home = strtoupper(trim((string) $entity->country_code));

        return static fn (?string $where): bool => $where !== null && $where !== $home;
    }

    /**
     * The sales asked about, or how many there were. Any of those nobody can place may belong to them as
     * well, so they set how far off the figure can be, both ways.
     *
     * A sale is an invoice, and a credit note takes back money and not the sale. So a number of sales is
     * the number of invoices, whatever was credited afterwards.
     *
     * @param  list<array{invoices: int, invoiced: Metric, credited: Metric, ...}>|Metric  $rows  what {@see DealingsInTheBooks::sales()} answered
     * @param  Closure(array<string, mixed>): (bool|string)  $isMeant  as {@see self::isMeant()} makes it
     */
    public static function outOfSales(array|Metric $rows, Closure $isMeant, string $currency, bool $counted = false): KnownAmount
    {
        if ($rows instanceof Metric) {
            return KnownAmount::unknown($rows, 'the_figures_could_not_be_stated_in_one_currency');
        }

        [$there, $unplaced, $because] = [[], [], []];

        foreach ($rows as $row) {
            $is = $isMeant($row);

            if ($is === true) {
                $there[] = $row;
            } elseif (is_string($is)) {
                $unplaced[] = $row;
                $because[$is] = true;
            }
        }

        // One reason is told at a time, and the widest comes first: a customer with no country has no state either.
        $why = array_values(array_filter([self::NO_COUNTRY_ON_SOME, self::NO_STATE_ON_SOME, self::NO_CHARACTER_ON_SOME, self::NO_SUCH_STATE], static fn (string $one): bool => isset($because[$one])))[0]
            ?? array_key_first($because) ?? '';

        if ($counted) {
            [$certain, $more] = [array_sum(array_column($there, 'invoices')), array_sum(array_column($unplaced, 'invoices'))];

            return $more === 0 ? KnownAmount::exactly(Metric::ok($certain)) : KnownAmount::orMore(Metric::ok($certain), $why, $certain + $more);
        }

        $known = self::added([...array_column($there, 'invoiced'), ...array_column($there, 'credited')], $currency);
        $invoiced = self::added(array_column($unplaced, 'invoiced'), $currency);
        $credited = self::added(array_column($unplaced, 'credited'), $currency);

        foreach ([$known, $invoiced, $credited] as $part) {
            if (! $part->isAvailable()) {
                return KnownAmount::unknown($part, 'the_figures_could_not_be_stated_in_one_currency');
            }
        }

        $least = $known->money()->plus($credited->money());
        $most = $known->money()->plus($invoiced->money());

        return $least->compareTo($most) === 0
            ? KnownAmount::exactly($known)
            : KnownAmount::orMore(Metric::ok($least), $why, $most);
    }

    /**
     * Payments one way, with the parties asked about: all of them or the largest.
     *
     * @param  array{rows: list<array{side: string, country: string|null, in_cash: bool, total: Metric, largest: Metric, ...}>, unsorted: array{paid: int, received: int}}  $payments  what {@see DealingsInTheBooks::payments()} answered
     * @param  array{side: string|null, takes: string, cash: bool, ...}  $asked
     * @param  callable(string|null): bool  $isThere
     */
    public static function outOfPayments(array $payments, array $asked, callable $isThere, string $currency): KnownAmount
    {
        ['rows' => $rows, 'unsorted' => $unsorted] = $payments;

        $thatWay = array_filter($rows, static fn (array $row): bool => $row['side'] === $asked['side']);

        // Not one of them is known to be with somebody. Saying "none" would be a nought nobody read.
        if ($thatWay === [] && $unsorted[$asked['side']] > 0) {
            return KnownAmount::unknown(self::notSorted(), self::NONE_IS_SORTED);
        }

        $there = array_filter($thatWay, static fn (array $row): bool => $isThere($row['country']) && (! $asked['cash'] || $row['in_cash']));
        $amount = $asked['takes'] === 'largest'
            ? self::largest(array_column($there, 'largest'), $currency)
            : self::added(array_column($there, 'total'), $currency);

        return $amount->isAvailable()
            ? KnownAmount::orMore($amount, self::ONLY_WHAT_WAS_RECORDED)
            : KnownAmount::unknown($amount, 'the_figures_could_not_be_stated_in_one_currency');
    }

    /**
     * @param  array{side: string|null, takes: string, ...}  $asked
     * @param  list<int>  $companies
     */
    private function withOwn(array $asked, LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?ExchangeRates $at = null): KnownAmount
    {
        if (! self::namesItsOwn($entity, $from, $to)) {
            return KnownAmount::unknown(Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'Nobody has named another of the owner\'s legal entities among this one\'s related parties, with its contact in Odoo.',
                [],
                'لم يذكر أحد كياناً قانونياً آخر من كيانات المالك ضمن الأطراف ذات الصلة بهذا الكيان مع جهة اتصاله في أودو.',
            ), self::NOBODY_NAMED);
        }

        $byEntity = [];

        foreach ($this->books->ownEntities($entity, $companies, $from, $to, $currency, $at) as $row) {
            if ($asked['side'] === null || $row['side'] === $asked['side']) {
                $byEntity[$row['entity_id']][] = $row['amount'];
            }
        }

        $sums = array_map(static fn (array $amounts): Metric => self::added($amounts, $currency), array_values($byEntity));
        $amount = $asked['takes'] === 'largest' ? self::largest($sums, $currency) : self::added($sums, $currency);

        return $amount->isAvailable()
            ? KnownAmount::orMore($amount, self::ONLY_THOSE_NAMED)
            : KnownAmount::unknown($amount, 'the_figures_could_not_be_stated_in_one_currency');
    }

    /** Whether the register named one of the owner's other entities, with a contact to know it by, on any of these days. */
    public static function namesItsOwn(LegalEntity $entity, CarbonImmutable $from, CarbonImmutable $to): bool
    {
        return RelatedParty::query()
            ->where('legal_entity_id', $entity->id)
            ->authoritative()->whereNull('superseded_by_id')
            ->whereNotNull('counterparty_legal_entity_id')->whereNotNull('partner_id')
            ->whereDate('effective_from', '<=', $to->toDateString())
            ->where(static fn (Builder $q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from->toDateString()))
            ->exists();
    }

    private static function notSorted(): Metric
    {
        return Metric::unavailable(
            Unavailable::DATA_NOT_AVAILABLE,
            'Odoo does not say which of these payments are transfers between the company\'s own accounts, so none of them is counted.',
            detailAr: 'لا يبيّن أودو أيّ هذه المدفوعات تحويلات بين حسابات الشركة نفسها، فلم يُحتسب أيٌّ منها.',
        );
    }

    /**
     * One amount out of several in one currency, or the first of them that is missing.
     *
     * @param  list<Metric>  $amounts
     */
    public static function added(array $amounts, string $currency): Metric
    {
        $total = Money::zero($currency);

        foreach ($amounts as $amount) {
            if (! $amount->isAvailable()) {
                return $amount;
            }

            $total = $total->plus($amount->money());
        }

        return Metric::ok($total);
    }

    /** @param  list<Metric>  $amounts */
    public static function largest(array $amounts, string $currency): Metric
    {
        $most = Money::zero($currency);

        foreach ($amounts as $amount) {
            if (! $amount->isAvailable()) {
                return $amount;
            }

            $most = $amount->money()->amount->isGreaterThan($most->amount) ? $amount->money() : $most;
        }

        return Metric::ok($most);
    }
}
