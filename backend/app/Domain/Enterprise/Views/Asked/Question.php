<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Asked;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Strategy\Said;
use App\Models\Currency;
use App\Models\User;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * What an address, a planned report or a widget says, read as a question to one view.
 *
 * There is one reading of it, so the same words ask the same thing wherever they stand. What a view does not know is
 * refused and named; what is not told is the usual: thirty days, no comparison, every amount in its own currency, net.
 */
final readonly class Question
{
    /** What every view can be asked, by the name it has in an address. */
    public const OF_EVERY_VIEW = ['range', 'start', 'end', 'against', 'currency', 'tax_basis', 'page', 'size', 'sort'];

    public const NONE = 'none';

    public const PREVIOUS = 'previous';

    public const LAST_YEAR = 'last_year';

    public const AGAINST = [self::NONE, self::PREVIOUS, self::LAST_YEAR];

    public const NET = 'excluding_tax';

    public const GROSS = 'including_tax';

    public const LONGEST_SEARCH = 100;

    public const USUAL_RANGE = 'last_30_days';

    private const LONGEST_DAYS = 1830;

    private const SIZES = [10, 100];

    private const LAST_PAGE = 100000;

    public function __construct(private FilterChoices $choices) {}

    /**
     * Asked inside the scope of the companies, which have been judged before.
     *
     * @param  non-empty-list<int>  $companies
     * @param  array<string, mixed>  $given
     *
     * @throws CannotBeAsked
     * @throws NoSuchChoice
     */
    public function read(View $view, User $reader, array $companies, array $given, ?CarbonImmutable $on = null): Ask
    {
        $is = $view->definition();
        $given = array_filter($given, static fn (mixed $one): bool => $one !== null && $one !== '');
        $wrong = [];

        foreach (array_diff(array_keys($given), [...self::OF_EVERY_VIEW, ...$is->filters]) as $unknown) {
            $wrong[(string) $unknown] = self::says('not_of_this_view');
        }

        if (count($companies) > 1 && ! $is->takesSeveral) {
            $wrong['companies'] = self::says('one_company');
        }

        $days = $this->days($given, $wrong, $on);
        $against = $given['against'] ?? self::NONE;
        $currency = $given['currency'] ?? null;
        $tax = $given['tax_basis'] ?? self::NET;
        $sort = $given['sort'] ?? null;

        if (! in_array($against, self::AGAINST, true)) {
            $wrong['against'] = self::says('not_a_choice');
        }

        if ($currency !== null && (! is_string($currency) || ! in_array($currency = strtoupper($currency), Currency::codes(), true))) {
            $wrong['currency'] = self::says('not_a_currency');
        }

        if (! in_array($tax, [self::NET, self::GROSS], true)) {
            $wrong['tax_basis'] = self::says('not_a_choice');
        }

        if ($sort !== null && (! is_string($sort) || ! in_array(preg_replace('/^-/', '', $sort), array_column($is->sorts, 'key'), true))) {
            $wrong['sort'] = self::says('not_an_order');
        }

        $page = $this->number($given, 'page', 1, 1, self::LAST_PAGE, $wrong);
        $size = $this->number($given, 'size', 25, ...self::SIZES, wrong: $wrong);
        $only = $this->only($view, $reader, $companies, $given, $wrong);

        if ($wrong !== []) {
            throw CannotBeAsked::because($wrong);
        }

        return new Ask($reader, $companies, $days, match ($against) {
            self::PREVIOUS => $days->previous(),
            self::LAST_YEAR => DateRange::of($days->start->subYearNoOverflow(), $days->end->subYearNoOverflow()),
            default => null,
        }, $currency, $tax === self::GROSS, $only, $page, $size, $sort);
    }

    /**
     * The question as it can be asked again, in the words it was asked in.
     *
     * @param  array<string, mixed>  $given
     * @return array<string, string|int> without the page and its size, which belong to a screen
     */
    public static function toKept(View $view, array $given): array
    {
        $keys = [...array_diff(self::OF_EVERY_VIEW, ['page', 'size']), ...$view->definition()->filters];

        return array_filter(array_intersect_key($given, array_flip($keys)), static fn (mixed $one): bool => (is_string($one) && $one !== '') || is_int($one));
    }

    /**
     * @param  array<string, mixed>  $given
     * @param  array<string, Said>  $wrong
     */
    private function days(array $given, array &$wrong, ?CarbonImmutable $on): DateRange
    {
        $range = $given['range'] ?? (isset($given['start']) || isset($given['end']) ? 'custom' : self::USUAL_RANGE);

        if ($range !== 'custom') {
            if (is_string($range) && in_array($range, DateRange::presets(), true)) {
                return DateRange::preset($range, $on);
            }

            $wrong['range'] = self::says('not_a_choice');

            return DateRange::preset(self::USUAL_RANGE, $on);
        }

        [$start, $end] = [self::day($given['start'] ?? null), self::day($given['end'] ?? null)];

        if ($start === null) {
            $wrong['start'] = self::says('not_a_day');
        }

        if ($end === null) {
            $wrong['end'] = self::says('not_a_day');
        }

        if ($start !== null && $end !== null) {
            if ($end->lessThan($start)) {
                $wrong['end'] = self::says('ends_before_it_starts');
            } elseif (($days = DateRange::of($start, $end))->days() <= self::LONGEST_DAYS) {
                return $days;
            } else {
                $wrong['end'] = self::says('too_long');
            }
        }

        return DateRange::preset(self::USUAL_RANGE, $on);
    }

    private static function day(mixed $given): ?CarbonImmutable
    {
        if (! is_string($given) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $given) !== 1) {
            return null;
        }

        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $given);
        } catch (Throwable) {
            return null;
        }

        return $day?->format('Y-m-d') === $given ? $day : null;
    }

    /**
     * @param  array<string, mixed>  $given
     * @param  array<string, Said>  $wrong
     */
    private function number(array $given, string $name, int $usual, int $least, int $most, array &$wrong): int
    {
        $value = filter_var($given[$name] ?? $usual, FILTER_VALIDATE_INT, ['options' => ['min_range' => $least, 'max_range' => $most]]);

        if ($value === false) {
            $wrong[$name] = self::says('not_a_number_between', ['least' => $least, 'most' => $most]);
        }

        return $value === false ? $usual : $value;
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @param  array<string, mixed>  $given
     * @param  array<string, Said>  $wrong
     * @return array<string, string|int>
     */
    private function only(View $view, User $reader, array $companies, array $given, array &$wrong): array
    {
        $only = [];

        foreach (array_intersect($view->definition()->filters, array_keys($given)) as $filter) {
            $value = $given[$filter];

            if (! is_string($value) && ! is_int($value)) {
                $wrong[$filter] = self::says('not_a_choice');
            } elseif ($filter === Filter::SEARCH) {
                $value = trim((string) preg_replace('/\s+/u', ' ', (string) $value));
                mb_strlen($value) <= self::LONGEST_SEARCH ? ($value === '' ?: $only[$filter] = $value) : $wrong[$filter] = self::says('too_much_to_search', ['most' => self::LONGEST_SEARCH]);
            } elseif (($held = array_find($this->choices->of($view, $filter, $reader, $companies), static fn (array $one): bool => (string) $one['value'] === (string) $value)) !== null) {
                $only[$filter] = $held['value'];
            } elseif ($this->choices->isOfRecords($view, $filter, $reader, $companies)) {
                throw new NoSuchChoice;
            } else {
                $wrong[$filter] = self::says('not_a_choice');
            }
        }

        return $only;
    }

    /** @param  array<string, int>  $with */
    private static function says(string $what, array $with = []): Said
    {
        return Said::of('enterprise_ground.wrong.'.$what, $with);
    }
}
