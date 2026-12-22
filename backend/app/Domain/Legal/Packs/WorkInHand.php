<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs;

use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleWords;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;

/**
 * Every version of a pack that is being prepared, and what each one waits for.
 *
 * A draft that waits for a signature looks finished to the one who wrote it and is unknown to the one
 * who would sign, so each says what comes next and whose it is.
 */
final readonly class WorkInHand
{
    /** Read at once. A place nobody has finished preparing is not helped by a longer list. */
    public const MOST = 60;

    public function __construct(private PathToForce $path) {}

    /** @return array{rows: list<array<string, mixed>>, total: int} */
    public function rows(?int $jurisdictionId = null): array
    {
        $query = CountryPackVersion::query()
            ->whereIn('status', CountryPackVersion::ON_THE_WAY)
            ->whereNull('withdrawn_at')
            ->when($jurisdictionId, static fn ($q, $id) => $q->whereHas('pack', static fn ($pack) => $pack->whereIn('jurisdiction_id', Jurisdiction::idsWithin($id))));
        $total = (clone $query)->count();
        $versions = $query
            ->with(['pack.jurisdiction:id,code,name,name_ar', 'supersedes:id,version_label'])
            ->orderByDesc('id')
            ->limit(self::MOST)
            ->get();
        $rules = LegalRuleVersion::query()
            ->whereIn('country_pack_version_id', $versions->modelKeys())
            ->orderBy('id')
            ->get();
        $paths = $this->path->ofRules($rules);

        return ['total' => $total, 'rows' => $versions->map(function (CountryPackVersion $version) use ($rules, $paths): array {
            $carried = $rules->where('country_pack_version_id', $version->id)->keyBy('legal_rule_id');
            $waiting = $carried
                ->map(static fn (LegalRuleVersion $rule): ?array => $paths[(int) $rule->id]['next'])
                // A rule waits for the pack once it is approved, and that is the pack's own next step.
                ->reject(static fn (?array $next): bool => $next === null || $next['step'] === 'published')
                ->groupBy('step')
                ->map(static fn ($same): array => ['step' => $same[0]['step'], 'permission' => $same[0]['permission'], 'en' => $same[0]['en'], 'ar' => $same[0]['ar'], 'count' => $same->count()])
                ->values()->all();

            return [
                'version' => [
                    ...$version->only(['id', 'version_label', 'status']),
                    'worded' => RuleWords::say('status.'.$version->status),
                    'effective_from' => $version->effective_from?->toDateString(),
                    'recorded_at' => $version->recorded_at?->toIso8601String(),
                    'replaces' => $version->supersedes?->only(['id', 'version_label']),
                ],
                'pack' => [
                    ...$version->pack->only(['id', 'code', 'topic', 'title', 'title_ar']),
                    'topic_name' => RuleCitation::topics()[$version->pack->topic] ?? null,
                    'test_only' => $version->pack->isSynthetic(),
                ],
                'place' => $version->pack->jurisdiction?->only(['id', 'code', 'name', 'name_ar']),
                'rules' => $carried->count(),
                'rules_done' => $carried->filter(static fn (LegalRuleVersion $rule): bool => $rule->isActive())->count(),
                'proposed_by_a_model' => $carried->filter(static fn (LegalRuleVersion $rule): bool => $rule->isProposal())->count(),
                // The rules come first: a pack is tried out once what is in it stands.
                'waiting' => $waiting,
                'next' => $waiting === [] ? $this->path->ofPack($version)['next'] : null,
            ];
        })->all()];
    }
}
