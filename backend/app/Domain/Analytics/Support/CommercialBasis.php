<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

use App\Models\InvoiceItem;

/**
 * Whether a quantity counted off invoice lines is a quantity of goods, or a number nobody checked.
 *
 * `InvoiceItem::commercialLines()` asks Odoo's own question — *is this a line of the document* —
 * and it is right. What it cannot do is answer it where Odoo never said. `COMMERCIAL_LINE_KINDS` is
 * `[null, 'product']`, and that null is deliberate and load-bearing: a row this mirror cannot
 * classify is **counted**, because excluding it would empty every quantity in the application on an
 * Odoo too old to answer the field and on every row written before this mirror asked for it.
 *
 * So the correction is in the code and the data has not caught up, and the figure that comes out is
 * not slightly wrong. Where stock is valued at invoicing, Odoo posts the cost of a sale onto the
 * invoice as two further rows carrying the same product **and the same quantity**, so one sale of
 * ten arrives as three rows of ten and the published figure is thirty. The pair is equal and
 * opposite in money, which is why no total ever disagreed and why this survived a correction that
 * was otherwise complete.
 *
 * **The defect is not a factor of three.** It is a quantity that is unknown being published as a
 * fact. This class is the one place that says so, for every reader that counts units off these
 * rows — the owner's own instruction: *one authoritative shared commercial-line classification and
 * aggregation policy*.
 *
 * ## Three answers, and the middle one is the useful one
 *
 * - **Every row classified.** The figure stands as it is. This is what a mirror looks like after one
 *   reconciliation of the invoice lines, and what a new installation looks like from the start.
 * - **No row classified, or fewer than are not.** `unavailable`. Thirty is not an estimate of ten:
 *   there is no basis on which to call it approximately anything, because the mirror cannot tell
 *   which of the three rows is the sale. §59's rule — never represent unavailable information as a
 *   figure — and the owner's own: *present an honest unavailable state rather than inventing a
 *   value.* One classified line used to be enough to publish the thirty with a remark beside it.
 * - **As many classified as not, or more.** `estimated`, naming how many could not be. A mirror
 *   part-way through a pass is in this state, and so is one whose older history predates the field;
 *   the figure is mostly right and saying nothing about the rest would be the same lie in smaller
 *   print.
 *
 * ## The other question: whether a line is a down payment
 *
 * A down payment is a line of its document and moved no goods, and Odoo says which lines are one. Where
 * it has not said, the line is counted, as {@see InvoiceItem::physicalQuantityPredicate()} explains, and
 * the figure is `estimated` for it. It is never withheld for that alone: such a line carries one unit
 * where it carries any, so the figure can be a few units too high and not several times what was sold.
 *
 * ## Why it runs after {@see UnitBasis} and not before
 *
 * Both demote the same figure and the last one to speak owns the sentence. Classification is the
 * more fundamental refusal — a quantity whose rows might be cost postings is not worth converting —
 * so it speaks last, and where it only has an estimate to add it keeps `UnitBasis`' own basis and
 * appends to it rather than replacing it.
 */
final class CommercialBasis
{
    /** How many of the counted rows carry no kind, and how many do. */
    public const UNCLASSIFIED = 'unclassified_rows';

    public const CLASSIFIED = 'classified_rows';

    /** How many of the rows of a known kind carry no answer to whether they are a down payment. */
    public const UNANSWERED = 'rows_without_a_down_payment_answer';

    private const COUNTED = [self::UNCLASSIFIED, self::CLASSIFIED, self::UNANSWERED];

    /**
     * The aggregates {@see self::decide()} needs, over the same rows the figure counts.
     *
     * `$rows` is the caller's own predicate, for `UnitBasis::columns()`' reason: a measure reading
     * only credit notes must not count an unrelated line's missing kind against itself.
     *
     * @return array<string, string>
     */
    public static function columns(string $alias = 'f', string $rows = 'true'): array
    {
        return [
            self::UNCLASSIFIED => "COUNT(*) FILTER (WHERE ({$rows}) and {$alias}.display_type is null)",
            self::CLASSIFIED => "COUNT(*) FILTER (WHERE ({$rows}) and {$alias}.display_type is not null)",
            self::UNANSWERED => "COUNT(*) FILTER (WHERE ({$rows}) and {$alias}.display_type is not null and {$alias}.is_downpayment is null)",
        ];
    }

