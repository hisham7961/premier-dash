<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

/**
 * What kind of thing a historical audit finding is — the first of owner §11's seven attributes.
 *
 * A closed vocabulary, and closed for a reason that is easy to miss. §11 asks every finding to
 * record "finding type", and the obvious implementation is a free-text label written by whichever
 * check produced it. That label is then the only thing a reader can group, filter or count by, and
 * two checks that mean the same thing spell it differently within a release. Worse, a free-text
 * type is a place a sentence can be written — and a sentence about somebody's books, in a column
 * nobody validates, is how "possible duplicate" becomes "duplicate" becomes something that reads
 * as an accusation. A code with one bilingual description per code cannot drift that way.
 *
 * ## Only the types this engine can actually produce
 *
 * Those below are the whole list, because a vocabulary that names findings nothing emits is a
 * promise the payload does not keep. §11 enumerates seventeen areas of the books; the ledger
 * mechanics of those (duplicates, missing invoices, unreconciled payments) belong to the
 * deterministic ledger checks in `BooksAudit` (in `Domain\Intelligence\Audit`) and are registered
 * there, not here. What this module owns is the half that only it can answer: whether a past period
 * was judged against the law that applied *then*. Every type below is about that.
 *
 * ## None of these words is an accusation
 *
 * R11.26 forbids a finding worded as proof of fraud or misconduct, and the shortest way to keep
 * that true is for the vocabulary itself to contain no such word. Each code states a *condition*
 * and its description states what was compared — "the recorded tax differs from the rule in force",
 * never "tax was evaded". `FindingVocabularyTest` holds that from the other side, over both
 * languages.
 */
final class FindingType
{
    /**
     * The tax the books recorded for a period differs from what the rule version in force during
     * that period states.
     *
     * The finding is the difference and both figures, never a verdict about which side is right.
     * A business may have charged a rate a later version introduced, or the mirror may be
     * incomplete, or the pack may be wrong — and this engine can tell none of those apart.
     */
    public const RECORDED_TAX_DIFFERS_FROM_RULE_IN_FORCE = 'recorded_tax_differs_from_rule_in_force';

    /**
     * Several versions of one rule cover the period and nothing on record says which replaced which.
     *
     * A defect in the pack, not in the business. Versions of one rule ordinarily overlap — a
     * predecessor activated with no end date still "covers" every later year — and the recorded
     * supersession settles it, so that alone is never reported. This is the case where that link is
     * missing, which the registry will not produce and a data repair could. Every competing version
     * is listed, because picking one here would be this platform deciding which law applied by the
     * order rows came back in.
     */
    public const SEVERAL_RULE_VERSIONS_COVER_THE_PERIOD = 'several_rule_versions_cover_the_period';

    /**
     * Sales in the period that no rule version in force then covered.
     *
     * Not a tax discrepancy: it is base the estimate could not reach, reported as its own kind so
     * that it is never silently folded into a difference. §35's "missing is not zero" applies to
     * the denominator as much as to the figure.
     */
    public const SALES_WITHOUT_A_DECIDED_RATE = 'sales_without_a_decided_rate';

    /**
     * The period is wholly or partly earlier than the first document the mirror holds.
     *
     * Recorded as a finding rather than left out, because a from-formation sweep over a business
     * older than its Odoo database would otherwise report its earliest years as clean. A period
     * with no data is not a period with nothing wrong.
     */
    public const PERIOD_PRECEDES_MIRRORED_HISTORY = 'period_precedes_mirrored_history';

    /**
     * The entity's own recorded formation date is later than a period that was audited anyway.
     *
     * The caller asked for a window that reaches behind the business's own existence. Harmless, and
     * worth saying: a reader looking at an empty 2019 should be told the company did not exist
     * then rather than left to wonder whether the sync is broken.
     */
    public const PERIOD_PRECEDES_FORMATION = 'period_precedes_formation';

    /**
     * Suppliers charged tax that is at none of the rates in force then.
     *
     * Judged one tax of one document at a time. A supplier abroad may have charged the tax of its own
     * country, so this is something to look at and says nothing of whose mistake it is, or whether it is one.
     */
    public const PURCHASE_TAX_AT_NO_RATE_IN_FORCE = 'purchase_tax_at_no_rate_in_force';

