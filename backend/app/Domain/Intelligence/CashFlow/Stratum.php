<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

/**
 * What kind of thing a cash figure is. V3 §35's central demand, made structural.
 *
 * §35: *"Distinguish: actual cash balance; confirmed future cash obligation; expected cash flow;
 * assumed cash flow."* and *"Never present projected cash as actual cash."* A cash flow forecast
 * is the one report where those four get mixed without anybody noticing, because they all come out
 * as money with a date beside it and a spreadsheet will happily add them into a single closing
 * balance. The forecast that says a business has 40,000 next month is useless unless the reader can
 * tell how much of it is in the bank, how much is owed under a signed invoice, how much rests on a
 * customer's measured habits, and how much rests on somebody's plan.
 *
 * So every figure in this module carries one of these, nothing is summed across strata without the
 * breakdown travelling with the total, and a closing balance always names what went into it.
 *
 * The order is deliberate: each stratum rests on the one before it and adds an assumption. A reader
 * who trusts only the first line is reading a fact about the books.
 */
final class Stratum
{
    /**
     * Money in a bank or cash account, as the posted ledger has it.
     *
     * The strongest claim in the module, and still not a bank statement balance: it is the balance
     * recorded in Odoo, which differs from the bank's own whenever something is unreconciled. That
     * caveat is inherited from `FinanceMetrics::cashPosition()` and repeated wherever this is shown.
     */
    public const ACTUAL = 'actual';

    /**
     * An obligation or entitlement already recorded, on the date the record itself gives.
     *
     * An open customer invoice due on the 14th; a supplier bill due on the 20th; a confirmed
     * purchase order with a planned date. The amount is on a document somebody signed, and the date
     * is the document's own. What it does *not* claim is that the money will move on that day.
     */
    public const CONFIRMED = 'confirmed';

    /**
     * A confirmed amount on a date moved by something measured.
     *
     * The invoice is real and the amount is real; the date has been shifted by how late this
     * company's customers have actually paid, measured from settled invoices in its own ledger.
     * Nothing here is forecast in the statistical sense — no amount is projected — but the timing
     * is an estimate and is labelled as one.
     */
    public const EXPECTED = 'expected';

    /**
     * A figure resting on an assumption nobody has measured.
     *
     * A recurring cost assumed to recur; an owner's own planned receipt or payment; a scenario
     * multiplier. Legitimate in a forecast and never mixed into the rest without saying so.
     */
    public const ASSUMED = 'assumed';

    /** Weakest claim last, which is the order a reader should audit them in. */
    public const ALL = [self::ACTUAL, self::CONFIRMED, self::EXPECTED, self::ASSUMED];

    /**
     * What each one means, in both languages, for the payload rather than only for this file.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    public static function definitions(): array
    {
        return [
            self::ACTUAL => [
                'en' => 'Money in a bank or cash account according to the posted ledger. This is the '
                    .'balance recorded in Odoo, not a bank statement balance: the two differ '
                    .'whenever something is unreconciled.',
                'ar' => 'نقد في حساب بنكي أو صندوق بحسب القيود المرحَّلة. وهو الرصيد المسجَّل في أودو '
                    .'لا رصيد كشف الحساب البنكي: والاثنان يختلفان كلما بقي شيء غير مطابَق.',
            ],
            self::CONFIRMED => [
                'en' => 'An amount on a document already recorded — an open invoice, a bill, a '
                    .'confirmed purchase order — on the date that document itself gives. The amount '
                    .'is signed for; the date is a due date, not a promise that the money moves then.',
                'ar' => 'مبلغ على مستند مسجَّل فعلاً — فاتورة مفتوحة أو مطالبة أو طلب شراء مؤكَّد — '
                    .'في التاريخ الذي يحمله المستند نفسه. المبلغ متعاقَد عليه، والتاريخ تاريخ '
                    .'استحقاق لا وعد بحركة النقد فيه.',
            ],
            self::EXPECTED => [
                'en' => 'A confirmed amount on a date moved by something measured: how late this '
                    .'company\'s customers have actually paid, taken from settled invoices in its '
                    .'own ledger. The amount is real; the timing is an estimate.',
                'ar' => 'مبلغ مؤكَّد في تاريخ أُزيح بناءً على قياس: كم تأخّر عملاء هذه الشركة فعلاً '
                    .'في السداد، مأخوذاً من فواتير مسدَّدة في قيودها. المبلغ حقيقي والتوقيت تقدير.',
            ],
            self::ASSUMED => [
                'en' => 'A figure resting on an assumption nobody has measured — a cost assumed to '
                    .'recur, a planned receipt somebody entered, a scenario. Shown apart from the '
                    .'rest and never folded into it silently.',
                'ar' => 'رقم قائم على افتراض لم يُقَس — تكلفة يُفترض تكرارها، أو مقبوض مخطَّط أدخله '
                    .'أحدهم، أو سيناريو. يُعرض منفصلاً ولا يُدمج في غيره بصمت.',
            ],
        ];
    }

    /** Short labels, for a column header rather than a tooltip. */
    public static function labels(): array
    {
        return [
            self::ACTUAL => ['en' => 'Actual', 'ar' => 'فعلي'],
            self::CONFIRMED => ['en' => 'Confirmed', 'ar' => 'مؤكَّد'],
            self::EXPECTED => ['en' => 'Expected', 'ar' => 'متوقَّع'],
            self::ASSUMED => ['en' => 'Assumed', 'ar' => 'مفترَض'],
        ];
    }

    public static function valid(string $stratum): bool
    {
        return in_array($stratum, self::ALL, true);
    }

    /**
     * How far down the list a stratum sits: 0 is the strongest claim.
     *
     * A statement made of several strata is only as strong as its weakest, which is what this
     * orders so a payload can say so without a reader working it out.
     */
    public static function rank(string $stratum): int
    {
        $rank = array_search($stratum, self::ALL, true);

        return $rank === false ? count(self::ALL) : $rank;
    }

    /**
     * The weakest claim among those given — what a total made of them may honestly be called.
     *
     * @param  list<string>  $strata
     */
    public static function weakest(array $strata): string
    {
        $weakest = self::ACTUAL;

        foreach ($strata as $stratum) {
            if (self::valid($stratum) && self::rank($stratum) > self::rank($weakest)) {
                $weakest = $stratum;
            }
        }

        return $weakest;
    }
}
