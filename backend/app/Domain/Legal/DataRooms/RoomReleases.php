<?php

declare(strict_types=1);

namespace App\Domain\Legal\DataRooms;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\LegalDataRoom;
use App\Models\LegalDataRoomDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Agreeing that what is in a room goes out: to this recipient, for this purpose, until this day, and
 * these papers at these versions.
 *
 * It is one approval on the exact list. A paper put in afterwards goes to nobody until somebody has
 * agreed to it as well, and so does a later last day. Where the business wants a second person, or
 * whoever asks may not approve what goes out, the request waits with the other approvals.
 */
final class RoomReleases
{
    public const ASKED = 'dataroom.release_asked';

    public const RELEASED = 'dataroom.released';

    public function __construct(
        private readonly ApprovalGate $gate,
        private readonly PaperFitness $fitness,
        private readonly EntityClock $clock,
        private readonly AuditLogger $audit,
        private readonly CompanyContext $companies,
        private readonly RoomLinks $links,
    ) {}

    /**
     * The request, already granted where it could be, and why there is none.
     *
     * @return array{0: Approval|null, 1: list<string>}
     */
    public function ask(User $by, LegalDataRoom $room, ?string $until = null): array
    {
        [$payload, $problems] = $this->whatGoesOut($room, $until);

        if ($problems !== []) {
            return [null, $problems];
        }

        $waiting = self::waitingFor($room);

        // Another list, or another last day, is another question. The one before is not answered.
        if ($waiting !== null && $waiting->payload_digest !== ApprovalDigest::of($payload)) {
            $this->gate->supersede((int) $waiting->id, $by);
        }

        [$request, $refused] = $this->gate->request(
            ApprovalOperation::DOCUMENT_SHARE_EXTERNAL,
            $by,
            $payload,
            legalEntityId: (int) $room->legal_entity_id,
            subjectType: LegalDataRoom::class,
            subjectId: (int) $room->id,
            recipient: $room->recipient,
            idempotencyKey: 'dataroom.release:'.$room->id,
        );

        if ($request === null) {
            return [null, $refused];
        }

        $this->audit->log(self::ASKED, $room, [], ['approval_id' => (int) $request->id, 'documents' => count($payload['documents'])], $by);

        if (! $this->mayAgreeAlone($by)) {
            return [$request, []];
        }

        [$decided, $refused] = $this->gate->approve((int) $request->id, $by, (string) $request->payload_digest);

        if ($decided === null) {
            $this->gate->withdraw((int) $request->id, $by);
        }

        return [$decided, $refused];
    }

    /** Whether somebody who asks has, by asking, also agreed. */
    public function mayAgreeAlone(User $by): bool
    {
        return ! ApprovalOperation::needsASecondPerson(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL)
            && $this->gate->mayDecide($by, ApprovalOperation::DOCUMENT_SHARE_EXTERNAL);
    }

    /**
     * What would go out if this room were released now, and why it cannot be.
     *
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    public function whatGoesOut(LegalDataRoom $room, ?string $until = null): array
    {
        $terms = RoomTerms::of($room, $this->zoneOf($room), $until === null ? [] : ['until' => $until]);
        $papers = $this->papersOf($room);

        $payload = [
            'legal_entity_id' => (int) $room->legal_entity_id,
            'room_id' => (int) $room->id,
            'room' => $terms->name,
            'recipient' => $terms->recipient,
            'purpose' => $terms->purpose,
            'from' => $terms->from,
            'until' => $terms->until,
            'documents' => $papers->map(static fn (LegalDataRoomDocument $kept): array => [
                'id' => (int) $kept->id,
                'document_id' => (int) $kept->legal_document_id,
                // Beside the number, so that whoever decides reads a name.
                'title' => (string) $kept->document?->title,
                'version' => $kept->version,
                'sha256' => $kept->sha256,
                'allows' => $kept->allows,
                'download_limit' => $kept->download_limit,
            ])->values()->all(),
        ];

        if ($room->isOver()) {
            return [$payload, ['room_is_over']];
        }

        $sameEnd = $terms->until === RoomTerms::of($room, $terms->zone)->until;

        return [$payload, array_values(array_unique([
            ...$terms->problems(),
            ...($papers->isEmpty() ? ['room_is_empty'] : []),
            ...($papers->isNotEmpty() && $sameEnd && $papers->every(static fn (LegalDataRoomDocument $kept): bool => $kept->approval_id !== null)
                ? ['nothing_to_release'] : []),
            ...($this->links->openingTooMuch($room) === [] ? [] : ['a_link_opens_too_much']),
            ...$papers->flatMap(fn (LegalDataRoomDocument $kept): array => array_map(
                static fn (string $why): string => $why.':'.$kept->id,
                $this->inTheWayOf($kept),
            ))->all(),
        ]))];
    }

    /**
     * What stands in the way of one paper going out, for whoever is asking. Nobody asks for a paper to go
     * out, or lets it out, that they could not open.
     *
     * @return list<string>
     */
    public function inTheWayOf(LegalDataRoomDocument $kept): array
    {
        return $kept->document?->stillReachedBy($this->companies->grantedIds()) === false ? ['paper_is_not_yours'] : $this->fitness->problemsServing($kept);
    }

