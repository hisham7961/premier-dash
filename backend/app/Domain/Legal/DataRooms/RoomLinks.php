<?php

declare(strict_types=1);

namespace App\Domain\Legal\DataRooms;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\LinkSecret;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Models\LegalDataRoom;
use App\Models\LegalDataRoomDocument;
use App\Models\LegalDataRoomLink;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The links that open a room, one for each person who is to have it.
 *
 * A link opens one room of one legal entity, for as long as it says and never longer than the room.
 * It names who it was made for, so that the room's log can say which of them opened what.
 *
 * Whoever makes a link is told the word that opens it. So it is made by somebody who could take each paper
 * of the room away themselves, and a paper put in later goes out only once that is true of it too.
 */
final class RoomLinks
{
    public const ISSUED = 'dataroom.link_issued';

    public const REVOKED = 'dataroom.link_revoked';

    public function __construct(
        private readonly EntityClock $clock,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The link, the word that opens it, which is said once, and why there is neither.
     *
     * @param  string|null  $until  its last day, or the room's own where none is given
     * @return array{0: LegalDataRoomLink|null, 1: string|null, 2: list<string>}
     */
    public function issue(User $by, LegalDataRoom $room, string $holder, ?string $until): array
    {
        $ends = $until === null
            ? CarbonImmutable::instance($room->closes_at)
            : CarbonImmutable::parse($until, $this->clock->zoneOf($room->legalEntity)['zone'])->endOfDay()->utc()->startOfSecond();

        $problems = array_keys(array_filter([
            'room_is_over' => $room->isOver(),
            'not_released_yet' => ! $room->isOver() && $room->released_at === null,
            'holder_missing' => trim($holder) === '',
            'link_has_ended' => $ends->isPast(),
            'link_outlasts_the_room' => $ends->greaterThan($room->closes_at),
            'papers_are_not_yours' => ! self::couldTakeEach($by, $this->papersOf($room)),
        ]));

        if ($problems !== []) {
            return [null, null, $problems];
        }

        $secret = LinkSecret::make();
        $link = LegalDataRoomLink::query()->create([
            'legal_entity_id' => $room->legal_entity_id,
            'legal_data_room_id' => $room->id,
            'holder' => trim($holder),
            'token_hash' => LinkSecret::digest($secret),
            'expires_at' => $ends,
            'issued_by' => $by->id,
        ]);
        $this->audit->log(self::ISSUED, $room, [], ['link_id' => (int) $link->id, 'until' => $ends->toIso8601String()], $by);

        return [$link, $secret, []];
    }

    /**
     * The standing links that would show a paper nobody has let out yet to somebody who may not open it
     * here, because that is who made them.
     *
     * @return list<int> their numbers
     */
    public function openingTooMuch(LegalDataRoom $room): array
    {
        $papers = $this->papersOf($room)->whereNull('approval_id');

        return $papers->isEmpty() ? [] : LegalDataRoomLink::query()
            ->where('legal_data_room_id', $room->id)->whereNull('revoked_at')->where('expires_at', '>', now())
            ->with(['issuer.role.permissions', 'issuer.permissionOverrides', 'issuer.companyAccess'])->orderBy('id')->get()
            ->reject(static fn (LegalDataRoomLink $link): bool => self::couldTakeEach($link->issuer, $papers))
            ->map(static fn (LegalDataRoomLink $link): int => (int) $link->id)->values()->all();
    }

    /** @param  Collection<int, LegalDataRoomDocument>  $papers */
    private static function couldTakeEach(?User $who, Collection $papers): bool
    {
        if ($who === null || ! $who->is_active || $who->trashed()) {
            return false;
        }

        $shown = DocumentDisclosure::visibleTo($who);

        return $papers->every(static fn (LegalDataRoomDocument $kept): bool => $shown->mayHandOn($kept->document));
    }

    /**
     * What is in the room, as far as whoever is asking knows of it. One marked privileged goes to no guest.
     *
     * @return Collection<int, LegalDataRoomDocument>
     */
    private function papersOf(LegalDataRoom $room): Collection
    {
        return LegalDataRoomDocument::query()->kept()->where('legal_data_room_id', $room->id)->whereHas('document')
            ->with(['document.attachment', 'document.draftedAs.text'])->get();
    }

    /** @return list<string> */
    public function revoke(User $by, LegalDataRoom $room, LegalDataRoomLink $link): array
    {
        if ($link->revoked_at !== null) {
            return ['link_already_revoked'];
        }

        $link->update(['revoked_at' => now(), 'revoked_by' => $by->id]);
        $this->audit->log(self::REVOKED, $room, [], ['link_id' => (int) $link->id], $by);

        return [];
    }

    /**
     * The link somebody holds the word of, whatever has become of it.
     *
     * Nobody is signed in and no entity is in scope yet: the word is what says which, and it finds one
     * link by its digest or none. Whether that link still opens anything is asked next, by
     * {@see RoomGuests}, inside the one entity it names.
     */
    public function presented(string $secret): ?LegalDataRoomLink
    {
        return LegalDataRoomLink::query()->withoutLegalEntityScope()
            ->where('token_hash', LinkSecret::digest($secret))
            ->first();
    }
}
