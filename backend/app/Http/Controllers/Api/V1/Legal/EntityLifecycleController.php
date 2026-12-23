<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Governance\BankOpenings;
use App\Domain\Legal\Governance\GovernanceRegistry;
use App\Domain\Legal\Governance\LifecycleCases;
use App\Domain\Legal\Governance\Promotion;
use App\Domain\Legal\Profile\ChangeLog;
use App\Domain\Legal\Profile\RegistrationChanges;
use App\Http\Support\EntityActs;
use App\Http\Support\EntityLifecycle;
use App\Http\Support\Refusal;
use App\Http\Support\Words;
use App\Models\LegalBankOpening;
use App\Models\LegalEntity;
use App\Models\LegalLifecycleCase;
use App\Models\LegalLifecycleStage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Forming a company and closing one, as work somebody does and shows.
 *
 * Nothing here forms or closes anything. It keeps what registrars, tax offices and banks have
 * answered, and says what is still missing before the record may say the company exists or has gone.
 */
class EntityLifecycleController extends EntityRecordController
{
    protected const CATALOGUE = 'legal_lifecycle';

    public function __construct(
        AuditLogger $audit,
        private readonly LifecycleCases $cases,
        private readonly BankOpenings $banks,
        private readonly Promotion $promotion,
        private readonly GovernanceRegistry $governance,
    ) {
        parent::__construct($audit);
    }

    /** Every case of the company, the requests to its banks, and what the next change of state waits for. */
    public function index(Request $request, int $entity): JsonResponse
    {
        $company = $this->reach($entity);

        if ($company === null) {
            return $this->notFound();
        }

        $shown = EntityLifecycle::for($request->user());

        return response()->json([
            'data' => [
                'kind' => $company->kind,
                'status' => $company->status,
                'formation' => $company->isPlanned() ? $this->formation($request, $company) : null,
                'closing' => $company->isPlanned() || $company->status === 'dissolved' ? null
                    : $shown->inTheWay(LifecycleCases::inTheWayOfClosing($entity)),
                'cases' => $shown->cases(LegalLifecycleCase::query()->where('legal_entity_id', $entity)->orderByDesc('id')->get()),
                'bank_openings' => $shown->openings(LegalBankOpening::query()->where('legal_entity_id', $entity)->orderByDesc('requested_on')->orderByDesc('id')->get()),
            ],
            'meta' => [
                'plans' => EntityLifecycle::plans(),
                'note' => Words::text('legal_lifecycle.what_this_is'),
            ],
        ]);
    }

    public function store(Request $request, int $entity): JsonResponse
    {
        [$case, $problems] = $this->cases->open($entity, $request->all(), $this->actor($request));

        if ($case === null) {
            return $this->refused($problems);
        }

        $this->audit->log('legal.lifecycle.opened', $case, [], ['legal_entity_id' => $entity, 'kind' => $case->kind], $this->actor($request));

        return response()->json(['data' => EntityLifecycle::for($request->user())->case($case)], 201);
    }

    /** Stop the work, with the reason. Nothing that was finished is undone. */
    public function giveUp(Request $request, int $entity, int $case): JsonResponse
    {
        [$closed, $problems] = $this->cases->giveUp($entity, $case, $request->string('reason')->value(), $this->actor($request));

        if ($closed === null) {
            return $this->refused($problems);
        }

        $this->audit->log('legal.lifecycle.given_up', $closed, [], ['legal_entity_id' => $entity, 'kind' => $closed->kind], $this->actor($request));

        return response()->json(['data' => EntityLifecycle::for($request->user())->case($closed)]);
    }

    public function assign(Request $request, int $entity, int $stage): JsonResponse
    {
        $row = LegalLifecycleStage::query()->where('legal_entity_id', $entity)->whereKey($stage)->first();

        if ($row === null) {
            return $this->notFound();
        }

        // On its owner's list it stands beside work of other kinds and other companies.
        $title = (string) __('legal_lifecycle.steps.'.$row->stage);
        [$assigned, $problems] = $this->cases->assign($entity, $stage, $request->all(), $title, $this->actor($request));

        if ($assigned === null) {
            return $this->refused($problems);
        }

        $this->audit->log('legal.lifecycle.step_assigned', $assigned, [], [
            'legal_entity_id' => $entity, 'stage' => $assigned->stage,
        ], $this->actor($request));

        return $this->caseOf($request, $assigned);
    }

