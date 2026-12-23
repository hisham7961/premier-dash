<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Obligations\EarlierPeriods;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Money\Money;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The day an entity passed a registration limit, worked out from its own documents.
 *
 * Every day is asked what the limit was on it and what the figure came to over the window that ended on
 * it: by the version of the rule that was the law on that day, never by today's. The entity is over the
 * limit where what is certain reaches it and under it where the most it can be does not. Between the two
 * nobody knows, and a day like that just before the first one over the limit leaves the day itself open.
 *
 * An entity can pass a limit, fall back and pass it again. `on` is since when it is over the limit now, and
 * every other time is told beside it. Which of them a duty to register counts from is
 * {@see LimitPassage::unanswered()}: the oldest that no registration followed.
 */
final class LimitPassages
{
    /** The limit began to apply on that day, and the entity was over it already. */
    public const LAW_BEGAN = 'the_limit_began_that_day';

    public const LAW_NOT_SETTLED = 'two_versions_of_the_limit_claim_the_days_before';

    /** The rule names no figure, no window or no amount. */
    public const NOT_SAID = 'the_limit_does_not_say_what_it_is_measured_on';

    /** The day lies before the first one looked at. */
    public const NOT_LOOKED_FURTHER = 'nobody_looked_further_back';

    public const IN_ANOTHER_UNIT = 'the_limit_is_in_another_unit';

    public const NO_WINDOW = 'the_window_cannot_be_placed_on_those_days';

    /** Those of these that are said beside a day, as `legal.limit_passed_…`. */
    public const CODES = [self::LAW_BEGAN, self::LAW_NOT_SETTLED, self::NOT_SAID, self::NOT_LOOKED_FURTHER, self::IN_ANOTHER_UNIT, self::NO_WINDOW];

    /** How a day stands. Anything else that is said of one is why nobody knows. */
    private const OVER = 'over';

    private const UNDER = 'under';

    private const NO_LIMIT = 'no_limit';

    private readonly DerivedFigures $figures;

    /** @var array<string, FigureByDay|string> one reading for all the limits that are held against the same figure */
    private array $read = [];

    public function __construct(?DerivedFigures $figures = null, private readonly RulesInForce $rules = new RulesInForce)
    {
        $this->figures = $figures ?? new DerivedFigures;
    }

    /**
     * Since when the entity is over the limit of a rule, on a day.
     *
     * @param  bool  $wholeWay  whether to go back to the first day of the limit or of the company where it was
     *                          over the limit on the first day the look back reaches
     * @param  CarbonImmutable|null  $since  the first day to look at, where that is not the one the look back
     *                                       over earlier periods reaches
     */
    public function of(LegalEntity $entity, LegalRule $rule, CarbonImmutable $asOf, bool $wholeWay = true, ?CarbonImmutable $since = null): LimitPassage
    {
        // Whose books and at which rates is the same for every day of it, and nothing is written here.
        return ReadOnce::during(fn (): LimitPassage => $this->read($entity, $rule, $asOf, $wholeWay, $since));
    }

    private function read(LegalEntity $entity, LegalRule $rule, CarbonImmutable $asOf, bool $wholeWay, ?CarbonImmutable $since): LimitPassage
    {
        $asOf = CarbonImmutable::parse($asOf->toDateString());
        $begins = self::beginningOf($entity, $rule) ?? $asOf;
        $first = CarbonImmutable::parse(($since ?? EarlierPeriods::horizon($asOf))->toDateString())->max($begins)->min($asOf);
        $days = $this->eachDay($entity, $rule, $first, $asOf);

        if ($wholeWay && $first->greaterThan($begins) && array_all($days, static fn (array $day): bool => $day[0] === self::OVER)) {
            $first = $begins;
            $days = $this->eachDay($entity, $rule, $first, $asOf);
        }

        $runs = self::runsIn($days);
        $last = $runs === [] ? null : $runs[count($runs) - 1];
        $isOver = $last !== null && $last['to'] === $asOf->toDateString();
        $stands = $days[$asOf->toDateString()][0];
        $why = $isOver ? self::openAt($last['before'], $first->equalTo($begins)) : (in_array($stands, [self::UNDER, self::NO_LIMIT], true) ? null : $stands);

        $passings = array_map(static fn (array $run): LimitPassage => new LimitPassage(
            on: CarbonImmutable::parse($run['from']),
            because: self::openAt($run['before'], $first->equalTo($begins)),
            law: $days[$run['from']][1],
            figure: $days[$run['from']][2],
            isAtLeast: ! $days[$run['from']][3],
            earlier: [],
            lookedFrom: $first->toDateString(),
            endedOn: $run['to'] === $asOf->toDateString() ? null : $run['to'],
        ), $runs);

        return new LimitPassage(
            on: $isOver ? CarbonImmutable::parse($last['from']) : null,
            because: $why,
            law: $isOver ? $days[$last['from']][1] : null,
            figure: $isOver ? $days[$last['from']][2] : null,
            isAtLeast: $isOver && ! $days[$last['from']][3],
            earlier: array_reverse(array_map(static fn (array $run): array => [
                'from' => $run['from'], 'to' => $run['to'],
                'from_is_exact' => in_array(self::openAt($run['before'], $first->equalTo($begins)), [null, self::LAW_BEGAN], true),
                'to_is_exact' => in_array($run['after'], [self::UNDER, self::NO_LIMIT], true),
            ], $isOver ? array_slice($runs, 0, -1) : $runs)),
            lookedFrom: $first->toDateString(),
            open: array_find(array_column($days, 0), static fn (string $one): bool => ! in_array($one, [self::OVER, self::UNDER, self::NO_LIMIT], true)),
            passings: $passings,
        );
    }

