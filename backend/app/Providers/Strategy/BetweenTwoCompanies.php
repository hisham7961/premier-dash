<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\CrossBorder\ArrangementView;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\TwoSides;
use App\Domain\Legal\CrossBorder\Workpapers;
use App\Domain\Legal\RecordPage;
use App\Domain\Strategy\Ports\LegalReference;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Said;
use App\Models\IntercompanyArrangement;
use App\Models\LegalEntity;
use App\Models\RelatedParty;
use App\Models\TransferPricingWorkpaper;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * What the compliance center holds on dealings of two companies that belong together: the agreements of
 * each with the other, how far their prices are settled, and what waits for somebody.
 *
 * It is told to a person who holds both companies whole, and to nobody else: unattended work holds one
 * company at a time and is answered that it may not read this.
 */
final readonly class BetweenTwoCompanies
{
    public function __construct(
        private LegalEntityContext $entities,
        private EntityClock $clock,
        private TwoSides $sides,
        private ArrangementView $agreements,
        private Workpapers $papers,
    ) {}

    public function standing(LegalEntity $one, LegalEntity $other): LegalStanding
    {
        $reader = WhoAsks::now();

        if ($reader === null || $one->is($other) || ! $reader->hasPermission(Permissions::LEGAL_VIEW)) {
            return new LegalStanding(LegalStanding::NOT_PERMITTED);
        }

        // The page stands on one of the two. These two are read, as far as the reader's own grants go.
        return $this->entities->runOverThese($reader, [(int) $one->id, (int) $other->id], function () use ($one, $other, $reader): LegalStanding {
            if ($this->sides->held((int) $one->id) === null || $this->sides->held((int) $other->id) === null) {
                return new LegalStanding(LegalStanding::NOT_PERMITTED);
            }

            return $this->read($one, $other, $reader);
        });
    }

    private function read(LegalEntity $one, LegalEntity $other, User $reader): LegalStanding
    {
        $found = new FoundInTheLaw;
        $on = $this->clock->date($one)->toDateString();
        $link = $this->sides->between((int) $one->id, (int) $other->id);
        $isRecorded = $link !== null;

        if ($link?->state === CrossBorderVocabulary::RELATIONSHIP_REQUESTED) {
            $found->condition(Said::of('strategy_bridges.between.link_waits'), open: true);
        } elseif ($link === null) {
            $found->condition(Said::of('strategy_bridges.between.not_linked'), open: true);
        }

        foreach ([[$one, $other], [$other, $one]] as [$ours, $theirs]) {
            $parties = RelatedParty::query()->where('legal_entity_id', $ours->id)->where('counterparty_legal_entity_id', $theirs->id)
                ->pluck('id')->map(intval(...))->all();

            if ($parties === []) {
                continue;
            }

            $isRecorded = true;
            $this->agreementsOf($found, $ours, $theirs, $parties, $on, $reader);
            $this->pricesOf($found, $ours, $theirs, $parties, $on);
        }

        return $found->standing(match (true) {
            ! $isRecorded => LegalStanding::NOT_RESEARCHED,
            $found->isOpen || $found->references === [] => LegalStanding::PARTLY_KNOWN,
            default => LegalStanding::CLEAR,
        }, $on);
    }

    /** @param  list<int>  $parties */
    private function agreementsOf(FoundInTheLaw $found, LegalEntity $ours, LegalEntity $theirs, array $parties, string $on, User $reader): void
    {
        /** @var Collection<int, IntercompanyArrangement> $rows */
        $rows = IntercompanyArrangement::query()->with(['party', 'evidence', 'workpapers'])
            ->where('legal_entity_id', $ours->id)->whereIn('related_party_id', $parties)->orderBy('effective_from')->orderBy('id')->get();
        $told = array_column($this->agreements->many($ours, $rows, $reader), null, 'id');

        foreach ($rows as $row) {
            $kind = self::worded((string) $row->kind);
            $about = $told[(int) $row->id];
            $found->references[] = new LegalReference(
                'agreement', (int) $row->id, null,
                (string) ($about['title'] ?? $kind['en']), (string) ($about['title'] ?? $kind['ar']), RecordPage::about($row),
            );
            $sides = ['kind' => $kind, 'ours' => self::named($ours), 'theirs' => self::named($theirs)];

            if ($row->effective_to !== null && $row->effective_to->toDateString() < $on) {
                $found->condition(Said::of('strategy_bridges.between.ended', [...$sides, 'day' => $row->effective_to->toDateString()]), open: true);

                continue;
            }

            $found->condition(Said::of('strategy_bridges.between.agreed'.($row->effective_to === null ? '' : '_until'), [
                ...$sides, 'from' => $row->effective_from->toDateString(), 'to' => (string) $row->effective_to?->toDateString(),
            ]));

            foreach ($about['reasons'] as $reason) {
                $found->condition(Said::of('strategy_bridges.between.lacks', [
                    ...$sides, 'text' => ['en' => (string) $reason['text'], 'ar' => (string) $reason['text_ar']],
                ]), open: true);
            }

            if (($about['answer']['status'] ?? null) === CrossBorderVocabulary::REVIEW_REQUIRED) {
                $found->condition(Said::of('strategy_bridges.between.tax_waits', $sides), open: true);
            }
        }
    }

    /**
     * How far the prices between the two are settled: the last paper on each thing that is priced.
     *
     * @param  list<int>  $parties
     */
    private function pricesOf(FoundInTheLaw $found, LegalEntity $ours, LegalEntity $theirs, array $parties, string $on): void
    {
        $papers = TransferPricingWorkpaper::query()->where('legal_entity_id', $ours->id)->whereIn('related_party_id', $parties)
            ->where('state', '<>', CrossBorderVocabulary::WORKPAPER_SUPERSEDED)
            ->orderByDesc('period_to')->orderByDesc('version')->get()
            ->unique(static fn (TransferPricingWorkpaper $one): string => $one->category.'|'.$one->intercompany_arrangement_id);

        foreach ($papers as $paper) {
            $kind = self::worded((string) $paper->category);
            $sides = [
                'kind' => $kind, 'ours' => self::named($ours), 'theirs' => self::named($theirs), 'to' => $paper->period_to->toDateString(),
            ];
            $found->references[] = new LegalReference(
                'transfer_price', (int) $paper->id, (int) $paper->version, $kind['en'], $kind['ar'], RecordPage::about($paper),
            );

            match (true) {
                $paper->state === CrossBorderVocabulary::WORKPAPER_DRAFT => $found->condition(Said::of('strategy_bridges.between.price_waits', $sides), open: true),
                $paper->period_to->toDateString() < $on => $found->condition(Said::of('strategy_bridges.between.price_ended', $sides), open: true),
                $this->papers->hasDrifted($ours, $paper) => $found->condition(Said::of('strategy_bridges.between.price_moved', $sides), open: true),
                default => $found->condition(Said::of('strategy_bridges.between.price_settled', $sides)),
            };
        }
    }

    /** @return array{en: string, ar: string} */
    private static function named(LegalEntity $entity): array
    {
        return ['en' => $entity->displayName(), 'ar' => $entity->displayName('ar')];
    }

    /** @return array{en: string, ar: string} */
    private static function worded(string $kind): array
    {
        return ['en' => (string) __('strategy_bridges.kinds.'.$kind, [], 'en'), 'ar' => (string) __('strategy_bridges.kinds.'.$kind, [], 'ar')];
    }
}
