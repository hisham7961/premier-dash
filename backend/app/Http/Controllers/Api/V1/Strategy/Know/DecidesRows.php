<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Know;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Profile\Registers\RegisterDesk;
use App\Domain\Strategy\Standing;
use App\Http\Requests\Strategy\Know\DecideRowsRequest;
use App\Http\Resources\Strategy\KnowAnswer;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyAsset;
use App\Models\StrategyBrand;
use App\Models\StrategyOffer;
use App\Models\StrategyRegisterChange;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What the three registers of a company have in common: a list by state, a history, and decisions on many rows. */
trait DecidesRows
{
    public function __construct(private readonly RegisterDesk $desk, private readonly AuditLogger $audit, private readonly EntityClock $clock) {}

    /** @param  class-string<StrategyBrand|StrategyOffer|StrategyAsset>  $of */
    private function decided(DecideRowsRequest $request, LegalEntity $company, string $of, string $name): JsonResponse
    {
        $rows = $of::query()->where('legal_entity_id', $company->id)->whereKey($request->validated('ids'))->orderBy('id')->get();

        if ($rows->count() !== count($request->validated('ids'))) {
            return Refusal::notFound('strategy_know');
        }

        [$done, $refused, $what] = [[], [], $request->validated('what')];

        foreach ($rows as $row) {
            $problems = $this->desk->decide($row, $what, $request->user(), $request->validated('is_public'), $request->validated('because'));

            if ($problems === []) {
                $done[] = (int) $row->id;
            } else {
                $refused[] = ['id' => (int) $row->id, 'problems' => $problems, 'details' => Refusal::sentences($problems, 'strategy_know')];
            }
        }

        if ($done === []) {
            return Refusal::because(array_merge(...array_column($refused, 'problems')), 'strategy_know');
        }

        $this->audit->log("strategy.{$name}.decided", $company, context: ['legal_entity_id' => (int) $company->id, 'what' => $what, 'count' => count($done)], actor: $request->user());

        return response()->json(['data' => ['done' => $done, 'refused' => $refused]]);
    }

    /**
     * @template M of StrategyBrand|StrategyOffer|StrategyAsset
     *
     * @param  class-string<M>  $of
     * @param  list<string>  $columns  that words are looked for in
     * @return Builder<M>
     */
    private function listed(Request $request, LegalEntity $company, string $of, array $columns): Builder
    {
        $asked = $request->validate(['state' => ['sometimes', Rule::in(['alive', 'all', $of::PROPOSED, $of::CONFIRMED, $of::REFUSED, $of::ARCHIVED])], 'q' => ['sometimes', 'nullable', 'string', 'max:120'], 'brand' => ['sometimes', 'string', 'regex:/^brand:\d{1,18}$/D']]);
        // As the bar over every page of the center names it.
        $brand = isset($asked['brand']) ? (int) substr($asked['brand'], 6) : null;
        $state = $asked['state'] ?? 'alive';
        $words = trim((string) ($asked['q'] ?? ''));

        return $of::query()->with($of === StrategyBrand::class ? ['statedBy', 'decidedBy'] : ['statedBy', 'decidedBy', 'brand'])->where('legal_entity_id', $company->id)
            ->when($brand !== null, static fn (Builder $some): Builder => $some->where($of === StrategyBrand::class ? 'id' : 'strategy_brand_id', $brand))
            ->when($state === 'alive', static fn (Builder $some): Builder => $some->whereIn('state', [$of::PROPOSED, $of::CONFIRMED]))
            ->when(! in_array($state, ['alive', 'all'], true), static fn (Builder $some): Builder => $some->where('state', $state))
            ->when($words !== '', static fn (Builder $some): Builder => $some->where(static function (Builder $any) use ($columns, $words): void {
                foreach ($columns as $column) {
                    $any->orWhere($column, 'ilike', '%'.addcslashes($words, '%_\\').'%');
                }
            }))
            // What waits for a decision stands first.
            ->orderByRaw('case when state = ? then 0 else 1 end', [$of::PROPOSED]);
    }

    /** @return list<array<string, mixed>> */
    private static function history(StrategyBrand|StrategyOffer|StrategyAsset $row): array
    {
        return StrategyRegisterChange::query()->with('changedBy')->where('legal_entity_id', $row->legal_entity_id)->where('record_type', $row->getTable())->where('record_id', $row->id)
            ->orderByDesc('id')->limit(100)->get()->map(KnowAnswer::change(...))->all();
    }

    /** That somebody of the company says so. */
    private static function theirWord(User $by, string $said): EvidenceDraft
    {
        return new EvidenceDraft(EvidenceKind::STATEMENT, ['text' => $said, 'by' => (int) $by->id], Standing::OWNER_STATED);
    }
}
