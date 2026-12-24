<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Models\LegalEntity;
use App\Models\StrategyAsset;
use App\Models\StrategyBrand;
use App\Models\StrategyOffer;
use App\Models\StrategyProfileFact;
use App\Models\StrategyProfileVersion;

/**
 * How much of a profile is there, how old it is, and what waits.
 *
 * Counted over the parts a company has to have, so that nothing is measured against a list of everything
 * that could be known. What was left out for a reader is said to be there and not counted as missing.
 */
final readonly class HowComplete
{
    /** After so many days somebody should look whether it still holds. */
    public const HOLDS_FOR_DAYS = 180;

    public function __construct(private EntityClock $clock) {}

    /** @return array<string, mixed> */
    public function of(LegalEntity $company, Knowledge $known): array
    {
        $gaps = $known->gaps();
        $open = [];

        foreach ($gaps as $gap) {
            $open[$gap->section][] = $gap->kind;
        }

        $asked = array_values(array_diff(Section::ALL, Section::MAY_BE_NONE));
        $isThere = array_filter($asked, static fn (string $section): bool => array_filter($known->section($section), static fn (Statement $one): bool => $one->saysSomething()) !== [] || in_array($section, $known->withheld, true));
        $oldest = $this->clock->today($company)->subDays(self::HOLDS_FOR_DAYS)->toDateString();
        $old = [];

        foreach (Section::ALL as $section) {
            foreach ($known->section($section) as $one) {
                if ($one->on !== null && $one->on < $oldest) {
                    $old[] = ['section' => $section, 'key' => $one->key, 'on' => $one->on];
                }
            }
        }

        $made = $known->versionId === null ? null : StrategyProfileVersion::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->find($known->versionId);

        return [
            'percent' => intdiv(count($isThere) * 100, count($asked)), 'sections_there' => count($isThere), 'sections_asked' => count($asked),
            'sections' => array_map(static fn (string $section): array => [
                'section' => $section, 'statements' => count($known->section($section)), 'open' => array_values(array_unique($open[$section] ?? [])), 'may_be_none' => in_array($section, Section::MAY_BE_NONE, true),
            ], Section::ALL),
            'gaps' => array_map(static fn (Gap $one): array => ['section' => $one->section, 'kind' => $one->kind, 'key' => $one->statementKey, 'said' => $one->said()], $gaps),
            'ready_for' => array_map($known->isReadyFor(...), Purpose::all()),
            'made_on' => $made?->approved_at->toIso8601String(), 'old' => $old, 'waiting' => $this->waiting($company),
        ];
    }

    /** @return array{facts: int, conflicts: int, brands: int, offers: int, assets: int} what this reader may see of what waits */
    public function waiting(LegalEntity $company): array
    {
        $facts = StrategyProfileFact::query()->where('legal_entity_id', $company->id)->whereIn('state', [StrategyProfileFact::CONFIRMED, StrategyProfileFact::PROPOSED])->get();
        $count = static fn (string $of): int => $of::query()->where('legal_entity_id', $company->id)->where('state', StrategyBrand::PROPOSED)->count();

        return [
            'facts' => $facts->where('state', StrategyProfileFact::PROPOSED)->count(), 'conflicts' => count(FactBook::conflicts($facts)),
            'brands' => $count(StrategyBrand::class), 'offers' => $count(StrategyOffer::class), 'assets' => $count(StrategyAsset::class),
        ];
    }
}
