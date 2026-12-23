<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\LegalGround;
use App\Domain\Ai\Tools\OpensMore;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Legal\Risk\RiskDisclosure;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Domain\Legal\Workspace\RiskReading;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use Illuminate\Support\Collection;

/**
 * What the legal risks are, with a possible charge and one that was imposed in columns of their own.
 */
final class LegalRisksTool implements AiTool, OpensMore
{
    private const MOST_ROWS = 40;

    public function __construct(private readonly RiskReading $risks) {}

    public function key(): string
    {
        return 'legal_risks';
    }

    public function purpose(): string
    {
        return 'The open legal risks of the entities in scope: how severe each is, whether it is possible, '
            .'established or ruled on, the rule version behind it, its legal deadline, and the penalty it may '
            .'bring apart from any penalty an authority has imposed. Use it for "what are our legal risks" and '
            .'"what could we be fined". Risks are named by number and rule, not by title.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => (object) [], 'additionalProperties' => false];
    }

    public function ceiling(): string
    {
        return Classification::CONFIDENTIAL;
    }

    public function permission(): ?string
    {
        // The register's own. The amounts cost another, and without it their columns are not there.
        return Permissions::LEGAL_VIEW;
    }

    public function opens(array $arguments): array
    {
        return [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE];
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $entities = LegalGround::entities();
        $arabic = $context->isArabic();
        $say = $arabic ? 'ar' : 'en';
        $disclosure = RiskDisclosure::visibleTo($context->user);
        $read = $entities->map(fn (LegalEntity $entity): array => ['entity' => $entity, 'read' => $this->risks->of($entity, $disclosure)])->values();
        $lines = $read->flatMap(static fn (array $one): array => array_map(static fn (array $risk): array => $risk + ['of' => $one['entity']], $one['read']['risks']))->values();
        $shown = $lines->take(self::MOST_ROWS);
        $versions = LegalGround::versions($shown->flatMap(static fn (array $line): array => [
            $line['risk']->legal_rule_version_id, $line['risk']->penalty_rule_version_id,
        ]));
        $asOf = (string) $read->min(static fn (array $one): string => $one['read']['as_of']);
        $noRule = $shown->filter(static fn (array $line): bool => $line['risk']->legal_rule_version_id === null)->count();
        $proposals = $read->sum(static fn (array $one): int => $one['read']['proposals']);
        $grounding = LegalGround::decide($versions, $asOf, $noRule === 0 && $lines->isNotEmpty());
        $citations = $this->citations($entities, $shown, $versions, $arabic);

        $disclosed = LegalGround::disclosure(
            evidence: $citations,
            versions: $versions,
            grounding: $grounding,
            basis: [
                'en' => 'The risks a person or a rule put on the register and nobody has closed.',
                'ar' => 'المخاطر التي سجَّلها شخص أو قاعدة ولم يُغلقها أحد.',
            ],
            lawAsOf: $asOf,
            dataAsOf: $asOf,
            assumptions: $disclosure->exposure ? [['en' => $read[0]['read']['exposure']['caveat'], 'ar' => $read[0]['read']['exposure']['caveat_ar']]] : [],
            missing: LegalGround::joined(
                $disclosure->exposure ? null : [
                    'en' => 'The amounts are not shown: your account does not allow seeing financial exposure.',
                    'ar' => 'لا تُعرض المبالغ لأن حسابك لا يسمح بالاطلاع على التعرض المالي.',
                ],
                $proposals === 0 ? null : [
                    'en' => $proposals.' suggested risks wait for a person to read them and are not in this list.',
                    'ar' => 'توجد مخاطر مقترحة تنتظر من يقرؤها وليست في هذه القائمة، وعددها '.$proposals.'.',
                ],
                $noRule === 0 ? null : [
                    'en' => $noRule.' of these risks cite no approved rule.',
                    'ar' => 'لا تستند بعض هذه المخاطر إلى قاعدة معتمدة، وعددها '.$noRule.'.',
                ],
                LegalGround::notAllOf(LegalGround::leftOut($entities)),
            ),
        );

        return new ToolResult(
            data: [
                'as_of' => $asOf,
                'open_risks' => $lines->count(),
                'open_risks_shown' => $shown->count(),
                'grounding' => LegalGround::told($grounding, $arabic),
                'columns' => LegalGround::columns($entities->count() > 1, [
                    ['risk', 'Risk', 'المخاطرة', 'dimension'],
                    ['severity', 'Severity', 'الخطورة', 'dimension'],
                    ['standing', 'How sure it is', 'مدى ثبوتها', 'dimension'],
                    ['place', 'Jurisdiction', 'الولاية القضائية', 'dimension'],
                    ['deadline', 'Legal deadline', 'الموعد القانوني', 'dimension'],
                    ...($disclosure->exposure ? [
                        ['potential', 'Penalty it may bring', 'الغرامة المحتملة', 'metric'],
                        ['imposed', 'Penalty imposed', 'الغرامة المفروضة', 'metric'],
                    ] : []),
                    ['rule', 'Rule version', 'نسخة القاعدة', 'dimension'],
                ]),
                'rows' => $shown->map(fn (array $line): array => $this->row($line, $disclosure, $say))->all(),
                'findings' => $read->map(static fn (array $one): array => [
                    'legal_entity_id' => (int) $one['entity']->id,
                    'entity' => $one['entity']->displayName($say),
                    'open_risks' => count($one['read']['risks']),
                    'waiting_to_be_read_by_a_person' => $one['read']['proposals'],
                    ...($disclosure->exposure ? ['this_year' => [
                        'from' => $one['read']['from'],
                        'to' => $one['read']['to'],
                        'penalties_that_may_come' => $one['read']['exposure']['potential'],
                        'penalties_imposed' => $one['read']['exposure']['imposed'],
                        'never_add_the_two' => true,
                    ]] : []),
                ])->all(),
                'disclosure' => $disclosed->toArray(),
            ],
            classification: Classification::CONFIDENTIAL,
            entities: LegalGround::identities($entities, $arabic),
            sources: $citations,
            note: LegalDisclosure::statement(),
            direction: 'Keep a penalty that may come and one that was imposed apart: never add them, and never call the first a fine, a debt '
                .'or a liability. Say of each risk whether it is possible, established or ruled on. An empty list means that nothing '
                .'is on the register, not that there is no risk.',
        );
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function row(array $line, RiskDisclosure $disclosure, string $say): array
    {
        /** @var LegalRisk $risk */
        $risk = $line['risk'];

        return [
            'group' => [
                'entity' => $line['of']->displayName($say),
                'risk' => self::name($risk, $say),
                'severity' => __('legal_answers.severity.'.$risk->severity, [], $say),
                'standing' => __('legal_answers.determination.'.$risk->determination, [], $say),
                'place' => $risk->jurisdiction?->displayName($say),
                'deadline' => $risk->statutory_deadline?->toDateString(),
                'rule' => $risk->ruleVersion?->version_label,
            ],
            'metrics' => $disclosure->exposure ? ['potential' => $line['potential']?->jsonSerialize(), 'imposed' => $line['imposed']?->jsonSerialize() ?? __('legal_answers.none_recorded', [], $say)] : [],
        ];
    }

    /** A risk by the rule behind it and its own number, since its title is typed and may name somebody. */
    private static function name(LegalRisk $risk, string $say): string
    {
        $rule = $risk->ruleVersion?->rule;
        $numbered = __('legal_answers.risk_numbered', ['id' => $risk->id], $say);

        return $rule === null ? $numbered : ($say === 'ar' ? ($rule->title_ar ?: $rule->title) : $rule->title).' ('.$numbered.')';
    }

    /**
     * @param  Collection<int, LegalEntity>  $entities
     * @param  Collection<int, array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function citations(Collection $entities, Collection $lines, Collection $versions, bool $arabic): array
    {
        return [
            ...$entities->map(static fn (LegalEntity $entity): array => LegalGround::citeEntity($entity, $arabic))->all(),
            ...$lines->map(static fn (array $line): array => LegalGround::cite('legal_risk', (int) $line['risk']->id, self::name($line['risk'], $arabic ? 'ar' : 'en'), (int) $line['of']->id))->all(),
            ...LegalGround::citeRules($versions, $arabic),
        ];
    }
}