    /**
     * Why a request can no longer be agreed to: the room is over, or is not what it was when asked.
     *
     * @return list<string>
     */
    public function objections(Approval $request): array
    {
        $room = self::roomOf($request);

        if ($room === null) {
            return ['unknown:subject'];
        }

        $asked = (array) $request->payload;
        [$now, $problems] = $this->whatGoesOut($room, (string) ($asked['until'] ?? ''));

        return $problems !== [] ? $problems : (ApprovalDigest::of($now) === $request->payload_digest ? [] : ['state_moved']);
    }

    /** Let it out. Inside the transaction that decides it. */
    public function carryOut(Approval $granted, User $by): void
    {
        $asked = (array) $granted->payload;
        $room = LegalDataRoom::query()
            ->where('legal_entity_id', $granted->legal_entity_id)
            ->lockForUpdate()
            ->findOrFail($granted->subject_id);
        $terms = RoomTerms::of($room, $this->zoneOf($room), ['until' => (string) $asked['until']]);

        $room->update(['released_at' => $room->released_at ?? now(), 'closes_at' => $terms->closes()]);

        // Those that went out before keep the yes they went out under.
        LegalDataRoomDocument::query()->kept()
            ->where('legal_data_room_id', $room->id)
            ->whereIn('id', array_column((array) $asked['documents'], 'id'))
            ->whereNull('approval_id')
            ->update(['approval_id' => $granted->id, 'updated_at' => now()]);

        $this->gate->consume(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL, (int) $granted->id, $by, $asked, 'data_room:'.$room->id);
        $this->audit->log(self::RELEASED, $room, [], [
            'approval_id' => (int) $granted->id,
            'asked_by' => (int) $granted->requested_by,
            'until' => $terms->until,
            'document_ids' => array_map(intval(...), array_column((array) $asked['documents'], 'document_id')),
        ], $by);
    }

    /** What is asked about a room and not yet decided. */
    public static function waitingFor(LegalDataRoom $room): ?Approval
    {
        return Approval::query()->pending()
            ->forOperation(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL)
            ->forSubject(LegalDataRoom::class, (int) $room->id)
            ->first();
    }

    /**
     * Those of these rooms about which something is asked and not yet decided.
     *
     * @param  list<int>  $rooms
     * @return list<int>
     */
    public static function waitingAmong(array $rooms): array
    {
        return Approval::query()->pending()
            ->forOperation(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL)
            ->where('subject_type', LegalDataRoom::class)
            ->whereIn('subject_id', $rooms)
            ->pluck('subject_id')
            ->map(static fn ($room): int => (int) $room)
            ->values()
            ->all();
    }

    /** Whatever was asked describes a room that has changed since. */
    public function withdrawWaiting(LegalDataRoom $room, User $by): void
    {
        $waiting = self::waitingFor($room);

        if ($waiting !== null) {
            $this->gate->supersede((int) $waiting->id, $by);
        }
    }

    private static function roomOf(Approval $request): ?LegalDataRoom
    {
        return LegalDataRoom::query()->where('legal_entity_id', $request->legal_entity_id)->find($request->subject_id);
    }

    /**
     * The papers this reader is shown. One marked privileged since is absent for a reader without the
     * key and is not in what they agree to; for one who has the key it stands in the way by name.
     *
     * @return Collection<int, LegalDataRoomDocument>
     */
    private function papersOf(LegalDataRoom $room): Collection
    {
        return LegalDataRoomDocument::query()->kept()
            ->where('legal_data_room_id', $room->id)
            ->whereHas('document')
            ->with(['document.attachment', 'document.legalEntity'])
            ->orderBy('id')
            ->get();
    }

    private function zoneOf(LegalDataRoom $room): string
    {
        return $this->clock->zoneOf($room->legalEntity)['zone'];
    }
}
