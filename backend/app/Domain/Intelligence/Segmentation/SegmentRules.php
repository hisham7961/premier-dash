<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Segmentation;

use Tests\Unit\Intelligence\SegmentRulesTest;

/**
 * The rules that turn three scores into one segment.
 *
 * Ordered, and the first rule that matches wins. The table is exhaustive by construction —
 * every one of the 125 score combinations matches at least one rule, which
 * {@see SegmentRulesTest} proves by walking all of them — so no
 * customer is ever labelled "unclassified" because the author forgot a corner.
 *
 * These are the conventional recency/frequency/monetary bands used across retail analytics.
 * They were NOT derived from this business's own history, and the engine does not claim they
 * were. What makes them defensible here is that the cut points behind the scores are the
 * owner's ({@see RfmSettings}) and that every answer carries the rule that produced it, so a
 * label can be argued with rather than only believed.
 *
 * A segment name is a description of past purchasing, not a prediction and not a credit
 * opinion. "At risk" means the orders stopped, not that the customer will not pay.
 */
final class SegmentRules
{
    /**
     * @return list<array{
     *     id: string, label: string, label_ar: string, description: string, description_ar: string,
     *     recency: array{int, int}, frequency: array{int, int}, monetary: array{int, int}
     * }>
     */
    public static function all(): array
    {
        return [
            [
                'id' => 'champions',
                'label' => 'Champions',
                'label_ar' => 'الأفضل',
                'description' => 'Bought recently, buy often, and spend the most.',
                'description_ar' => 'اشتروا مؤخراً، ويشترون كثيراً، وينفقون الأكثر.',
                'recency' => [4, 5], 'frequency' => [4, 5], 'monetary' => [4, 5],
            ],
            [
                'id' => 'cannot_lose',
                'label' => 'Cannot lose',
                'label_ar' => 'لا يمكن خسارتهم',
                'description' => 'Were among the best buyers and have not ordered in a long time.',
                'description_ar' => 'كانوا من أفضل المشترين ولم يطلبوا منذ مدة طويلة.',
                'recency' => [1, 2], 'frequency' => [4, 5], 'monetary' => [4, 5],
            ],
            [
                'id' => 'loyal',
                'label' => 'Loyal',
                'label_ar' => 'الأوفياء',
                'description' => 'Order regularly and ordered recently enough.',
                'description_ar' => 'يطلبون بانتظام وكان آخر طلب قريباً بما يكفي.',
                'recency' => [3, 5], 'frequency' => [3, 5], 'monetary' => [1, 5],
            ],
            [
                'id' => 'new',
                'label' => 'New',
                'label_ar' => 'جدد',
                'description' => 'One order in the window, placed recently.',
                'description_ar' => 'طلب واحد خلال المدة، وقد تم مؤخراً.',
                'recency' => [5, 5], 'frequency' => [1, 1], 'monetary' => [1, 5],
            ],
            [
                'id' => 'big_spender',
                'label' => 'Big spender',
                'label_ar' => 'إنفاق كبير',
                'description' => 'Few orders, large ones, and still active.',
                'description_ar' => 'طلبات قليلة لكنها كبيرة، وما زالوا نشطين.',
                'recency' => [3, 5], 'frequency' => [1, 2], 'monetary' => [4, 5],
            ],
            [
                'id' => 'potential_loyalist',
                'label' => 'Potential loyalist',
                'label_ar' => 'وفاء محتمل',
                'description' => 'Ordered recently but not yet often.',
                'description_ar' => 'طلبوا مؤخراً لكن ليس كثيراً بعد.',
                'recency' => [4, 5], 'frequency' => [1, 2], 'monetary' => [1, 3],
            ],
            [
                'id' => 'needs_attention',
                'label' => 'Needs attention',
                'label_ar' => 'يحتاج متابعة',
                'description' => 'The last order is getting old and there were not many.',
                'description_ar' => 'آخر طلب بدأ يتقادم ولم تكن الطلبات كثيرة.',
                'recency' => [3, 3], 'frequency' => [1, 2], 'monetary' => [1, 3],
            ],
            [
                'id' => 'at_risk',
                'label' => 'At risk',
                'label_ar' => 'معرَّضون للفقدان',
                'description' => 'Used to order regularly, and nothing lately.',
                'description_ar' => 'كانوا يطلبون بانتظام، ولا شيء مؤخراً.',
                'recency' => [1, 2], 'frequency' => [3, 5], 'monetary' => [1, 5],
            ],
            [
                'id' => 'lost',
                'label' => 'Lost',
                'label_ar' => 'مفقودون',
                'description' => 'A single order, a long time ago.',
                'description_ar' => 'طلب واحد فقط، منذ مدة طويلة.',
                'recency' => [1, 1], 'frequency' => [1, 1], 'monetary' => [1, 5],
            ],
            [
                'id' => 'hibernating',
                'label' => 'Hibernating',
                'label_ar' => 'خاملون',
                'description' => 'Few orders and none of them recent.',
                'description_ar' => 'طلبات قليلة ولا شيء منها قريب.',
                'recency' => [1, 2], 'frequency' => [1, 2], 'monetary' => [1, 5],
            ],
        ];
    }

    /**
     * The first rule that admits these three scores.
     *
     * @return array{
     *     id: string, label: string, label_ar: string, description: string, description_ar: string,
     *     recency: array{int, int}, frequency: array{int, int}, monetary: array{int, int}
     * }
     */
    public static function match(int $recency, int $frequency, int $monetary): array
    {
        foreach (self::all() as $rule) {
            if (self::within($recency, $rule['recency'])
                && self::within($frequency, $rule['frequency'])
                && self::within($monetary, $rule['monetary'])) {
                return $rule;
            }
        }

        // Unreachable while the table stays exhaustive, and the test that walks all 125
        // combinations is what keeps it that way. Throwing beats inventing a label.
        throw new \LogicException("No segment rule covers R{$recency} F{$frequency} M{$monetary}.");
    }

    /** The rule written out, so the reader sees the condition and not only its name. */
    public static function condition(array $rule, bool $arabic = false): string
    {
        $parts = [];

        foreach (['recency' => ['R', 'حداثة'], 'frequency' => ['F', 'تكرار'], 'monetary' => ['M', 'قيمة']] as $key => [$en, $ar]) {
            [$from, $to] = $rule[$key];

            if ($from === 1 && $to === 5) {
                continue;
            }

            $label = $arabic ? $ar : $en;
            $parts[] = $from === $to ? "{$label} = {$from}" : "{$label} {$from}–{$to}";
        }

        if ($parts === []) {
            return $arabic ? 'أي درجات' : 'Any scores';
        }

        return implode($arabic ? ' و' : ' and ', $parts);
    }

    /** @param array{0: int, 1: int} $range */
    private static function within(int $score, array $range): bool
    {
        return $score >= $range[0] && $score <= $range[1];
    }
}
