<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\LegalFactKey;
use App\Models\LegalRuleVersion;

/**
 * What a rule asks about, read from the rule itself.
 *
 * Two readers need it. An obligation is credited to the activity its rule names, which is not the
 * same as an activity the business happens to have: a company that imports cosmetics and also runs
 * a warehouse owes the cosmetics filing because of the first. And a country this entity only sells
 * into may put it under the duties that ask about selling there, and under no others.
 */
final class RuleReach
{
    /** The facts that say what a business does. */
    public const ACTIVITY_FACTS = [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::ACTUAL_ACTIVITY];

    /** The facts that say which other countries it deals with. */
    public const MARKET_FACTS = [
        LegalFactKey::MARKET, LegalFactKey::CUSTOMER_COUNTRY, LegalFactKey::SUPPLIER_COUNTRY,
    ];

    /** What led to a place nobody recorded: the books show sales into it. */
    public const SALES = 'sales_in_the_books';

    /**
     * Whether an entity is close enough to a place for a rule of it to be asked.
     *
     * Everything is asked where the entity is. Where it only deals, a rule is asked when it reads the kind
     * of fact that led there, or how much is sold there: the country's rule about foreign sellers, and not
     * its rule about employers. An always-true rule of a country nobody is in would otherwise put every
     * exporter under every duty its customers' countries have.
     *
     * @param  list<string>|null  $dealings  the facts and records that led there, or null where the entity is
     */
    public static function reaches(LegalRuleVersion $version, ?array $dealings): bool
    {
        return $dealings === null
            || array_intersect($dealings, [...self::facts($version), self::record($version), $version->outcome['on_event'] ?? null]) !== []
            // One that begins with something happening is asked where that happened.
            || (! in_array($version->rule?->kind, [RuleOutcome::EVENT_DUTY, RuleOutcome::RENEWAL_CYCLE], true) && self::salesItReads($version) !== []);
    }

    /**
     * What it reads of the sales into the place whose rule it is, and over which days.
     *
     * The limit of a country on what foreigners sell there reads this, and so does a rule whose condition
     * asks for it. What is sold in all, or into some other place, says nothing about being near this one.
     *
     * @return list<array{country: string|null, state: string|null, window: string}>
     */
    public static function salesItReads(LegalRuleVersion $version): array
    {
        $says = is_array($version->outcome) ? $version->outcome : [];
        $found = [];

        // A limit that names its figure is measured where its own law holds.
        if (is_string($says['measures'] ?? null) && DealingFigure::isSoldThere($says['measures'])) {
            $place = RulePlace::of($version);
            $isOfAState = DealingFigure::namesAState($says['measures']);
            $found[] = [$isOfAState ? null : $place?->country, $isOfAState ? $place?->state() : null, $says['measured_over'] ?? null];
        }

        foreach (self::inputs($version) as $declared) {
            $figure = is_array($declared) && ($declared['source'] ?? null) === RuleInputs::FROM_DERIVED ? ($declared['derived_key'] ?? null) : null;

            if (! is_string($figure) || ! DealingFigure::isSoldThere($figure)) {
                continue;
            }

            $place = RulePlace::of($version);
            $code = mb_strtoupper(trim((string) ($declared[DealingFigure::namesAState($figure) ? 'state' : 'country'] ?? '')));

            if (DealingFigure::namesAState($figure) && $place !== null && ($place->state() === $code || $place->contains($code))) {
                $found[] = [null, $code, $declared['period'] ?? null];
            } elseif (DealingFigure::namesACountry($figure) && $place?->country === $code) {
                $found[] = [$code, null, $declared['period'] ?? null];
            }
        }

        return array_values(array_map(
            static fn (array $one): array => ['country' => $one[0], 'state' => $one[1], 'window' => $one[2]],
            array_filter($found, static fn (array $one): bool => ($one[0] ?? $one[1]) !== null && is_string($one[2])),
        ));
    }

    /**
     * The activities a rule asks for by name, in order.
     *
     * One it names only to leave out is not here: "every business except a trader" does not make
     * the return a trading return.
     *
     * @return list<string>
     */
    public static function activities(LegalRuleVersion $version): array
    {
        return self::named($version)[0];
    }

    /**
     * The activities a rule names in order to leave them out.
     *
     * @return list<string>
     */
    public static function activitiesLeftOut(LegalRuleVersion $version): array
    {
        return self::named($version)[1];
    }

    /** Whether the answer depends on what the business does at all. */
    public static function asksAboutActivity(LegalRuleVersion $version): bool
    {
        return array_intersect(self::ACTIVITY_FACTS, self::facts($version)) !== [];
    }

    /**
     * The kinds of recorded fact this rule reads.
     *
     * @return list<string>
     */
    public static function facts(LegalRuleVersion $version): array
    {
        $keys = array_column(self::inputs($version), 'fact_key');

        return array_values(array_unique(array_filter($keys, is_string(...))));
    }

    /** The one kind of recorded row this rule asks about, as `RecordAttribute` names it, or null. */
    public static function record(LegalRuleVersion $version): ?string
    {
        return RecordAttribute::subjectAskedOf(self::inputs($version));
    }

    /** @return list<string> the inputs that such a row answers */
    public static function readFromARecord(LegalRuleVersion $version): array
    {
        return array_map(strval(...), array_keys(array_filter(
            self::inputs($version),
            static fn (mixed $input): bool => is_array($input) && ($input['source'] ?? null) === RuleInputs::FROM_RECORD,
        )));
    }

    /** @return array{0: list<string>, 1: list<string>} asked for, and left out */
    private static function named(LegalRuleVersion $version): array
    {
        $inputs = [];

        foreach (self::inputs($version) as $name => $declared) {
            if (is_array($declared) && in_array($declared['fact_key'] ?? null, self::ACTIVITY_FACTS, true)) {
                $inputs[] = (string) $name;
            }
        }

        $found = [[], []];

        if ($inputs !== []) {
            self::walk($version->expression, $inputs, false, $found);
        }

        // A code asked for in one branch and left out in another is asked for.
        $found[1] = array_diff_key($found[1], $found[0]);

        return array_map(static function (array $codes): array {
            $all = array_map(strval(...), array_keys($codes));
            sort($all);

            return $all;
        }, $found);
    }

    /**
     * @param  list<string>  $inputs
     * @param  array{0: array<string, true>, 1: array<string, true>}  $found
     */
    private static function walk(mixed $node, array $inputs, bool $negated, array &$found): void
    {
        foreach (is_array($node) ? $node : [] as $operator => $argument) {
            if (in_array($operator, [RuleExpression::ALL, RuleExpression::ANY], true)) {
                foreach (is_array($argument) ? $argument : [] as $child) {
                    self::walk($child, $inputs, $negated, $found);
                }

                continue;
            }

            if ($operator === RuleExpression::NOT) {
                self::walk($argument, $inputs, ! $negated, $found);

                continue;
            }

            if (! is_array($argument) || ! in_array($argument['input'] ?? null, $inputs, true)) {
                continue;
            }

            $values = $argument['values'] ?? [$argument['value'] ?? null];
            $leftOut = $negated !== (($argument['op'] ?? null) === '!=');

            foreach (is_array($values) ? $values : [] as $value) {
                if (is_string($value) && $value !== '') {
                    $found[$leftOut ? 1 : 0][$value] = true;
                }
            }
        }
    }

    /** @return array<string, mixed> */
    private static function inputs(LegalRuleVersion $version): array
    {
        return is_array($version->inputs) ? $version->inputs : [];
    }
}
