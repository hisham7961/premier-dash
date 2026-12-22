<?php

declare(strict_types=1);

namespace App\Domain\Legal\Industries;

use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RuleReach;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\CountryPack;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceVersion;
use Illuminate\Support\Collection;

/**
 * What this platform holds about an activity in a country: nothing, something nobody has approved,
 * or approved rules.
 *
 * An activity can be chosen for a company the day it is added to the list. That says nothing about
 * whether anybody has read a country's law on it, and a blank where a rule would be reads as
 * nothing to do. So every pair answers, and the answer for a pair nobody has researched is that.
 *
 * It never answers "complete". Approved rules are the ones this platform holds, and nothing here
 * knows how many there should be.
 */
final class ActivityCoverage
{
    public const NONE = 'none';

    public const RULES_APPROVED = 'rules_approved';

    /** Nothing in any state names this activity here. */
    public const NOT_RESEARCHED = 'no_rules_researched';

    /** Something does, and none of it is approved and in force on the date asked about. */
    public const NOT_APPROVED = 'rules_recorded_and_not_in_force';

    /**
     * @param  list<int>  $jurisdictionIds
     * @param  list<string>  $activities
     * @return array<int, array{rules_for_everybody: int, topics_in_force: list<string>, activities: array<string, array{coverage: string, reason: string, recorded: int, sourced: int, approved: int}>}>
     */
    public static function of(array $jurisdictionIds, array $activities, string $date): array
    {
        $held = self::versionsIn($jurisdictionIds);
        $rows = [];

        foreach ($jurisdictionIds as $jurisdictionId) {
            /** @var Collection<int, LegalRuleVersion> $versions */
            $versions = $held->get($jurisdictionId) ?? new Collection;

            // Which of them speaks on the date is settled in one place, whatever asks.
            $governing = $versions->isEmpty() ? [] : (new RulesInForce)
                ->governingOn($jurisdictionId, $date, RuleOutcome::KINDS)['governing'];

            $everybody = 0;
            $topics = [];
            $approved = [];

            foreach ($governing as [, $version]) {
                $topics[(string) $versions->firstWhere('id', $version->id)?->packVersion?->pack?->topic] = true;
                $named = RuleReach::activities($version);
                $everybody += $named === [] ? 1 : 0;

                foreach ($named as $code) {
                    $approved[$code] = ($approved[$code] ?? 0) + 1;
                }
            }

            $rows[$jurisdictionId] = [
                'rules_for_everybody' => $everybody,
                'topics_in_force' => array_values(array_filter(array_keys($topics))),
                'activities' => self::answers($versions, $approved, $activities),
            ];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, LegalRuleVersion>  $versions
     * @param  array<string, int>  $approved
     * @param  list<string>  $activities
     * @return array<string, array{coverage: string, reason: string, recorded: int, sourced: int, approved: int}>
     */
    private static function answers(Collection $versions, array $approved, array $activities): array
    {
        $recorded = [];
        $sourced = [];

        foreach ($versions as $version) {
            foreach (RuleReach::activities($version) as $code) {
                $recorded[$code] = ($recorded[$code] ?? 0) + 1;
                $sourced[$code] = ($sourced[$code] ?? 0) + ($version->accepted_sources_count > 0 ? 1 : 0);
            }
        }

        $answers = [];

        foreach ($activities as $code) {
            $inForce = $approved[$code] ?? 0;

            $answers[$code] = [
                'coverage' => $inForce > 0 ? self::RULES_APPROVED : self::NONE,
                'reason' => match (true) {
                    $inForce > 0 => self::RULES_APPROVED,
                    ($recorded[$code] ?? 0) > 0 => self::NOT_APPROVED,
                    default => self::NOT_RESEARCHED,
                },
                'recorded' => $recorded[$code] ?? 0,
                'sourced' => $sourced[$code] ?? 0,
                'approved' => $inForce,
            ];
        }

        return $answers;
    }

    /**
     * Every rule version held for these jurisdictions, in any state. A pack kept for testing is not
     * somebody's research.
     *
     * @param  list<int>  $jurisdictionIds
     * @return Collection<int, Collection<int, LegalRuleVersion>>
     */
    private static function versionsIn(array $jurisdictionIds): Collection
    {
        return LegalRuleVersion::query()
            ->whereHas('packVersion', static fn ($q) => $q->whereIn(
                'country_pack_id',
                CountryPack::query()->real()->whereIn('jurisdiction_id', $jurisdictionIds)->select('id'),
            ))
            ->with('packVersion:id,country_pack_id', 'packVersion.pack:id,jurisdiction_id,topic')
            ->withCount(['sourceVersions as accepted_sources_count' => static fn ($q) => $q
                ->whereIn('legal_source_versions.status', LegalSourceVersion::CITABLE)])
            ->get()
            ->groupBy(static fn (LegalRuleVersion $version): int => (int) $version->packVersion?->pack?->jurisdiction_id);
    }
}
