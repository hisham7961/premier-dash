<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Argument;
use App\Domain\Ai\Tools\LegalGround;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Domain\Legal\Workspace\ObligationReading;
use App\Domain\Support\PeriodName;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use Illuminate\Support\Collection;

/**
 * "What is upcoming and what is overdue?" — three lists, and the third is not optional.
 *
 * §27's R27.8. `ObligationReading` returns `overdue`, `upcoming` and `undecided`, and the third
 * is the one this tool exists to protect: an obligation whose applicability or compliance could
 * not be evaluated is reported as unknown, never dropped from the list and never counted as met.
 * The direction written to the model says so in the imperative, because a model given two tidy
 * lists and one awkward one will summarise the two.
 *
 * ## Grounding, per answer rather than per row
 *
 * Every row already carries the rule version that determined it — the engine wrote it down. What
 * {@see LegalGround::decide()} settles here is whether the *answer* may be stated definitively, and it may not
 * while anything is undecided: the honest sentence is then "these are due, and these could not be
 * evaluated", not "you have three filings due". `uncertain` is the verdict for that, and it is a
 * different thing from `refused`.
 *
 * ## Confidential, because each line says whose duty it is
 *
 * A duty shown without its entity is one entity's position read as another's, so the name is on
 * every line and the minimiser learns it. The curator's free-text description of a piece of evidence
 * is left behind in the reading, because free text is where a name ends up.
 */
final class LegalObligationsTool implements AiTool
{
    /** The longest horizon the model may ask for, in days. Two years of filings is a list. */
    private const MOST_DAYS = 730;

    /** As many duties as an answer lists; the three counts beside them are of all there are. */
    private const MOST_ROWS = 40;

    public function __construct(
        private readonly ObligationReading $obligations,
        private readonly RulesInForce $rules,
    ) {}

    public function key(): string
    {
        return 'legal_obligations';
    }

