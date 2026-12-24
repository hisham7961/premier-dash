<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalChangeImpact;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalRuleVersionSource;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Which rules rest on a source, and which legal entities a change in it concerns, with why.
 *
 * Worked out when the change is noticed and kept, because "who did this concern" is asked again long
 * after the entities have moved. The rules are public knowledge; the entities are read back only
 * through the reader's own grant.
 */
final readonly class ChangeImpact
{
    public function __construct(private LegalEntityContext $context, private EntityClock $clock) {}

    /**
     * Rule versions that quote any version of this source and can still decide something.
     *
     * @return Collection<int, LegalRuleVersion>
     */
    public function rulesCiting(LegalSource $source): Collection
    {
        return LegalRuleVersion::query()
            ->whereIn('status', LegalRuleVersion::READABLE)
            ->whereHas('sourceVersions', fn ($q) => $q->where('legal_source_id', $source->id))
            ->whereHas('packVersion.pack', fn ($q) => $q->real())
            ->with(['rule', 'packVersion.pack', 'citations.sourceVersion'])
            ->orderBy('id')
            ->get();
    }

    /**
     * The sources the rules of one part of compliance quote. A change in one of them is that part's.
     *
     * The part that is about changed texts themselves has no rules of its own, and is about every
     * source there is. That is the only null.
     *
     * @return list<int>|null
     */
    public function sourcesBehind(ComplianceModule $module): ?array
    {
        if ($module->key === ComplianceModuleRegistry::REGULATORY_CHANGE_IMPACT) {
            return null;
        }

        $topics = CountryPack::query()->real()->pluck('topic', 'id');
        $rules = LegalRule::query()
            ->whereIn('country_pack_id', $topics->keys())
            ->get(['id', 'key', 'country_pack_id'])
            ->filter(static fn (LegalRule $rule): bool => ComplianceModuleRegistry::forRule($rule, (string) $topics[$rule->country_pack_id])?->key === $module->key);
        $versions = LegalRuleVersion::query()
            ->select('id')
            ->whereIn('legal_rule_id', $rules->modelKeys())
            ->whereIn('status', LegalRuleVersion::READABLE);

        return LegalSourceVersion::query()
            ->whereIn('id', LegalRuleVersionSource::query()->select('legal_source_version_id')->whereIn('legal_rule_version_id', $versions))
            ->distinct()
            ->orderBy('legal_source_id')
            ->pluck('legal_source_id')
            ->map(intval(...))
            ->all();
    }

    /** How many entities it concerns. Asking again brings the list up to date and removes nobody. */
    public function assess(LegalSourceChange $change): int
    {
        /** @var LegalSource $source */
        $source = $change->source;
        $versions = $this->rulesCiting($source);
        $concerned = $this->entitiesConcerned($source, $versions);
        $now = CarbonImmutable::now();

        if ($concerned === []) {
            return 0;
        }

        LegalChangeImpact::query()->upsert(
            array_map(static fn (int $id, array $why): array => [
                'legal_source_change_id' => $change->id,
                'legal_entity_id' => $id,
                'reasons' => json_encode($why['reasons'], JSON_THROW_ON_ERROR),
                'activities' => json_encode($why['activities'], JSON_THROW_ON_ERROR),
                'rule_version_ids' => json_encode($why['rule_version_ids'], JSON_THROW_ON_ERROR),
                'assessed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ], array_keys($concerned), array_values($concerned)),
            ['legal_source_change_id', 'legal_entity_id'],
            ['reasons', 'activities', 'rule_version_ids', 'assessed_at', 'updated_at'],
        );

        return count($concerned);
    }

    /**
     * @param  Collection<int, LegalRuleVersion>  $versions
     * @return array<int, array{reasons: list<array<string, mixed>>, activities: list<string>, rule_version_ids: list<int>}>
     */
    private function entitiesConcerned(LegalSource $source, Collection $versions): array
    {
        $places = $source->jurisdiction_id !== null
            ? [(int) $source->jurisdiction_id]
            : Jurisdiction::query()->where('country_code', $source->country_code)->pluck('id')->map(intval(...))->all();
        $versionIds = $versions->modelKeys();

        // A rule may quote a text of another place: a national rule and a treaty, a free zone and the
        // country around it. Whoever is where the rule applies is concerned as well.
        $byPlace = $versions
            ->groupBy(static fn (LegalRuleVersion $version): int => (int) $version->packVersion?->pack?->jurisdiction_id)
            ->map(static fn (Collection $group): array => $group->modelKeys())
            ->all();

        return $this->context->runUnscoped(function () use ($places, $versionIds, $byPlace): array {
            $found = [];

            foreach (LegalEntity::query()->registered()->live()->with('jurisdiction')->orderBy('id')->get() as $entity) {
                $present = EntityJurisdictions::idsOn($entity, $this->clock->today($entity)->toDateString());
                $here = array_values(array_intersect($present, $places));
                $quotedHere = array_values(array_unique(array_merge(...array_values(array_intersect_key($byPlace, array_flip($present))))));

                $duties = LegalObligation::query()
                    ->where('legal_entity_id', $entity->id)
                    ->where(fn ($q) => $q->whereIn('determined_rule_version_id', $versionIds)
                        ->orWhereHas('contributions', fn ($c) => $c->whereIn('legal_rule_version_id', $versionIds)))
                    ->orderBy('id')
                    ->pluck('id')
                    ->map(intval(...))
                    ->all();

                $read = LegalObligationContribution::query()
                    ->whereIn('legal_obligation_id', $duties)
                    ->whereIn('legal_rule_version_id', $versionIds)
                    ->get(['legal_rule_version_id', 'activity_code']);

                $activities = $read->pluck('activity_code')
                    ->filter(static fn (?string $code): bool => $code !== null && $code !== LegalObligationContribution::NO_ACTIVITY)
                    ->unique()->sort()->values()->all();

                $reasons = array_values(array_filter([
                    $here === [] ? null : ['code' => LegalChangeImpact::IN_THE_JURISDICTION, 'jurisdiction_ids' => $here],
                    $duties !== [] || $quotedHere === [] ? null : ['code' => LegalChangeImpact::QUOTED_WHERE_IT_IS, 'rule_version_ids' => $quotedHere],
                    $duties === [] ? null : ['code' => LegalChangeImpact::OWES_UNDER_A_RULE, 'obligation_ids' => $duties],
                    $activities === [] ? null : ['code' => LegalChangeImpact::ACTIVITY_NAMED, 'activities' => $activities],
                ]));

                if ($reasons !== []) {
                    $found[(int) $entity->id] = [
                        'reasons' => $reasons,
                        'activities' => $activities,
                        'rule_version_ids' => collect($duties === [] ? $quotedHere : $read->pluck('legal_rule_version_id'))
                            ->map(intval(...))->unique()->sort()->values()->all(),
                    ];
                }
            }

            return $found;
        });
    }
}
