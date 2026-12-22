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
 * Six, and that is the whole list, because a vocabulary that names findings nothing emits is a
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
     * The rule version in force changed part-way through the period.
     *
     * Reported rather than resolved. Blending two rates across a period by weighting them on the
     * days each was in force would be this platform inventing an apportionment the law may not
     * make, and the owner's standing rule forbids fabricating a figure. So the period says the law
     * moved inside it, names the date and both versions, and the estimate for that period is
     * withheld rather than guessed. A reader who needs the answer splits the period at the date
     * the finding gives them.
     */
    public const RULE_IN_FORCE_CHANGED_WITHIN_PERIOD = 'rule_in_force_changed_within_period';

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

    /** @var list<string> */
    public const ALL = [
        self::RECORDED_TAX_DIFFERS_FROM_RULE_IN_FORCE,
        self::RULE_IN_FORCE_CHANGED_WITHIN_PERIOD,
        self::SEVERAL_RULE_VERSIONS_COVER_THE_PERIOD,
        self::SALES_WITHOUT_A_DECIDED_RATE,
        self::PERIOD_PRECEDES_MIRRORED_HISTORY,
        self::PERIOD_PRECEDES_FORMATION,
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
            self::RULE_IN_FORCE_CHANGED_WITHIN_PERIOD => [
                'en' => 'A rule version took effect part-way through this period, so no single rate governed the whole of it. The change date and both versions are named, and no blended rate was computed.',
                'ar' => 'سرت نسخة قاعدة في أثناء هذه الفترة، فلم تحكمها نسبة واحدة بكاملها. وتاريخ التغيير وكلتا النسختين مذكوران، ولم تُحتسب نسبة مُمزَّجة.',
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
            default => [
                'en' => 'An unrecognised finding type. This is a defect in this platform, not a statement about the books.',
                'ar' => 'نوع نتيجة غير معروف. وهذا خلل في هذه المنصة لا بيان عن الدفاتر.',
            ],
        };
    }
}
