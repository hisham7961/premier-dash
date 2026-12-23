<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Governance\ActField;
use App\Domain\Legal\Governance\AuthorityRegister;
use App\Domain\Legal\Governance\ExpansionOutcomes;
use App\Domain\Legal\Governance\Successions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\CapitalRegister;
use App\Domain\Legal\Profile\ShareTransfers;
use App\Http\Support\EntityActs;
use App\Http\Support\EntityTimeline;
use App\Http\Support\Words;
use App\Models\LegalEntityFact;
use App\Models\LegalEntitySuccession;
use App\Models\LegalGovernanceAct;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What an entity's decisions come to: who can bind it, what its capital is, and who holds it after
 * a transfer.
 */
class EntityGovernanceController extends EntityRecordController
{
    protected const CATALOGUE = 'legal_governance';

    public function __construct(
        AuditLogger $audit,
        private readonly ShareTransfers $transfers,
        private readonly ExpansionOutcomes $outcomes,
        private readonly Successions $successions,
    ) {
        parent::__construct($audit);
    }

    /** What happened to the company, newest first, each entry naming the record it was read from. */
    public function timeline(Request $request, int $entity): JsonResponse
    {
        $company = $this->reach($entity);

        if ($company === null) {
            return $this->notFound();
        }

        $told = EntityTimeline::for($request->user())->of($company);
        $most = min(500, max(1, $request->integer('limit', 200)));

        return response()->json([
            'data' => ['events' => array_slice($told['events'], 0, $most), 'undated' => $told['undated']],
            'meta' => [
                'total' => count($told['events']), 'shown' => min($most, count($told['events'])),
                // Registrations with tax authorities began and ended on days this reader is not told of.
                'taxes_withheld_because' => $told['taxes_withheld_because'],
            ],
        ]);
    }

    /** The one thing a decision to expand led to. */
    public function outcome(Request $request, int $entity, int $act): JsonResponse
    {
        [$outcome, $problems] = $this->outcomes->link(
            $entity, $act, $request->string('vehicle')->value(), $request->integer('id'), $this->actor($request),
        );

        if ($outcome === null) {
            return $this->refused($problems);
        }

        $shown = EntityActs::for($request->user())->outcome($outcome);

        $this->audit->log('legal.governance.outcome_linked', $outcome, [], [
            'legal_entity_id' => $entity, 'legal_governance_act_id' => $act, 'vehicle' => $shown['type'] ?? null,
        ], $this->actor($request));

        return response()->json(['data' => $shown], 201);
    }

    /** Whose business this company took over, and who took over its own. */
    public function successions(Request $request, int $entity): JsonResponse
    {
        if ($this->reach($entity) === null) {
            return $this->notFound();
        }

        $rows = LegalEntitySuccession::query()
            ->with(['predecessor', 'successor', 'act', 'recordedBy'])
            ->where(static fn ($mine) => $mine->where('legal_entity_id', $entity)->orWhere('successor_id', $entity))
            ->orderByDesc('effective_on')->orderByDesc('id')->get();
        $acts = EntityActs::for($request->user());

        return response()->json([
            'data' => $rows->map(static fn (LegalEntitySuccession $row): array => $acts->succession($row, $entity))->all(),
            'meta' => ['structures' => array_map(static fn (string $key): array => ['key' => $key, ...Words::name('legal_governance.choices.'.$key)], ActField::STRUCTURES)],
        ]);
    }

    public function succeed(Request $request, int $entity): JsonResponse
    {
        [$row, $problems] = $this->successions->record($entity, $request->all(), $this->actor($request));

        return $row === null ? $this->refused($problems) : $this->succession($request, $row, $entity, 'legal.succession.recorded', 201);
    }

    public function withdrawSuccession(Request $request, int $entity, int $succession): JsonResponse
    {
        [$row, $problems] = $this->successions->withdraw($entity, $succession, $request->string('reason')->value(), $this->actor($request));

        return $row === null ? $this->refused($problems) : $this->succession($request, $row, $entity, 'legal.succession.withdrawn');
    }

    /** Who could sign for the company on a day, and to whom it had delegated. */
    public function authorities(Request $request, int $entity): JsonResponse
    {
        return $this->onADay($request, $entity, static fn (string $asOf): array => array_map(
            EntityActs::for($request->user())->authority(...),
            AuthorityRegister::on($entity, $asOf),
        ));
    }

    /** What was authorised, issued and paid up on a day, class by class, and every change to it. */
    public function capital(Request $request, int $entity): JsonResponse
    {
        return $this->onADay($request, $entity, fn (string $asOf): array => $this->records($request)->capital(CapitalRegister::on($entity, $asOf)));
    }

    /**
     * Move part of the company from one holder to another, as a recorded decision says.
     *
     * The answer says it is this platform's own register that moved. The shares themselves pass in
     * law when the authority says so, and whether it has is read from the decision's proof.
     */
    public function transfer(Request $request, int $entity): JsonResponse
    {
        /** @var array<string, mixed> $receiving */
        $receiving = is_array($request->input('to')) ? $request->input('to') : [];
        $said = $this->statement($request, 'effective_on');

        [$moved, $problems] = $this->transfers->move(
            $entity, (int) $request->input('from'), $request->input('percentage'), $receiving, $said, $this->actor($request),
        );

        if ($moved === null) {
            return $this->refused($problems);
        }

        $act = LegalGovernanceAct::query()->where('legal_entity_id', $entity)->findOrFail($said->causedByActId);

        $this->audit->log('legal.ownership.transferred', $moved['received'], [], [
            'legal_entity_id' => $entity,
            'fact_key' => LegalFactKey::SHAREHOLDER,
            'effective_on' => $said->effectiveOn,
            'caused_by_act_id' => (int) $act->id,
        ], $this->actor($request));
        $this->workOutAgain($entity);

        $records = $this->records($request);
        $fact = static fn (?LegalEntityFact $row): ?array => $row === null ? null : $records->fact($row->refresh());

        return response()->json(['data' => [
            'gave' => $fact($moved['gave']),
            'kept' => $fact($moved['kept']),
            'received' => $fact($moved['received']),
            'decision' => EntityActs::for($request->user())->summary($act),
            'effect' => Words::text('legal_governance.transfer.'.($act->isRegistered() ? 'registered' : 'internal')),
        ]], 201);
    }

    private function succession(Request $request, LegalEntitySuccession $row, int $entity, string $action, int $status = 200): JsonResponse
    {
        $this->audit->log($action, $row, [], [
            'legal_entity_id' => (int) $row->legal_entity_id,
            'successor_id' => (int) $row->successor_id,
            'structure' => $row->structure,
            'effective_on' => $row->effective_on->toDateString(),
        ], $this->actor($request));

        return response()->json([
            'data' => EntityActs::for($request->user())->succession($row->load(['predecessor', 'successor', 'act', 'recordedBy']), $entity),
        ], $status);
    }

    /** @param  \Closure(string): array<mixed>  $read */
    private function onADay(Request $request, int $entity, \Closure $read): JsonResponse
    {
        $asOf = $this->asOf($request);

        return match (true) {
            $this->reach($entity) === null => $this->notFound(),
            $asOf === null => $this->refused(['not_a_date:as_of']),
            default => response()->json(['data' => $read($asOf), 'meta' => ['as_of' => $asOf]]),
        };
    }
}