    /**
     * Why the first day of a run may not be the one the limit was passed on, or what else there is to say
     * of it. Null where the day before was under the limit, or there was no company before it.
     *
     * @param  string|null  $before  how the day before stood, or null where nobody looked at it
     */
    private static function openAt(?string $before, bool $isTheBeginning): ?string
    {
        return match ($before) {
            self::UNDER => null,
            self::NO_LIMIT => self::LAW_BEGAN,
            null => $isTheBeginning ? null : self::NOT_LOOKED_FURTHER,
            default => $before,
        };
    }

    /** @return array{code: string, en: string, ar: string} why a day is open, or what else is known of it, as a sentence */
    public static function said(string $code): array
    {
        $key = 'legal.'.(in_array($code, self::CODES, true) ? 'limit_passed_' : 'rule_gap_').$code;

        return ['code' => $code, 'en' => (string) __($key, [], 'en'), 'ar' => (string) __($key, [], 'ar')];
    }

    /** The first day there was a company to pass the limit and a limit to pass, or null where neither is on record. */
    private static function beginningOf(LegalEntity $entity, LegalRule $rule): ?CarbonImmutable
    {
        $law = LegalRuleVersion::query()->where('legal_rule_id', $rule->id)
            ->whereIn('status', [LegalRuleVersion::ACTIVE, LegalRuleVersion::SUPERSEDED])->min('effective_from');
        // The day before the law began is looked at as well, and is why the day it began is known to be one.
        $days = array_filter([
            $law === null ? null : CarbonImmutable::parse(substr((string) $law, 0, 10))->subDay()->toDateString(),
            $entity->formation_date?->toDateString(),
            // Of the days before the books are held nothing could be told.
            EntityBooks::readBackTo(EntityBooks::verifiedCompanies($entity))?->toDateString(),
        ]);

        return $days === [] ? null : CarbonImmutable::parse(max($days));
    }

    /**
     * How each day stands, with the law of the day, what is certain of the figure on it and whether that is
     * all of it.
     *
     * @return array<string, array{0: string, 1: LegalRuleVersion|null, 2: BigDecimal|null, 3: bool}>
     */
    private function eachDay(LegalEntity $entity, LegalRule $rule, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $place = (int) $rule->loadMissing('pack')->pack->jurisdiction_id;
        $days = [];

        foreach ($this->rules->stretchesOf(
            $place, $first->toDateString(), $last->toDateString(), [(string) $rule->kind],
            static fn (LegalRule $one): bool => (int) $one->id === (int) $rule->id,
        ) as $stretch) {
            $law = $stretch['ambiguous'] === [] ? ($stretch['governing'][0][1] ?? null) : null;
            [$from, $to] = [CarbonImmutable::parse($stretch['from']), CarbonImmutable::parse($stretch['to'])];
            $measured = match (true) {
                $stretch['ambiguous'] !== [] => self::LAW_NOT_SETTLED,
                $law === null => self::NO_LIMIT,
                default => $this->measured($entity, $law, $from, $to),
            };

            for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
                $on = $day->toDateString();
                $days[$on] = is_string($measured) ? [$measured, $law, null, false] : self::standing($measured, $on, $law);
            }
        }

