<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\CrossBorder\IntercompanyRelationships;
use App\Domain\Legal\CrossBorder\TwoSides;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\Approval;
use App\Models\IntercompanyRelationship;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Which two of the owner's entities may be read together, who allowed it, and taking it back.
 *
 * A link appears here only to somebody who holds both of its entities. To anybody else there is no
 * link, whatever its state.
 */
final class LegalIntercompanyController extends Controller
{
    private const CATALOGUE = LegalCrossingController::CATALOGUE;

    public function __construct(private readonly TwoSides $sides, private readonly IntercompanyRelationships $relationships) {}

    public function index(): JsonResponse
    {
        $rows = $this->sides->relationships();
        $people = User::query()->whereKey($rows->flatMap(static fn (IntercompanyRelationship $row): array => [
            $row->requested_by, $row->approved_by, $row->revoked_by,
        ])->filter()->unique())->pluck('name', 'id');
        $waiting = Approval::query()->pending()->where('subject_type', IntercompanyRelationship::class)
            ->whereIn('subject_id', $rows->pluck('id'))->pluck('id', 'subject_id');

        return response()->json([
            'data' => $rows->map(fn (IntercompanyRelationship $row): array => $this->shown($row, $people->all(), $waiting->all()))->all(),
            'meta' => [
                'note' => __(self::CATALOGUE.'.notes.what_a_link_allows', locale: 'en'),
                'note_ar' => __(self::CATALOGUE.'.notes.what_a_link_allows', locale: 'ar'),
            ],
        ]);
    }

    /** Ask for two entities to be read together. It is granted by an approval, never here. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'legal_entity_id' => ['required', 'integer'],
            'counterparty_legal_entity_id' => ['required', 'integer', 'different:legal_entity_id'],
            'purpose' => ['required', 'string', 'max:500'],
        ]);

        [$row, $approval, $problems] = $this->relationships->request(
            (int) $data['legal_entity_id'], (int) $data['counterparty_legal_entity_id'], $data['purpose'], $request->user(),
        );

        return $row === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => [
                'id' => (int) $row->id, 'approval_id' => (int) $approval->id, 'payload_digest' => $approval->payload_digest,
            ]], 202);
    }

    public function approve(Request $request, int $relationship): JsonResponse
    {
        $data = $request->validate(['approval_id' => ['required', 'integer']]);

        return $this->after($relationship, fn (IntercompanyRelationship $row): array => $this->relationships->approve($row, (int) $data['approval_id'], $request->user()));
    }

    public function revoke(Request $request, int $relationship): JsonResponse
    {
        $data = $request->validate(['because' => ['required', 'string', 'max:500']]);

        return $this->after($relationship, fn (IntercompanyRelationship $row): array => $this->relationships->revoke($row, $data['because'], $request->user()));
    }

    /** @param  callable(IntercompanyRelationship): array{0: IntercompanyRelationship|null, 1: list<string>}  $write */
    private function after(int $id, callable $write): JsonResponse
    {
        $row = $this->sides->relationships()->firstWhere('id', $id);

        if (! $row instanceof IntercompanyRelationship) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$written, $problems] = $write($row);

        return $written === null ? Refusal::because($problems, self::CATALOGUE) : response()->json(['data' => $this->shown($written)]);
    }

    /**
     * @param  array<int, string>  $people
     * @param  array<int, int>  $waiting
     * @return array<string, mixed>
     */
    private function shown(IntercompanyRelationship $row, array $people = [], array $waiting = []): array
    {
        $named = static fn (?LegalEntity $entity): ?array => $entity === null ? null
            : ['id' => (int) $entity->id, 'name' => $entity->name, 'name_ar' => $entity->name_ar];

        return [
            'id' => (int) $row->id,
            'entities' => [$named($this->sides->held((int) $row->legal_entity_id)), $named($this->sides->held((int) $row->counterparty_legal_entity_id))],
            'state' => $row->state,
            'purpose' => $row->purpose,
            'requested_by' => $people[$row->requested_by] ?? null,
            'requested_at' => $row->created_at?->toIso8601String(),
            'approval_id' => $row->approval_id === null ? ($waiting[(int) $row->id] ?? null) : (int) $row->approval_id,
            'approved_by' => $people[$row->approved_by] ?? null,
            'approved_at' => $row->approved_at?->toIso8601String(),
            'revoked_by' => $people[$row->revoked_by] ?? null,
            'revoked_at' => $row->revoked_at?->toIso8601String(),
            'revoked_because' => $row->revoked_because,
        ];
    }
}