    public function purpose(): string
    {
        return 'Lists what the legal entities in scope owe: obligations already overdue, those '
            .'falling due within a horizon, and those whose applicability or compliance this '
            .'platform could not evaluate. Each carries its due date, its status, the rule '
            .'version that determined it and the evidence held against it. The third list is part '
            .'of the answer: name it and say how many are in it. An obligation in it is unknown — '
            .'not satisfied, not exempt, and not safely ignored. Never add an obligation that is '
            .'not in the payload, and never state a deadline the payload does not give.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'horizon_days' => [
                    'type' => 'integer',
                    'description' => 'How many days ahead to treat as upcoming. Defaults to 90; '
                        .'at most '.self::MOST_DAYS.'. Overdue obligations are returned whatever '
                        .'this is.',
                ],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        return Classification::CONFIDENTIAL;
    }

    public function permission(): ?string
    {
        return Permissions::LEGAL_VIEW;
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        LegalGround::oneOrTogether();
        $horizon = Argument::whole($arguments, 'horizon_days', 90, 1, self::MOST_DAYS);
        $reading = $this->obligations->read($horizon);
        $arabic = $context->isArabic();
        $listed = $this->listed($reading);
        $shown = array_slice($listed, 0, self::MOST_ROWS);
        $duties = LegalObligation::query()->with(['rule', 'jurisdiction'])->whereKey(array_column($shown, 'obligation_id'))->get()->keyBy('id');
        $entities = LegalEntity::query()->whereKey(array_unique(array_column($listed, 'legal_entity_id')))->orderBy('id')->get()->keyBy('id');
        $versions = LegalGround::versions(array_map(static fn (array $one): ?int => $one['rule_version']['version_id'] ?? null, $listed));
        $grounding = LegalGround::decide($versions, $reading['as_of'], (bool) $reading['evidence_complete'], $this->rules);
        $citations = $this->citations($shown, $duties, $versions, $arabic);

        $disclosed = LegalGround::disclosure(
            evidence: $citations,
            versions: $versions,
            grounding: $grounding,
            basis: [
                'en' => 'Whether each duty applies was worked out from the rule versions in force. This list repeats what was worked out and decides nothing.',
                'ar' => 'جرى تحديد انطباق كل التزام من نسخ القواعد السارية. وتنقل هذه القائمة ما حُدِّد ولا تقرر شيئاً.',
            ],
            lawAsOf: $reading['as_of'],
            dataAsOf: $reading['as_of'],
            assumptions: [[
                'en' => 'Overdue and upcoming are measured from '.PeriodName::day($reading['as_of'], 'en').' over '.$horizon.' days. A duty already accepted or closed is not listed.',
                'ar' => 'يُقاس المتأخر والقادم ابتداءً من '.PeriodName::day($reading['as_of'], 'ar').' على مدى '.$horizon.' يوماً. ولا يُدرج التزام قُبل أو أُغلق.',
            ]],
            missing: LegalGround::joined(
                $reading['undecided'] === [] ? null : [
                    'en' => 'Some duties could not be evaluated, so this is not the whole of what is owed.',
                    'ar' => 'تعذّر تقييم بعض الالتزامات، فليست هذه كل ما هو مستحق.',
                ],
                self::untold((int) ($reading['counts']['nothing_recorded'] ?? 0)),
                count($listed) === count($shown) ? null : [
                    'en' => (count($listed) - count($shown)).' more duties are counted and not listed.',
                    'ar' => 'توجد التزامات أخرى محسوبة وغير مدرجة، وعددها '.(count($listed) - count($shown)).'.',
                ],
            ),
            rules: $this->rules,
        );

        return new ToolResult(
            data: [
                'as_of' => $reading['as_of'],
                'horizon_days' => $reading['horizon_days'],
                'grounding' => LegalGround::told($grounding, $arabic),
                'columns' => LegalGround::columns($entities->count() > 1, [
                    ['duty', 'Duty', 'الالتزام', 'dimension'],
                    ['place', 'Jurisdiction', 'الولاية القضائية', 'dimension'],
                    ['period', 'Period', 'الفترة', 'dimension'],
                    ['due_on', 'Due on', 'تاريخ الاستحقاق', 'dimension'],
                    ['state', 'State', 'الحالة', 'dimension'],
                    ['rule', 'Rule version', 'نسخة القاعدة', 'dimension'],
                ]),
                'rows' => array_map(fn (array $one): array => $this->row($one, $duties->get($one['obligation_id']), $entities, $versions, $arabic), $shown),
                'totals' => $reading['counts'],
                'findings' => [
                    'overdue' => $reading['overdue'],
                    'upcoming' => $reading['upcoming'],
                    'could_not_be_evaluated' => $reading['undecided'],
                ],
                'disclosure' => $disclosed->toArray(),
            ],
            classification: Classification::CONFIDENTIAL,
            entities: LegalGround::identities($entities, $arabic),
            sources: $citations,
            note: LegalDisclosure::statement(),
            direction: 'Report the count of obligations that could not be evaluated alongside the '
                .'other two counts. Do not describe the position as clear, in order, or compliant '
                .'while that count is above zero, and do not state a deadline or a rule the '
                .'payload does not carry. Where the totals name `nothing_recorded`, say how many '
                .'duties of earlier periods that is and that nothing on record says whether they '
                .'were done. Call them neither late nor done.',
        );
    }

    /** @return array{en: string, ar: string}|null how many duties of earlier periods nothing is recorded about */
    private static function untold(int $count): ?array
    {
        return $count === 0 ? null : [
            'en' => trans_choice('legal_answers.nothing_recorded', $count, ['count' => $count], 'en'),
            'ar' => trans_choice('legal_answers.nothing_recorded', $count, ['count' => $count], 'ar'),
        ];
    }

    /**
     * The three lists as one, the overdue first and what could not be settled last.
     *
     * @param  array<string, mixed>  $reading
     * @return list<array<string, mixed>>
     */
    private function listed(array $reading): array
    {
        $out = [];

        foreach (['overdue', 'upcoming', 'undecided'] as $bucket) {
            foreach ((array) $reading[$bucket] as $one) {
                $out[] = ['bucket' => $bucket] + $one;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $one
     * @param  Collection<int, LegalEntity>  $entities
     * @param  Collection<int, LegalRuleVersion>  $versions
     * @return array<string, mixed>
     */
    private function row(array $one, ?LegalObligation $duty, Collection $entities, Collection $versions, bool $arabic): array
    {
        $say = $arabic ? 'ar' : 'en';
        $version = $versions->firstWhere('id', $one['rule_version']['version_id'] ?? null);

        return ['group' => [
            'entity' => $entities->get($one['legal_entity_id'])?->displayName($say),
            'duty' => $duty?->calledWithoutTypedWords()[$say] ?? RuleCitation::topics()[$one['topic']][$say] ?? $one['topic'],
            'place' => $duty?->jurisdiction?->displayName($say) ?? $one['jurisdiction'],
            'period' => $one['period_key'],
            'due_on' => $one['due_on'],
            'state' => __('legal_answers.duty.'.$one['bucket'], [], $say),
            'rule' => $version?->version_label,
        ], 'metrics' => []];
    }

    /**
     * @param  list<array<string, mixed>>  $shown
     * @param  Collection<int, LegalObligation>  $duties
     * @param  Collection<int, LegalRuleVersion>  $versions
     * @return list<array<string, mixed>>
     */
    private function citations(array $shown, Collection $duties, Collection $versions, bool $arabic): array
    {
        return [
            ...array_map(static function (array $one) use ($duties, $arabic): array {
                $called = $duties->get($one['obligation_id'])?->calledWithoutTypedWords()[$arabic ? 'ar' : 'en'] ?? $one['obligation_key'];

                return LegalGround::cite('legal_obligation', $one['obligation_id'], trim($called.' '.$one['period_key']), $one['legal_entity_id']);
            }, $shown),
            ...LegalGround::citeRules($versions, $arabic),
        ];
    }
}
