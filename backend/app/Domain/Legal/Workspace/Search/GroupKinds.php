<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Search;

use App\Domain\Access\Permissions;
use App\Domain\Legal\CrossBorder\TwoSides;
use App\Domain\Legal\LegalFactKey;
use App\Models\ExpansionStudy;
use App\Models\IntercompanyArrangement;
use App\Models\RelatedParty;
use App\Models\TransferPricingWorkpaper;
use App\Models\User;
use App\Models\WhatIfScenario;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a company has with the parties it is related to, and what somebody thought through about it: a
 * market looked at, a change tried out.
 *
 * Who a party is costs its own permission, and one of the owner's own companies is not named at all to
 * somebody who does not hold it. So a word that is only such a name finds nothing for them.
 */
final readonly class GroupKinds
{
    public function __construct(private TwoSides $sides) {}

    /** @return array<string, array<string, mixed>> */
    public function kinds(User $reader): array
    {
        return [
            'legal_related_party' => [
                'part' => 'crossBorder',
                'permission' => Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
                'route' => '/legal/cross-border/related-parties',
                'named' => ['name'],
                'recency' => 'name',
                'order' => 'asc',
                'query' => fn (string $like): Builder => $this->partiesCalled($like),
                'present' => static function ($rows): array {
                    $whose = SearchHit::whose($rows);

                    return $rows->map(static fn (RelatedParty $row): array => SearchHit::of(
                        $row,
                        $row->name,
                        [$whose[(int) $row->legal_entity_id] ?? null],
                        $row->effective_from?->toDateString(),
                        $row->basis,
                        (int) $row->legal_entity_id,
                    ))->all();
                },
            ],
            // Whoever named an agreement often named the other side in it, so that costs what the name of a party costs.
            'legal_agreement' => [
                'part' => 'crossBorder',
                'permission' => Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
                'route' => '/legal/cross-border/agreements',
                'named' => ['title'],
                'recency' => 'effective_from',
                'order' => 'desc',
                'query' => fn (string $like): Builder => $this->agreementsCalled($like),
                'present' => static function ($rows): array {
                    $whose = SearchHit::whose($rows);

                    return $rows->map(static fn (IntercompanyArrangement $row): array => SearchHit::of(
                        $row,
                        $row->title,
                        [$whose[(int) $row->legal_entity_id] ?? null],
                        $row->effective_from?->toDateString(),
                        $row->kind,
                        (int) $row->legal_entity_id,
                    ))->all();
                },
            ],
            // Found by the agreement it is about or by the party, and only the version that counts now.
            'legal_pricing_file' => [
                'part' => 'crossBorder',
                'permission' => Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
                'route' => '/legal/cross-border/transfer-pricing',
                'named' => ['(select a.title from intercompany_arrangements a where a.id = transfer_pricing_workpapers.intercompany_arrangement_id)'],
                'recency' => 'period_to',
                'order' => 'desc',
                'query' => fn (string $like): Builder => TransferPricingWorkpaper::query()
                    ->with(['arrangement:id,title', 'party'])
                    ->where(fn (Builder $q): Builder => $q
                        ->whereIn('intercompany_arrangement_id', $this->agreementsCalled($like)->select('id'))
                        ->orWhereIn('related_party_id', $this->partiesCalled($like)->select('id')))
                    ->whereNotIn('id', TransferPricingWorkpaper::query()->whereNotNull('supersedes_id')->select('supersedes_id')),
                'present' => static function ($rows): array {
                    $whose = SearchHit::whose($rows);

                    return $rows->map(static fn (TransferPricingWorkpaper $row): array => SearchHit::of(
                        $row,
                        // One that is about no agreement was found by its party, so this reader may be told who that is.
                        $row->arrangement?->title ?? $row->party?->name ?? (string) __('legal_cross_border.workpaper.categories.'.$row->category),
                        [
                            $row->arrangement === null ? null : (string) __('legal_cross_border.workpaper.categories.'.$row->category),
                            $whose[(int) $row->legal_entity_id] ?? null,
                        ],
                        $row->period_to?->toDateString(),
                        $row->state,
                        (int) $row->legal_entity_id,
                    ))->all();
                },
            ],
            'legal_study' => [
                'part' => 'expansion',
                'of' => PartsInSearch::ENTITY_OR_NOBODY,
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/expansion',
                'named' => ['title', 'title_ar'],
                'recency' => 'id',
                'order' => 'desc',
                'query' => static fn (string $like): Builder => ExpansionStudy::query()
                    ->with('legalEntity:id,name,name_ar,short_name')
                    ->where(static fn (Builder $q): Builder => $q
                        ->where('title', 'ilike', $like)
                        ->orWhere('title_ar', 'ilike', $like))
                    // One that was corrected is read on the study that took its place.
                    ->whereDoesntHave('revisedBy'),
                'present' => static fn ($rows): array => $rows->map(static fn (ExpansionStudy $study): array => SearchHit::of(
                    $study,
                    SearchHit::inLanguage($study->title, $study->title_ar),
                    [$study->legalEntity?->displayName(app()->getLocale() === 'ar' ? 'ar' : 'en')],
                    $study->recorded_at?->toDateString(),
                    null,
                    $study->legal_entity_id === null ? null : (int) $study->legal_entity_id,
                ))->all(),
            ],
            // Somebody's own, and what others shared.
            'legal_scenario' => [
                'part' => 'simulator',
                'of' => PartsInSearch::ENTITY_OR_NOBODY,
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/simulator',
                'named' => ['name'],
                'recency' => 'updated_at',
                'order' => 'desc',
                'query' => static fn (string $like): Builder => WhatIfScenario::query()
                    ->with('legalEntity:id,name,name_ar,short_name')
                    ->where(static fn (Builder $q): Builder => $q
                        ->where('name', 'ilike', $like)
                        ->orWhere('description', 'ilike', $like))
                    ->whereNotNull('legal_scenario_type')
                    ->where(static fn (Builder $q): Builder => $q->where('user_id', $reader->id)->orWhere('shared', true)),
                'present' => static fn ($rows): array => $rows->map(static fn (WhatIfScenario $row): array => SearchHit::of(
                    $row,
                    $row->name,
                    [$row->legalEntity?->displayName(app()->getLocale() === 'ar' ? 'ar' : 'en')],
                    $row->updated_at?->toDateString(),
                    $row->planning_status,
                    $row->legal_entity_id === null ? null : (int) $row->legal_entity_id,
                ))->all(),
            ],
        ];
    }

    /**
     * The parties on the register now that this could be the name of, without those of the owner's own
     * companies that this reader does not hold.
     *
     * @return Builder<RelatedParty>
     */
    private function partiesCalled(string $like): Builder
    {
        return $this->thatMayBeNamed(static fn (): Builder => RelatedParty::query()
            ->where('name', 'ilike', $like)
            ->whereNull('superseded_by_id')
            // A model's proposal is on the register when somebody accepts it.
            ->where('provenance', '<>', LegalFactKey::AI_PROPOSED));
    }

    /** Agreements by what they are called, but for those with a company this reader may not be told of. */
    private function agreementsCalled(string $like): Builder
    {
        $called = static fn (): Builder => IntercompanyArrangement::query()->where('title', 'ilike', $like);
        $theirParties = static fn (): Builder => RelatedParty::query()->whereIn('id', $called()->whereNotNull('related_party_id')->select('related_party_id'));

        return $called()->where(fn (Builder $q): Builder => $q
            // A cost several share is with nobody in particular.
            ->whereNull('related_party_id')
            ->orWhereIn('related_party_id', $this->thatMayBeNamed($theirParties)->select('id')));
    }

    /**
     * Those of them that are no company of the owner's own, or one that this reader holds.
     *
     * @param  Closure(): Builder  $parties
     */
    private function thatMayBeNamed(Closure $parties): Builder
    {
        $held = $parties()->whereNotNull('counterparty_legal_entity_id')->distinct()->pluck('counterparty_legal_entity_id')
            ->map(intval(...))
            ->filter(fn (int $entity): bool => $this->sides->held($entity) !== null);

        return $parties()->where(static fn (Builder $q): Builder => $q
            ->whereNull('counterparty_legal_entity_id')
            ->orWhereIn('counterparty_legal_entity_id', $held));
    }
}
