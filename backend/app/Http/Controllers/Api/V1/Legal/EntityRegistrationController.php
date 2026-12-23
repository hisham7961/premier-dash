<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Profile\RegistrationChanges;
use App\Domain\Legal\Profile\RegistrationRegister;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Http\Support\WaitingChanges;
use App\Http\Support\Words;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityRegistration;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * An entity's registrations with authorities: one row for each number, with its own dates.
 *
 * One with a tax authority has permissions of its own, and a change of one that stands waits for a
 * second person. A licence is kept by whoever keeps the company's file, as before.
 */
class EntityRegistrationController extends EntityRecordController
{
    public function __construct(
        AuditLogger $audit,
        private readonly RegistrationRegister $registrations,
        private readonly RegistrationChanges $changes,
        private readonly WaitingChanges $waiting,
    ) {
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
        $reader = $this->actor($request);
        $taxes = RegistrationDisclosure::visibleTo($reader);

        return response()->json([
            'data' => $this->records($request)->registrations($rows),
            'meta' => [
                'as_of' => $request->filled('as_of') ? $asOf : null,
                'kinds' => LegalRegistrationKind::KNOWN,
                'taxes' => LegalRegistrationKind::TAXES,
                'statuses' => LegalEntityRegistration::STATUSES,
                'may' => ['keep' => $reader->hasPermission(Permissions::LEGAL_MANAGE_ENTITIES), 'keep_taxes' => $reader->hasPermission(Permissions::TAX_MANAGE_REGISTRATIONS)],
                'taxes_withheld_because' => $taxes->why($entity),
                // Asked for and not there yet, for whoever may read what it is about.
                'waiting' => $taxes->opensAt($entity) ? $this->waiting->of(RegistrationChanges::waitingAt($entity), $reader) : [],
            ],
        ]);
    }

    public function show(Request $request, int $entity, int $registration): JsonResponse
    {
        $row = $this->one($entity, $registration);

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
        return $this->reach($entity) === null ? $this->notFound() : $this->keep($request, $entity, null);
    }

    public function update(Request $request, int $entity, int $registration): JsonResponse
    {
        $row = $this->one($entity, $registration);

        return $row === null ? $this->notFound() : $this->keep($request, $entity, $row);
    }

    public function verify(Request $request, int $entity, int $registration): JsonResponse
    {
        $row = $this->one($entity, $registration);

        if ($row === null) {
            return $this->notFound();
        }

        $by = $this->actor($request);
        self::demand($by, (string) $row->kind);
        [$row, $problems] = $this->registrations->verify($entity, $registration, $this->statement($request, 'effective_on'), $by);

        return $row === null ? $this->refused($problems) : $this->written($request, $row, 'legal.registration.verified');
    }

    private function keep(Request $request, int $entity, ?LegalEntityRegistration $row): JsonResponse
    {
        $by = $this->actor($request);
        $kind = $row->kind ?? $request->input('kind');
        // One of no kind is refused below, by the field that is missing.
        is_string($kind) && trim($kind) !== '' && self::demand($by, trim($kind));
        [$given, $said] = [$request->all(), $this->statement($request, 'effective_on')];

        if ($this->changes->waits($row, $given)) {
            [$asked, $problems] = $this->changes->ask($entity, $row, $given, $said, $by);

            return $asked === null ? $this->refused($problems) : response()->json([
                'data' => $this->waiting->of([$asked], $by)[0],
                'meta' => ['waits' => Words::text('company_tax.waits')],
            ], 202);
        }

        [$written, $problems] = $row === null
            ? $this->registrations->record($entity, $given, $said, $by)
            : $this->registrations->change($entity, (int) $row->id, $given, $said, $by);

        return match (true) {
            $written === null => $this->refused($problems),
            $row === null => $this->written($request, $written, 'legal.registration.recorded')->setStatusCode(201),
            default => $this->written($request, $written, 'legal.registration.changed'),
        };
    }

    private function written(Request $request, LegalEntityRegistration $row, string $action): JsonResponse
    {
        $this->changes->written($row, $action, $this->actor($request));

        return response()->json(['data' => $this->records($request)->registration($row)]);
    }

    private function one(int $entity, int $registration): ?LegalEntityRegistration
    {
        return LegalEntityRegistration::query()->where('legal_entity_id', $entity)->whereKey($registration)->first();
    }

    /** The route lets in whoever keeps one kind or the other, and which one this is decides. */
    private static function demand(User $by, string $kind): void
    {
        $needed = LegalRegistrationKind::isTax($kind) ? Permissions::TAX_MANAGE_REGISTRATIONS : Permissions::LEGAL_MANAGE_ENTITIES;

        if (! $by->hasPermission($needed)) {
            throw MissingPermission::of($needed, $by);
        }
    }
}