    /**
     * Whether a line behind this figure may be the cost of a sale, so that the figure could be several
     * times what was sold and the way it moved could come from that alone.
     */
    public static function mayHoldCosts(Metric $metric): bool
    {
        return (int) ($metric->meta[self::UNCLASSIFIED] ?? 0) > 0;
    }

    /**
     * What was counted about the lines behind these figures together, for a figure worked out from them.
     *
     * @return array<string, int>
     */
    public static function countedBehind(Metric ...$figures): array
    {
        $counted = [];

        foreach (self::COUNTED as $what) {
            $counted[$what] = array_sum(array_map(static fn (Metric $figure): int => (int) ($figure->meta[$what] ?? 0), $figures));
        }

        return array_filter($counted);
    }

    /**
     * Apply the three answers to a figure already summed.
     *
     * @param  array<string, mixed>  $companions
     */
    public static function decide(Metric $metric, array $companions): Metric
    {
        $unclassified = (int) ($companions[self::UNCLASSIFIED] ?? 0);
        $unanswered = (int) ($companions[self::UNANSWERED] ?? 0);

        if ($unclassified + $unanswered === 0) {
            return $metric;
        }

        $classified = (int) ($companions[self::CLASSIFIED] ?? 0);
        $meta = [
            ...$metric->meta,
            ...($unclassified === 0 ? [] : [self::UNCLASSIFIED => $unclassified, self::CLASSIFIED => $classified]),
            ...($unanswered === 0 ? [] : [self::UNANSWERED => $unanswered]),
        ];

        /*
         * A figure already refused has no value to estimate from.
         *
         * `Metric::estimated()` takes `Money|BigDecimal|int` and an unavailable metric's value is
         * null, so without this the part-classified branch below threw a TypeError and the whole
         * purchased-products tab answered 500 — for a customer billed the same product in two unit
         * categories while the mirror was part-way through the very resynchronisation the other
         * branch tells the owner to run. {@see UnitBasis::decide()} guards the same way.
         *
         * The earlier refusal is kept rather than replaced: both sentences are true, and the one
         * already written is the more specific of the two. The counts still go into its meta, so
         * what this class learned is not lost to the reader who asks why.
         */
        if (! $metric->isAvailable()) {
            return $metric->withMeta($meta);
        }

        $all = $unclassified + $classified;

        if ($unclassified > $classified) {
            return Metric::unavailable(
                Unavailable::LINES_NOT_CLASSIFIED,
                ($classified === 0
                    ? 'None of the '.$all.' invoice '.($all === 1 ? 'line' : 'lines').' behind this figure records'
                    : $unclassified.' of the '.$all.' invoice lines behind this figure do not record')
                .' what kind of line Odoo said it was. Any of them may be the cost of a sale rather than '
                .'the sale, so their sum could be several times what was sold. A reconciliation of the '
                .'invoice lines settles it, not an incremental synchronisation.',
                $meta,
                ($classified === 0
                    ? 'لا يحمل أيٌّ من سطور الفواتير الـ'.$all.' التي خلف هذا الرقم'
                    : $unclassified.' من سطور الفواتير الـ'.$all.' التي خلف هذا الرقم لا تحمل')
                .' نوع السطر الذي قاله أودو. وقد يكون أيٌّ منها تكلفة بيع لا البيع نفسه، فقد يبلغ '
                .'مجموعها أضعاف ما بيع. ومطابقة سطور الفواتير تحسم ذلك، لا المزامنة التزايدية.',
            );
        }

        // Part-way. The figure stands, badged, beside whatever `UnitBasis` already said of it.
        if ($unclassified > 0) {
            $metric = $metric->doubted(
                $unclassified.' of the '.$all.' invoice lines behind this figure record no kind of '
                    .'line, so one of them may be the cost of a sale rather than the sale. A '
                    .'reconciliation of the invoice lines settles it.',
                $unclassified.' من سطور الفواتير الـ'.$all.' التي خلف هذا الرقم لا تسجّل نوع السطر، فقد يكون '
                    .'أحدها تكلفة بيع لا البيع نفسه. ومطابقة سطور الفواتير تحسم ذلك.',
            );
        }

        if ($unanswered > 0) {
            $metric = $metric->doubted(
                ($all === 1
                    ? 'Odoo has not said whether the one invoice line behind this figure is a down payment. It is'
                    : 'Odoo has not said of '.$unanswered.' of the '.$all.' invoice lines behind this figure '
                        .'whether they are a down payment. They are')
                    .' counted as goods, and a down payment is not one. A reconciliation of the invoice lines asks Odoo for it.',
                ($all === 1
                    ? 'لم يقل أودو هل سطر الفاتورة الوحيد الذي خلف هذا الرقم دفعة مقدَّمة. وهو محسوب'
                    : 'لم يقل أودو عن '.$unanswered.' من سطور الفواتير الـ'.$all.' التي خلف هذا الرقم هل هي دفعة '
                        .'مقدَّمة. وهي محسوبة')
                    .' بضاعةً، والدفعة المقدَّمة ليست بضاعة. ومطابقة سطور الفواتير تسأل أودو عن ذلك.',
            );
        }

        return $metric->withMeta($meta);
    }