    public function settle(Request $request, int $entity, int $stage): JsonResponse
    {
        [$settled, $problems] = $this->cases->settle($entity, $stage, $request->all(), $this->actor($request));

        if ($settled === null) {
            return $this->refused($problems);
        }

        $this->audit->log('legal.lifecycle.step_settled', $settled, [], [
            'legal_entity_id' => $entity,
            'stage' => $settled->stage,
            'outcome' => $settled->outcome,
            'settled_on' => $settled->settled_on?->toDateString(),
        ], $this->actor($request));

        return $this->caseOf($request, $settled);
    }

    /** The planned company is registered: its registrar's paper is on file and a second person agreed. */
    public function promote(Request $request, int $entity): JsonResponse
    {
        [$row, $by, $given] = [$this->reach($entity), $this->actor($request), $request->all()];

        // The number a tax authority gave it is written by whoever manages tax registrations, here as well.
        if ($row !== null && $request->filled('tax_identification_number') && RegistrationChanges::movesTheNumber($row, $given)
            && ! $by->hasPermission(Permissions::TAX_MANAGE_REGISTRATIONS)) {
            throw MissingPermission::of(Permissions::TAX_MANAGE_REGISTRATIONS, $by);
        }

        [$promoted, $problems, $moved] = $this->promotion->promote($entity, $given, $by);

        if ($promoted === null) {
            return $this->refused($problems);
        }

        [$values, $fields] = ChangeLog::forTheTrail($moved);
        $this->audit->log('legal.entity.promoted', $promoted, $values, ['fields' => $fields, 'formation_date' => $promoted->formation_date?->toDateString()], $this->actor($request));
        $this->workOutAgain($entity);

        return response()->json(['data' => [
            'id' => (int) $promoted->id,
            'kind' => $promoted->kind,
            'status' => $promoted->status,
            'registration_number' => $promoted->registration_number,
            'formation_date' => $promoted->formation_date?->toDateString(),
        ]]);
    }

    public function askBank(Request $request, int $entity): JsonResponse
    {
        [$opening, $problems] = $this->banks->request($entity, $request->all(), $this->actor($request));

        return $opening === null ? $this->refused($problems) : $this->opening($request, $opening, 'legal.bank_opening.requested', 201);
    }

    public function changeRequest(Request $request, int $entity, int $opening): JsonResponse
    {
        [$changed, $problems] = $this->banks->change($entity, $opening, $request->all(), $this->actor($request));

        return $changed === null ? $this->refused($problems) : $this->opening($request, $changed, 'legal.bank_opening.changed');
    }

    /** What the bank did with the request. One that opened an account puts it on the company's record. */
    public function answer(Request $request, int $entity, int $opening): JsonResponse
    {
        [$answered, $problems] = $this->banks->move($entity, $opening, $request->all(), $this->actor($request));

        if ($answered === null) {
            return $this->refused($problems);
        }

        if ($answered->legal_entity_fact_id !== null) {
            $this->workOutAgain($entity);
        }

        return $this->opening($request, $answered, 'legal.bank_opening.moved');
    }

    /** @return array<string, mixed> */
    private function formation(Request $request, LegalEntity $entity): array
    {
        $ready = Promotion::readiness($entity, $this->governance);
        $acts = EntityActs::for($request->user());

        return [
            'ready' => $ready['ready'],
            'decision' => $acts->summary($ready['act']),
            'proof' => $ready['proof'] === null ? null : $acts->proof($ready['proof']),
            'problems' => $ready['problems'],
            'reasons' => Refusal::notes($ready['problems'], self::CATALOGUE),
        ];
    }

    private function caseOf(Request $request, LegalLifecycleStage $stage): JsonResponse
    {
        $case = LegalLifecycleCase::query()->where('legal_entity_id', $stage->legal_entity_id)->findOrFail($stage->legal_lifecycle_case_id);

        return response()->json(['data' => EntityLifecycle::for($request->user())->case($case)]);
    }

    private function opening(Request $request, LegalBankOpening $opening, string $action, int $status = 200): JsonResponse
    {
        // The bank is not named in the trail. Who may read the trail is not who may read this.
        $this->audit->log($action, $opening, [], [
            'legal_entity_id' => (int) $opening->legal_entity_id, 'status' => $opening->status,
        ], $this->actor($request));

        return response()->json(['data' => EntityLifecycle::for($request->user())->opening($opening)], $status);
    }
}
