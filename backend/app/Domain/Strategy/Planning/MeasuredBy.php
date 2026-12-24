<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\Goals\GoalSpan;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\ValueType;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Said;

/** What a goal can be measured by: the figures the product has already, by their one definition. */
final class MeasuredBy
{
    /** Figures of a period that no registry describes. The words for them are `strategy_plans.figures`. */
    private const MORE_IS_BETTER = ['net_invoiced_sales' => true, 'credit_notes' => false, 'net_profit' => true, 'receivables' => false, 'payables' => false, 'cash' => true, 'unclassified_expenses' => false];

    public static function exists(string $id): bool
    {
        return in_array($id, CompanyFigures::ids(), true);
    }

    /** @return array{text: string, text_ar: string} */
    public static function name(string $id): array
    {
        return MetricRegistry::has($id)
            ? ['text' => MetricRegistry::get($id)->label, 'text_ar' => MetricRegistry::get($id)->labelAr]
            : ['text' => (string) __('strategy_plans.figures.'.$id, [], 'en'), 'text_ar' => (string) __('strategy_plans.figures.'.$id, [], 'ar')];
    }

    public static function said(string $id): Said
    {
        ['text' => $en, 'text_ar' => $ar] = self::name($id);

        return Said::of('strategy_plans.in_words', ['words' => ['en' => $en, 'ar' => $ar]]);
    }

    /**
     * How it is worked out, as the registry says it.
     *
     * @return array{text: string, text_ar: string}|null
     */
    public static function note(string $id): ?array
    {
        return MetricRegistry::has($id) ? ['text' => MetricRegistry::get($id)->description, 'text_ar' => MetricRegistry::get($id)->descriptionAr] : null;
    }

    public static function unit(string $id): string
    {
        return MetricRegistry::has($id) ? MetricRegistry::get($id)->valueType : ValueType::MONEY;
    }

    public static function moreIsBetter(string $id): bool
    {
        return MetricRegistry::has($id) ? MetricRegistry::get($id)->higherIsBetter : self::MORE_IS_BETTER[$id] ?? true;
    }

    /** Whether its months add up to a longer span. */
    public static function adds(string $id): bool
    {
        return CompanyFigures::standsOnOneDay($id) ? false : ! MetricRegistry::has($id) || MetricRegistry::get($id)->aggregation === Aggregation::ADDITIVE;
    }

    /** @return list<string> over how long it can be read */
    public static function spans(string $id): array
    {
        return CompanyFigures::standsOnOneDay($id) ? [GoalSpan::DAY] : [GoalSpan::MONTH, GoalSpan::QUARTER, GoalSpan::TWELVE_MONTHS];
    }

    /** What kind of goal it makes, for the work a plan begins with. */
    public static function family(string $id): string
    {
        return match (true) {
            in_array($id, ['recurring_revenue', 'annual_recurring_revenue', 'active_subscriptions', 'subscribed_customers', 'revenue_per_subscribed_customer'], true) => 'subscriptions',
            in_array($id, ['gross_profit', 'margin_percent', 'operating_profit', 'net_profit'], true) => 'result',
            in_array($id, ['receivables', 'payables', 'cash', 'collection_rate', 'outstanding_balance'], true) => 'money',
            str_contains($id, 'expense') || str_contains($id, 'cost') => 'costs',
            str_starts_with($id, 'delivery') || str_starts_with($id, 'receipt') || str_starts_with($id, 'stock') || str_starts_with($id, 'inventory') => 'operations',
            default => 'sales',
        };
    }
}
