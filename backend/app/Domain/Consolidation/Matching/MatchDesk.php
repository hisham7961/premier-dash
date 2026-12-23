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
 * Verifying keeps a digest of both as they were on the page of whoever verified them. A verified pair is
 * taken out of a consolidation only while neither has changed, so nobody's word is applied to a document
 * they never saw. And it is a dealing inside the group only where each of the two is with the company
 * the other is of: where a contact is not known for certain, whoever verifies it writes down why.
 */
final readonly class MatchDesk
{
    /** More at once than anybody has read. */
    public const MOST_AT_ONCE = 200;

    /** What is said of the contacts of a pair, and said anew each time somebody decides. */
    public const ABOUT_CONTACTS = [MatchFinder::NOT_SETTLED, WithEachOther::NOT_RECOGNISED];

    public function __construct(private Holding $holding, private Documents $documents, private WithEachOther $with, private AuditLogger $audit) {}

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

        $said = $problem === null ? $this->with->of((int) $group->id, [['sold' => $sold, 'bought' => $bought]])[0] : ['problem' => $problem, 'remark' => null];

        if ($said['problem'] !== null) {
            return [null, [$said['problem']]];
        }

        $match = ConsolidationMatch::query()->firstOrCreate(
            ['consolidation_group_id' => $group->id, 'seller_invoice_id' => $soldId, 'buyer_invoice_id' => $boughtId],
            [
                'seller_company_id' => $sold['company'], 'buyer_company_id' => $bought['company'], 'basis' => ConsolidationMatch::CHOSEN,
                'remarks' => array_values(array_filter([$sold['currency'] === $bought['currency'] ? null : 'the_currencies_differ', $said['remark']])),
                'state' => ConsolidationMatch::CANDIDATE, 'proposed_by' => $by->id,
            ],
        );

        if ($match->wasRecentlyCreated) {
            $this->audit->log('finance.consolidation.match_chosen', $match, [], ['group' => (int) $group->id], $by, (int) $group->company_id);
        }

        return [$match, []];
    }

    /**
     * @param  string|null  $seen  the digest of the two documents as they were shown, which verifying them takes
     * @return array{0: ConsolidationMatch|null, 1: list<string>}
     */
    public function decide(ConsolidationMatch $match, User $by, string $state, ?string $note, ?string $seen = null): array
    {
        [$decided, $problems] = $this->put($match, $by, $state, $note, $seen);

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
     * @param  array<int, string>  $seen  what was shown of each
     * @return array{done: list<int>, left: list<array{id: int, problems: list<string>}>}
     */
    public function decideMany(ConsolidationGroup $group, User $by, array $ids, string $state, ?string $note, array $seen = []): array
    {
        $done = $left = [];

        foreach (ConsolidationMatch::query()->where('consolidation_group_id', $group->id)->whereKey($ids)->orderBy('id')->get() as $match) {
            [$decided, $problems] = $this->put($match->setRelation('group', $group), $by, $state, $note, $seen[(int) $match->id] ?? null);
            $decided === null ? $left[] = ['id' => (int) $match->id, 'problems' => $problems] : $done[] = (int) $match->id;
        }

        if ($done !== []) {
            $this->audit->log('finance.consolidation.matches_decided', $group, [], ['matches' => $done, 'state' => $state], $by, (int) $group->company_id);
        }

        return ['done' => $done, 'left' => $left];
    }

    /** @return array{0: ConsolidationMatch|null, 1: list<string>} */
    private function put(ConsolidationMatch $match, User $by, string $state, ?string $note, ?string $seen): array
    {
        // What is verified here changes the report of the whole group, and not only of these two.
        $stops = $this->holding->stopsChanging($match->group);

        if ($stops !== []) {
            return [null, $stops];
        }

        $digest = null;
        $remarks = $match->remarks ?? [];

        if ($state === ConsolidationMatch::VERIFIED) {
            $found = $this->documents->byId([(int) $match->seller_invoice_id, (int) $match->buyer_invoice_id], [(int) $match->seller_company_id, (int) $match->buyer_company_id]);
            [$sold, $bought] = [$found[(int) $match->seller_invoice_id] ?? null, $found[(int) $match->buyer_invoice_id] ?? null];

            if ($sold === null || $bought === null || ! Documents::isPosted($sold) || ! Documents::isPosted($bought)) {
                return [null, ['a_document_is_not_posted']];
            }

            $digest = Documents::digestOf($sold, $bought);
            ['problem' => $problem, 'remark' => $remark] = $this->with->of((int) $match->consolidation_group_id, [['sold' => $sold, 'bought' => $bought]])[0];

            $problem = match (true) {
                ! hash_equals($digest, (string) $seen) => 'it_changed_since_it_was_shown',
                $problem !== null => $problem,
                $remark !== null && trim((string) $note) === '' => 'say_why_it_is_inside',
                default => null,
            };

            if ($problem !== null) {
                return [null, [$problem]];
            }

            $remarks = [...array_values(array_diff($remarks, self::ABOUT_CONTACTS)), ...$remark === null ? [] : [$remark]];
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
                'remarks' => $remarks,
            ])->save());
        } catch (UniqueConstraintViolationException) {
            return [null, ['document_is_matched_already']];
        }

        return [$match, []];
    }
}
