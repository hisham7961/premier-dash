<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\FactRegister;
use App\Domain\Legal\Profile\OwnershipRegister;
use App\Jobs\RenewLicences;
use App\Models\LegalEntityFact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * An entity's dated facts: recorded, replaced, corrected, ended, taken back and checked.
 *
 * Nothing here edits a fact in place, and nothing here writes a value to the audit log. The log says
 * who recorded a shareholding and since when. Whose it is stays in the register, where it is masked.
 *
 * What the entity owes is worked out again after each, because the rules read these.
 */
class EntityFactController extends EntityRecordController
{
    public function __construct(
        AuditLogger $audit,
        private readonly FactRegister $facts,
    ) {
        parent::__construct($audit);
    }

    /** Every row, or the ones that answer for a day. */
    public function index(Request $request, int $entity): JsonResponse
    {
        $asOf = $this->asOf($request);

        if ($this->reach($entity) === null) {
            return $this->notFound();
        }

        if ($asOf === null) {
            return $this->refused(['not_a_date:as_of']);
        }

        $everything = $request->boolean('history');
        $key = $request->string('fact_key')->trim()->value();

        $rows = LegalEntityFact::query()
            ->where('legal_entity_id', $entity)
            ->aboutTheEntity()
            ->when($key !== '', static fn ($query) => $query->ofKind($key))
            ->when(! $everything, static fn ($query) => $query->effectiveOn($asOf))
            ->orderBy('fact_key')->orderByDesc('effective_from')->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => $this->records($request)->facts($rows),
            'meta' => ['as_of' => $everything ? null : $asOf, 'history' => $everything],
        ]);
    }

    public function store(Request $request, int $entity): JsonResponse
    {
        /** @var array<string, mixed> $value */
        $value = is_array($request->input('value')) ? $request->input('value') : [];
        $said = $this->statement($request, 'effective_from');

        [$fact, $problems, $figures] = $this->facts->record(
            $entity,
            (string) $request->input('fact_key'),
            $value,
            $said,
            $this->actor($request),
            $request->filled('supersedes') ? (int) $request->input('supersedes') : null,
            $request->filled('effective_to') ? (string) $request->input('effective_to') : null,
        );

        if ($fact === null) {
            return $this->refused($problems, $figures === [] ? [] : [
                // The total is made of holdings. A writer who may add one and may not read the
                // others is told that it does not fit and not by how much.
                'ownership' => $this->records($request)->mayReadParties() ? $figures : ['withheld' => true],
            ]);
        }

        $this->audit->log('legal.fact.recorded', $fact, [], [
            'legal_entity_id' => $entity,
            'fact_key' => $fact->fact_key,
            'provenance' => $fact->provenance,
            'effective_from' => $fact->effective_from?->toDateString(),
            'correction' => $said->isCorrection,
            'caused_by_act_id' => $said->causedByActId,
        ], $this->actor($request));
        $this->afterAFact($fact);

        return response()->json(['data' => $this->records($request)->fact($fact->refresh())], 201);
    }

    public function end(Request $request, int $entity, int $fact): JsonResponse
    {
        [$row, $problems] = $this->facts->end(
            $entity,
            $fact,
            $request->string('effective_to')->trim()->value() ?: $this->today($request),
            $request->string('note')->trim()->value() ?: null,
            $this->actor($request),
            $request->filled('caused_by_act_id') ? (int) $request->input('caused_by_act_id') : null,
        );

        return $this->answer($request, $row, $problems, 'legal.fact.ended');
    }

    public function withdraw(Request $request, int $entity, int $fact): JsonResponse
    {
        [$row, $problems] = $this->facts->withdraw($entity, $fact, (string) $request->input('reason'), $this->actor($request));

        return $this->answer($request, $row, $problems, 'legal.fact.withdrawn');
    }

    public function verify(Request $request, int $entity, int $fact): JsonResponse
    {
        [$row, $problems] = $this->facts->verify(
            $entity, $fact, $this->actor($request),
            $request->filled('evidence_document_id') ? (int) $request->input('evidence_document_id') : null,
        );

        return $this->answer($request, $row, $problems, 'legal.fact.verified');
    }

    /** Who held the company on a day, and how much of it nobody has said. */
    public function ownership(Request $request, int $entity): JsonResponse
    {
        $asOf = $this->asOf($request);

        if ($this->reach($entity) === null) {
            return $this->notFound();
        }

        if ($asOf === null) {
            return $this->refused(['not_a_date:as_of']);
        }

        $records = $this->records($request);

        return response()->json(['data' => $records->ownership(OwnershipRegister::on($entity, $asOf)) + [
            'chain' => $records->mayReadParties() ? $this->chain($request, $entity, $asOf) : null,
            'beneficial_owners' => $this->beneficialOwners($request, $entity, $asOf),
        ]]);
    }

    /**
     * Who stands at the end of each chain of holdings, where a holder is an entity recorded here.
     *
     * @return list<array<string, mixed>>
     */
    private function chain(Request $request, int $entity, string $asOf): array
    {
        $ends = OwnershipRegister::throughTheChain($entity, $asOf);
        $holders = $this->records($request)->facts(array_column($ends, 'holder'));

        return array_map(
            static fn (array $end, array $holder): array => ['holder' => $holder] + $end,
            $ends,
            $holders,
        );
    }

    /** @return array{state: string, owners: list<array<string, mixed>>} */
    private function beneficialOwners(Request $request, int $entity, string $asOf): array
    {
        $rows = LegalEntityFact::query()
            ->where('legal_entity_id', $entity)
            ->ofKind(LegalFactKey::ULTIMATE_BENEFICIAL_OWNER)
            ->authoritative()->effectiveOn($asOf)->orderBy('id')->get();

        return [
            // Nobody recorded is a question nobody has answered. It is never a company with none.
            'state' => $rows->isEmpty() ? 'unknown' : 'recorded',
            'owners' => $this->records($request)->facts($rows),
        ];
    }

    /** @param  list<string>  $problems */
    private function answer(Request $request, ?LegalEntityFact $row, array $problems, string $action): JsonResponse
    {
        if ($row === null) {
            return $this->refused($problems);
        }

        $this->audit->log($action, $row, [], [
            'legal_entity_id' => (int) $row->legal_entity_id,
            'fact_key' => $row->fact_key,
            'effective_to' => $row->effective_to?->toDateString(),
        ], $this->actor($request));
        $this->afterAFact($row);

        return response()->json(['data' => $this->records($request)->fact($row)]);
    }

    private function afterAFact(LegalEntityFact $row): void
    {
        $this->workOutAgain((int) $row->legal_entity_id);

        if (in_array($row->fact_key, [LegalFactKey::LICENCE, LegalFactKey::CERTIFICATE], true)) {
            // A licence that was renewed has nothing left to renew, and whoever renewed it is
            // looking at the page that says so.
            RenewLicences::dispatch((int) $row->legal_entity_id);
        }
    }
}
