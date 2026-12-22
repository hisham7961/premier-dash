<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

/**
 * How much a historical finding rests on, which is owner §11's "confidence" — and deliberately not
 * a number.
 *
 * ## Why there is no percentage here
 *
 * `LegalRuleVersion` already settled this argument once, at the schema:
 * `legal_rule_versions_confidence_is_a_proposal` refuses a confidence score on a human-authored
 * rule, "because a number attached to a reviewed rule reads as a measurement of how true the law
 * is, which is not a thing this platform can measure". A confidence percentage on a *finding* is
 * the same claim one step downstream. "This discrepancy is 87% likely" is a sentence nothing in
 * this engine could compute: the inputs are a ledger sum and an approved rate, both exact, and the
 * uncertainty is entirely in whether the mirror is complete and whether the pack is right — neither
 * of which has a distribution.
 *
 * So the vocabulary says **what the finding rests on**, which is a fact about the finding, rather
 * than **how true it is**, which would be a guess about the world. A reader can act on the first.
 *
 * ## The three, in descending order of what would have to be wrong
 *
 * They are ordered, and the order is the point: `ARITHMETIC` is wrong only if the ledger is wrong,
 * `RULE_APPLIED` is wrong if the ledger is wrong *or* the approved pack is, and
 * `INCOMPLETE_EVIDENCE` is wrong if either of those is, *or* if the missing part would have changed
 * the answer. Nothing multiplies or averages them, for the reason `RiskSeverityTest` holds about
 * severity and likelihood: a product of two judgements stops being either of them.
 */
final class FindingConfidence
{
    /**
     * Arithmetic over figures the source posted, and nothing else.
     *
     * A coverage gap, a date comparison, a count. As certain as the mirror is, and no
     * interpretation stands between the data and the finding.
     */
    public const ARITHMETIC = 'arithmetic';

    /**
     * An approved rule version, evaluated against figures the source posted.
     *
     * The finding is reproducible — the same rule version against the same rows gives the same
     * answer — but it rests on the pack being a correct statement of the law, which is the
     * curator's responsibility and not this engine's. Every finding of this confidence names the
     * rule version, so a reader who doubts it can go and read what it cites.
     */
    public const RULE_APPLIED = 'rule_applied';

    /**
     * Part of what the finding would need is not on record, and the gap is named.
     *
     * Not a weaker version of the other two: a finding here is a *candidate for review*, and the
     * missing evidence travels with it. §35's rule that unknown is never converted to
     * not-applicable is what this value exists to carry — a check that ran on half the data has
     * found half an answer, and saying so is the whole of its value.
     */
    public const INCOMPLETE_EVIDENCE = 'incomplete_evidence';

    /** @var list<string> Ordered: most self-contained first. */
    public const ALL = [self::ARITHMETIC, self::RULE_APPLIED, self::INCOMPLETE_EVIDENCE];

    public static function isKnown(string $confidence): bool
    {
        return in_array($confidence, self::ALL, true);
    }

    /** @return array{en: string, ar: string} */
    public static function describe(string $confidence): array
    {
        return match ($confidence) {
            self::ARITHMETIC => [
                'en' => 'Arithmetic over figures the accounting source posted. No rule and no interpretation stands between the data and this finding.',
                'ar' => 'حساب على أرقام رحّلها المصدر المحاسبي. ولا تقف قاعدة ولا تفسير بين البيانات وهذه النتيجة.',
            ],
            self::RULE_APPLIED => [
                'en' => 'An approved rule version applied to figures the accounting source posted. Reproducible against that version, and no stronger than the version itself.',
                'ar' => 'نسخة قاعدة معتمَدة مطبَّقة على أرقام رحّلها المصدر المحاسبي. قابلة لإعادة الإنتاج مقابل تلك النسخة، ولا تقوى عليها.',
            ],
            self::INCOMPLETE_EVIDENCE => [
                'en' => 'Part of the evidence this finding would need is not on record. It is a candidate for review, and what is missing is named with it.',
                'ar' => 'جزء من الدليل الذي تحتاجه هذه النتيجة غير مسجَّل. وهي مرشَّحة للمراجعة، والناقص مذكور معها.',
            ],
            default => [
                'en' => 'An unrecognised confidence value. This is a defect in this platform.',
                'ar' => 'قيمة ثقة غير معروفة. وهذا خلل في هذه المنصة.',
            ],
        };
    }
}
