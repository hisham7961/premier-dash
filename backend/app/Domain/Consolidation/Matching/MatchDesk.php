<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Matching;

use App\Domain\Access\AuditLogger;
use App\Domain\Consolidation\Holding;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationMatch;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * What a person says about two documents: that they are one dealing, or that they are not.
 *
 * Verifying keeps a digest of both as they stand. A verified pair is taken out of a consolidation only
 * while neither has changed, so nobody's word is applied to a document they never saw.
 */
final readonly class MatchDesk
{
    /** More at once than anybody has read. */
    public const MOST_AT_ONCE = 200;

    public function __construct(private Holding $holding, private Documents $documents, private AuditLogger $audit) {}

    /**
     * Two documents put together by hand, where the finding did not propose them.
     *
     * @return array{0: ConsolidationMatch|null, 1: list<string>}
     */
    public function choose(ConsolidationGroup $group, User $by, int $soldId, int $boughtId): array
    {
        $stops = $this->holding->stopsChanging($group);

        if ($stops !== []) {
            return [null, $stops];
        }

        $found = $this->documents->byId([$soldId, $boughtId], $this->holding->of($group));
        [$sold, $bought] = [$found[$soldId] ?? null, $found[$boughtId] ?? null];

        $problem = match (true) {
            $sold === null, $bought === null => 'unknown:document',
            ! in_array($sold['type'], Documents::SOLD, true), ! in_array($bought['type'], Documents::BOUGHT, true) => 'one_sold_and_one_bought',
            $sold['reverses'] !== $bought['reverses'] => 'one_reverses_and_one_does_not',
            $sold['company'] === $bought['company'] => 'both_of_one_company',
            default => null,
        };

        if ($problem !== null) {
            return [null, [$problem]];
        }

        $match = ConsolidationMatch::query()->firstOrCreate(
            ['consolidation_group_id' => $group->id, 'seller_invoice_id' => $soldId, 'buyer_invoice_id' => $boughtId],
            [
                'seller_company_id' => $sold['company'], 'buyer_company_id' => $bought['company'], 'basis' => ConsolidationMatch::CHOSEN,
                'remarks' => $sold['currency'] === $bought['currency'] ? [] : ['the_currencies_differ'],
                'state' => ConsolidationMatch::CANDIDATE, 'proposed_by' => $by->id,
            ],
        );

        if ($match->wasRecentlyCreated) {
            $this->audit->log('finance.consolidation.match_chosen', $match, [], ['group' => (int) $group->id], $by, (int) $group->company_id);
        }

        return [$match, []];
    }

    /** @return array{0: ConsolidationMatch|null, 1: list<string>} */
    public function decide(ConsolidationMatch $match, User $by, string $state, ?string $note): array
    {
        [$decided, $problems] = $this->put($match, $by, $state, $note);

        if ($decided !== null) {
            $this->audit->log(
                'finance.consolidation.match_decided', $decided, [], ['group' => (int) $decided->consolidation_group_id, 'state' => $state], $by,
                (int) $decided->group->company_id,
            );
        }

        return [$decided, $problems];
    }

    /**
     * The same said of several. One that cannot be is left as it was and says why.
     *
     * @param  list<int>  $ids
     * @return array{done: list<int>, left: list<array{id: int, problems: list<string>}>}
     */
    public function decideMany(ConsolidationGroup $group, User $by, array $ids, string $state, ?string $note): array
    {
        $done = $left = [];

        foreach (ConsolidationMatch::query()->where('consolidation_group_id', $group->id)->whereKey($ids)->orderBy('id')->get() as $match) {
            [$decided, $problems] = $this->put($match->setRelation('group', $group), $by, $state, $note);
            $decided === null ? $left[] = ['id' => (int) $match->id, 'problems' => $problems] : $done[] = (int) $match->id;
        }

        if ($done !== []) {
            $this->audit->log('finance.consolidation.matches_decided', $group, [], ['matches' => $done, 'state' => $state], $by, (int) $group->company_id);
        }

        return ['done' => $done, 'left' => $left];
    }

    /** @return array{0: ConsolidationMatch|null, 1: list<string>} */
    private function put(ConsolidationMatch $match, User $by, string $state, ?string $note): array
    {
        // What is verified here changes the report of the whole group, and not only of these two.
        $stops = $this->holding->stopsChanging($match->group);

        if ($stops !== []) {
            return [null, $stops];
        }

        $digest = null;

        if ($state === ConsolidationMatch::VERIFIED) {
            $found = $this->documents->byId([(int) $match->seller_invoice_id, (int) $match->buyer_invoice_id], [(int) $match->seller_company_id, (int) $match->buyer_company_id]);
            [$sold, $bought] = [$found[(int) $match->seller_invoice_id] ?? null, $found[(int) $match->buyer_invoice_id] ?? null];

            if ($sold === null || $bought === null || ! Documents::isPosted($sold) || ! Documents::isPosted($bought)) {
                return [null, ['a_document_is_not_posted']];
            }

            $digest = Documents::digestOf($sold, $bought);
        }

        $open = $state === ConsolidationMatch::CANDIDATE;

        try {
            // In a savepoint of its own, so that one that is refused does not end the others.
            DB::transaction(static fn () => $match->forceFill([
                'state' => $state,
                'decided_by' => $open ? null : $by->id,
                'decided_at' => $open ? null : now(),
                'decision_note' => $open ? null : $note,
                'documents_digest' => $digest,
            ])->save());
        } catch (UniqueConstraintViolationException) {
            return [null, ['document_is_matched_already']];
        }

        return [$match, []];
    }
}
