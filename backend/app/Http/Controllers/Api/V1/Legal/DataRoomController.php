<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\DataRooms\DataRooms;
use App\Domain\Legal\DataRooms\RoomLinks;
use App\Domain\Legal\DataRooms\RoomLog;
use App\Domain\Legal\DataRooms\RoomReleases;
use App\Domain\Legal\DataRooms\RoomTerms;
use App\Http\Controllers\Controller;
use App\Http\Support\LegalDocumentView;
use App\Http\Support\ListAcross;
use App\Http\Support\Refusal;
use App\Http\Support\RoomProof;
use App\Http\Support\RoomView;
use App\Http\Support\Words;
use App\Models\Approval;
use App\Models\LegalDataRoom;
use App\Models\LegalDataRoomDocument;
use App\Models\LegalDataRoomLink;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Rooms of papers for somebody outside, as the business that makes them sees them.
 *
 * A room is how a paper of this entity is shared with somebody who has no account, one paper or many.
 * Nothing leaves until the exact list has been agreed to, and every answer here says what sharing a
 * paper cannot prevent.
 */
final class DataRoomController extends Controller
{
    private const PAPER = [
        'document_id' => ['required', 'integer', 'min:1'],
        'allows' => ['required', 'string', 'max:10'],
        'download_limit' => ['nullable', 'integer', 'min:1', 'max:'.DataRooms::MOST_DOWNLOADS],
    ];

    private const TERMS = [
        'name' => ['string', 'max:160'],
        'recipient' => ['string', 'max:190'],
        'purpose' => ['string', 'max:500'],
        'from' => ['date_format:Y-m-d'],
        'until' => ['date_format:Y-m-d'],
    ];

    public function __construct(
        private readonly DataRooms $rooms,
        private readonly RoomReleases $releases,
        private readonly RoomLinks $links,
        private readonly RoomView $view,
        private readonly LegalDocumentView $papers,
    ) {}

    /** Every room of this entity, or those one paper stands in. */
    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $rooms = self::roomsOf($entity, self::withPaper($request))
            ->paginate(min(100, max(1, $request->integer('per_page', 50))));

        /** @var User $reader */
        $reader = $request->user();

