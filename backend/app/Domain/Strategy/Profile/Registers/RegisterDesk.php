<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Registers;

use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Profile\Facts\FactShape;
use App\Models\LegalEntity;
use App\Models\StrategyAsset;
use App\Models\StrategyBrand;
use App\Models\StrategyEvidence;
use App\Models\StrategyEvidenceLink;
use App\Models\StrategyOffer;
use App\Models\StrategyRegisterChange;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * What the registers of brands, offers and addresses have in common: a row is entered, a person decides on
 * it, it is corrected or put away, and each of these is written down beside it.
 */
final readonly class RegisterDesk
{
    /** What of a row is told in its history as changed, and never the numbers behind it. */
    private const NOT_TOLD = ['id', 'legal_entity_id', 'folded', 'digest', 'host', 'created_at', 'updated_at', 'decided_by', 'decided_at', 'decided_because', 'stated_by', 'needs', 'why', 'looked_at', 'look_state', 'look_reason'];

    private const A_SEASON = 90;

    public function __construct(private EvidenceDesk $evidence) {}

    /**
     * @template M of StrategyBrand|StrategyOffer|StrategyAsset
     *
     * @param  M  $new  not saved yet
     * @param  list<EvidenceDraft>  $evidence
     * @return M
     */
    public function enter(LegalEntity $company, StrategyBrand|StrategyOffer|StrategyAsset $new, ?User $by, array $evidence, bool $isPublic = false): Model
    {
        $new->fill(['legal_entity_id' => $company->id, 'stated_by' => $by?->id]);

        if ($by !== null && $new->state === StrategyBrand::PROPOSED && $new->origin === 'person') {
            // What a person enters is their word already.
            $new->fill(['state' => StrategyBrand::CONFIRMED, 'decided_by' => $by->id, 'decided_at' => now(), 'is_public' => $isPublic]);
        }

        $new->save();
        $this->rests($company, $new, $evidence);
        $this->note($new, 'entered', $by);

        return $new;
    }

    /**
     * The next reading of a figure a record rests on already is not kept each time: one a season is enough.
     *
     * @param  list<EvidenceDraft>  $evidence
     */
    public function rests(LegalEntity $company, Model $record, array $evidence): void
    {
        foreach ($evidence as $draft) {
            if ($draft->kind === EvidenceKind::INTERNAL_FIGURE && $this->restsOnTheFigure($record, (string) $draft->source['metric'])) {
                continue;
            }

            $this->evidence->attach($record, $this->evidence->keep($company, $draft), EvidenceKind::SUPPORTS);
        }
    }

    /**
     * @param  string  $what  `confirm`, `refuse`, `archive` or `restore`
     * @return list<string> what stands in the way
     */
    public function decide(StrategyBrand|StrategyOffer|StrategyAsset $row, string $what, User $by, ?bool $isPublic = null, ?string $because = null): array
    {
        return $this->held($row, function (Model $row) use ($what, $by, $isPublic, $because): array {
            [$from, $to] = [
                'confirm' => [[StrategyBrand::PROPOSED, StrategyBrand::REFUSED], StrategyBrand::CONFIRMED],
                'refuse' => [[StrategyBrand::PROPOSED], StrategyBrand::REFUSED],
                'archive' => [[StrategyBrand::CONFIRMED], StrategyBrand::ARCHIVED],
                'restore' => [[StrategyBrand::ARCHIVED], StrategyBrand::CONFIRMED],
            ][$what];

            if (! in_array($row->state, $from, true)) {
                return ['already_decided'];
            }

            $row->update([
                'state' => $to, 'decided_by' => $by->id, 'decided_at' => now(), 'decided_because' => $because,
                'is_public' => $to === StrategyBrand::CONFIRMED && ($isPublic ?? $row->is_public),
                // Found in what not everybody may see. Confirmed, it is a statement of the company.
                'needs' => $to === StrategyBrand::CONFIRMED ? [] : $row->needs,
            ]);
            $this->note($row, $what, $by, because: $because);

            return [];
        });
    }

    /**
     * @param  array<string, mixed>  $said  only the columns somebody may change
     * @return list<string>
     */
    public function change(StrategyBrand|StrategyOffer|StrategyAsset $row, array $said, User $by): array
    {
        return $this->held($row, function (Model $row) use ($said, $by): array {
            $before = $row->attributesToArray();
            $row->fill($said);

            if ($row->is_public && $row->state !== StrategyBrand::CONFIRMED) {
                return ['confirm_it_first'];
            }

            $changes = [];

            foreach (array_diff_key($row->attributesToArray(), array_flip(self::NOT_TOLD)) as $key => $value) {
                if (FactShape::written(self::plain($before[$key] ?? null)) !== FactShape::written(self::plain($value))) {
                    $changes[$key] = ['from' => $before[$key] ?? null, 'to' => $value];
                }
            }

            if ($changes === []) {
                return ['nothing_changes'];
            }

            $row->save();
            $this->note($row, 'changed', $by, $changes);

            return [];
        });
    }

    /** @param  array<string, mixed>  $changes */
    public function note(Model $row, string $what, ?User $by, array $changes = [], ?string $because = null): void
    {
        StrategyRegisterChange::query()->create([
            'legal_entity_id' => $row->getAttribute('legal_entity_id'), 'record_type' => $row->getTable(), 'record_id' => $row->getKey(),
            'what' => $what, 'changes' => $changes, 'because' => $because, 'changed_by' => $by?->id,
        ]);
    }

    private function restsOnTheFigure(Model $record, string $metric): bool
    {
        return StrategyEvidence::query()->whateverItNeeds()->where('legal_entity_id', $record->getAttribute('legal_entity_id'))
            ->where('kind', EvidenceKind::INTERNAL_FIGURE)->where('source->metric', $metric)->where('observed_at', '>', now()->subDays(self::A_SEASON))
            ->whereIn('id', StrategyEvidenceLink::query()->where('record_type', $record->getTable())->where('record_id', $record->getKey())->select('strategy_evidence_id'))->exists();
    }

    /** @param  Closure(Model): list<string>  $work */
    private function held(Model $row, Closure $work): array
    {
        return DB::transaction(static fn (): array => $work($row::query()->whateverItNeeds()->whereKey($row->getKey())->lockForUpdate()->firstOrFail()));
    }

    private static function plain(mixed $value): string|int|array|null
    {
        return is_bool($value) ? (int) $value : $value;
    }
}
