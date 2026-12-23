<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\DataRooms\DataRooms;
use App\Domain\Legal\DataRooms\PaperFitness;
use App\Domain\Legal\DataRooms\RoomLinks;
use App\Domain\Legal\DataRooms\RoomReleases;
use App\Domain\Legal\DataRooms\RoomTerms;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Work\RequestsOutOfReach;
use App\Models\AuditLog;
use App\Models\LegalDataRoom;
use App\Models\LegalDataRoomDocument;
use App\Models\LegalDataRoomLink;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * A data room as either side of it reads it.
 *
 * Whoever made it is given everything: what is in it, who has a link, what waits and what is in the
 * way. The guest is given what was agreed to and nothing beside it. A paper that has since been marked
 * privileged is absent for a guest, and for a reader here who may not know of it.
 */
final class RoomView
{
    public const WORDS = 'legal_data_rooms';

    public const SHOWN_WITH = ['legalEntity', 'maker:id,name,deleted_at', 'ender:id,name,deleted_at'];

    private const WITH = ['legalEntity', 'maker:id,name,deleted_at', 'ender:id,name,deleted_at', 'links.issuer:id,name,deleted_at', 'links.revoker:id,name,deleted_at'];

    public function __construct(
        private readonly DataRooms $rooms,
        private readonly PaperFitness $fitness,
        private readonly RoomReleases $releases,
        private readonly ApprovalGate $gate,
        private readonly RoomLinks $links,
        private readonly RequestsOutOfReach $elsewhere,
    ) {}

    /** What every answer about a room says, whoever it is for. @return array{text: string, text_ar: string} */
    public static function limits(bool $forGuest = false): array
    {
        return Words::text(self::WORDS.($forGuest ? '.limits_for_guest' : '.limits'));
    }

    /** @return array<string, mixed> what a page needs to make a room, beside the limits of doing so */
    public function meta(LegalEntity $entity, User $reader): array
    {
        $terms = $this->rooms->terms($entity, []);

        return [
            'limits' => self::limits(),
            'choices' => ['allows' => array_map(static fn (string $one): array => [
                'key' => $one,
                ...Words::name(self::WORDS.'.allows.'.$one),
                'means' => __(self::WORDS.'.allows_means.'.$one, locale: 'en'),
                'means_ar' => __(self::WORDS.'.allows_means.'.$one, locale: 'ar'),
            ], LegalDataRoomDocument::ALLOWS)],
            'most_downloads' => DataRooms::MOST_DOWNLOADS,
            'can_be_shared' => [...PaperFitness::PDF, ...PaperFitness::PICTURES, ...PaperFitness::TEXTS],
            'today' => $terms->today(),
            'latest_end' => $terms->latestEnd(),
            'zone' => $terms->zone,
            'zone_label' => Words::zone($terms->zone),
            // Whether asking for a room to be opened opens it, or leaves it waiting for somebody else.
            'agrees_alone' => $this->releases->mayAgreeAlone($reader),
        ];
    }

    /** @return array<string, mixed> */
    public function row(LegalDataRoom $room): array
    {
        $zone = $this->rooms->zoneOf($room->legalEntity);
        $state = $room->state();

        return [
            'id' => (int) $room->id,
            'name' => $room->name,
            'recipient' => $room->recipient,
            'purpose' => $room->purpose,
            'state' => $state,
            'state_label' => Words::name(self::WORDS.'.state.'.$state),
            'from' => RoomTerms::dayOf($room->opens_at, $zone),
            'until' => RoomTerms::dayOf($room->closes_at, $zone),
            'zone' => $zone,
            'zone_label' => Words::zone($zone),
            'made_by' => $room->maker?->name,
            'made_at' => $room->created_at?->toIso8601String(),
            'released_at' => $room->released_at?->toIso8601String(),
            'ended_at' => $room->ended_at?->toIso8601String(),
            'ended_by' => $room->ender?->name,
            'ended_reason' => $room->ended_reason,
        ];
    }

