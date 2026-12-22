<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Legal\EntityClock;
use App\Domain\Legal\LegalFactKey;
use App\Models\ExpansionStudy;
use App\Models\LegalEntityFact;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * §19's recommendations, derived from recorded facts and citing every one of them — R19.19.
 *
 * *"Derive recommendations from the study's own user, company and activity facts and cite them: the
 * response lists the fact keys and ids it rested on, and facts whose provenance is ai_proposed are
 * excluded from the derivation."*
 *
 * ## Why every recommendation here is about the record and never about the law
 *
 * The owner's standing rule is that this platform never invents a legal obligation, a regulation or
 * a deadline. A recommendation engine is the single most tempting place to break that: "you should
 * register for VAT in the UAE" is the sentence a user wants, it is one line of code away from the
 * turnover band they typed, and it would be this platform asserting a statutory threshold nobody
 * published.
 *
 * So the recommendations are all of one kind: **what is missing from, or disagrees inside, the
 * record this study rests on**. An activity claimed and never verified. A market the study asks
 * about and the entity has no fact for. A headcount in the question that contradicts the headcount
 * on file. Each of those is true by inspection of rows this platform holds, each is actionable, and
 * none of them is a claim about what any law requires. The law is in the comparison matrix, which
 * reads approved rule versions and says `unknown` where there are none.
 *
 * ## The exclusion is structural, not a filter somebody remembered
 *
 * `LegalEntityFact::conclusive()` applies §15's standard per fact key — `verified` alone for the
 * activity and market kinds, `authoritative` for the rest — and `ai_proposed` is in neither list.
 * The derivation reads only through that scope. The proposals are then counted separately and
 * published as excluded, because a reader who cannot see that three facts were set aside will not
 * know to go and review them.
 *
 * ## Privacy
 *
 * A citation carries the fact's key, its row id and its provenance. It does not carry the value.
 * §32 keeps raw sensitive evidence out of ordinary responses, some fact kinds are sensitive, and a
 * citation does not need the value to be checkable — the fact's own route serves it under the
 * permission that gates it.
 */
