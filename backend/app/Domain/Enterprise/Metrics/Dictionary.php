<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Metrics;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Models\User;

/**
 * Every figure of the center with its words: those the engine answers, and those a page works out of several.
 *
 * Ordered, invoiced, recognised, taken, settled, received and claimed are seven figures with seven names. The older ones
 * of the books stand here beside those of the connected sources, so that whoever looks for "sales" finds all seven and
 * what tells them apart.
 */
final class Dictionary
{
    /** What the books of the mirror say of the same way from the order to the bank. */
    private const OF_THE_BOOKS = ['revenue', 'revenue_incl_tax', 'invoiced_revenue', 'invoiced_revenue_incl_tax', 'invoiced_total', 'invoiced_total_incl_tax', 'ledger_revenue', 'settled_amount', 'collections', 'outstanding_balance', 'gross_profit', 'operating_expenses', 'operating_profit', 'returned_value', 'inventory_value', 'recurring_revenue', 'active_subscriptions'];

    /** @return array<string, Figure> */
    public static function all(): array
    {
        $found = [];

        foreach (MetricRegistry::all() as $metric) {
            if (FactSource::isTold($metric->source) || in_array($metric->id, self::OF_THE_BOOKS, true)) {
                $found[$metric->id] = self::ofTheEngine($metric);
            }
        }

        foreach (app()->tagged(TellsItsFigures::TAG) as $area) {
            foreach ($area->figures() as $figure) {
                // Two figures with one name would be read as one.
                isset($found[$figure->id]) && throw new \LogicException("Two figures are called '{$figure->id}'.");
                $found[$figure->id] = $figure;
            }
        }

        return $found;
    }

    /** @return array<string, Figure> those this reader may see */
    public static function openTo(User $reader): array
    {
        $ceiling = app(AuthorityCeiling::class);

        return array_filter(self::all(), static fn (Figure $one): bool => array_all($one->permissions, static fn (string $needed): bool => $ceiling->opens($reader, $needed)));
    }

    /** Changes with what decides a figure, and not with what it is called. */
    public static function versionOf(MetricDefinition $metric): string
    {
        return substr(hash('sha256', json_encode([
            $metric->source, FactSource::dateExpression($metric->source), $metric->valueType, $metric->aggregation, $metric->expression, $metric->companions, $metric->joins, $metric->ratio, $metric->difference, $metric->taxBasis,
            array_map(static fn (string $part): string => self::versionOf(MetricRegistry::get($part)), self::partsOf($metric)),
        ], JSON_THROW_ON_ERROR)), 0, 8);
    }

    private static function ofTheEngine(MetricDefinition $metric): Figure
    {
        $parts = array_map(MetricRegistry::get(...), self::partsOf($metric));
        $sources = array_values(array_unique([$metric->source, ...array_map(static fn (MetricDefinition $one): string => $one->source, $parts)]));
        $date = FactSource::dateBasis($metric->source);
        $said = static fn (string $what, string $locale): string => (string) __('enterprise_metrics.'.$what, [], $locale);

        return new Figure(
            $metric->id, $metric->label, $metric->labelAr, $metric->description, $metric->descriptionAr, self::formula($metric, $parts, 'en'), self::formula($metric, $parts, 'ar'),
            $said('date.'.$date, 'en').' '.$said('tax.'.$metric->taxBasis, 'en'), $said('date.'.$date, 'ar').' '.$said('tax.'.$metric->taxBasis, 'ar'), $metric->valueType,
            array_values(array_unique(array_merge(...array_map(static fn (string $one): array => Permissions::figuresNeed($one), array_merge($metric->needs(), ...array_map(static fn (MetricDefinition $one): array => $one->needs(), $parts)))))),
            self::versionOf($metric), $sources, $metric->group,
        );
    }

    /** @return list<string> the figures it is worked out of */
    private static function partsOf(MetricDefinition $metric): array
    {
        return array_values(array_filter([
            $metric->ratio['numerator'] ?? null, $metric->ratio['denominator'] ?? null, $metric->difference['minuend'] ?? null, $metric->difference['subtrahend'] ?? null,
        ]));
    }

    /** @param  list<MetricDefinition>  $parts */
    private static function formula(MetricDefinition $metric, array $parts, string $locale): string
    {
        $name = static fn (int $which): string => $locale === 'ar' ? $parts[$which]->labelAr : $parts[$which]->label;

        return match (true) {
            $metric->ratio !== null => (string) __('enterprise_metrics.formula.'.match ((string) ($metric->ratio['scale'] ?? 1)) {
                '1' => 'over', '100' => 'of_a_hundred', '1000' => 'of_a_thousand', default => 'over_the_days',
            }, ['one' => $name(0), 'other' => $name(1)], $locale),
            $metric->difference !== null => (string) __('enterprise_metrics.formula.less', ['one' => $name(0), 'other' => $name(1)], $locale),
            default => (string) __('enterprise_metrics.formula.read', ['set' => FactSource::describe($metric->source)[$locale]], $locale),
        };
    }
}
