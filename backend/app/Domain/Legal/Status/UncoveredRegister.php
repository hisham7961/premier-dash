<?php

declare(strict_types=1);

namespace App\Domain\Legal\Status;

use App\Domain\Legal\EntityJurisdictions;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use Carbon\CarbonImmutable;

/**
 * Where this platform has nothing approved to say, by place, by subject and by time.
 *
 * The other half of every list of obligations. A country with no rules on a subject produces no
 * obligation, no warning and no gap in a score, so an empty screen and an unresearched one look the
 * same unless something says which it is.
 */
final class UncoveredRegister
{
    /** No approved rules on this subject at all. */
    public const NEVER = 'no_approved_rules';

    /** Approved rules exist and do not reach every day of the year asked about. */
    public const PART_OF_THE_YEAR = 'part_of_the_year';

    /**
     * @return array{
     *     year: array{from: string, to: string},
     *     jurisdictions: list<array<string, mixed>>,
     *     obligations: list<array<string, mixed>>,
     *     subjects_uncovered: int,
     *     note: array{en: string, ar: string},
     * }
     */
    public function of(LegalEntity $entity, string $today): array
    {
        $from = CarbonImmutable::parse($today)->startOfYear()->toDateString();
        $to = CarbonImmutable::parse($today)->endOfYear()->toDateString();
        $places = EntityJurisdictions::on($entity, $today);
        $windows = $this->windows(array_map(static fn (Jurisdiction $place): int => (int) $place->id, $places));

        $jurisdictions = [];
        $subjects = 0;

        foreach ($places as $place) {
            $uncovered = [];

            foreach (CountryPack::TOPICS as $topic) {
                $gaps = self::gaps($windows[(int) $place->id][$topic] ?? [], $from, $to);

                if ($gaps === []) {
                    continue;
                }

                $uncovered[] = [
                    'topic' => $topic,
                    'why' => isset($windows[(int) $place->id][$topic]) ? self::PART_OF_THE_YEAR : self::NEVER,
                    'periods' => $gaps,
                ];
            }

            $subjects += count($uncovered);
            $jurisdictions[] = [
                'id' => (int) $place->id,
                'code' => (string) $place->code,
                'level' => (string) $place->level,
                'name' => $place->displayName('en'),
                'name_ar' => $place->displayName('ar'),
                'coverage_status' => (string) $place->coverage_status,
                'topics_covered' => count(CountryPack::TOPICS) - count($uncovered),
                'topics' => $uncovered,
            ];
        }

        return [
            'year' => ['from' => $from, 'to' => $to],
            'jurisdictions' => $jurisdictions,
            'obligations' => $this->obligations($entity),
            'subjects_uncovered' => $subjects,
            'note' => [
                'en' => 'Nothing here means nothing is owed. It means no approved rule says either way.',
                'ar' => 'لا يعني شيء هنا أن لا التزام عليك، بل يعني أنه لا توجد قاعدة معتمدة تجزم بذلك أو بخلافه.',
            ],
        ];
    }

    /**
     * Duties on record whose rule nobody stands behind for their period.
     *
     * @return list<array<string, mixed>>
     */
    private function obligations(LegalEntity $entity): array
    {
        return LegalObligation::query()
            ->where('legal_entity_id', $entity->id)
            ->where('lifecycle_state', '<>', LegalObligation::CLOSED)
            ->whereIn('status_because', StatusJudgement::UNCOVERED)
            ->with(['rule:id,key,title,title_ar', 'jurisdiction:id,code', 'determinedByVersion.packVersion'])
            ->orderBy('id')
            ->limit(ConfirmedCritical::LIMIT)
            ->get()
            ->map(static function (LegalObligation $row): array {
                $standing = RuleStanding::of($row, $row->determinedByVersion);

                return [
                    'id' => (int) $row->id,
                    'title' => $row->called(),
                    'topic' => (string) $row->topic,
                    'jurisdiction' => $row->jurisdiction?->code,
                    'period_key' => (string) $row->period_key,
                    'rule_version_id' => $row->determined_rule_version_id === null ? null : (int) $row->determined_rule_version_id,
                    'rule_approval_state' => ['code' => $standing] + RuleStanding::describe($standing),
                ];
            })
            ->all();
    }

    /**
     * The dates approved, unwithdrawn packs speak for, by jurisdiction and subject.
     *
     * @param  list<int>  $jurisdictionIds
     * @return array<int, array<string, list<array{0: string, 1: ?string}>>>
     */
    private function windows(array $jurisdictionIds): array
    {
        $windows = [];

        $versions = CountryPackVersion::query()
            ->whereIn('status', CountryPackVersion::READABLE)
            ->whereNull('withdrawn_at')
            ->whereNotNull('effective_from')
            ->whereHas('pack', fn ($q) => $q->real()->whereIn('jurisdiction_id', $jurisdictionIds))
            ->with('pack:id,jurisdiction_id,topic')
            ->orderBy('effective_from')
            ->get(['id', 'country_pack_id', 'effective_from', 'effective_to']);

        foreach ($versions as $version) {
            $windows[(int) $version->pack->jurisdiction_id][(string) $version->pack->topic][] = [
                $version->effective_from->toDateString(),
                $version->effective_to?->toDateString(),
            ];
        }

        return $windows;
    }

    /**
     * The days of a span none of these windows reaches.
     *
     * @param  list<array{0: string, 1: ?string}>  $windows  oldest first
     * @return list<array{from: string, to: string}>
     */
    private static function gaps(array $windows, string $from, string $to): array
    {
        $gaps = [];
        $next = $from;

        foreach ($windows as [$opens, $closes]) {
            if ($opens > $to || ($closes !== null && $closes < $next)) {
                continue;
            }

            if ($opens > $next) {
                $gaps[] = ['from' => $next, 'to' => CarbonImmutable::parse($opens)->subDay()->toDateString()];
            }

            if ($closes === null) {
                return $gaps;
            }

            $next = max($next, CarbonImmutable::parse($closes)->addDay()->toDateString());
        }

        return $next > $to ? $gaps : [...$gaps, ['from' => $next, 'to' => $to]];
    }
}
