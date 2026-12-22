<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Governance\AuthorityRegister;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Profile\CapitalRegister;
use App\Domain\Legal\Profile\ShareTransfers;
use App\Http\Support\EntityActs;
use App\Http\Support\Words;
use App\Models\LegalEntityFact;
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

    public function __construct(AuditLogger $audit, private readonly ShareTransfers $transfers)
    {
        parent::__construct($audit);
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
