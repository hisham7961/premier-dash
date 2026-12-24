<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Worded;
use App\Models\LegalRuleVersion;
use App\Models\LegalRuleVersionSource;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceVersion;

/**
 * How much a rule version can be trusted today, for every place a figure rests on one.
 *
 * It is as good as the weakest text it quotes. A rule that quotes nothing is `unknown`, and so is one
 * whose texts nobody verified as far as anybody recorded.
 */
final class RuleProvenance
{
    public const UNKNOWN = 'unknown';

    /** Its text ran out and none was accepted in its place, or the acceptance of it was taken back. */
    public const NO_LONGER_STANDS = 'no_longer_stands';

    /** Somebody compared it, and nobody can say with which official text. */
    public const NO_OFFICIAL_PLACE = 'no_official_place';

    /** From the weakest to the strongest. */
    public const STATES = [
        self::NO_LONGER_STANDS, LegalSourceVersion::DISPUTED, self::UNKNOWN, LegalSourceVersion::UNVERIFIED,
        self::NO_OFFICIAL_PLACE, LegalSourceVersion::MACHINE_CHECKED, LegalSourceVersion::HUMAN_VERIFIED,
    ];

    /**
     * @param  iterable<int|string|null>  $versionIds
     * @return array<int, array<string, mixed>>
     */
    public static function of(iterable $versionIds): array
    {
        $ids = collect($versionIds)->filter()->map(static fn (int|string $id): int => (int) $id)->unique()->values()->all();

        if ($ids === []) {
            return [];
        }

        $versions = LegalRuleVersion::query()
            ->with(['citations.sourceVersion.source', 'citations.sourceVersion.lastComparison'])
            ->whereKey($ids)
            ->get();

        $verified = LegalSourceVersion::query()
            ->whereKey($versions->flatMap(static fn (LegalRuleVersion $version) => $version->citations->pluck('legal_source_version_id'))->unique()->values()->all())
            ->verified()->pluck('id')->flip();
        $undecided = LegalSourceChange::query()->open()
            ->whereIn('legal_source_id', $versions->flatMap(
                static fn (LegalRuleVersion $version) => $version->citations->pluck('sourceVersion.legal_source_id'),
            )->filter()->unique()->values()->all())
            ->pluck('id', 'legal_source_id');

        return $versions
            ->mapWithKeys(static fn (LegalRuleVersion $version): array => [
                (int) $version->id => self::present($version, $undecided->all(), $verified->all()),
            ])
            ->all();
    }

    /**
     * @param  array<int, int>  $undecided  source id to the change nobody has decided yet
     * @param  array<int, int>  $verified  the texts a rule may rest on, by their id
     * @return array<string, mixed>
     */
    private static function present(LegalRuleVersion $version, array $undecided, array $verified): array
    {
        $sources = $version->citations
            ->filter(static fn (LegalRuleVersionSource $citation): bool => $citation->sourceVersion?->source !== null)
            ->map(static function (LegalRuleVersionSource $citation) use ($version, $undecided, $verified): array {
                $text = $citation->sourceVersion;
                $source = $text->source;
                $health = SourceHealth::of($source);
                $checked = match (true) {
                    ! self::stillStands($text, $version) => self::NO_LONGER_STANDS,
                    isset($verified[(int) $text->id]) => (string) $text->verification_state,
                    default => UncomparedTexts::saidOf($text),
                };

                return [
                    'id' => (int) $source->id,
                    'version_id' => (int) $text->id,
                    'name' => $source->name,
                    'name_ar' => $source->name_ar,
                    'version_label' => $text->version_label,
                    'article' => $citation->article(),
                    'trust_tier' => $source->trust_tier,
                    'verification_state' => $checked,
                    'verification' => Worded::of('verification', $checked),
                    // The day somebody last held it beside the original, and which official text that was.
                    'compared_on' => $text->lastComparison?->compared_on->toDateString(),
                    'compared_with' => $text->lastComparison?->compared_with,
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

    /**
     * Whoever compared it with the official text did so while it was one. A rule whose own time is
     * over keeps the text of that time, which has ended as it should have.
     */
    private static function stillStands(LegalSourceVersion $text, LegalRuleVersion $version): bool
    {
        $today = BusinessTime::today()->toDateString();
        $isOver = static fn (LegalSourceVersion|LegalRuleVersion $row): bool => $row->effective_to !== null && $row->effective_to->toDateString() < $today;

        return match ($text->status) {
            LegalSourceVersion::WITHDRAWN => false,
            // One that was replaced is told by the change that replaced it.
            LegalSourceVersion::ACCEPTED => ! $isOver($text) || ! $version->isActive() || $isOver($version),
            default => true,
        };
    }

    /** @param  list<?string>  $states */
    private static function weakest(array $states): string
    {
        $ranks = array_flip(self::STATES);
        $known = array_map(static fn (?string $state): int => $ranks[$state] ?? $ranks[self::UNKNOWN], $states);

        return $known === [] ? self::UNKNOWN : self::STATES[min($known)];
    }
}
