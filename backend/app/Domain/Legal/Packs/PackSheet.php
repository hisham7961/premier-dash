<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs;

use App\Domain\Legal\Rules\RuleWords;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;

/**
 * One version of a pack on one page: how far it has come, the rules it carries and what each still
 * needs, what it changes and what came of trying it out.
 */
final readonly class PackSheet
{
    /** What may be said by hand of a version that is not in force, a pack's and a rule's alike. */
    public const MARKS = [
        CountryPackVersion::RESEARCHED,
        CountryPackVersion::DRAFT,
        CountryPackVersion::VERIFIED,
        ...CountryPackVersion::WITHOUT_LAW,
    ];

    public function __construct(private PathToForce $path) {}

    /**
     * @param  ?CountryPackVersion  $against  another version to set it beside; the one it replaces if none is named
     * @return array<string, mixed>
     */
    public function of(CountryPackVersion $version, ?CountryPackVersion $against = null): array
    {
        $version->loadMissing(['supersedes:id,version_label,status', 'recorder:id,name', 'pack']);
        $rules = PackComparison::rulesOf($version);
        $paths = $this->path->ofRules($rules->values());
        $before = $against ?? $version->supersedes ?? PackDryRuns::inForceBeside($version);

        return [
            'version' => [
                ...$version->only(['id', 'version_label', 'status', 'status_note', 'summary', 'summary_ar']),
                'worded' => RuleWords::say('status.'.$version->status),
                'published_on' => $version->published_on?->toDateString(),
                'effective_from' => $version->effective_from?->toDateString(),
                'effective_to' => $version->effective_to?->toDateString(),
                'recorded_by' => $version->recorder?->name,
                'recorded_at' => $version->recorded_at?->toIso8601String(),
                'activated_at' => $version->activated_at?->toIso8601String(),
                'withdrawn_at' => $version->withdrawn_at?->toIso8601String(),
                'withdrawal_reason' => $version->withdrawalReason(),
                'supersedes_id' => $version->supersedes_id === null ? null : (int) $version->supersedes_id,
                'superseded_by_id' => $version->superseded_by_id === null ? null : (int) $version->superseded_by_id,
                'content_digest' => $version->content_digest,
                'may_still_change' => ! $version->isReadable() && $version->withdrawn_at === null,
            ],
            // What a person may say of it by hand. That it was checked is a step of its way to force.
            'marks' => RuleWords::offered('mark', self::MARKS),
            // Whose forms of company a rule in it may name, and whether those of invented rules as well.
            'is_invented' => $version->pack?->isSynthetic() ?? false,
            'country_code' => Jurisdiction::query()->whereKey($version->pack?->jurisdiction_id)->value('country_code'),
            'path' => $version->isActive() || self::isOnItsWay($version) ? $this->path->ofPack($version) : null,
            'rules' => $rules->map(static fn (LegalRuleVersion $rule): array => self::rule($rule, $paths[(int) $rule->id]))
                ->sortBy('key')->values()->all(),
            // The forms of company it describes, side by side with what each asks.
            'forms_of_company' => FormsOfCompany::writtenIn($rules, (int) $version->pack?->jurisdiction_id),
            'compared_with' => $before?->only(['id', 'version_label', 'status']),
            'changes' => $before === null ? [] : PackComparison::between($before, $version),
            'tried_out' => PackDryRuns::told(PackDryRuns::last($version), $version, true),
        ];
    }

    public static function isOnItsWay(CountryPackVersion $version): bool
    {
        return in_array($version->status, CountryPackVersion::ON_THE_WAY, true) && $version->withdrawn_at === null;
    }

    /**
     * @param  array{steps: list<array<string, mixed>>, next: ?array<string, mixed>, approval: ?array<string, mixed>}  $path
     * @return array<string, mixed>
     */
    private static function rule(LegalRuleVersion $version, array $path): array
    {
        $rule = $version->rule;

        return [
            'rule_id' => (int) $version->legal_rule_id,
            'version_id' => (int) $version->id,
            'key' => (string) $rule?->key,
            'title' => $rule?->title,
            'title_ar' => $rule?->title_ar,
            'kind' => ['code' => (string) $rule?->kind, ...RuleWords::say('kind.'.$rule?->kind)],
            'version_label' => $version->version_label,
            'standing' => ['code' => RuleSheet::standing($version), ...RuleWords::say('status.'.RuleSheet::standing($version))],
            'provenance' => $version->provenance,
            'confidence' => $version->confidence === null ? null : (string) $version->confidence,
            'effective_from' => $version->effective_from?->toDateString(),
            'cites' => $version->citations->count(),
            'cases' => count($version->cases ?? []),
            'next' => $path['next'],
        ];
    }
}
