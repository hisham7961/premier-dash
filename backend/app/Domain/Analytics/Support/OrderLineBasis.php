<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use App\Models\SalesOrderItem;

/**
 * Whether a quantity counted off order lines may hold a down payment.
 *
 * Odoo says of each line whether it is one, and those lines are left out of every quantity. Of a line it
 * has not said it of, the product decides what can be concluded: {@see SalesOrderItem::mayBeADownPayment()}.
 * Such a line is counted, and the figure is an estimate that says how many there are. It is never withheld
 * for that, because a down payment carries one unit where it carries any.
 *
 * The cost of a sale is not posted on an order, so {@see CommercialBasis} has nothing to ask here.
 */
final class OrderLineBasis
{
    /** How many of the counted lines may be a down payment, and how many were counted. */
    public const UNANSWERED = 'order_lines_that_may_be_a_down_payment';

    public const COUNTED = 'order_lines_counted';

    /**
     * The aggregates {@see self::decide()} needs, over the lines the figure counts.
     *
     * @param  string  $lines  the table of the lines, or its alias
     * @param  string  $products  the alias their products are joined under
     * @return array<string, string>
     */
    public static function columns(string $lines = 'f', string $products = 'dim_product'): array
    {
        $counted = SalesOrderItem::physicalQuantityPredicate($lines);

        return [
            self::UNANSWERED => "COUNT(*) FILTER (WHERE {$counted} and ".SalesOrderItem::mayBeADownPayment($lines, $products).')',
            self::COUNTED => "COUNT(*) FILTER (WHERE {$counted})",
        ];
    }

    /** @param  array<string, mixed>  $companions */
    public static function decide(Metric $metric, array $companions): Metric
    {
        $unanswered = (int) ($companions[self::UNANSWERED] ?? 0);

        if ($unanswered === 0) {
            return $metric;
        }

        $counted = (int) ($companions[self::COUNTED] ?? 0);

        return $metric->doubted(
            ($counted === 1
                ? 'Odoo has not said whether the one order line behind this figure is a down payment. '
                : 'Odoo has not said of '.$unanswered.' of the '.$counted.' order lines behind this figure whether '
                    .($unanswered === 1 ? 'it is' : 'they are').' a down payment. ')
                .($unanswered === 1 ? 'It is' : 'They are').' counted, and a down payment is no goods. A reconciliation '
                .'of the order lines asks Odoo for it.',
            ($counted === 1
                ? 'لم يقل أودو هل بند الطلب الوحيد الذي خلف هذا الرقم دفعة مقدَّمة. وهو محسوب'
                : 'لم يقل أودو عن '.$unanswered.' من بنود الطلبات الـ'.$counted.' التي خلف هذا الرقم هل هي دفعة مقدَّمة. وهي محسوبة')
                .'، والدفعة المقدَّمة ليست بضاعة. ومطابقة بنود الطلبات تسأل أودو عن ذلك.',
            [self::UNANSWERED => $unanswered, self::COUNTED => $counted],
        );
    }

    /**
     * What is not known about order lines that are shown one by one.
     *
     * @return list<array{en: string, ar: string}>
     */
    public static function remarks(int $lines, int $unanswered): array
    {
        return $unanswered === 0 ? [] : [[
            'en' => ($lines === 1
                ? 'Odoo has not said whether this line is'
                : 'Odoo has not said of '.$unanswered.' of these '.$lines.' lines whether '.($unanswered === 1 ? 'it is' : 'they are'))
                .' a down payment. '.($unanswered === 1 ? 'It is' : 'They are').' for a service, or for a product not known here, and quantities '
                .'count '.($unanswered === 1 ? 'it' : 'them').'. A reconciliation of the order lines asks Odoo for it.',
            'ar' => ($lines === 1
                ? 'لم يقل أودو هل هذا البند دفعة مقدَّمة. وهو لخدمة أو لمنتج غير معروف هنا، والكميات تحسبه'
                : 'لم يقل أودو عن '.$unanswered.' من هذه البنود الـ'.$lines.' هل هي دفعة مقدَّمة. وهي لخدمة أو لمنتج غير معروف هنا، والكميات تحسبها')
                .'. ومطابقة بنود الطلبات تسأل أودو عن ذلك.',
        ]];
    }
}