    /** What was declared, assessed or posted for some days is not what the rules of then give for them. */
    public const TAX_ON_RECORD_DIFFERS_FROM_THE_RULES_OF_THEN = 'tax_on_record_differs_from_the_rules_of_then';

    /** The rules of then give an amount for some days, and nothing on record is about that tax and those days. */
    public const NOTHING_ON_RECORD_OF_A_TAX = 'nothing_on_record_of_a_tax';

    /** Whether tax was to be held back turns on where the supplier is, and nobody recorded that. */
    public const SUPPLIERS_WITHOUT_A_COUNTRY = 'suppliers_without_a_country';

    /**
     * The law of a year asked for something, and nothing on record says it was done.
     *
     * Never that it was not done: a company that kept no record here before last month did a great deal
     * nobody has written down.
     */
    public const NOTHING_SHOWS_A_DUTY_WAS_MET = 'nothing_shows_a_duty_was_met';

    /** What is on record says it was done, on a day after the last one the rules of then gave. */
    public const DUTY_MET_AFTER_ITS_LAST_DAY = 'duty_met_after_its_last_day';

    /** @var list<string> */
    public const ALL = [
        self::RECORDED_TAX_DIFFERS_FROM_RULE_IN_FORCE,
        self::SEVERAL_RULE_VERSIONS_COVER_THE_PERIOD,
        self::SALES_WITHOUT_A_DECIDED_RATE,
        self::PERIOD_PRECEDES_MIRRORED_HISTORY,
        self::PERIOD_PRECEDES_FORMATION,
        self::PURCHASE_TAX_AT_NO_RATE_IN_FORCE,
        self::TAX_ON_RECORD_DIFFERS_FROM_THE_RULES_OF_THEN,
        self::NOTHING_ON_RECORD_OF_A_TAX,
        self::SUPPLIERS_WITHOUT_A_COUNTRY,
        self::NOTHING_SHOWS_A_DUTY_WAS_MET,
        self::DUTY_MET_AFTER_ITS_LAST_DAY,
    ];

    public static function isKnown(string $type): bool
    {
        return in_array($type, self::ALL, true);
    }

