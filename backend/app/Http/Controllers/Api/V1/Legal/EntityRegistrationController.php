<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Profile\RegistrationRegister;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityRegistration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** An entity's registrations with authorities: one row for each number, with its own dates. */
class EntityRegistrationController extends EntityRecordController
{
    public function __construct(AuditLogger $audit, private readonly RegistrationRegister $registrations)
    {
        parent::__construct($audit);
    }

    /** The registrations that covered a day, or every one there has been. */
    public function index(Request $request, int $entity): JsonResponse
    {
        $asOf = $this->asOf($request);

        if ($this->reach($entity) === null) {
            return $this->notFound();
        }

        if ($asOf === null) {
            return $this->refused(['not_a_date:as_of']);
        }

        // Every one by default. Leaving out a registration that is pending or has ended would show a
        // list that looks complete.
        $rows = $request->filled('as_of')
            ? RegistrationRegister::inForceOn($entity, $asOf)
            : LegalEntityRegistration::query()->where('legal_entity_id', $entity)->orderBy('kind')->orderBy('id')->get();

        return response()->json([
            'data' => $this->records($request)->registrations($rows),
            'meta' => [
                'as_of' => $request->filled('as_of') ? $asOf : null,
                'kinds' => LegalRegistrationKind::KNOWN,
                'taxes' => LegalRegistrationKind::TAXES,
                'statuses' => LegalEntityRegistration::STATUSES,
            ],
        ]);
    }

    public function show(Request $request, int $entity, int $registration): JsonResponse
    {
        $row = LegalEntityRegistration::query()->where('legal_entity_id', $entity)->whereKey($registration)->first();

        if ($row === null) {
            return $this->notFound();
        }

        $records = $this->records($request);

        return response()->json(['data' => $records->registration($row) + [
            'history' => $records->changes(LegalEntityChange::query()
                ->where('legal_entity_id', $entity)
                ->where('subject', LegalEntityChange::REGISTRATION)
                ->where('subject_id', $row->id)
                ->orderByDesc('id')->get()),
        ]]);
    }

    public function store(Request $request, int $entity): JsonResponse
    {
        [$row, $problems] = $this->registrations->record($entity, $request->all(), $this->statement($request, 'effective_on'), $this->actor($request));

        return $row === null
            ? $this->refused($problems)
            : response()->json(['data' => $this->written($request, $row, 'legal.registration.recorded')], 201);
    }

    public function update(Request $request, int $entity, int $registration): JsonResponse
    {
        [$row, $problems] = $this->registrations->change($entity, $registration, $request->all(), $this->statement($request, 'effective_on'), $this->actor($request));

        return $row === null
            ? $this->refused($problems)
            : response()->json(['data' => $this->written($request, $row, 'legal.registration.changed')]);
    }

    public function verify(Request $request, int $entity, int $registration): JsonResponse
    {
        [$row, $problems] = $this->registrations->verify($entity, $registration, $this->statement($request, 'effective_on'), $this->actor($request));

        return $row === null
            ? $this->refused($problems)
            : response()->json(['data' => $this->written($request, $row, 'legal.registration.verified')]);
    }

    /** @return array<string, mixed> */
    private function written(Request $request, LegalEntityRegistration $row, string $action): array
    {
        $this->audit->log($action, $row, [], [
            'legal_entity_id' => (int) $row->legal_entity_id,
            'kind' => $row->kind,
            'status' => $row->status,
            'effective_from' => $row->effective_from?->toDateString(),
            'effective_to' => $row->effective_to?->toDateString(),
        ], $this->actor($request));
        $this->workOutAgain((int) $row->legal_entity_id);

        return $this->records($request)->registration($row);
    }
}
