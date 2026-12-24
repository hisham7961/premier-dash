<?php

declare(strict_types=1);

namespace App\Domain\Legal\DataRooms;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Models\LegalDataRoom;
use App\Models\LegalDataRoomDocument;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Rooms of papers for somebody outside: making one, what is in it, and ending it.
 *
 * Nothing done here lets anything out. A room and what is put in it go to nobody until somebody has
 * agreed to the exact list in {@see RoomReleases}. Taking a paper out, or ending a room, holds from
 * that moment for every link there is to it.
 */
final class DataRooms
{
    public const OPENED = 'dataroom.opened';

    public const REVISED = 'dataroom.revised';

    public const DOCUMENT_ADDED = 'dataroom.document_added';

    public const DOCUMENT_REMOVED = 'dataroom.document_removed';

    public const ENDED = 'dataroom.ended';

    /** The most copies of one paper a room may give. */
    public const MOST_DOWNLOADS = 100;

    public function __construct(
        private readonly PaperFitness $fitness,
        private readonly RoomReleases $releases,
        private readonly EntityClock $clock,
        private readonly AuditLogger $audit,
    ) {}

    /** @param  array<string, mixed>  $given */
    public function terms(LegalEntity $entity, array $given): RoomTerms
    {
        return RoomTerms::from($given, $this->zoneOf($entity));
    }

    public function zoneOf(LegalEntity $entity): string
    {
        return $this->clock->zoneOf($entity)['zone'];
    }

    /**
     * Make a room, with papers in it where some were named. All of them go in or none does.
     *
     * @param  list<array{paper: LegalDocument, allows: string, limit: ?int}>  $papers
     * @return array{0: LegalDataRoom|null, 1: list<string>}
     */
    public function open(User $by, LegalEntity $entity, RoomTerms $terms, array $papers = []): array
    {
        $problems = $terms->problems();

        foreach ($papers as $one) {
            array_push($problems, ...$this->problemsWith($entity->id, $one['paper'], $one['allows'], $one['limit']));
        }

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        return [DB::transaction(function () use ($by, $entity, $terms, $papers): LegalDataRoom {
            $room = LegalDataRoom::query()->create($terms->columns() + ['legal_entity_id' => $entity->id, 'made_by' => $by->id]);
            $this->audit->log(self::OPENED, $room, [], ['from' => $terms->from, 'until' => $terms->until], $by);

            foreach ($papers as $one) {
                $this->put($by, $room, $one['paper'], $one['allows'], $one['limit']);
            }

            return $room;
        }), []];
    }

    /**
     * Change what a room says of itself, while nobody has agreed to it yet. Afterwards the recipient,
     * the purpose and the days are what somebody said yes to.
     *
     * @return list<string>
     */
    public function revise(User $by, LegalDataRoom $room, RoomTerms $terms): array
    {
        $problems = [
            ...($room->state() === LegalDataRoom::PREPARING ? [] : [$room->isOver() ? 'room_is_over' : 'already_released']),
            ...$terms->problems(),
        ];

        if ($problems !== []) {
            return $problems;
        }

        DB::transaction(function () use ($by, $room, $terms): void {
            $room->fill($terms->columns());
            $changed = array_keys($room->getDirty());
            $room->save();
            $this->releases->withdrawWaiting($room, $by);
            // Which of them changed. What they say now is on the room.
            $this->audit->log(self::REVISED, $room, [], ['changed' => $changed], $by);
        });

        return [];
    }

    /**
     * @return array{0: LegalDataRoomDocument|null, 1: list<string>}
     */
    public function add(User $by, LegalDataRoom $room, LegalDocument $paper, string $allows, ?int $limit): array
    {
        $problems = [
            ...($room->isOver() ? ['room_is_over'] : []),
            ...$this->problemsWith((int) $room->legal_entity_id, $paper, $allows, $limit),
        ];

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($by, $room, $paper, $allows, $limit): array {
            // Two people putting the same paper in at once meet here and not at the index.
            LegalDataRoom::query()->whereKey($room->id)->lockForUpdate()->first();

            if (LegalDataRoomDocument::query()->kept()->where('legal_data_room_id', $room->id)->where('legal_document_id', $paper->id)->exists()) {
                return [null, ['already_in_the_room']];
            }

            $kept = $this->put($by, $room, $paper, $allows, $limit);
            $this->releases->withdrawWaiting($room, $by);

            return [$kept, []];
        });
    }

    /** @return list<string> */
    public function remove(User $by, LegalDataRoom $room, LegalDataRoomDocument $kept): array
    {
        if ($kept->removed_at !== null) {
            return ['paper_already_out'];
        }

        DB::transaction(function () use ($by, $room, $kept): void {
            $kept->update(['removed_at' => now(), 'removed_by' => $by->id]);
            $this->releases->withdrawWaiting($room, $by);
            $this->audit->log(self::DOCUMENT_REMOVED, $room, [], self::said($kept), $by);
        });

        return [];
    }

    /** @return list<string> */
    public function end(User $by, LegalDataRoom $room, string $reason): array
    {
        $problems = array_keys(array_filter([
            'already_ended' => $room->isOver(),
            'reason_missing' => trim($reason) === '',
        ]));

        if ($problems !== []) {
            return $problems;
        }

        DB::transaction(function () use ($by, $room, $reason): void {
            $room->update(['ended_at' => now(), 'ended_by' => $by->id, 'ended_reason' => trim($reason)]);
            $this->releases->withdrawWaiting($room, $by);
            $this->audit->log(self::ENDED, $room, [], [], $by);
        });

        return [];
    }

    private function put(User $by, LegalDataRoom $room, LegalDocument $paper, string $allows, ?int $limit): LegalDataRoomDocument
    {
        $kept = LegalDataRoomDocument::query()->create([
            'legal_entity_id' => $room->legal_entity_id,
            'legal_data_room_id' => $room->id,
            'legal_document_id' => $paper->id,
            'version' => $paper->version,
            'sha256' => $paper->attachment?->sha256,
            'allows' => $allows,
            'download_limit' => $allows === LegalDataRoomDocument::DOWNLOAD ? $limit : null,
            'added_by' => $by->id,
        ]);
        $this->audit->log(self::DOCUMENT_ADDED, $room, [], self::said($kept) + ['allows' => $allows, 'download_limit' => $kept->download_limit], $by);

        return $kept;
    }

    /** @return list<string> */
    private function problemsWith(int $entityId, LegalDocument $paper, string $allows, ?int $limit): array
    {
        if ((int) $paper->legal_entity_id !== $entityId) {
            return ['paper_unknown'];
        }

        return [
            ...array_keys(array_filter([
                'use_unknown' => ! in_array($allows, LegalDataRoomDocument::ALLOWS, true),
                'needs_a_limit' => $allows === LegalDataRoomDocument::DOWNLOAD && ($limit === null || $limit < 1 || $limit > self::MOST_DOWNLOADS),
            ])),
            ...$this->fitness->problemsAdding($paper),
        ];
    }

    /** @return array<string, mixed> which paper an act was about, by numbers alone */
    public static function said(LegalDataRoomDocument $kept): array
    {
        return ['document_id' => (int) $kept->legal_document_id, 'version' => $kept->version, 'sha256' => $kept->sha256];
    }
}
