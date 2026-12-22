<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Requirements;

use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Records\RecordDisclosure;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;

/**
 * Which of an entity's countries have approved rules for a module, and which have none.
 *
 * A country whose rules are still drafts is not covered. The drafts are counted so a reader knows
 * work is under way, and nothing is drawn from them.
 */
final readonly class ModuleCoverage
{
    public const COVERED = 'covered';

    public const NO_APPROVED_RULE = 'no_approved_rule_version';

    /** What a rule version is before a person has approved it. */
    private const UNAPPROVED = [
        LegalRuleVersion::RESEARCHED, LegalRuleVersion::DRAFT, LegalRuleVersion::VERIFIED, LegalRuleVersion::REVIEWED,
    ];

    public function __construct(private ModuleRules $rules) {}

    /**
     * @return list<array{jurisdiction: array{id: int, name: string, name_ar: string}|null, state: string, rule_version_ids: list<int>, drafts: int}>
     */
    public function of(LegalEntity $entity, ComplianceModule $module, ?CarbonImmutable $asOf = null): array
    {
        $asOf ??= CarbonImmutable::now();
        $ids = $this->rules->jurisdictionsOf($entity, $asOf, $module->key);
        $names = Jurisdiction::query()->whereIn('id', $ids)->get()->keyBy('id');
        $lines = [];

        foreach ($ids as $id) {
            $versions = [];

            foreach ($this->rules->governing($id, $asOf) as [, $version, , $owner]) {
                if ($owner?->key === $module->key) {
                    $versions[] = (int) $version->id;
                }
            }

            $lines[] = [
                'jurisdiction' => RecordDisclosure::place($names[$id] ?? null),
                'state' => $versions === [] ? self::NO_APPROVED_RULE : self::COVERED,
                'rule_version_ids' => $versions,
                'drafts' => $this->drafts($id, $module),
            ];
        }

        return $lines;
    }

    private function drafts(int $jurisdictionId, ComplianceModule $module): int
    {
        $topics = CountryPack::query()->where('jurisdiction_id', $jurisdictionId)->pluck('topic', 'id');

        return LegalRule::query()
            ->whereIn('country_pack_id', $topics->keys())
            ->whereIn('kind', ModuleRules::DUTY_KINDS)
            ->whereHas('versions', static fn ($versions) => $versions->whereIn('status', self::UNAPPROVED))
            ->whereDoesntHave('versions', static fn ($versions) => $versions->where('status', LegalRuleVersion::ACTIVE))
            ->get()
            ->filter(static fn (LegalRule $rule): bool => ComplianceModuleRegistry::forRule(
                $rule,
                (string) ($topics[$rule->country_pack_id] ?? ''),
            )?->key === $module->key)
            ->count();
    }
}