    /**
     * What this kind of finding compares, in one bilingual sentence.
     *
     * Returned with the finding rather than held in a manual, for the reason `LedgerCheck::method()`
     * is: a reader told the rule in the same breath as the finding can disagree with the rule
     * rather than only with the number.
     *
     * @return array{en: string, ar: string}
     */
    public static function describe(string $type): array
    {
        return match ($type) {
            self::RECORDED_TAX_DIFFERS_FROM_RULE_IN_FORCE => [
                'en' => 'The tax recorded in the books for this period differs from the tax the rule version in force during this period states. Both figures are given; neither is asserted to be the correct one.',
                'ar' => 'تختلف الضريبة المسجَّلة في الدفاتر لهذه الفترة عن الضريبة التي تنص عليها نسخة القاعدة النافذة خلالها. وكلا الرقمين مذكور، ولا يُؤكَّد أيٌّ منهما بوصفه الصحيح.',
            ],
            self::SEVERAL_RULE_VERSIONS_COVER_THE_PERIOD => [
                'en' => 'More than one version of the same rule covers this period, and nothing on record says which of them replaced the other. This is a defect in the rule pack. Every competing version is listed, none was chosen, and no tax was compared.',
                'ar' => 'تغطي هذه الفترة أكثر من نسخة للقاعدة نفسها، ولا شيء مسجَّل يبيّن أيّها حلّت محل الأخرى. وهذا خلل في حزمة القواعد. وكل النسخ المتنازعة مذكورة، ولم تُختَر أيٌّ منها، ولم تُقارَن أي ضريبة.',
            ],
            self::SALES_WITHOUT_A_DECIDED_RATE => [
                'en' => 'Some sales in this period fell under no rate that the rules in force then decided. The amount is reported as base the estimate does not cover, and no difference was computed: it would have set tax on part of the sales against tax recorded on all of them.',
                'ar' => 'لم تقع بعض مبيعات هذه الفترة تحت أي نسبة قرّرتها القواعد النافذة حينها. ويُذكر المبلغ بوصفه وعاءً لا يغطيه التقدير، ولم يُحتسب فرق: إذ كان سيضع ضريبة جزء من المبيعات مقابل ضريبة مسجَّلة على كلها.',
            ],
            self::PERIOD_PRECEDES_MIRRORED_HISTORY => [
                'en' => 'This period ends before the earliest document the mirror holds for these companies, so none of it could be examined. It is not reported as clean.',
                'ar' => 'تنتهي هذه الفترة قبل أقدم مستند تحتفظ به النسخة المرآة لهذه الشركات، فتعذَّر فحص أي جزء منها. ولا تُذكر بوصفها سليمة.',
            ],
            self::PERIOD_PRECEDES_FORMATION => [
                'en' => 'This period ends before the formation date recorded for this legal entity, so there was no business to audit in it.',
                'ar' => 'تنتهي هذه الفترة قبل تاريخ التأسيس المسجَّل لهذا الكيان القانوني، فلم يكن ثمّة عمل يُدقَّق فيها.',
            ],
            self::PURCHASE_TAX_AT_NO_RATE_IN_FORCE => [
                'en' => 'Suppliers charged tax in this period that is at none of the rates the rules in force then state. The tax and what it was charged on are given. A supplier in another country may have charged the tax of that country. A purchase that carries no tax was not looked at.',
                'ar' => 'تقاضى مورّدون في هذه الفترة ضريبة ليست بأي من النسب التي تنص عليها القواعد النافذة حينها. ويُذكر مبلغ الضريبة والمبلغ الذي احتُسبت عليه. وقد يكون مورّد في بلد آخر قد تقاضى ضريبة ذلك البلد. ولم يُنظر في شراء لا يحمل ضريبة.',
            ],
            self::TAX_ON_RECORD_DIFFERS_FROM_THE_RULES_OF_THEN => [
                'en' => 'The amount on record of this tax for these days differs from what the rules in force then give when they are applied to the books. Both are given, and neither is said to be the right one. Less than one unit of the currency for each return is taken as rounding.',
                'ar' => 'يختلف المبلغ المسجَّل من هذه الضريبة لهذه الأيام عمّا تعطيه القواعد النافذة حينها عند تطبيقها على الدفاتر. ويُذكر المبلغان ولا يُقال أيّهما الصحيح. ويُعَدّ ما يقل عن وحدة واحدة من العملة لكل إقرار تقريباً.',
            ],
            self::NOTHING_ON_RECORD_OF_A_TAX => [
                'en' => 'The rules in force then give an amount of this tax for these days, and no return, assessment or entry about it is on record here. It may have been declared and paid without being recorded.',
                'ar' => 'تعطي القواعد النافذة حينها مبلغاً من هذه الضريبة لهذه الأيام، ولا يوجد هنا إقرار أو ربط أو قيد مسجَّل بشأنها. وقد تكون أُقرّ بها وسُدّدت دون أن يُسجَّل ذلك.',
            ],
            self::SUPPLIERS_WITHOUT_A_COUNTRY => [
                'en' => 'Some suppliers\' documents of this period name nobody whose country is on record, so it is not known whether tax was to be held back from them. They are left out of what the rules give.',
                'ar' => 'بعض مستندات المورّدين في هذه الفترة لا تذكر من سُجّل بلده، فلا يُعرف هل كان يجب استقطاع ضريبة منها. وهي مستبعَدة مما تعطيه القواعد.',
            ],
            self::NOTHING_SHOWS_A_DUTY_WAS_MET => [
                'en' => 'The law of this year asked for this, and nothing on record shows that it was done. It may have been done without being recorded here.',
                'ar' => 'طلب قانون هذه السنة هذا الأمر، ولا شيء في السجل يبيّن أنه أُنجز. وقد يكون أُنجز دون أن يُسجَّل هنا.',
            ],
            self::DUTY_MET_AFTER_ITS_LAST_DAY => [
                'en' => 'The record says this was done after the last day that the rules of that time gave for it. Both days are named.',
                'ar' => 'يقول السجل إن هذا أُنجز بعد آخر يوم حدّدته له قواعد ذلك الوقت. واليومان مذكوران.',
            ],
            default => [
                'en' => 'An unrecognised finding type. This is a defect in this platform, not a statement about the books.',
                'ar' => 'نوع نتيجة غير معروف. وهذا خلل في هذه المنصة لا بيان عن الدفاتر.',
            ],
        };
    }
}
