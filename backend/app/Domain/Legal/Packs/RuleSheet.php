<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs;

use App\Domain\Legal\Monitoring\RuleProvenance;
use App\Domain\Legal\Packs\Research\ResearchShown;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleWords;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;

/**
 * One version of one rule, on one page: where it applies, what it asks, what it gives, what it rests
 * on, what it was tried against, what it changes, and what is left before it decides anything.
 *
 * Both clients draw the page from this and work nothing out of their own.
 */
final readonly class RuleSheet
{
    /** Everything the page names, read once. */
    private const LOADS = [
        'rule.pack.jurisdiction.parent', 'packVersion.activator', 'citations.sourceVersion.source',
        'recorder', 'reviewer', 'approval.decider', 'supersedes.rule',
    ];

    public function __construct(private RuleCases $cases, private PathToForce $path) {}

    /** @return array<string, mixed> */
    public function of(LegalRuleVersion $version): array
    {
        $version->loadMissing(self::LOADS);
        $rule = $version->rule;
        $pack = $rule?->pack;
        $place = $pack?->jurisdiction;
        $inputs = is_array($version->inputs) ? $version->inputs : [];
        $outcome = is_array($version->outcome) ? $version->outcome : [];
        $siblings = LegalRuleVersion::query()
            ->where('legal_rule_id', $version->legal_rule_id)
            ->with(['packVersion:id,country_pack_id,version_label,status'])
            ->orderByDesc('id')
            ->get();
        $live = $siblings->first(static fn (LegalRuleVersion $row): bool => $row->isActive() && $row->id !== $version->id);
        // What it replaces, or what it stands beside until somebody says that it replaces it.
        $before = $version->supersedes ?? $live;
        $before?->loadMissing('citations.sourceVersion.source');
        $trust = RuleProvenance::of([(int) $version->id])[(int) $version->id] ?? null;

        return [
            'place' => $place === null ? null : [
                ...$place->only(['id', 'code', 'level', 'name', 'name_ar', 'country_code']),
                'lies_in' => array_map(
                    static fn (Jurisdiction $step): array => $step->only(['id', 'code', 'name', 'name_ar']),
                    array_slice($place->lineage(), 1),
                ),
            ],
            'pack' => $pack === null ? null : [
                ...$pack->only(['id', 'code', 'topic', 'title', 'title_ar']),
                'topic_name' => RuleCitation::topics()[$pack->topic] ?? null,
                'test_only' => $pack->isSynthetic(),
            ],
            'pack_version' => $version->packVersion === null ? null : [
                ...$version->packVersion->only(['id', 'version_label', 'status']),
                'worded' => RuleWords::say('status.'.$version->packVersion->status),
                'is_published' => $version->packVersion->isReadable(),
            ],
            'rule' => $rule === null ? null : [
                ...$rule->only(['id', 'key', 'title', 'title_ar', 'notes', 'obligation_identity']),
                'kind' => ['code' => $rule->kind, ...RuleWords::say('kind.'.$rule->kind)],
            ],
            'version' => [
                ...$version->only(['id', 'version_label', 'status', 'status_note', 'provenance', 'expression', 'review_note']),
                'worded' => [
                    'status' => RuleWords::say('status.'.self::standing($version)),
                    'provenance' => RuleWords::say('provenance.'.$version->provenance),
                ],
                'confidence' => $version->confidence === null ? null : (string) $version->confidence,
                // How far its texts were checked, by the least checked of them. Null where it quotes none.
                'texts' => ($trust['sources'] ?? []) === [] ? null : RuleWords::say('texts.'.$trust['verification']['code']),
                // Kept as an object where nothing is read, so that a client never takes it for a list.
                'inputs' => (object) $inputs,
                'outcome' => (object) $outcome,
                'cases' => $version->cases ?? [],
                'effective_from' => $version->effective_from?->toDateString(),
                'effective_to' => $version->effective_to?->toDateString(),
                'recorded_at' => $version->recorded_at?->toIso8601String(),
                'recorded_by' => $version->recorder?->name,
                'activated_at' => $version->activated_at?->toIso8601String(),
                'superseded_at' => $version->superseded_at?->toIso8601String(),
                'superseded_by_id' => $version->superseded_by_id === null ? null : (int) $version->superseded_by_id,
                'supersedes_id' => $version->supersedes_id === null ? null : (int) $version->supersedes_id,
                'digest_matches' => $version->digestMatches(),
                'may_still_change' => ! $version->isReadable() && $version->packVersion?->isReadable() !== true,
            ],
            'marks' => RuleWords::offered('mark', PackSheet::MARKS),
            'asks' => RuleWords::condition($version->expression, $inputs),
            'reads' => RuleWords::inputs($inputs),
            'gives' => self::withLinks(RuleWords::outcome((string) $rule?->kind, $outcome, (string) $rule?->key), $version),
            'tried' => $place === null ? null : $this->cases->run($version, $place),
            'trust' => $trust,
            // The words a model said it took it from. Null for a rule no model drafted.
            'stands_on' => ResearchShown::behind($version),
            'changes' => $before === null ? null : [
                'from' => $before->only(['id', 'version_label']),
                // Another version is in force and this one does not say it replaces it, so it could
                // not come into force beside it.
                'is_replaced_by_it' => $version->supersedes_id !== null,
                'differs' => PackComparison::differences($before, $version),
            ],
            'versions' => $siblings->map(static fn (LegalRuleVersion $row): array => [
                ...$row->only(['id', 'version_label', 'status', 'provenance']),
                'worded' => RuleWords::say('status.'.self::standing($row)),
                'pack_version' => $row->packVersion?->only(['id', 'version_label']),
                'effective_from' => $row->effective_from?->toDateString(),
                'effective_to' => $row->effective_to?->toDateString(),
                'is_this' => (int) $row->id === (int) $version->id,
            ])->all(),
            'live_version_id' => $version->isActive() ? (int) $version->id : ($live === null ? null : (int) $live->id),
            'path' => $this->path->ofRule($version),
        ];
    }

    /** A rule approved in a pack nobody has published is not in force, whatever its own row says. */
    public static function standing(LegalRuleVersion $version): string
    {
        return $version->isActive() && $version->packVersion?->isReadable() !== true ? 'awaits_its_pack' : $version->status;
    }

    /**
     * A field that names another rule of the pack, with the version of it to open.
     *
     * @param  list<array<string, mixed>>  $gives
     * @return list<array<string, mixed>>
     */
    private static function withLinks(array $gives, LegalRuleVersion $version): array
    {
        $keys = array_values(array_filter(array_column($gives, 'rule_key')));

        if ($keys === []) {
            return $gives;
        }

        $versions = LegalRuleVersion::query()
            ->whereHas('rule', fn ($rule) => $rule->where('country_pack_id', $version->rule?->country_pack_id)->whereIn('key', $keys))
            ->with('rule:id,key,title,title_ar')
            ->orderBy('id')
            ->get();

        return array_map(static function (array $field) use ($versions, $version): array {
            $named = $versions->filter(static fn (LegalRuleVersion $row): bool => $row->rule?->key === ($field['rule_key'] ?? null));
            // The one beside it in the same version of the pack, or else the newest.
            $one = $named->firstWhere('country_pack_version_id', $version->country_pack_version_id) ?? $named->last();

            return $one === null ? $field : $field + [
                'rule' => ['version_id' => (int) $one->id, 'title' => $one->rule?->title, 'title_ar' => $one->rule?->title_ar],
            ];
        }, $gives);
    }
}
