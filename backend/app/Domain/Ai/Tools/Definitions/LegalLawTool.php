<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Argument;
use App\Domain\Ai\Tools\LegalGround;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Workspace\GroundingGate;
use App\Domain\Legal\Workspace\LawReading;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Domain\Support\PeriodName;
use App\Models\Jurisdiction;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;

/**
 * What the law says on a point, in one named place on one named day.
 *
 * The place and the day are both asked for. A question about last year answered from this year's rule
 * is answered wrongly without anybody seeing it, and so is one about a zone answered for the country
 * beside it. What the approved rules say and what this company has on record come back as two groups
 * that never share a row.
 */
final class LegalLawTool implements AiTool
{
    private const MOST_RULES = 30;

    public function __construct(
        private readonly LawReading $law,
        private readonly RulesInForce $rules,
        private readonly LegalEntityContext $entities,
    ) {}

    public function key(): string
    {
        return 'legal_law';
    }

    public function purpose(): string
    {
        return 'What the approved rules say on a point of law, in one place on one day: the rate, the limit, '
            .'the due date, the penalty or the return a rule states, with the rule version, the dates it '
            .'governs and the published text behind it. `place` and `as_of` are both required; ask the '
            .'reader for whichever is missing. Use it for "what does the law say about", "what is the rate '
            .'in" and "is there a rule on". A place with nothing approved gets no answer here, and none '
            .'from what you remember about it.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'place' => ['type' => 'string', 'description' => 'The country or zone code, such as "AE" or "SA".'],
                'as_of' => ['type' => 'string', 'description' => 'The day the law is asked about, as YYYY-MM-DD.'],
                'topic' => ['type' => 'string', 'enum' => LawReading::topics(), 'description' => 'Leave out for every topic.'],
                'about' => ['type' => 'string', 'enum' => RuleOutcome::KINDS, 'description' => 'What kind of rule. Leave out for every kind.'],
            ],
            'required' => ['place', 'as_of'],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        // Which rules an entity's own record rests on says something about the entity, so the second
        // group is what sets this and not the first.
        return Classification::INTERNAL;
    }

    public function permission(): ?string
    {
        return Permissions::LEGAL_VIEW;
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $place = $this->place($arguments);
        $on = LegalGround::day($arguments, 'as_of')
            ?? throw ToolRefused::badArguments('`as_of` is needed: the law is read as it stood on a day. Ask the reader which day; none is assumed.');
        $topic = $this->oneOf($arguments, 'topic', LawReading::topics());
        $kind = $this->oneOf($arguments, 'about', RuleOutcome::KINDS);

        $arabic = $context->isArabic();
        $say = $arabic ? 'ar' : 'en';
        $read = $this->law->on($place, $on, $kind === null ? RuleOutcome::KINDS : [$kind], $topic);
        $shown = array_slice($read['rules'], 0, self::MOST_RULES);
        $versions = array_column($shown, 'version');
        $topics = RuleCitation::topics();

        $grounding = LegalGround::decide($versions, $on, $read['ambiguous'] === [], $this->rules);

        if ($shown === [] && $read['ambiguous'] === []) {
            $grounding = GroundingGate::decide(null, [], false);
        }

        $citations = LegalGround::citeRules($versions, $arabic);

        foreach ($shown as $one) {
            foreach ($one['sources'] as $source) {
                $citations['source-'.$source['source_version_id']] = LegalGround::cite(
                    'legal_source_version', $source['source_version_id'],
                    implode(', ', array_filter([$arabic ? $source['name_ar'] : $source['name'], $source['document'], $source['article']])),
                );
            }
        }

        $citations = array_values($citations);
        $missing = match (true) {
            $read['ambiguous'] !== [] => self::sentence(RulesInForce::whyAmbiguous($read['ambiguous'])),
            ! $read['covered'] => [
                'en' => 'No approved rule pack covers '.$place->displayName('en').' on '.PeriodName::day($on, 'en').'. That is a gap in what this platform holds, and not a sign that the law there asks for nothing.',
                'ar' => 'لا توجد حزمة قواعد معتمدة تغطي '.$place->displayName('ar').' في '.PeriodName::day($on, 'ar').'. وهذا نقص فيما لدى المنصة، لا دليل على أن القانون هناك لا يطلب شيئاً.',
            ],
            $shown === [] => [
                'en' => 'The approved rules for '.$place->displayName('en').' say nothing on this point.',
                'ar' => 'لا تتناول القواعد المعتمدة في '.$place->displayName('ar').' هذه المسألة.',
            ],
            count($read['rules']) > count($shown) => [
                'en' => (count($read['rules']) - count($shown)).' more rules govern there on that day and are not listed. Name a topic to see them.',
                'ar' => 'تسري هناك في ذلك اليوم قواعد أخرى غير مدرجة وعددها '.(count($read['rules']) - count($shown)).'. حدِّد موضوعاً لعرضها.',
            ],
            default => null,
        };

        $disclosed = LegalGround::disclosure(
            evidence: $citations,
            versions: $versions,
            grounding: $grounding,
            basis: [
                'en' => 'The rules approved for '.$place->displayName('en').' and for what it is part of, whose dates cover '.PeriodName::day($on, 'en').'. Whether one applies to a company is a separate question.',
                'ar' => 'القواعد المعتمدة في '.$place->displayName('ar').' وما تتبعه، والتي تشمل مدتها '.PeriodName::day($on, 'ar').'. أما انطباق إحداها على شركة بعينها فمسألة أخرى.',
            ],
            lawAsOf: $on,
            dataAsOf: null,
            missing: $missing,
            rules: $this->rules,
        );
        // The end the disclosure gives, because a version that was replaced has none written on it.
        $law = $disclosed->sourceVersion;
        $ends = $law === null ? [] : array_column([$law, ...($law['also'] ?? [])], 'in_force_to', 'version_id');

        return new ToolResult(
            data: [
                'place' => ['code' => (string) $place->code, 'name' => $place->displayName($say)],
                'as_of' => $on,
                'grounding' => LegalGround::told($grounding, $arabic),
                'columns' => LegalGround::columns(false, [
                    ['rule', 'Rule', 'القاعدة', 'dimension'],
                    ['kind', 'What it settles', 'ما تحدده', 'dimension'],
                    ['states', 'What it states', 'ما تنص عليه', 'dimension'],
                    ['in_force', 'In force', 'السريان', 'dimension'],
                    ['version', 'Rule version', 'نسخة القاعدة', 'dimension'],
                    ['source', 'Published text', 'النص المنشور', 'dimension'],
                ]),
                'rows' => array_map(static fn (array $one): array => [
                    'group' => [
                        'rule' => $arabic ? ($one['rule']->title_ar ?: $one['rule']->title) : (string) $one['rule']->title,
                        'kind' => $one['kind'][$say],
                        'states' => $one['states'][$say] ?? null,
                        'in_force' => $one['version']->effective_from?->toDateString().(isset($ends[$one['version']->id])
                            ? ' – '.$ends[$one['version']->id]
                            : ($arabic ? ' وما بعده' : ' onwards')),
                        'version' => (string) $one['version']->version_label,
                        'source' => $one['sources'] === [] ? null : implode(', ', array_filter([
                            $arabic ? $one['sources'][0]['name_ar'] : $one['sources'][0]['name'], $one['sources'][0]['article'],
                        ])),
                    ],
                    'metrics' => [],
                ], $shown),
                'findings' => [
                    'the_law' => array_map(static fn (array $one): array => [
                        ...RuleCitation::of($one['rule'], $one['version'], (int) $one['place']->id),
                        'place' => (string) $one['place']->code,
                        'topic' => $topics[$one['topic']][$say] ?? $one['topic'],
                        'kind' => (string) $one['rule']->kind,
                        'states' => $one['version']->outcome,
                        'in_force_to' => $ends[$one['version']->id] ?? null,
                        'sources' => $one['sources'],
                    ], $shown),
                    'on_this_company_s_record' => $this->onRecord($versions, $arabic),
                ],
                'two_versions_claim_the_same_dates' => $read['ambiguous'],
                'disclosure' => $disclosed->toArray(),
            ],
            classification: Classification::INTERNAL,
            sources: $citations,
            note: LegalDisclosure::statement(),
            direction: 'Answer from `the_law` alone, and name the rule version and its dates beside each point. Say that a rule applies '
                .'to the reader’s company only where `on_this_company_s_record` says so. Where nothing is listed, say that nothing approved '
                .'here answers it and stop: give no rate, limit, date or requirement from memory, not even as general knowledge.',
        );
    }

    /**
     * What the entities in scope have on record under these rules, counted and not described.
     *
     * @param  list<LegalRuleVersion>  $versions
     * @return list<array<string, mixed>>
     */
    private function onRecord(array $versions, bool $arabic): array
    {
        if ($versions === [] || $this->entities->ids() === []) {
            return [];
        }

        return LegalObligation::query()
            ->whereIn('legal_entity_id', $this->entities->ids())
            ->whereIn('determined_rule_version_id', array_map(static fn (LegalRuleVersion $version): int => (int) $version->id, $versions))
            ->orderBy('legal_entity_id')->orderBy('id')
            ->limit(self::MOST_RULES)
            ->get()
            ->map(static fn (LegalObligation $duty): array => [
                'legal_entity_id' => (int) $duty->legal_entity_id,
                'obligation_id' => (int) $duty->id,
                'rule_version_id' => (int) $duty->determined_rule_version_id,
                'applies' => (string) $duty->applicability,
                'status' => LegalObligation::LABELS[$duty->compliance_status][$arabic ? 'ar' : 'en'],
                'due_on' => $duty->due_on?->toDateString(),
            ])->all();
    }

    /** @param array<string, mixed> $arguments */
    private function place(array $arguments): Jurisdiction
    {
        $code = Argument::text($arguments, 'place')
            ?? throw ToolRefused::badArguments('`place` is needed: the law differs from one place to the next. Ask the reader which; none is assumed.');

        return Jurisdiction::query()->where('code', mb_strtoupper(trim($code)))->first()
            ?? throw ToolRefused::badArguments('No place on record has the code '.$code.'. Ask the reader which country or zone is meant, and do not answer for another.');
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  list<string>  $allowed
     */
    private function oneOf(array $arguments, string $key, array $allowed): ?string
    {
        $value = Argument::text($arguments, $key);

        if ($value !== null && ! in_array($value, $allowed, true)) {
            throw ToolRefused::badArguments('`'.$key.'` is not one of: '.implode(', ', $allowed).'.');
        }

        return $value;
    }

    /**
     * @param  array{0: string, 1: string}  $both
     * @return array{en: string, ar: string}
     */
    private static function sentence(array $both): array
    {
        return ['en' => $both[0], 'ar' => $both[1]];
    }
}
