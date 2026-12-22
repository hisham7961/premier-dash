<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Argument;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Workspace\GroundingGate;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Domain\Legal\Workspace\ObligationReading;
use App\Models\LegalRuleVersion;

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
 * `GroundingGate` decides here is whether the *answer* may be stated definitively, and it may not
 * while anything is undecided: the honest sentence is then "these are due, and these could not be
 * evaluated", not "you have three filings due". `uncertain` is the verdict for that, and it is a
 * different thing from `refused`.
 *
 * ## Why internal and not confidential
 *
 * An obligation names a topic, a jurisdiction, a period and a date. The evidence rows carry a
 * kind and a reference — an authority's own filing reference, not a counterparty — and the
 * curator's free-text description is deliberately left behind in the reading, because free text
 * is where a name ends up. So nothing here identifies a person or a trading partner, and the
 * declaration is `internal`. If a future evidence kind carries a party, this declaration moves up
 * before that kind is added, not after.
 */
final class LegalObligationsTool implements AiTool
{
    /** The longest horizon the model may ask for, in days. Two years of filings is a list. */
    private const MOST_DAYS = 730;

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
        return Classification::INTERNAL;
    }

    public function permission(): ?string
    {
        return Permissions::LEGAL_VIEW;
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $horizon = Argument::whole($arguments, 'horizon_days', 90, 1, self::MOST_DAYS);

        $reading = $this->obligations->read($horizon);
        $version = $this->mostRecentVersion($reading);
        $governs = $version instanceof LegalRuleVersion && $this->rules->governs($version, $reading['as_of']);

        $grounding = GroundingGate::decide(
            $version,
            self::citedSources($version),
            (bool) $reading['evidence_complete'],
            $governs,
        );

        $arabic = $context->isArabic();

        $disclosure = new LegalDisclosure(
            evidence: $this->citations($reading),
            sourceVersion: self::sourceVersion($version, $governs),
            assumptions: [[
                'en' => 'Overdue and upcoming are measured against '.$reading['as_of'].' and a '
                    .$horizon.'-day horizon. An obligation already accepted or closed is not listed.',
                'ar' => 'يُقاس المتأخر والقادم مقابل '.$reading['as_of'].' وأفق '.$horizon.' يوماً. '
                    .'ولا يُدرَج التزام مقبول أو مُغلَق.',
            ]],
            applicabilityBasis: [
                'en' => 'Applicability was determined by the obligation engine from the rule '
                    .'versions in force; this list reports those determinations and makes none.',
                'ar' => 'حدَّد محرك الالتزامات الانطباق من نسخ القواعد السارية؛ وتُبلِّغ هذه '
                    .'القائمة بتلك التحديدات ولا تُحدِّد شيئاً.',
            ],
            freshness: ['law_as_of' => $reading['as_of'], 'data_as_of' => $reading['as_of']],
            uncertainty: $grounding['said'],
            missingPrerequisite: $reading['reason'] === null ? null : [
                'en' => 'Some obligations could not be evaluated, so this is not the whole of what '
                    .'is owed.',
                'ar' => 'تعذّر تقييم بعض الالتزامات، فليست هذه كل ما هو مستحق.',
            ],
        );

        return new ToolResult(
            data: [
                'as_of' => $reading['as_of'],
                'horizon_days' => $reading['horizon_days'],
                'grounding' => [
                    'state' => $grounding['state'],
                    'reason' => $grounding['reason'],
                    'why' => $arabic ? $grounding['said']['ar'] : $grounding['said']['en'],
                ],
                'columns' => $this->columns(),
                'rows' => $this->rows($reading, $arabic),
                'totals' => $reading['counts'],
                'findings' => [
                    'overdue' => $reading['overdue'],
                    'upcoming' => $reading['upcoming'],
                    'could_not_be_evaluated' => $reading['undecided'],
                ],
                'disclosure' => $disclosure->toArray(),
            ],
            classification: Classification::INTERNAL,
            sources: $this->citations($reading),
            note: LegalDisclosure::statement(),
            direction: 'Report the count of obligations that could not be evaluated alongside the '
                .'other two counts. Do not describe the position as clear, in order, or compliant '
                .'while that count is above zero, and do not state a deadline or a rule the '
                .'payload does not carry.',
        );
    }

    /** @return list<array<string, mixed>> */
    private function columns(): array
    {
        return [
            ['key' => 'state', 'label' => 'State', 'label_ar' => 'الحالة', 'kind' => 'dimension'],
            ['key' => 'topic', 'label' => 'Topic', 'label_ar' => 'الموضوع', 'kind' => 'dimension'],
            ['key' => 'obligations', 'label' => 'Obligations', 'label_ar' => 'الالتزامات', 'kind' => 'metric'],
        ];
    }

    /**
     * @param  array<string, mixed>  $reading
     * @return list<array<string, mixed>>
     */
    private function rows(array $reading, bool $arabic): array
    {
        $labels = [
            'overdue' => $arabic ? 'متأخر' : 'overdue',
            'upcoming' => $arabic ? 'قادم' : 'upcoming',
            'undecided' => $arabic ? 'تعذّر تقييمه' : 'could not be evaluated',
        ];

        $rows = [];

        foreach ($labels as $bucket => $label) {
            $byTopic = [];

            foreach ((array) $reading[$bucket] as $one) {
                $topic = (string) ($one['topic'] ?? '');
                $byTopic[$topic] = ($byTopic[$topic] ?? 0) + 1;
            }

            ksort($byTopic);

            foreach ($byTopic as $topic => $count) {
                $rows[] = [
                    'group' => ['state' => $label, 'topic' => $topic],
                    'metrics' => ['obligations' => ['value' => (string) $count, 'state' => 'ok']],
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $reading
     * @return list<array{kind: string, id: int|string, label: string}>
     */
    private function citations(array $reading): array
    {
        $out = [];

        foreach (['overdue', 'upcoming', 'undecided'] as $bucket) {
            foreach ((array) $reading[$bucket] as $one) {
                $out[] = [
                    'kind' => 'legal_obligation',
                    'id' => (int) ($one['obligation_id'] ?? 0),
                    'label' => (string) ($one['obligation_key'] ?? ''),
                ];
            }
        }

        return $out;
    }

    /**
     * The rule version the answer's own claim would rest on.
     *
     * The most recently determined version among the rows, which is the one a reader asking "on
     * what law do you say this" is shown first. Null when no row carries one at all — an
     * obligation list assembled entirely from manual rows is not a statement of law.
     *
     * @param  array<string, mixed>  $reading
     */
    private function mostRecentVersion(array $reading): ?LegalRuleVersion
    {
        $ids = [];

        foreach (['overdue', 'upcoming', 'undecided'] as $bucket) {
            foreach ((array) $reading[$bucket] as $one) {
                $version = is_array($one['rule_version'] ?? null) ? $one['rule_version'] : null;

                if (isset($version['version_id']) && is_numeric($version['version_id'])) {
                    $ids[] = (int) $version['version_id'];
                }
            }
        }

        if ($ids === []) {
            return null;
        }

        return LegalRuleVersion::query()
            ->with('rule')
            ->whereIn('id', $ids)
            ->orderByDesc('id')
            ->first();
    }

    /** @return list<int> */
    private static function citedSources(?LegalRuleVersion $version): array
    {
        return $version === null
            ? []
            : array_map(static fn ($source): int => (int) $source->id, $version->sourceVersions()->get()->all());
    }

    /** @return array<string, mixed>|null */
    private static function sourceVersion(?LegalRuleVersion $version, bool $governs): ?array
    {
        if ($version === null) {
            return null;
        }

        return [
            'rule' => (string) ($version->rule?->key ?? ''),
            'version_id' => (int) $version->id,
            // The answer a reader needs. The registry's own word for a version whose replacement is
            // approved and starts later is `superseded`, and it is still the law until then.
            'status' => $governs ? 'in_force' : (string) $version->status,
            'in_force_from' => $version->effective_from?->toDateString(),
            'in_force_to' => $version->effective_to?->toDateString(),
            'sources' => array_map(
                static fn (int $id): string => 'legal_source_version:'.$id,
                self::citedSources($version),
            ),
        ];
    }
}
