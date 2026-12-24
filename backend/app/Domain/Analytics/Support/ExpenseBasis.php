<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Models\AccountingEntryLine;
use Brick\Math\RoundingMode;

/**
 * Whether it is known what kind of expense every posting behind a figure is.
 *
 * Cost of sales, depreciation and the everyday expenses are told apart by the kind of the account
 * alone. Where Odoo does not say it and nobody here has had it approved, the kind is not known. Such a
 * posting is an expense all the same, so it stays in the total of all expenses and in the net profit.
 * It is in no figure of a known kind, and each of those says how much stands beside it.
 */
final class ExpenseBasis
{
    /** How many of the postings are to an account whose kind of expense is not known. */
    public const UNKNOWN = 'expenses_of_unknown_kind';

    /** What they come to, in the currency of the figure, where that is known without a rate. */
    public const AMOUNT = 'unclassified_expenses';

    private const CURRENCY = 'unclassified_expenses_currency';

    /** @return array<string, string> */
    public static function columns(string $alias = 'f'): array
    {
        $unknown = "FILTER (WHERE {$alias}.internal_group = 'expense' AND ".AccountingEntryLine::kindSql($alias).' IS NULL)';

        return [
            self::UNKNOWN => "COUNT(*) {$unknown}",
            self::AMOUNT => "SUM({$alias}.debit - {$alias}.credit) {$unknown}",
            // Of one currency, or of none that can be named.
            self::CURRENCY => "CASE WHEN MIN({$alias}.company_currency_code) {$unknown} = MAX({$alias}.company_currency_code) {$unknown} "
                ."THEN MIN({$alias}.company_currency_code) {$unknown} END",
        ];
    }

    /** @param  array<string, mixed>  $companions  what {@see columns()} came to beside the figure */
    public static function decide(Metric $metric, array $companions): Metric
    {
        $currency = $companions[self::CURRENCY] ?? null;
        $of = $metric->money()?->currency;

        return self::beside(
            $metric,
            (int) ($companions[self::UNKNOWN] ?? 0),
            $currency !== null && ($of === null || $of === $currency) ? Money::of((string) ($companions[self::AMOUNT] ?? 0), (string) $currency) : null,
        );
    }

    /**
     * A figure of a known kind, doubted for what stands beside it.
     *
     * @param  Money|null  $amount  what they come to, where the reader may see it
     */
    public static function beside(Metric $metric, int $postings, ?Money $amount): Metric
    {
        if ($postings === 0) {
            return $metric;
        }

        $said = self::said($postings, $amount);

        return $metric->doubted($said['en'], $said['ar'], [
            self::UNKNOWN => $postings,
            ...($amount === null ? [] : [self::AMOUNT => $amount->toResponseString(), self::CURRENCY => $amount->currency]),
        ]);
    }

    /** @return array{en: string, ar: string} */
    public static function said(int $postings, ?Money $amount = null): array
    {
        $sum = $amount === null ? null : $amount->amount->toScale(CurrencyPrecision::for($amount->currency), RoundingMode::HalfUp).' '.$amount->currency;

        return $postings === 1 ? [
            'en' => 'It is not known what kind of expense one of the postings of this period is'.($sum === null ? '' : ': '.$sum).'. It stands beside the '
                .'operating expenses and not in them, and it may be the cost of what was sold, or depreciation.',
            'ar' => 'لا يُعرف ما نوع المصروف في قيد واحد من قيود هذه الفترة'.($sum === null ? '' : '، ومبلغه '.$sum).'. وهو إلى جانب المصروفات '
                .'التشغيلية لا ضمنها، وقد يكون تكلفة ما بيع أو إهلاكاً.',
        ] : [
            'en' => 'It is not known what kind of expense '.$postings.' of the postings of this period are'.($sum === null ? '' : ', which come to '.$sum).'. They stand '
                .'beside the operating expenses and not in them, and some may be the cost of what was sold, or depreciation.',
            'ar' => 'لا يُعرف ما نوع المصروف في '.$postings.' من قيود هذه الفترة'.($sum === null ? '' : '، ومجموعها '.$sum).'. وهي إلى جانب '
                .'المصروفات التشغيلية لا ضمنها، وقد يكون بعضها تكلفة ما بيع أو إهلاكاً.',
        ];
    }
}
