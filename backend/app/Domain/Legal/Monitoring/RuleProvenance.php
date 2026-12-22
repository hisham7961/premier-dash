<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Legal\Worded;
use App\Models\LegalRuleVersion;
use App\Models\LegalRuleVersionSource;
use App\Models\LegalSourceChange;

/**
 * How much a rule version can be trusted today, for every place a figure rests on one.
 *
 * It is as good as the weakest text it quotes. A rule that quotes nothing is `unknown`, and so is one
 * whose texts nobody verified as far as anybody recorded.
 */
final class RuleProvenance
{
    public const UNKNOWN = 'unknown';

    /** From the weakest to the strongest. */
    public const STATES = ['disputed', self::UNKNOWN, 'unverified', 'machine_checked', 'human_verified'];

    /**
     * @param  iterable<int|string|null>  $versionIds
     * @return array<int, array<string, mixed>>
     */
    public static function of(iterable $versionIds): array
    {
        $ids = collect($versionIds)->filter()->map(intval(...))->unique()->values()->all();

        if ($ids === []) {
            return [];
        }

        $versions = LegalRuleVersion::query()
            ->with(['citations.sourceVersion.source'])
            ->whereKey($ids)
            ->get();

        $undecided = LegalSourceChange::query()->open()
            ->whereIn('legal_source_id', $versions->flatMap(
                static fn (LegalRuleVersion $version) => $version->citations->pluck('sourceVersion.legal_source_id'),
            )->filter()->unique()->values()->all())
            ->pluck('id', 'legal_source_id');

        return $versions
            ->mapWithKeys(static fn (LegalRuleVersion $version): array => [
                (int) $version->id => self::present($version, $undecided->all()),
            ])
            ->all();
    }

    /**
     * @param  array<int, int>  $undecided  source id to the change nobody has decided yet
     * @return array<string, mixed>
     */
    private static function present(LegalRuleVersion $version, array $undecided): array
    {
        $sources = $version->citations
            ->filter(static fn (LegalRuleVersionSource $citation): bool => $citation->sourceVersion?->source !== null)
            ->map(static function (LegalRuleVersionSource $citation) use ($undecided): array {
                $text = $citation->sourceVersion;
                $source = $text->source;
                $health = SourceHealth::of($source);

                return [
                    'id' => (int) $source->id,
                    'version_id' => (int) $text->id,
                    'name' => $source->name,
                    'name_ar' => $source->name_ar,
                    'version_label' => $text->version_label,
                    'article' => $citation->article(),
                    'trust_tier' => $source->trust_tier,
                    'verification_state' => $text->verification_state,
                    'confidence' => $text->confidence === null ? null : (string) $text->confidence,
                    'reviewed_at' => $text->reviewed_at?->toIso8601String(),
                    'health' => Worded::of('source_health', $health),
                    'is_stale' => in_array($health, SourceHealth::STALE, true),
                    'last_read_at' => $source->last_succeeded_at?->toIso8601String(),
                    'undecided_change_id' => isset($undecided[(int) $source->id]) ? (int) $undecided[(int) $source->id] : null,
                ];
            })
            ->values();

        $state = self::weakest($sources->pluck('verification_state')->all());

        return [
            'written_by' => $version->provenance,
            'confidence' => $version->confidence === null ? null : (string) $version->confidence,
            'reviewed_at' => $version->reviewed_at?->toIso8601String(),
            'verification' => Worded::of('verification', $state),
            'is_stale' => $sources->contains('is_stale', true),
            'has_undecided_change' => $sources->contains(static fn (array $source): bool => $source['undecided_change_id'] !== null),
            'sources' => $sources->all(),
        ];
    }

    /** @param  list<?string>  $states */
    private static function weakest(array $states): string
    {
        $ranks = array_flip(self::STATES);
        $known = array_map(static fn (?string $state): int => $ranks[$state] ?? $ranks[self::UNKNOWN], $states);

        return $known === [] ? self::UNKNOWN : self::STATES[min($known)];
    }
}