final readonly class StudyRecommendations
{
    /** The study is about a company that does not exist, so there are no facts to rest on. */
    public const NOT_ABOUT_AN_ENTITY = 'not_about_an_entity';

    /** The entity exists and nobody has recorded a fact this derivation can read. */
    public const NO_FACTS_ON_RECORD = 'no_facts_on_record';

    /** Facts were read and the recommendations below rest on them. */
    public const DERIVED = 'derived';

    /** An activity or market is claimed and nobody has verified it — §15's standard. */
    public const VERIFY_A_CLAIMED_ACTIVITY = 'verify_a_claimed_activity';

    /** The study asks about a market the entity has no recorded fact for. */
    public const RECORD_THE_DECLARED_MARKETS = 'record_the_declared_markets';

    /** The headcount in the question and the headcount on file are different numbers. */
    public const RECONCILE_THE_HEADCOUNT = 'reconcile_the_headcount';

    /** Proposals are waiting for somebody, and none of them was read here. */
    public const REVIEW_THE_PROPOSED_FACTS = 'review_the_proposed_facts';

    /**
     * The fact kinds this derivation reads.
     *
     * The six §19's notes name, and no others. A derivation that read every kind would cite a
     * shareholder's nationality in support of a recommendation about warehousing, which is both
     * wrong and a privacy problem.
     */
    public const KINDS = [
        LegalFactKey::ACTUAL_ACTIVITY,
        LegalFactKey::MARKET,
        LegalFactKey::CUSTOMER_COUNTRY,
        LegalFactKey::SUPPLIER_COUNTRY,
        LegalFactKey::EMPLOYEE_COUNT,
        LegalFactKey::TAX_CLASSIFICATION,
    ];

    /**
     * Every recommendation this study's own facts support, with the rows each one rests on.
     *
     * @return array{
     *     state: string,
     *     reason: ?string,
     *     reason_ar: ?string,
     *     recommendations: list<array<string, mixed>>,
     *     facts_considered: list<array<string, mixed>>,
     *     facts_excluded: list<array<string, mixed>>,
     * }
     */
    public function for(
        ExpansionStudy $study,
        ExpansionProfile $profile,
        ?CarbonImmutable $asOf = null,
    ): array {
        if ($study->legal_entity_id === null) {
            return $this->nothingToRestOn(
                self::NOT_ABOUT_AN_ENTITY,
                'This study is about a company that does not exist yet, so nothing about it is on '
                .'file to suggest anything from. The comparison still answers from the published rules.',
                'تتناول هذه الدراسة شركة لم تُنشأ بعد، فلا شيء عنها على الملف يُقترح شيء استناداً '
                .'إليه. وتبقى المقارنة تجيب من القواعد المنشورة.',
            );
        }

        $entityId = (int) $study->legal_entity_id;
        $asOf ??= (new EntityClock)->date($study->loadMissing('legalEntity')->legalEntity);

        $considered = [];
        $byKind = [];

        foreach (self::KINDS as $kind) {
            $rows = LegalEntityFact::query()
                ->where('legal_entity_id', $entityId)
                ->ofKind($kind)
                ->conclusive($kind)
                ->standingOn($asOf)
                ->get(['id', 'fact_key', 'provenance']);

            $byKind[$kind] = $rows;

            foreach ($rows as $row) {
                $considered[] = $this->cite($row);
            }
        }

        // Read once and published, never read into a conclusion. A proposal is what a model put
        // forward, and §33 is explicit that an AI reviewer role is not human legal sign-off.
        $excluded = LegalEntityFact::query()
            ->where('legal_entity_id', $entityId)
            ->whereIn('fact_key', self::KINDS)
            ->proposals()
            ->current()
            ->get(['id', 'fact_key', 'provenance'])
            ->map(fn (LegalEntityFact $fact): array => $this->cite($fact))
            ->values()
            ->all();

        if ($considered === []) {
            $answer = $this->nothingToRestOn(
                self::NO_FACTS_ON_RECORD,
                'Nothing checked is on file about this company\'s activities, markets, employees '
                .'or tax classification, so nothing can be suggested from it. That does not mean '
                .'there is nothing to record.',
                'لا شيء متحقَّق منه على الملف عن أنشطة هذه الشركة أو أسواقها أو موظفيها أو تصنيفها '
                .'الضريبي، فلا يُقترح شيء استناداً إليه. وهذا لا يعني أنه لا يوجد ما يُسجَّل.',
            );

            $answer['facts_excluded'] = $excluded;
            $answer['recommendations'] = $this->proposalRecommendation($excluded);

            return $answer;
        }

        return [
            'state' => self::DERIVED,
            'reason' => null,
            'reason_ar' => null,
            'recommendations' => array_merge(
                $this->activityRecommendation($entityId, $asOf),
                $this->marketRecommendation($profile, $byKind),
                $this->headcountRecommendation($profile, $byKind),
                $this->proposalRecommendation($excluded),
            ),
            'facts_considered' => $considered,
            'facts_excluded' => $excluded,
        ];
    }

    /**
     * An activity claimed and never verified — §15's standard, stated as the gap it is.
     *
     * Not drawn from the conclusive set, because by construction there is nothing in it to draw
     * from: what this recommendation is about is a claim that did not reach the standard. So it
     * cites the asserted row, which is the row somebody has to go and check.
     *
     * @return list<array<string, mixed>>
     */
    private function activityRecommendation(int $entityId, CarbonImmutable $asOf): array
    {
        $claimed = LegalEntityFact::query()
            ->where('legal_entity_id', $entityId)
            ->whereIn('fact_key', LegalFactKey::NEEDS_VERIFICATION)
            ->whereIn('provenance', [LegalFactKey::OBSERVED, LegalFactKey::ASSERTED])
            ->standingOn($asOf)
            ->get(['id', 'fact_key', 'provenance']);

        if ($claimed->isEmpty()) {
            return [];
        }

        return [[
            'key' => self::VERIFY_A_CLAIMED_ACTIVITY,
            'statement' => 'Somebody stated an activity or a market of this company and nobody has '
                .'checked it against the licence. Until it is checked, every answer that would rest '
                .'on it stays unknown.',
            'statement_ar' => 'ذكر أحدهم نشاطاً أو سوقاً لهذه الشركة ولم يُطابَق مع الرخصة. وحتى '
                .'يُتحقَّق منه يبقى كل جواب يقوم عليه غير معروف.',
            'rests_on' => $claimed->map(fn (LegalEntityFact $fact): array => $this->cite($fact))
                ->values()->all(),
        ]];
    }

    /**
     * A market the study asks about and the entity has no fact for.
     *
     * The comparison between what was typed into the question and what is on file. Neither is wrong
     * — a study is allowed to ask about somewhere new — but a reader comparing the two should be
     * told which of their target markets this platform has no record of.
     *
     * @param  array<string, Collection<int, LegalEntityFact>>  $byKind
     * @return list<array<string, mixed>>
     */
    private function marketRecommendation(ExpansionProfile $profile, array $byKind): array
    {
        if ($profile->targetMarkets === []) {
            return [];
        }

        $onRecord = [];

        foreach ([LegalFactKey::MARKET, LegalFactKey::CUSTOMER_COUNTRY] as $kind) {
            if (($byKind[$kind] ?? null)?->isNotEmpty() === true) {
                $onRecord[$kind] = $byKind[$kind];
            }
        }

        if ($onRecord !== []) {
            return [];
        }

        return [[
            'key' => self::RECORD_THE_DECLARED_MARKETS,
            'statement' => 'This study names markets to sell into, and no checked market or customer '
                .'country is on file for the company. Recording them is what lets the duties of those '
                .'countries be answered.',
            'statement_ar' => 'تذكر هذه الدراسة أسواقاً للبيع فيها، ولا سوق ولا دولة عميل متحقَّق '
                .'منها على ملف الشركة. وتسجيلها هو ما يتيح الجواب عن واجبات تلك الدول.',
            // Deliberately empty: this recommendation rests on the ABSENCE of a fact, and citing
            // rows it did not read would be a citation that does not support it.
            'rests_on' => [],
            'declared_markets' => $profile->targetMarkets,
        ]];
    }

    /**
     * The headcount in the question against the headcount on file.
     *
     * @param  array<string, Collection<int, LegalEntityFact>>  $byKind
     * @return list<array<string, mixed>>
     */
    private function headcountRecommendation(ExpansionProfile $profile, array $byKind): array
    {
        $facts = $byKind[LegalFactKey::EMPLOYEE_COUNT] ?? null;

        if ($profile->headcount === null || $facts === null || $facts->isEmpty()) {
            return [];
        }

        return [[
            'key' => self::RECONCILE_THE_HEADCOUNT,
            'statement' => 'This study states a number of employees and the company\'s own file states '
                .'one too. Where they differ, the comparison answers for the number in this study.',
            'statement_ar' => 'تذكر هذه الدراسة عدد موظفين ويذكر ملف الشركة عدداً كذلك. وعند '
                .'اختلافهما تجيب المقارنة عن العدد الوارد في هذه الدراسة.',
            'rests_on' => $facts->map(fn (LegalEntityFact $fact): array => $this->cite($fact))
                ->values()->all(),
            'declared_headcount' => $profile->headcount,
        ]];
    }

    /**
     * That proposals were set aside, said out loud.
     *
     * @param  list<array<string, mixed>>  $excluded
     * @return list<array<string, mixed>>
     */
    private function proposalRecommendation(array $excluded): array
    {
        if ($excluded === []) {
            return [];
        }

        return [[
            'key' => self::REVIEW_THE_PROPOSED_FACTS,
            'statement' => 'The assistant put forward facts about this company and nobody has '
                .'reviewed them. None of them was used here; reviewing them may change what this '
                .'study can answer.',
            'statement_ar' => 'اقترح المساعد وقائع عن هذه الشركة ولم يراجعها أحد. ولم يُستعمل أيٌّ '
                .'منها هنا، وقد تغيّر مراجعتها ما تستطيع هذه الدراسة الإجابة عنه.',
            // Cited so a reviewer can open them, and named as excluded in the same breath.
            'rests_on' => [],
            'awaiting_review' => $excluded,
        ]];
    }

    /**
     * One fact, as a citation: what kind, which row, and to what standard it was recorded.
     *
     * The value is deliberately absent. §32 keeps raw sensitive evidence out of ordinary responses,
     * and a citation is checkable without it — the fact's own route serves the value under the
     * permission that gates it.
     *
     * @return array<string, mixed>
     */
    private function cite(LegalEntityFact $fact): array
    {
        return [
            'legal_entity_fact_id' => (int) $fact->id,
            'fact_key' => (string) $fact->fact_key,
            'provenance' => (string) $fact->provenance,
            'is_sensitive' => $fact->isSensitive(),
        ];
    }

    /**
     * @return array{
     *     state: string,
     *     reason: string,
     *     reason_ar: string,
     *     recommendations: list<array<string, mixed>>,
     *     facts_considered: list<array<string, mixed>>,
     *     facts_excluded: list<array<string, mixed>>,
     * }
     */
    private function nothingToRestOn(string $state, string $reason, string $reasonAr): array
    {
        return [
            'state' => $state,
            'reason' => $reason,
            'reason_ar' => $reasonAr,
            'recommendations' => [],
            'facts_considered' => [],
            'facts_excluded' => [],
        ];
    }
}