    /** @return array<string, mixed> one room with what is in it, who can open it and what is asked about it */
    public function whole(LegalDataRoom $room, User $reader): array
    {
        $room->load(self::WITH);
        $papers = $this->papersIn($room);
        $newer = $this->newerThan($papers);
        $shown = DocumentDisclosure::visibleTo($reader);
        $tooWide = $room->isOver() ? [] : $this->links->openingTooMuch($room);

        return $this->row($room) + [
            'documents' => $papers->map(fn (LegalDataRoomDocument $kept): array => $this->paper($room, $kept, $newer, $shown))->all(),
            'links' => $room->links->sortByDesc('id')->map(static fn (LegalDataRoomLink $link): array => self::link($room, $link) + [
                // It holds back what is not let out yet, until it is taken back.
                'in_the_way' => in_array((int) $link->id, $tooWide, true) ? Refusal::notes(['link_opens_too_much'], self::WORDS) : [],
            ])->values()->all(),
            'waiting' => $this->waiting($room, $reader),
        ];
    }

    /** What the person holding a link is shown. @return array<string, mixed> */
    public function forGuest(LegalDataRoomLink $link): array
    {
        $room = $link->room;
        $entity = $room->legalEntity;

        return [
            'name' => $room->name,
            'shared_by' => ['name' => $entity?->name, 'name_ar' => $entity?->name_ar],
            'recipient' => $room->recipient,
            'holder' => $link->holder,
            'purpose' => $room->purpose,
            'closes_at' => ($link->expires_at->lessThan($room->closes_at) ? $link->expires_at : $room->closes_at)->toIso8601String(),
            'documents' => $this->papersIn($room, releasedOnly: true)->map(fn (LegalDataRoomDocument $kept): array => [
                'id' => (int) $kept->id,
                'title' => $kept->document?->title,
                'title_ar' => $kept->document?->title_ar,
                'version' => $kept->version,
                'issued_on' => $kept->document?->issued_on?->toDateString(),
                'allows' => $kept->allows,
                'allows_label' => Words::name(self::WORDS.'.allows.'.$kept->allows),
                'download_limit' => $kept->download_limit,
                'downloads_left' => $kept->allows === LegalDataRoomDocument::DOWNLOAD ? $kept->downloadsLeft() : null,
                'opens' => $this->fitness->problemsServing($kept) === [],
            ])->all(),
        ];
    }

    /**
     * What was done, by whom or through which link.
     *
     * @param  LengthAwarePaginator<int, AuditLog>  $entries
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function log(LegalDataRoom $room, LengthAwarePaginator $entries, User $reader): array
    {
        $holders = $room->links()->pluck('holder', 'id');
        $papers = $this->papersIn($room, everything: true)->keyBy('legal_document_id');
        $shown = DocumentDisclosure::visibleTo($reader);

        return [
            'data' => collect($entries->items())->map(static function (AuditLog $entry) use ($holders, $papers, $shown): array {
                $said = (array) $entry->context;
                $paper = ($papers[$said['document_id'] ?? 0] ?? null)?->document;
                $why = is_string($said['why'] ?? null) ? $said['why'] : null;
                $through = $holders[$said['link_id'] ?? 0] ?? null;

                return [
                    'id' => (int) $entry->id,
                    'action' => $entry->action,
                    // A guest has no name here but the one their link was made out to.
                    'by' => $entry->user?->name ?? ($through === null ? $entry->actor_label : null),
                    'through' => $through,
                    'document' => $paper === null ? null : self::named($paper, $shown) + ['version' => $said['version'] ?? null],
                    'why' => $why === null ? null : ['key' => $why, ...Words::name(self::WORDS.'.refused_because.'.$why)],
                    'copy_sha256' => $said['copy_sha256'] ?? null,
                    'at' => $entry->created_at?->toIso8601String(),
                ];
            })->all(),
            'meta' => [
                'total' => $entries->total(),
                'per_page' => $entries->perPage(),
                'current_page' => $entries->currentPage(),
                'last_page' => $entries->lastPage(),
                'limits' => self::limits(),
            ],
        ];
    }

    /**
     * The papers of a room this reader may know of.
     *
     * @return Collection<int, LegalDataRoomDocument>
     */
    public function papersIn(LegalDataRoom $room, bool $releasedOnly = false, bool $everything = false): Collection
    {
        return LegalDataRoomDocument::query()
            ->where('legal_data_room_id', $room->id)
            ->when(! $everything, static fn ($query) => $releasedOnly ? $query->released() : $query->kept())
            ->whereHas('document')
            ->with(['document.attachment', 'document.legalEntity', 'adder:id,name,deleted_at'])
            ->orderBy('id')
            ->get();
    }