        return $days;
    }

    /**
     * @param  array{0: BigDecimal, 1: FigureByDay, 2: array<string, string|null>, 3: LimitCurrency|null}  $measured
     * @return array{0: string, 1: LegalRuleVersion|null, 2: BigDecimal|null, 3: bool}
     */
    private static function standing(array $measured, string $day, ?LegalRuleVersion $law): array
    {
        [$limit, $figure, $starts, $in] = $measured;
        $start = $starts[$day] ?? null;

        if ($start === null) {
            return [self::NO_WINDOW, $law, null, false];
        }

        [$least, $most, $because] = $in === null
            ? $figure->between($start, $day)
            : self::atOneRate($figure->between($start, $day), substr($figure->unit, 9), $in->endingOn(CarbonImmutable::parse($day)));

        return [match (true) {
            $least !== null && $least->isGreaterThanOrEqualTo($limit) => self::OVER,
            $most !== null && $most->isLessThan($limit) => self::UNDER,
            default => (string) $because,
        }, $law, $least, $least !== null && $most !== null && $most->isEqualTo($least)];
    }

    /**
     * What some days came to in the currency of the limit, where the law takes one rate for all of it.
     *
     * @param  array{0: BigDecimal|null, 1: BigDecimal|null, 2: string|null}  $came  as {@see FigureByDay::between()} says it
     * @param  string  $from  the currency of the books
     * @return array{0: BigDecimal|null, 1: BigDecimal|null, 2: string|null}
     */
    private static function atOneRate(array $came, string $from, LimitCurrency $in): array
    {
        [$least, $most, $because] = $came;
        $brought = static fn (?BigDecimal $much): ?BigDecimal => $much === null || $in->day === null
            ? null : $in->broughtIn(Metric::ok(Money::of($much, $from)), $in->day)->money()?->amount;
        $certain = $brought($least);

        return $least !== null && $certain === null
            ? [null, null, FigureByDay::NO_RATE]
            : [$certain, $brought($most), $because];
    }

    /**
     * What one version is held against over some days: its amount, the figure, where each window begins, and
     * how a window is brought into the currency of the limit where one rate does it.
     *
     * @return array{0: BigDecimal, 1: FigureByDay, 2: array<string, string|null>, 3: LimitCurrency|null}|string why nothing can be compared
     */
    private function measured(LegalEntity $entity, LegalRuleVersion $law, CarbonImmutable $from, CarbonImmutable $to): array|string
    {
        $says = (array) ($law->outcome ?? []);
        [$figure, , $there] = ThresholdPosition::figureMeasured($law, $says);
        $window = $says['measured_over'] ?? null;

        if ($figure === null || ! is_string($window) || $window === '' || ! isset($says['amount'], $says['unit'])) {
            return self::NOT_SAID;
        }

        $starts = $this->figures->windowStartsBetween($entity, $window, $from, $to);
        $placed = array_filter($starts);

        if ($placed === []) {
            return self::NO_WINDOW;
        }

        $in = LimitCurrency::of($law, $to);
        $eachDay = $in?->isOfEachDay() ? $in : null;
        $asked = [$figure, min($placed), $to->toDateString(), $there['country'], $there['state'], $eachDay?->key()];
        $read = $this->read[$entity->id.'|'.implode('|', $asked)]
            ??= $this->figures->dayByDay($entity, $figure, CarbonImmutable::parse($asked[1]), $to, ...$there, in: $eachDay);
        $isInItsUnit = ! is_string($read) && $read->unit === (string) $says['unit'];

        return match (true) {
            is_string($read) => $read,
            ! $isInItsUnit && ($in === null || $eachDay !== null || ! str_starts_with($read->unit, 'currency:')) => self::IN_ANOTHER_UNIT,
            default => [BigDecimal::of((string) $says['amount']), $read, $starts, $isInItsUnit ? null : $in],
        };
    }

    /**
     * The unbroken runs of days over the limit, each with how the day before it and the day after it stood.
     *
     * @param  array<string, array{0: string, ...}>  $days
     * @return list<array{from: string, to: string, before: string|null, after: string|null}>
     */
    private static function runsIn(array $days): array
    {
        $runs = [];
        $before = null;
        $isOpen = false;

        foreach ($days as $day => [$stands]) {
            $at = array_key_last($runs);

            if ($stands === self::OVER && ! $isOpen) {
                $runs[] = ['from' => $day, 'to' => $day, 'before' => $before, 'after' => null];
            } elseif ($stands === self::OVER) {
                $runs[$at]['to'] = $day;
            } elseif ($isOpen) {
                $runs[$at]['after'] = $stands;
            }

            $isOpen = $stands === self::OVER;
            $before = $stands;
        }

        return $runs;
    }
}
