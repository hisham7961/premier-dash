<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use App\Models\RelatedParty;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The figures of {@see DealingFigure}, out of what {@see DealingsInTheBooks} answers.
 *
 * Whose books they are, whether they may be added and how far back they were read is settled before
 * this is asked: `DerivedFigures` does that for a rule and `DealingsShown` for a page, both through
 * `EntityBooks`.
 */
final readonly class Dealings
{
    public const NOT_OPEN = 'the_reader_may_not_see_this_part_of_the_books';

    public const NO_COUNTRY_ON_SOME = 'some_customers_have_no_country_on_record';

    public const ONLY_WHAT_WAS_RECORDED = 'only_payments_recorded_in_odoo_are_counted';

    public const NONE_IS_SORTED = 'odoo_does_not_say_which_payments_are_transfers';

    public const NOBODY_NAMED = 'no_other_entity_is_named_among_the_related_parties';

    public const ONLY_THOSE_NAMED = 'only_entities_named_among_the_related_parties_are_counted';

    /** @param  User|null  $reader  who is to be shown the figure, or null where a rule asks */
    public function __construct(private DealingsInTheBooks $books, private ?User $reader = null) {}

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
     */
    public function figure(string $figure, LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency, ?string $country = null): KnownAmount
    {
        $asked = DealingFigure::catalogue()[$figure];

        if ($this->reader !== null && ! $this->reader->hasPermission(self::permissionFor($asked['reads'], $asked['side']))) {
            return KnownAmount::unknown(Metric::unavailable(Unavailable::NOT_PERMITTED), self::NOT_OPEN);
        }

        $isThere = match ($asked['where']) {
            'country' => static fn (?string $where): bool => $where !== null && $where === strtoupper((string) $country),
            'abroad' => self::isAbroadOf($entity),
            default => static fn (?string $where): bool => true,
        };

        return match ($asked['reads']) {
            DealingFigure::FROM_SALES => self::outOfSales($this->books->sales($companies, $from, $to, $currency, $this->reader), $isThere, $currency),
            DealingFigure::FROM_PAYMENTS => self::outOfPayments($this->books->payments($companies, $from, $to, $currency), $asked, $isThere, $currency),
            default => $this->withOwn($asked, $entity, $companies, $from, $to, $currency),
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
     * Sales to the countries asked about. Any of the sales to a customer with no country may have
     * been there as well, so they set how far off the figure can be, both ways.
     *
     * @param  list<array{country: string|null, invoiced: Metric, credited: Metric, ...}>|Metric  $rows  what {@see DealingsInTheBooks::sales()} answered
     * @param  callable(string|null): bool  $isThere
     */
    public static function outOfSales(array|Metric $rows, callable $isThere, string $currency): KnownAmount
    {
        if ($rows instanceof Metric) {
            return KnownAmount::unknown($rows, 'the_figures_could_not_be_stated_in_one_currency');
        }

        $there = array_filter($rows, static fn (array $row): bool => $isThere($row['country']));
        $nowhere = array_filter($rows, static fn (array $row): bool => $row['country'] === null);

        $known = self::added([...array_column($there, 'invoiced'), ...array_column($there, 'credited')], $currency);
        $invoiced = self::added(array_column($nowhere, 'invoiced'), $currency);
        $credited = self::added(array_column($nowhere, 'credited'), $currency);

        foreach ([$known, $invoiced, $credited] as $part) {
            if (! $part->isAvailable()) {
                return KnownAmount::unknown($part, 'the_figures_could_not_be_stated_in_one_currency');
            }
        }

        $least = $known->money()->plus($credited->money());
        $most = $known->money()->plus($invoiced->money());

        return $least->compareTo($most) === 0
            ? KnownAmount::exactly($known)
            : KnownAmount::orMore(Metric::ok($least), self::NO_COUNTRY_ON_SOME, $most);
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
            return KnownAmount::unknown(Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE, ...self::notSorted()), self::NONE_IS_SORTED);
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
    private function withOwn(array $asked, LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to, string $currency): KnownAmount
    {
        if (! self::namesItsOwn($entity, $from, $to)) {
            return KnownAmount::unknown(Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'Nobody has named another of the owner\'s legal entities among this one\'s related parties, with its contact in Odoo.',
                [],
                'لم يذكر أحد كيانًا قانونيًا آخر من كيانات المالك ضمن الأطراف ذات الصلة بهذا الكيان مع جهة اتصاله في أودو.',
            ), self::NOBODY_NAMED);
        }

        $byEntity = [];

        foreach ($this->books->ownEntities($entity, $companies, $from, $to, $currency) as $row) {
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

    /** @return array{0: string, 1: array<string, mixed>, 2: string} */
    public static function notSorted(): array
    {
        return [
            'Odoo does not say which of these payments are transfers between the company\'s own accounts, so none of them is counted.',
            [],
            'لا يبيّن أودو أيّ هذه المدفوعات تحويلات بين حسابات الشركة نفسها، فلم يُحتسب أيٌّ منها.',
        ];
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
