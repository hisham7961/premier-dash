<?php

declare(strict_types=1);

namespace App\Domain\Budgeting;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Models\User;

/**
 * What a budget can be set against — V3 §37.
 *
 * Derived from `MetricRegistry` rather than listed here. A figure can be budgeted when it is money
 * and it adds up over a period: those two properties are exactly what a budget needs, and both are
 * already declared on every metric in the registry. Writing a second list beside the registry was
 * considered and rejected for the reason §36's lever catalogue taught — two lists of the same fact
 * eventually disagree, and the defect that follows is a budget the endpoint accepts and the engine
 * cannot measure.
 *
 * ## Why those two properties, and no others
 *
 * **Money.** A budget is an amount of money in a currency. A count of orders is a real figure with
 * a real target, and §37 does not ask for it; `sales_targets` already carries targets on countable
 * things if that is wanted. Mixing the two here would mean a budget whose "remaining" is 40 of
 * something and whose currency column is blank.
 *
 * **Additive.** `Aggregation` is the registry's statement of how a figure may legally be combined,
 * and it is the whole reason this engine is not a pile of SUM() calls. A balance — receivables
 * outstanding, stock value — is `semi_additive`: it cannot be added across time, so a monthly
 * budget against it would compare a plan for March with a figure that is only ever "now". A ratio
 * is not money at all. A distinct count cannot be added anywhere. So `additive` is not a
 * convenience, it is the property that makes "actual versus budget for this period" a sentence
 * with a meaning.
 *
 * ## Direction is read, not restated
 *
 * Whether exceeding a budget is good news is already on the metric: `higherIsBetter`. Revenue over
 * plan is outperformance; expenses over plan is overspending. §37 asks for both "percentage
 * achievement" and "budget consumption", which are the same division read in opposite directions,
 * and the registry is what decides which word applies — so an expense metric added to the registry
 * in future is overspent rather than achieved without anyone editing this file.
 */
final class BudgetMeasure
{
    /** A budget whose measure gets better as it rises: revenue, profit, collections. */
    public const DIRECTION_EARN = 'earn';

    /** A budget whose measure gets worse as it rises: expenses, cost, returns. */
    public const DIRECTION_SPEND = 'spend';

    /** @var list<string>|null */
    private static ?array $cache = null;

    /**
     * Every metric that can carry a budget.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return self::$cache ??= array_values(array_filter(
            MetricRegistry::ids(),
            static function (string $id): bool {
                $definition = MetricRegistry::get($id);

                return $definition->isMoney()
                    && $definition->aggregation === Aggregation::ADDITIVE;
            },
        ));
    }

    public static function has(string $measure): bool
    {
        return in_array($measure, self::all(), true);
    }

    public static function definition(string $measure): MetricDefinition
    {
        if (! self::has($measure)) {
            throw new \InvalidArgumentException("'{$measure}' cannot carry a budget.");
        }

        return MetricRegistry::get($measure);
    }

    /** Whether a budget on this measure is something to reach or something not to exceed. */
    public static function direction(string $measure): string
    {
        return self::definition($measure)->higherIsBetter
            ? self::DIRECTION_EARN
            : self::DIRECTION_SPEND;
    }

    /**
     * What a reader needs before a budget on this measure may be shown to them at all.
     *
     * §37: "Enforce company and sensitive-financial permissions." The budget row is withheld and
     * not merely the actual beside it, which is the stricter reading and the right one: an expense
     * plan discloses what a business intends to spend on salaries as surely as the ledger
     * discloses what it did spend, and `targets.view` was never meant to open that.
     *
     * @return list<string> every permission the figure itself asks for
     */
    public static function permissions(string $measure): array
    {
        return self::definition($measure)->needs();
    }

    /** @return list<string> the measures this reader may be shown */
    public static function readableBy(?User $user): array
    {
        return array_values(array_filter(
            self::all(),
            static fn (string $id): bool => array_all(MetricRegistry::get($id)->needs(), static fn (string $one): bool => app(AuthorityCeiling::class)->missingForFigures($user, $one) === null),
        ));
    }

    /** @param  User|null  $user  null for work done for nobody, as above */
    public static function isReadableBy(?User $user, string $measure): bool
    {
        return in_array($measure, self::readableBy($user), true);
    }

    /**
     * The scopes a measure can actually be cut by.
     *
     * A whole-company scope works for every measure, because every fact source carries the company.
     * A sliced scope works only where the records themselves carry that slice: operating expenses
     * are journal lines and carry no brand, so a brand budget on them is refused at the endpoint
     * rather than silently answered with the company's whole spend.
     *
     * @return list<string>
     */
    public static function scopesFor(string $measure): array
    {
        $definition = self::definition($measure);

        return array_values(array_filter(
            BudgetScope::supported(),
            static function (string $scope) use ($definition): bool {
                if (BudgetScope::isWholeCompany($scope)) {
                    return true;
                }

                $dimension = BudgetScope::dimension($scope);

                return $dimension !== null && $definition->supportsDimension($dimension);
            },
        ));
    }

    public static function supportsScope(string $measure, string $scope): bool
    {
        return self::has($measure) && in_array($scope, self::scopesFor($measure), true);
    }

    /**
     * The catalogue a budget form is built from, filtered to what this reader may see and somebody can answer here.
     *
     * @return list<array<string, mixed>>
     */
    public static function catalogue(User $user): array
    {
        return array_values(array_map(
            static function (string $id): array {
                $definition = MetricRegistry::get($id);

                return [
                    'measure' => $id,
                    'label' => $definition->label,
                    'label_ar' => $definition->labelAr,
                    'group' => $definition->group,
                    'direction' => self::direction($id),
                    'date_basis' => $definition->dateBasis(),
                    'scopes' => self::scopesFor($id),
                ];
            },
            array_intersect(self::readableBy($user), array_keys(MetricRegistry::offered())),
        ));
    }
}
