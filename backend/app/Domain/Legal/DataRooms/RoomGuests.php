<?php

declare(strict_types=1);

namespace App\Domain\Legal\DataRooms;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EngagementInForce;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Models\AdviserAssignment;
use App\Models\LegalDataRoom;
use App\Models\LegalDataRoomDocument;
use App\Models\LegalDataRoomLink;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Somebody with a link and no account, at the door of a room.
 *
 * Every request asks again whether the link stands, whether the room is open and whether the paper
 * may still go out. A guest is told the same thing whatever the reason a link opens nothing; the
 * reason is on the room's own log, for whoever made it.
 */
final class RoomGuests
{
    public const ENTERED = 'dataroom.entered';

    public const VIEWED = 'dataroom.document_viewed';

    public const DOWNLOADED = 'dataroom.document_downloaded';

    public const REFUSED = 'dataroom.access_refused';

    public function __construct(
        private readonly RoomLinks $links,
        private readonly PaperFitness $fitness,
        private readonly CapabilityStates $parts,
        private readonly LegalEntityContext $entities,
        private readonly AuditLogger $audit,
        private readonly EngagementInForce $engagements,
    ) {}

    /**
     * Do something in the room this word opens, held to the one entity whose room it is. Null where
     * it opens none.
     *
     * @template T
     *
     * @param  Closure(LegalDataRoomLink): T  $inside
     * @return T|null
     */
    public function enter(string $secret, Closure $inside): mixed
    {
        $link = $this->links->presented($secret);

        if ($link === null) {
            $this->noteAnUnknownLink();

            return null;
        }

        return $this->through($link, $inside);
    }

    /**
     * The same for an adviser the room was assigned to, who is signed in and is told no word. They come in
     * by the link that was made with the assignment, so the limits, the stamp and the count are the ones of
     * every other guest. Whether the assignment stands has been asked by the caller.
     *
     * @template T
     *
     * @param  Closure(LegalDataRoomLink): T  $inside
     * @return T|null
     */
    public function enterAssigned(AdviserAssignment $assignment, Closure $inside): mixed
    {
        $link = $assignment->roomLink;

        return $link === null || (int) $link->legal_data_room_id !== (int) $assignment->subject_id
            ? null : $this->engagements->asAGuest(fn (): mixed => $this->through($link, $inside));
    }

    /**
     * @template T
     *
     * @param  Closure(LegalDataRoomLink): T  $inside
     * @return T|null
     */
    private function through(LegalDataRoomLink $link, Closure $inside): mixed
    {
        return $this->entities->runOnly((int) $link->legal_entity_id, function () use ($link, $inside): mixed {
            $why = $this->whyClosed($link);

            if ($why !== null) {
                $this->refused($link, $why);

                return null;
            }

            $link->update(['first_opened_at' => $link->first_opened_at ?? now(), 'last_opened_at' => now()]);

            return $inside($link);
        });
    }

    /** Why this link opens nothing now, or nothing. Read afresh each time it is asked. */
    public function whyClosed(LegalDataRoomLink $link): ?string
    {
        $now = LegalDataRoomLink::query()->where('legal_entity_id', $link->legal_entity_id)->with('room')->find($link->id);
        $room = $now?->room;

        return match (true) {
            $now === null, $room === null => 'link_unknown',
            ! $this->parts->isOn(CapabilityRegister::DATA_ROOM, (int) $link->legal_entity_id) => 'turned_off',
            $now->state() !== LegalDataRoomLink::STANDING => 'link_'.$now->state(),
            $room->state() !== LegalDataRoom::OPEN => 'room_'.$room->state(),
            default => null,
        };
    }

    /**
     * One paper of the room this link opens, or why this guest is not given it.
     *
     * @return array{0: LegalDataRoomDocument|null, 1: string|null}
     */
    public function paper(LegalDataRoomLink $link, int $id, bool $toTakeAway): array
    {
        $kept = LegalDataRoomDocument::query()->released()
            ->where('legal_data_room_id', $link->legal_data_room_id)
            ->with(['document.attachment', 'document.legalEntity'])
            ->find($id);

        $why = match (true) {
            $kept === null => 'not_in_this_room',
            $toTakeAway && $kept->allows !== LegalDataRoomDocument::DOWNLOAD => 'not_to_be_taken_away',
            $toTakeAway && $kept->downloadsLeft() === 0 => 'allowance_used',
            default => $this->fitness->problemsServing($kept)[0] ?? null,
        };

        return $why === null ? [$kept, null] : [$kept, $why];
    }

    public function entered(LegalDataRoomLink $link): void
    {
        $this->audit->log(self::ENTERED, $link->room, [], ['link_id' => (int) $link->id]);
    }

    /** Count one copy. False where another request took the last one first. */
    public function count(LegalDataRoomDocument $kept): bool
    {
        return LegalDataRoomDocument::query()->released()
            ->whereKey($kept->id)
            ->whereColumn('downloads', '<', 'download_limit')
            ->increment('downloads') === 1;
    }

    /** @param  string  $copy  the sha256 of what was served, stamp included, which no other copy has */
    public function served(LegalDataRoomLink $link, LegalDataRoomDocument $kept, bool $takenAway, string $copy): void
    {
        $this->audit->log($takenAway ? self::DOWNLOADED : self::VIEWED, $link->room, [], DataRooms::said($kept) + [
            'link_id' => (int) $link->id,
            'copy_sha256' => $copy,
        ]);
    }

    public function refused(LegalDataRoomLink $link, string $why, ?LegalDataRoomDocument $kept = null): void
    {
        $this->audit->log(self::REFUSED, $link->room, [], ($kept === null ? [] : DataRooms::said($kept)) + [
            'legal_entity_id' => (int) $link->legal_entity_id,
            'link_id' => (int) $link->id,
            'why' => $why,
        ]);
    }

    /**
     * A word that is nobody's belongs to no room, so it is on the trail and on no room's log. Once an
     * hour for one address, or a program that guesses would write a line a second.
     */
    private function noteAnUnknownLink(): void
    {
        if (Cache::add('dataroom.unknown_link:'.sha1((string) request()->ip()), true, 3600)) {
            $this->audit->log(self::REFUSED, null, [], ['why' => 'link_unknown']);
        }
    }
}