        return response()->json([
            'data' => $this->lines($rooms->items()),
            'meta' => [
                'total' => $rooms->total(),
                'per_page' => $rooms->perPage(),
                'current_page' => $rooms->currentPage(),
                'last_page' => $rooms->lastPage(),
            ] + $this->view->meta($entity, $reader),
        ]);
    }

    /** Every room of the companies that were asked about, or those one paper stands in. Those that are over come last. */
    public function across(Request $request, ListAcross $lists): JsonResponse
    {
        $paper = self::withPaper($request);

        return $lists->answer(
            $request,
            function (LegalEntity $entity) use ($paper): array {
                $rooms = $this->lines(self::roomsOf($entity, $paper)->get()->all());
                $in = static fn (string ...$states): int => count(array_filter($rooms, static fn (array $room): bool => in_array($room['state'], $states, true)));

                return ['data' => $rooms, 'meta' => [
                    'count' => count($rooms),
                    'open' => $in(LegalDataRoom::OPEN),
                    'preparing' => $in(LegalDataRoom::PREPARING, LegalDataRoom::NOT_BEGUN),
                    'waiting' => count(array_filter($rooms, static fn (array $room): bool => $room['waits_for_approval'])),
                ]];
            },
            static fn (array $room): array => [in_array($room['state'], [LegalDataRoom::OVER, LegalDataRoom::ENDED], true), -$room['id']],
            counts: ['count', 'open', 'preparing', 'waiting'],
        );
    }

    /** The paper the rooms are narrowed to, where one is named. */
    private static function withPaper(Request $request): ?int
    {
        $paper = $request->validate(['document' => ['sometimes', 'integer', 'min:1']])['document'] ?? null;

        return $paper === null ? null : (int) $paper;
    }

    /** @return Builder<LegalDataRoom> those that are over after every one that something can still be done about */
    private static function roomsOf(LegalEntity $entity, ?int $paper): Builder
    {
        return LegalDataRoom::query()
            ->where('legal_entity_id', $entity->id)
            ->when($paper !== null, static fn ($query) => $query->whereHas('documents', static fn ($kept) => $kept
                ->kept()->whereHas('document')->where('legal_document_id', $paper)))
            ->with(RoomView::SHOWN_WITH)
            ->withCount([
                // As many as this reader would find in it.
                'documents as papers' => static fn ($kept) => $kept->kept()->whereHas('document'),
                'links as links_standing' => static fn ($link) => $link->whereNull('revoked_at')->where('expires_at', '>', now()),
            ])
            ->orderByRaw('(ended_at IS NOT NULL OR closes_at <= ?)', [now()])
            ->orderByDesc('id');
    }

    /**
     * @param  array<int, LegalDataRoom>  $rooms
     * @return list<array<string, mixed>>
     */
    private function lines(array $rooms): array
    {
        $waiting = RoomReleases::waitingAmong(array_map(static fn (LegalDataRoom $room): int => (int) $room->id, $rooms));

        return array_values(array_map(fn (LegalDataRoom $room): array => $this->view->row($room) + [
            'papers' => (int) $room->getAttribute('papers'),
            'links_standing' => $room->isOver() ? 0 : (int) $room->getAttribute('links_standing'),
            'waits_for_approval' => in_array((int) $room->id, $waiting, true),
        ], $rooms));
    }

    public function show(Request $request, LegalEntity $entity, LegalDataRoom $dataRoom): JsonResponse
    {
        return $this->answer($request, $entity, $dataRoom);
    }

    /** Make a room, with the papers it is for where they are known already. */
    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            ...array_map(static fn (array $rules): array => ['required', ...$rules], self::TERMS),
            'documents' => ['sometimes', 'array', 'max:100'],
            ...array_combine(array_map(static fn (string $key): string => 'documents.*.'.$key, array_keys(self::PAPER)), self::PAPER),
        ]);

        /** @var User $by */
        $by = $request->user();
        $papers = [];

        foreach ($asked['documents'] ?? [] as $one) {
            $paper = $this->paperToHandOn($entity, $by, (int) $one['document_id']);

            if ($paper === null) {
                return Refusal::because(['paper_unknown:'.$one['document_id']], RoomView::WORDS);
            }

            $papers[$paper->id] = ['paper' => $paper, 'allows' => $one['allows'], 'limit' => self::limitOf($one)];
        }

        [$room, $problems] = $this->rooms->open($by, $entity, $this->rooms->terms($entity, $asked), array_values($papers));

        return $room === null ? Refusal::because($problems, RoomView::WORDS) : $this->answer($request, $entity, $room, 201);
    }

    public function update(Request $request, LegalEntity $entity, LegalDataRoom $dataRoom): JsonResponse
    {
        $asked = $request->validate(array_map(static fn (array $rules): array => ['sometimes', 'required', ...$rules], self::TERMS));

        /** @var User $by */
        $by = $request->user();
        $problems = $this->rooms->revise($by, $dataRoom, RoomTerms::of($dataRoom, $this->rooms->zoneOf($entity), $asked));

        return $problems !== [] ? Refusal::because($problems, RoomView::WORDS) : $this->answer($request, $entity, $dataRoom);
    }

    public function addDocument(Request $request, LegalEntity $entity, LegalDataRoom $dataRoom): JsonResponse
    {
        $asked = $request->validate(self::PAPER);

        /** @var User $by */
        $by = $request->user();
        $paper = $this->paperToHandOn($entity, $by, (int) $asked['document_id']);

        if ($paper === null) {
            return Refusal::because(['paper_unknown'], RoomView::WORDS);
        }

        [$kept, $problems] = $this->rooms->add($by, $dataRoom, $paper, $asked['allows'], self::limitOf($asked));

        return $kept === null ? Refusal::because($problems, RoomView::WORDS) : $this->answer($request, $entity, $dataRoom, 201);
    }

    /** Take a paper out. Every link to the room stops opening it at once. */
    public function removeDocument(Request $request, LegalEntity $entity, LegalDataRoom $dataRoom, LegalDataRoomDocument $roomDocument): JsonResponse
    {
        /** @var User $by */
        $by = $request->user();
        $problems = $this->rooms->remove($by, $dataRoom, $roomDocument);

        return $problems !== [] ? Refusal::because($problems, RoomView::WORDS) : $this->answer($request, $entity, $dataRoom);
    }

    /**
     * Agree to what is in the room going out, or ask somebody else to: to this recipient, for this
     * purpose, until this day. Asked again for papers put in later and for a later last day.
     */
    public function release(Request $request, LegalEntity $entity, LegalDataRoom $dataRoom): JsonResponse
    {
        $asked = $request->validate(['until' => ['sometimes', 'nullable', 'date_format:Y-m-d']]);

        /** @var User $by */
        $by = $request->user();
        [$approval, $problems] = $this->releases->ask($by, $dataRoom, $asked['until'] ?? null);

        return $approval === null ? Refusal::because($problems, RoomView::WORDS) : $this->answer($request, $entity, $dataRoom->refresh(), meta: [
            'waits_for_approval' => $approval->status === Approval::PENDING,
            'approval_id' => (int) $approval->id,
        ]);
    }

    /** A link for one person. The word that opens it is in this answer and in no other. */
    public function issueLink(Request $request, LegalEntity $entity, LegalDataRoom $dataRoom): JsonResponse
    {
        $asked = $request->validate([
            'holder' => ['required', 'string', 'max:190'],
            'until' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        /** @var User $by */
        $by = $request->user();
        [$link, $secret, $problems] = $this->links->issue($by, $dataRoom, $asked['holder'], $asked['until'] ?? null);

        if ($link === null) {
            return Refusal::because($problems, RoomView::WORDS);
        }

        return response()->json([
            // After the "#", which a browser keeps to itself: no server and no later page is sent it.
            'data' => RoomView::link($dataRoom, $link->load('issuer:id,name,deleted_at')) + ['link' => url('/room').'#'.$secret],
            'meta' => ['limits' => RoomView::limits(), 'passing_it_on' => Words::text(RoomView::WORDS.'.note.link_is_passed_on_by_you')],
        ], 201)->withHeaders(['Cache-Control' => 'no-store, private']);
    }

    public function revokeLink(Request $request, LegalEntity $entity, LegalDataRoom $dataRoom, LegalDataRoomLink $roomLink): JsonResponse
    {
        /** @var User $by */
        $by = $request->user();
        $problems = $this->links->revoke($by, $dataRoom, $roomLink);

        return $problems !== [] ? Refusal::because($problems, RoomView::WORDS) : $this->answer($request, $entity, $dataRoom);
    }

    public function end(Request $request, LegalEntity $entity, LegalDataRoom $dataRoom): JsonResponse
    {
        $asked = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        /** @var User $by */
        $by = $request->user();
        $problems = $this->rooms->end($by, $dataRoom, $asked['reason']);

        return $problems !== [] ? Refusal::because($problems, RoomView::WORDS) : $this->answer($request, $entity, $dataRoom);
    }

    /** What was done about the room and in it: who was let in, what they opened and who was turned away. */
    public function activity(Request $request, LegalEntity $entity, LegalDataRoom $dataRoom): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();

        return response()->json($this->view->log($dataRoom, RoomLog::of($dataRoom, $request->integer('per_page', 50)), $reader));
    }

    /** What was shared, by its digest, and whether a file somebody brings back is one of the copies. */
    public function proof(Request $request, LegalEntity $entity, LegalDataRoom $dataRoom, RoomProof $proof): JsonResponse
    {
        $asked = $request->validate(['sha256' => ['sometimes', 'string', 'regex:/^[0-9a-fA-F]{64}$/']]);

        /** @var User $reader */
        $reader = $request->user();

        return response()->json([
            'data' => $proof->of($dataRoom, $reader) + ['asked_about' => isset($asked['sha256']) ? $proof->about($dataRoom, strtolower($asked['sha256']), $reader) : null],
            'meta' => ['limits' => RoomView::limits(), 'note' => Words::text(RoomView::WORDS.'.note.proof')],
        ]);
    }

    /** @param  array<string, mixed>  $meta */
    private function answer(Request $request, LegalEntity $entity, LegalDataRoom $room, int $status = 200, array $meta = []): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();

        return response()->json(['data' => $this->view->whole($room, $reader), 'meta' => $meta + $this->view->meta($entity, $reader)], $status);
    }

    /**
     * How many copies may be taken. A form sends a figure as text, and the rule above lets it pass.
     *
     * @param  array<string, mixed>  $asked
     */
    private static function limitOf(array $asked): ?int
    {
        return isset($asked['download_limit']) ? (int) $asked['download_limit'] : null;
    }

    /** Sharing a file with somebody outside takes being allowed that file oneself. */
    private function paperToHandOn(LegalEntity $entity, User $by, int $id): ?LegalDocument
    {
        $paper = LegalDocument::query()->where('legal_entity_id', $entity->id)->with(['attachment', 'legalEntity'])->find($id);

        return $paper !== null && $this->papers->mayHandOn($paper, $by) ? $paper : null;
    }
}