    /**
     * What is not known about invoice lines that are shown or counted as lines, and not added up.
     *
     * The amounts on them are right either way: the two halves of a cost cancel each other out, and a down
     * payment is revenue. It is the number of lines that may be too high, and each quantity beside them.
     *
     * @return list<array{en: string, ar: string}>
     */
    public static function remarks(int $lines, int $unclassified, int $unanswered = 0): array
    {
        return [
            ...($unclassified === 0 ? [] : [[
                'en' => ($lines === 1
                    ? 'Odoo has not said what kind of line this is. '
                    : 'Odoo has not said what kind of line '.$unclassified.' of these '.$lines.' lines '.($unclassified === 1 ? 'is' : 'are').'. ')
                    .($unclassified === 1 ? 'It' : 'Any of them').' may be the cost of a sale and not a sale: Odoo posts that cost on the '
                    .'invoice as two more lines with the same product and the same quantity. The amounts are right, because the two cancel '
                    .'each other out, and fewer lines may have been sold than are counted here. A reconciliation of the invoice lines settles it.',
                'ar' => ($lines === 1
                    ? 'لم يقل أودو ما نوع هذا البند. وقد يكون'
                    : 'لم يقل أودو ما نوع '.$unclassified.' من هذه البنود الـ'.$lines.'. وقد يكون أيٌّ منها').' تكلفة بيع لا بيعاً، فأودو يقيّد '
                    .'التكلفة على الفاتورة ببندين آخرين بالمنتج نفسه والكمية نفسها. والمبالغ صحيحة لأن البندين يلغي أحدهما الآخر، وقد تكون '
                    .'البنود المبيعة أقل من المعدودة هنا. ومطابقة سطور الفواتير تحسم ذلك.',
            ]]),
            ...($unanswered === 0 ? [] : [[
                'en' => ($lines === 1
                    ? 'Odoo has not said whether this line is'
                    : 'Odoo has not said of '.$unanswered.' of these '.$lines.' lines whether '.($unanswered === 1 ? 'it is' : 'they are'))
                    .' a down payment. Quantities count '.($unanswered === 1 ? 'it' : 'them').' as goods, and are shown as estimates for that reason.',
                'ar' => ($lines === 1
                    ? 'لم يقل أودو هل هذا البند دفعة مقدَّمة. والكميات تحسبه'
                    : 'لم يقل أودو عن '.$unanswered.' من هذه البنود الـ'.$lines.' هل هي دفعة مقدَّمة. والكميات تحسبها')
                    .' بضاعةً، ولذلك تُعرض على أنها تقديرية.',
            ]]),
        ];
    }

    /**
     * The predicate the figure itself is filtered by, for a caller writing its own SQL.
     *
     * Named here rather than repeated, so that the rows this class counts are the rows the figure
     * counts. {@see InvoiceItem::commercialLineCondition()} is the query-builder form of the same
     * rule.
     */
    public static function countedKinds(): array
    {
        return InvoiceItem::COMMERCIAL_LINE_KINDS;
    }
}
