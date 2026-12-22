<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Profile\PlaceRegister;
use App\Models\LegalEntityEstablishment;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The places an entity operates from. A branch is part of its company and never another taxpayer. */
class EntityPlaceController extends EntityRecordController
{
    public function __construct(AuditLogger $audit, private readonly PlaceRegister $places)
    {
        parent::__construct($audit);
    }

    /** The places open on a day, or every place there has been. */
    public function index(Request $request, int $entity): JsonResponse
    {
        $asOf = $this->asOf($request);

        if (($company = $this->reach($entity)) === null) {
            return $this->notFound();
        }

        if ($asOf === null) {
            return $this->refused(['not_a_date:as_of']);
        }

        $all = LegalEntityEstablishment::query()->where('legal_entity_id', $entity)
            ->orderByRaw('closed_on is not null')->orderBy('name')->get();
        $open = PlaceRegister::openOn($entity, $asOf);

        return response()->json([
            'data' => $this->records($request)->places($request->boolean('history') ? $all : $open),
            'meta' => [
                'as_of' => $asOf,
                'history' => $request->boolean('history'),
                'open' => count($open),
                'closed' => $all->filter(static fn (LegalEntityEstablishment $place): bool => $place->closed_on !== null && $place->closed_on->toDateString() < $asOf)->count(),
                'kinds' => LegalEntityEstablishment::KINDS,
                // What a place may be said to stand for.
                'warehouses' => PlaceRegister::warehousesOf($company)
                    ->map(static fn (Warehouse $warehouse): array => ['id' => (int) $warehouse->id, 'name' => $warehouse->name])->all(),
            ],
        ]);
    }

    public function store(Request $request, int $entity): JsonResponse
    {
        [$row, $problems] = $this->places->record($entity, $request->all(), $this->statement($request, 'effective_on'), $this->actor($request));

        return $row === null
            ? $this->refused($problems)
            : response()->json(['data' => $this->written($request, $row, 'legal.establishment.recorded')], 201);
    }

    public function update(Request $request, int $entity, int $place): JsonResponse
    {
        [$row, $problems] = $this->places->change($entity, $place, $request->all(), $this->statement($request, 'effective_on'), $this->actor($request));

        return $row === null
            ? $this->refused($problems)
            : response()->json(['data' => $this->written($request, $row, 'legal.establishment.changed')]);
    }

    public function close(Request $request, int $entity, int $place): JsonResponse
    {
        [$row, $problems] = $this->places->close($entity, $place, $this->statement($request, 'closed_on'), $this->actor($request));

        return $row === null
            ? $this->refused($problems)
            : response()->json(['data' => $this->written($request, $row, 'legal.establishment.closed')]);
    }

    public function verify(Request $request, int $entity, int $place): JsonResponse
    {
        [$row, $problems] = $this->places->verify($entity, $place, $this->statement($request, 'effective_on'), $this->actor($request));

        return $row === null
            ? $this->refused($problems)
            : response()->json(['data' => $this->written($request, $row, 'legal.establishment.verified')]);
    }

    /** @return array<string, mixed> */
    private function written(Request $request, LegalEntityEstablishment $row, string $action): array
    {
        $this->audit->log($action, $row, [], [
            'legal_entity_id' => (int) $row->legal_entity_id,
            'kind' => $row->kind,
            'opened_on' => $row->opened_on?->toDateString(),
            'closed_on' => $row->closed_on?->toDateString(),
        ], $this->actor($request));
        $this->workOutAgain((int) $row->legal_entity_id);

        return $this->records($request)->place($row);
    }
}