    /**
     * What a paper is called to somebody here, who may make a room and not be told whom a contract is with.
     *
     * @return array{title: string|null, title_ar: string|null, masked: bool}
     */
    public static function named(LegalDocument $paper, DocumentDisclosure $shown): array
    {
        return array_intersect_key($shown->mention($paper), ['title' => true, 'title_ar' => true, 'masked' => true]);
    }

    /**
     * @param  array<int, array{document_id: int, version: int}>  $newer
     * @return array<string, mixed>
     */
    private function paper(LegalDataRoom $room, LegalDataRoomDocument $kept, array $newer, DocumentDisclosure $shown): array
    {
        return [
            'id' => (int) $kept->id,
            'document_id' => (int) $kept->legal_document_id,
            ...self::named($kept->document, $shown),
            'version' => $kept->version,
            'sha256' => $kept->sha256,
            'allows' => $kept->allows,
            'allows_label' => Words::name(self::WORDS.'.allows.'.$kept->allows),
            'download_limit' => $kept->download_limit,
            'downloads' => $kept->downloads,
            'added_by' => $kept->adder?->name,
            'added_at' => $kept->created_at?->toIso8601String(),
            'released' => $kept->approval_id !== null,
            'is_redacted_copy' => $kept->document?->redacted_from_id !== null,
            'newer' => $newer[(int) $kept->legal_document_id] ?? null,
            // What stands in the way of it going out now, said while there is still something to do about it.
            'in_the_way' => $room->isOver() ? [] : Refusal::notes($this->releases->inTheWayOf($kept), self::WORDS),
        ];
    }

    /** @return array<string, mixed> */
    public static function link(LegalDataRoom $room, LegalDataRoomLink $link): array
    {
        // A link to a room that is over opens nothing, whatever its own last day.
        $state = $link->state() === LegalDataRoomLink::STANDING && $room->isOver() ? LegalDataRoomLink::EXPIRED : $link->state();

        return [
            'id' => (int) $link->id,
            'holder' => $link->holder,
            'state' => $state,
            'state_label' => Words::name(self::WORDS.'.link_state.'.$state),
            'expires_at' => $link->expires_at?->toIso8601String(),
            'issued_by' => $link->issuer?->name,
            'issued_at' => $link->created_at?->toIso8601String(),
            'first_opened_at' => $link->first_opened_at?->toIso8601String(),
            'last_opened_at' => $link->last_opened_at?->toIso8601String(),
            'revoked_at' => $link->revoked_at?->toIso8601String(),
            'revoked_by' => $link->revoker?->name,
        ];
    }

    /** @return array<string, mixed>|null */
    private function waiting(LegalDataRoom $room, User $reader): ?array
    {
        $asked = RoomReleases::waitingFor($room)?->load('requester:id,name,deleted_at');

        return $asked === null ? null : [
            'approval_id' => (int) $asked->id,
            'until' => ((array) $asked->payload)['until'] ?? null,
            'asked_by' => $asked->requester?->name,
            'asked_at' => $asked->requested_at?->toIso8601String(),
            'may_decide' => $this->gate->mayAnswer($reader, $asked) && $this->elsewhere->among([$asked]) === [],
            'note' => Words::text(self::WORDS.'.note.release_waits'),
        ];
    }

    /**
     * The newest version of each paper that has been replaced since, as far as this reader sees one.
     *
     * @param  Collection<int, LegalDataRoomDocument>  $papers
     * @return array<int, array{document_id: int, version: int}>
     */
    private function newerThan(Collection $papers): array
    {
        $newer = [];
        $ahead = $papers->mapWithKeys(static fn (LegalDataRoomDocument $kept): array => [(int) $kept->legal_document_id => $kept->document?->superseded_by_id])->filter();

        // A chain is as long as the times a paper was replaced, and is walked one step for all at once.
        while ($ahead->isNotEmpty()) {
            $next = LegalDocument::query()->whereIn('id', $ahead->unique()->values())->get(['id', 'version', 'superseded_by_id'])->keyBy('id');

            foreach ($ahead as $of => $id) {
                if (isset($next[$id])) {
                    $newer[$of] = ['document_id' => (int) $id, 'version' => (int) $next[$id]->version];
                }
            }

            $ahead = $ahead->map(static fn (int $id): ?int => $next[$id]?->superseded_by_id ?? null)->filter();
        }

        return $newer;
    }
}
