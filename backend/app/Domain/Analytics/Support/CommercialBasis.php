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

    /**
     * The two aggregates {@see self::decide()} needs, over the same rows the figure counts.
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
        ];
    }

    /**
     * Apply the three answers to a figure already summed.
     *
     * @param  array<string, mixed>  $companions
     */
    public static function decide(Metric $metric, array $companions): Metric
    {
        $unclassified = (int) ($companions[self::UNCLASSIFIED] ?? 0);

        if ($unclassified === 0) {
            return $metric;
        }

        $classified = (int) ($companions[self::CLASSIFIED] ?? 0);
        $meta = [...$metric->meta, self::UNCLASSIFIED => $unclassified, self::CLASSIFIED => $classified];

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

        if ($unclassified > $classified) {
            $all = $unclassified + $classified;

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

        // Part-way. The figure stands, badged, and `UnitBasis`' own sentence is kept where it had
        // one: two reasons for the same estimate are two things the reader needs, not a choice.
        $basis = trim(($metric->basis ?? '').' '.$unclassified.' of the '
            .($unclassified + $classified).' invoice lines behind this figure record no kind of '
            .'line, so one of them may be the cost of a sale rather than the sale. A '
            .'reconciliation of the invoice lines settles it.');

        $basisAr = trim(($metric->basisAr ?? '').' '.$unclassified.' من سطور الفواتير الـ'
            .($unclassified + $classified).' التي خلف هذا الرقم لا تسجّل نوع السطر، فقد يكون '
            .'أحدها تكلفة بيع لا البيع نفسه. ومطابقة سطور الفواتير تحسم ذلك.');

        return Metric::estimated($metric->value, $basis, $meta, $basisAr);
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
