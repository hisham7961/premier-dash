<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Worded;
use App\Domain\Legal\Worded;
use App\Models\LegalChangeImpact;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;

/**
 * What changed in the official texts of the places these companies are in, and what nobody has settled
 * yet.
 *
 * A change stays unsettled until somebody entitled to has decided what it means for these companies.
 * No score takes it in before then, and the figure says how many are waiting. Where no official
 * source is being read, nothing would be noticed, so there is no figure at all.
 */
final class ChangesInLaw
{
    public const NOT_ASSESSED = 'not_assessed';

    public const ASSESSED = 'assessed';

    public const APPROVED = 'approved';

    public const SET_ASIDE = 'set_aside';

    public function of(TowerScope $scope): Metric
    {
        $places = array_keys($scope->places());
        $concerned = LegalChangeImpact::query()->whereIn('legal_entity_id', $scope->everybodysIds())->get();
        // In the law of the places they are in, or found to concern one of them wherever it was made.
        $found = LegalSourceChange::query()->where(static fn ($about) => $about
            ->whereHas('source', static fn ($source) => $source->whereIn('jurisdiction_id', $places))
            ->orWhereIn('id', $concerned->pluck('legal_source_change_id')->unique()->values()->all()))
            ->when($scope->within !== null, static fn ($all) => $all->whereHas('source', static fn ($source) => $scope->narrow($source)));

        $waiting = $found->clone()->open()->count();
        $settled = $found->clone()->where('state', '<>', LegalSourceChange::OPEN);
        $meta = [
            'waiting' => $waiting,
            'settled' => $settled->clone()->count(),
            'last_settled_on' => $settled->clone()->whereNotNull('decided_at')->max('decided_at') === null
                ? null
                : substr((string) $settled->clone()->max('decided_at'), 0, 10),
        ];

        if ($waiting + $meta['settled'] === 0 && ! LegalSource::query()->whereIn('jurisdiction_id', $places)->exists()) {
            [$en, $ar] = TowerWords::pair('changes.nobody_reads_the_law');

            return Metric::unavailable(Unavailable::NOT_YET_MEASURED, $en, [...$meta, 'changes' => []], $ar);
        }

        $rows = $found->clone()
            ->with(['source.jurisdiction', 'beforeVersion:id,version_label', 'recordedVersion:id,version_label'])
            // What waits comes first, and the latest of each.
            ->orderByRaw('(state = ?) desc', [LegalSourceChange::OPEN])
            ->orderByDesc('detected_at')
            ->orderByDesc('id')
            ->limit(References::CAP)
            ->get()
            ->map(static function (LegalSourceChange $change) use ($concerned, $scope): array {
                $mine = $concerned->where('legal_source_change_id', $change->id);
                $compared = is_array($change->comparison) ? $change->comparison : [];

                return [
                    'id' => (int) $change->id,
                    'source' => ['id' => (int) $change->legal_source_id, 'name' => (string) $change->source?->name, 'name_ar' => (string) $change->source?->name_ar,
                        // How the source stands, so that a text nobody accepted is not read as the law.
                        'review_state' => Worded::of('review_state', (string) $change->source?->review_state)],
                    'place' => TowerScope::placed($change->source?->jurisdiction),
                    'found_on' => $change->detected_at?->toDateString(),
                    'kind' => Worded::of('change_kind', (string) $change->change_kind),
                    'takes_effect_on' => $change->takes_effect_on?->toDateString(),
                    'reviewed' => ! $change->isOpen(),
                    'impact' => TowerWords::worded('impact', match (true) {
                        $change->state === LegalSourceChange::ACCEPTED => self::APPROVED,
                        $change->state === LegalSourceChange::REFUSED => self::SET_ASIDE,
                        $mine->contains(static fn (LegalChangeImpact $impact): bool => $impact->assessed_at !== null) => self::ASSESSED,
                        default => self::NOT_ASSESSED,
                    }),
                    'companies' => $mine->pluck('legal_entity_id')->unique()
                        ->map(static fn ($id): array => TowerScope::named($scope->everyone[(int) $id]))->values()->all(),
                    'difference' => [
                        'from' => $change->beforeVersion?->version_label,
                        'to' => $change->recordedVersion?->version_label,
                        'unit' => $compared['unit'] ?? null,
                        'changed' => (int) ($compared['changed'] ?? 0),
                        'added' => (int) ($compared['added'] ?? 0),
                        'removed' => (int) ($compared['removed'] ?? 0),
                    ],
                    'link' => (string) RecordPage::about($change),
                    'source_link' => RecordPage::PAGES[LegalSource::class].$change->legal_source_id,
                ];
            })->all();

        return Metric::ok($waiting, [
            ...$meta,
            'changes' => $rows,
            'changes_are_capped_at' => References::CAP,
            'references' => References::of([
                References::JURISDICTIONS => array_values(array_filter(array_column(array_column($rows, 'place'), 'id'))),
                References::RULE_VERSIONS => $concerned->pluck('rule_version_ids')->flatten()->filter()->unique()->values()->all(),
            ]),
        ]);
    }
}
