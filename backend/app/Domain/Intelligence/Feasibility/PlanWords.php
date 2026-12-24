<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/** The sentences of a feasibility: why a figure is not there, and what one rests on. */
final class PlanWords
{
    private const NAMED = 5;

    /** Why a figure is not there although every amount is known. `why` travels in the meta for whoever groups by it. */
    private const REASONS = [
        'no_rate_given' => [
            Unavailable::NOBODY_RECORDED_IT,
            'Nobody gave a rate to discount with, so there is no value of today. No usual rate is taken in its place.',
            'لم يحدد أحد معدل خصم، فلا توجد قيمة حالية. ولا يُستخدم معدل معتاد بدلاً عنه.',
        ],
        'never_within_the_plan' => [
            Unavailable::DATA_NOT_AVAILABLE,
            'The money does not come back within the months of this plan.',
            'لا يُسترد المال خلال أشهر هذه الخطة.',
        ],
        'nothing_was_out' => [
            Unavailable::DATA_NOT_AVAILABLE,
            'The project never has more money out than in, so there is nothing to pay back.',
            'لا يتجاوز الخارج الداخل في هذا المشروع في أي وقت، فلا يوجد ما يُسترد.',
        ],
        'never_covers_its_costs' => [
            Unavailable::DATA_NOT_AVAILABLE,
            'In the last months of the plan the sales still do not cover the costs.',
            'لا تغطي المبيعات التكاليف في الأشهر الأخيرة من الخطة.',
        ],
        'no_sales' => [
            Unavailable::DATA_NOT_AVAILABLE,
            'The plan has no sales.',
            'لا توجد مبيعات في الخطة.',
        ],
        'each_sale_loses' => [
            Unavailable::DATA_NOT_AVAILABLE,
            'What varies with the sales costs as much as they bring, so no turnover covers the fixed costs.',
            'تساوي التكاليف المتغيرة إيراد المبيعات أو تزيد عليه، فلا يوجد حجم مبيعات يغطي التكاليف الثابتة.',
        ],
        'nothing_put_in' => [
            Unavailable::DATA_NOT_AVAILABLE,
            'The plan puts no money in, so there is nothing to measure a return on.',
            'لا تتضمن الخطة مالاً مستثمراً، فلا يوجد ما يُقاس عليه العائد.',
        ],
        'one_direction' => [
            Unavailable::DATA_NOT_AVAILABLE,
            'The money of this plan only moves one way, so no rate brings it to nothing.',
            'يتحرك المال في هذه الخطة باتجاه واحد فقط، فلا يوجد معدل عائد داخلي.',
        ],
        'no_rate_within_reason' => [
            Unavailable::DATA_NOT_AVAILABLE,
            'No yearly rate between -99.99% and 1000% brings the plan to nothing, and a rate beyond them says nothing.',
            'لا يوجد معدل سنوي بين -99.99% و1000% يجعل قيمة الخطة صفراً، وما يتجاوز ذلك لا يدل على شيء.',
        ],
        'no_turning_point' => [
            Unavailable::DATA_NOT_AVAILABLE,
            'No change of this alone brings the figure to nothing.',
            'لا يؤدي تغيير هذا البند وحده إلى جعل الرقم صفراً.',
        ],
    ];

    /** @param array<string, mixed> $meta */
    public static function missing(string $why, array $meta = []): Metric
    {
        [$reason, $en, $ar] = self::REASONS[$why];

        return Metric::missing($reason, $en, $ar, ['why' => $why, ...$meta]);
    }

    /**
     * A figure that is missing because months of the plan are, with the lines and the months named.
     *
     * @param  array<int, array<string, string>>  $unknown
     */
    public static function unknown(ProjectPlan $plan, array $unknown): Metric
    {
        $names = [];

        foreach ($plan->lines as $line) {
            $names[$line->key] = $line->name ?? $line->key;
        }

        $byReason = $listed = [];
        ksort($unknown);

        foreach ($unknown as $month => $lines) {
            foreach ($lines as $line => $why) {
                $byReason[$why][$line][] = $month;
                $listed[] = ['line' => $line, 'month' => $month, 'why' => $why];
            }
        }

        $en = $ar = [];

        foreach ($byReason as $why => $lines) {
            [$saidEn, $saidAr] = self::unknownBecause($why, $plan);
            $en[] = $saidEn.' '.self::named($names, $lines, 'month', 'and more', ', ').'.';
            $ar[] = $saidAr.' '.self::named($names, $lines, 'الشهر', 'وغيرها', '، ').'.';
        }

        $noRate = array_intersect([MonthlyAmounts::NO_RATE, MonthlyAmounts::NO_RATE_DAY], array_keys($byReason)) !== [];

        return Metric::missing(
            $noRate ? Unavailable::MISSING_EXCHANGE_RATE : Unavailable::NOBODY_RECORDED_IT,
            implode(' ', $en), implode(' ', $ar),
            ['why' => array_key_first($byReason), 'unknown' => array_slice($listed, 0, 50)],
        );
    }

    /** A figure worked out of another one, which rests on the same as that one does. */
    public static function restingOn(Metric $other, Money|BigDecimal $value): Metric
    {
        return Metric::estimated($value, (string) $other->basis, basisAr: (string) $other->basisAr);
    }

    /** @return array{0: string, 1: string} */
    private static function unknownBecause(string $why, ProjectPlan $plan): array
    {
        return match ($why) {
            MonthlyAmounts::NO_RATE => [
                "There is no exchange rate to {$plan->currency} on {$plan->ratesOn} for:",
                "لا يوجد سعر صرف إلى {$plan->currency} بتاريخ {$plan->ratesOn} لـ:",
            ],
            MonthlyAmounts::NO_RATE_DAY => [
                "Nobody said the exchange rates of which day turn into {$plan->currency}:",
                "لم يُحدَّد يوم أسعار الصرف للتحويل إلى {$plan->currency} لـ:",
            ],
            MonthlyAmounts::NO_LIFE => [
                'Nobody said over how many months this outlay wears out:',
                'لم يُحدَّد عدد الأشهر التي يُوزَّع عليها هذا الإنفاق الاستثماري:',
            ],
            default => [
                'The plan has no amount for:',
                'لا يوجد مبلغ في الخطة لـ:',
            ],
        };
    }

    /**
     * @param  array<string, string>  $names
     * @param  array<string, list<int>>  $lines
     */
    private static function named(array $names, array $lines, string $month, string $more, string $comma): string
    {
        $said = [];

        foreach (array_slice($lines, 0, self::NAMED, true) as $line => $months) {
            $said[] = ($names[$line] ?? $line)." ({$month} ".implode($comma, array_slice($months, 0, self::NAMED))
                .(count($months) > self::NAMED ? $comma.$more : '').')';
        }

        return implode($comma, $said).(count($lines) > self::NAMED ? $comma.$more : '');
    }
}
