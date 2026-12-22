<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace;

use App\Domain\Legal\Rules\RulesInForce;
use App\Models\LegalRuleVersion;

/**
 * Whether a legal statement may be made definitively, made with stated doubt, or not made at all.
 *
 * §27's R27.17: the legal workspace *"may not state that something is required, permitted,
 * compliant or due unless the statement resolves to an approved rule version with a cited
 * source, and must downgrade to a sourced uncertainty or a named refusal otherwise."*
 *
 * ## Why this is a gate and not a guideline
 *
 * The temptation in an AI legal surface is to put this in the system prompt — *"only say
 * 'required' when you have a source"* — and the reason that fails is in the owner's own words:
 * *"never fabricate legal obligations, regulations, deadlines."* A prompt is a request. A model
 * that has been asked whether a licence is required, and that holds a plausible memory of the
 * answer, will answer. So the decision is taken here, in PHP, from the rule version's recorded
 * status and its citations, before the question of what to say arises — and the reading that
 * produced the answer carries the verdict out with it.
 *
 * This is the same shape as `FigureCheck`, deliberately: that class already decides which
 * numbers in an answer the application measured, and this one decides which claims in an answer
 * the application can source. A second, differently-shaped mechanism for the same job is how the
 * two come to disagree.
 *
 * ## Fail closed, in four places
 *
 * An absent rule version, a version that is not in force, a version in force with nothing cited
 * behind it, and a version with incomplete evidence each produce a *different* answer, and none
 * of them produces a definitive one. The order matters and is widest-first: a draft version with
 * no citations is reported as not in force, because that is the fact the curator has to fix
 * first, and telling them about the citations would send them to the wrong screen.
 *
 * `UNCERTAIN` is not a soft `GROUNDED`. It means the law is settled and *this entity's* evidence
 * is not, which is exactly the case §35's *"unknown is not compliant"* is about: a reader must
 * be able to tell "you do not owe this" from "we cannot see whether you owe this".
 */
final class GroundingGate
{
    /** The law is in force, cited, and the evidence behind the claim is complete. */
    public const GROUNDED = 'grounded';

    /** The law is in force and cited; this entity's own evidence is not complete. */
    public const UNCERTAIN = 'uncertain';

    /** Nothing may be stated. The reason names which of the three gaps it was. */
    public const REFUSED = 'refused';

    /** @var list<string> */
    public const STATES = [self::GROUNDED, self::UNCERTAIN, self::REFUSED];

    public const NO_RULE_VERSION = 'no_approved_rule_version';

    public const NOT_IN_FORCE = 'rule_version_not_in_force';

    public const NO_CITED_SOURCE = 'rule_version_cites_no_source';

    public const EVIDENCE_INCOMPLETE = 'evidence_incomplete';

    public const GROUNDED_REASON = 'approved_rule_version_with_cited_source';

    /**
     * Decide, from the record rather than from the sentence.
     *
     * `$citedSourceVersionIds` are the source versions this platform resolved for the rule
     * version — not strings a model produced and not a count it reported. An empty list is the
     * hallucinated-citation case R27.24 names as a failure mode, and it refuses here rather than
     * being caught downstream by a reader who notices the citation does not resolve.
     *
     * `$evidenceComplete` is the reading's own verdict on whether it could see everything the
     * rule asks about this entity. A reading that does not know passes `false`: the default for
     * an unanswered question is doubt, never confidence.
     *
     * `$governs` is the rules' own answer to whether this version is the law on the date the claim is
     * about ({@see RulesInForce::governs()}). Without it only an `active` version passes.
     *
     * @param  list<int>  $citedSourceVersionIds
     * @return array{state: string, reason: string, said: array{en: string, ar: string},
     *               rule_version_id: ?int, rule_version_status: ?string}
     */
    public static function decide(
        ?LegalRuleVersion $version,
        array $citedSourceVersionIds,
        bool $evidenceComplete,
        ?bool $governs = null,
    ): array {
        if (! $version instanceof LegalRuleVersion) {
            return self::verdict(self::REFUSED, self::NO_RULE_VERSION, null, null, [
                'en' => 'No approved rule version covers this, so nothing here states what is '
                    .'required, permitted, compliant or due.',
                'ar' => 'لا توجد نسخة قاعدة معتمدة تغطي هذا، فلا شيء هنا يقرّر ما هو مطلوب أو '
                    .'مسموح أو ممتثل أو مستحق.',
            ]);
        }

        // A claim about today made on a version that has been replaced is the "outdated law" failure
        // mode, and a status alone does not settle it: a version whose replacement is approved and
        // starts next year is `superseded` and still the law, and the replacement is `active` and is
        // not yet.
        if (! ($governs ?? $version->status === LegalRuleVersion::ACTIVE)) {
            $approved = $version->status === LegalRuleVersion::ACTIVE;

            return self::verdict(self::REFUSED, self::NOT_IN_FORCE, $version->id, $version->status, [
                'en' => $approved
                    ? 'The rule version behind this is approved and does not apply on this date, so the '
                        .'position cannot be stated from it.'
                    : 'The rule version behind this is recorded as '.$version->status
                        .' rather than in force, so the position cannot be stated from it.',
                'ar' => $approved
                    ? 'نسخة القاعدة خلف هذا معتمدة ولا تسري في هذا التاريخ، فلا يمكن تقرير الموقف منها.'
                    : 'نسخة القاعدة خلف هذا مسجَّلة بحالة غير السريان، فلا يمكن تقرير الموقف منها.',
            ]);
        }

        if ($citedSourceVersionIds === []) {
            return self::verdict(self::REFUSED, self::NO_CITED_SOURCE, $version->id, $version->status, [
                'en' => 'The rule version in force cites no source this platform holds, so there '
                    .'is nothing to show a reader who asks where the requirement comes from.',
                'ar' => 'نسخة القاعدة السارية لا تستند إلى مصدر تحتفظ به هذه المنصة، فلا شيء '
                    .'يُعرَض على قارئ يسأل من أين جاء الإلزام.',
            ]);
        }

        if (! $evidenceComplete) {
            return self::verdict(self::UNCERTAIN, self::EVIDENCE_INCOMPLETE, $version->id, $version->status, [
                'en' => 'The law is in force and sourced; this entity\'s own evidence is not '
                    .'complete, so the position is unknown rather than settled either way.',
                'ar' => 'القانون سارٍ وموثَّق بمصدره؛ أما دليل هذا الكيان فغير مكتمل، فالموقف '
                    .'غير معلوم لا مُقرَّر في أيٍّ من الاتجاهين.',
            ]);
        }

        return self::verdict(self::GROUNDED, self::GROUNDED_REASON, $version->id, $version->status, [
            'en' => 'Stated from an approved rule version in force with its source cited.',
            'ar' => 'مُقرَّر من نسخة قاعدة معتمدة سارية مع ذكر مصدرها.',
        ]);
    }

    /** Whether a verdict permits a definitive claim at all. */
    public static function permitsDefiniteClaim(array $verdict): bool
    {
        return ($verdict['state'] ?? null) === self::GROUNDED;
    }

    /**
     * @param  array{en: string, ar: string}  $said
     * @return array{state: string, reason: string, said: array{en: string, ar: string},
     *               rule_version_id: ?int, rule_version_status: ?string}
     */
    private static function verdict(
        string $state,
        string $reason,
        ?int $versionId,
        ?string $status,
        array $said,
    ): array {
        return [
            'state' => $state,
            'reason' => $reason,
            'said' => $said,
            'rule_version_id' => $versionId,
            'rule_version_status' => $status,
        ];
    }
}
