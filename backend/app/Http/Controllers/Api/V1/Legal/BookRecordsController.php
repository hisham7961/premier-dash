<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Books\BooksInTurn;
use App\Domain\Legal\Books\TypedEntries;
use App\Http\Support\BookRecordShown;
use App\Http\Support\EntityRecords;
use App\Http\Support\OwnBooksDoor;
use App\Models\LegalAccountingImport;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What is on its way into the books a company keeps here: prepared, handed in, reviewed and approved.
 *
 * Everybody sees what is theirs to go on with. Whoever only prepares sees their own records, and nothing
 * here says what the books hold besides.
 */
final class BookRecordsController extends EntityRecordController
{
    protected const CATALOGUE = 'legal_books';

    private const MOST = 100;

    public function __construct(
        AuditLogger $audit,
        private readonly BooksInTurn $turn,
        private readonly TypedEntries $entries,
        private readonly ApprovalGate $gate,
    ) {
        parent::__construct($audit);
    }

    public function index(Request $request, int $entity): JsonResponse
    {
        $owner = $this->reach($entity);

        if ($owner === null) {
            return $this->notFound();
        }

        $reader = $this->actor($request);
        OwnBooksDoor::demandAny($reader, $entity);
        $rights = OwnBooksDoor::rights($reader, $entity);
        $records = $this->records($request);
        $inHand = LegalAccountingImport::IN_HAND;
        $theirs = static fn (Builder $some): Builder => $some->where(static fn (Builder $own): Builder => $own
            ->where('prepared_by', $reader->id)->orWhereRaw('worked_on_by @> ?::jsonb', [json_encode([(int) $reader->id])]));

        // What is still in the hands of others is for whoever may work on it, and is not a queue of its own.
        $lists = [
            'mine' => $rights['prepare'] || $rights['record'] ? $this->among($entity, [...$inHand, ...LegalAccountingImport::WAITING], $theirs) : [],
            'of_others' => $rights['record'] ? $this->among($entity, $inHand, static fn (Builder $some): Builder => $some->whereNot(static fn (Builder $not) => $theirs($not))) : [],
            'to_review' => $rights['review'] || $rights['record'] ? $this->among($entity, [LegalAccountingImport::HANDED_IN]) : [],
            'to_approve' => $rights['approve'] || $rights['review'] || $rights['record'] ? $this->among($entity, [LegalAccountingImport::REVIEWED]) : [],
        ];

        return response()->json([
            'data' => array_map(static fn (iterable $list): array => collect($list)
                ->filter(static fn (LegalAccountingImport $one): bool => OwnBooksDoor::mayReadRecord($reader, $one))
                ->map(static fn (LegalAccountingImport $one): array => self::shown($one, $records, $reader))->values()->all(), $lists),
            'meta' => [
                'rights' => $rights,
                'waiting' => $rights['view_statements'] || $rights['review'] || $rights['approve'] ? BooksInTurn::waiting($entity) : null,
                'one_person_reviews_and_approves' => BooksInTurn::oneMayDoBoth($entity),
                'currency' => $owner->functional_currency,
                ...EntityEntriesController::accountsFor($reader, $owner),
            ],
        ]);
    }

    public function handIn(Request $request, int $entity, int $import): JsonResponse
    {
        $record = $this->record($request, $entity, $import);
        $actor = $this->actor($request);

        if ($record === null) {
            return $this->notFound();
        }

        OwnBooksDoor::demand($actor, $record->isPreparedBy($actor) ? Permissions::BOOKS_PREPARE : Permissions::BOOKS_RECORD, $entity);

        return $this->answer($request, 'legal.books.handed_in', ...$this->turn->handIn($entity, $import, $actor));
    }

    public function review(Request $request, int $entity, int $import): JsonResponse
    {
        if ($this->record($request, $entity, $import) === null) {
            return $this->notFound();
        }

        OwnBooksDoor::demand($this->actor($request), Permissions::BOOKS_REVIEW, $entity);

        return $this->answer($request, 'legal.books.reviewed', ...$this->turn->review($entity, $import, $this->actor($request)));
    }

    /** By whoever reviews or approves, and by whoever prepared it, who may ask for it back. */
    public function sendBack(Request $request, int $entity, int $import): JsonResponse
    {
        $record = $this->record($request, $entity, $import);
        $actor = $this->actor($request);

        if ($record === null) {
            return $this->notFound();
        }

        if (! $record->isPreparedBy($actor) && ! OwnBooksDoor::may($actor, Permissions::BOOKS_APPROVE, $entity)) {
            OwnBooksDoor::demand($actor, Permissions::BOOKS_REVIEW, $entity);
        }

        return $this->answer($request, 'legal.books.sent_back', ...$this->turn->sendBack($entity, $import, $request->input('reason'), $actor));
    }

    /** It counts from here on. The digest is of what the page showed. */
    public function approve(Request $request, int $entity, int $import): JsonResponse
    {
        $record = $this->record($request, $entity, $import);

        if ($record === null) {
            return $this->notFound();
        }

        OwnBooksDoor::demand($this->actor($request), Permissions::BOOKS_APPROVE, $entity);

        if ($record->state !== LegalAccountingImport::REVIEWED || $record->approval_id === null) {
            return $this->refused(['not_the_next_state:import']);
        }

        [$given, $problems] = $this->gate->approve((int) $record->approval_id, $this->actor($request), $request->string('seen_digest')->value(), $request->string('note')->trim()->value() ?: null);

        // The gate's own answers name no field. They are all about the record.
        return $given === null
            ? $this->refused(array_map(static fn (string $one): string => str_contains($one, ':') ? $one : $one.':import', $problems))
            : $this->answer($request, 'legal.books.accepted', $record->refresh(), []);
    }

    /** Throw away something typed that is still in hand. */
    public function discard(Request $request, int $entity, int $import): JsonResponse
    {
        $record = $this->record($request, $entity, $import);
        $actor = $this->actor($request);

        if ($record === null) {
            return $this->notFound();
        }

        OwnBooksDoor::demand($actor, $record->isPreparedBy($actor) ? Permissions::BOOKS_PREPARE : Permissions::BOOKS_RECORD, $entity);

        [$gone, $problems] = $this->entries->discard($entity, $import);

        if ($gone === null) {
            return $this->refused($problems);
        }

        $this->written($request, $gone, 'legal.books.draft_put_away');

        return response()->json(['data' => null]);
    }

    /** A record of this company that this reader may read. Any other is not there. */
    private function record(Request $request, int $entity, int $import): ?LegalAccountingImport
    {
        $row = $this->reach($entity) === null ? null
            : LegalAccountingImport::query()->with(BookRecordShown::WITH)->where('legal_entity_id', $entity)->whereKey($import)->first();

        return $row !== null && OwnBooksDoor::mayReadRecord($this->actor($request), $row) ? $row : null;
    }

    /**
     * @param  list<string>  $states
     * @return iterable<LegalAccountingImport>
     */
    private function among(int $entity, array $states, ?\Closure $which = null): iterable
    {
        return LegalAccountingImport::query()->with(BookRecordShown::WITH)->where('legal_entity_id', $entity)->whereIn('state', $states)
            ->when($which !== null, static fn (Builder $some) => $some->tap($which))
            ->orderBy('handed_in_at')->orderByDesc('id')->limit(self::MOST)->get();
    }

    /** @param  list<string>  $problems */
    private function answer(Request $request, string $action, ?LegalAccountingImport $record, array $problems): JsonResponse
    {
        if ($record === null) {
            return $this->refused($problems);
        }

        $this->written($request, $record, $action);

        return response()->json(['data' => self::shown($record->load(BookRecordShown::WITH), $this->records($request), $this->actor($request))]);
    }

    /** The trail says what was done with which record, for which days. What is in it stays in the books. */
    private function written(Request $request, LegalAccountingImport $record, string $action): void
    {
        $this->audit->log($action, $record, [], [
            'legal_entity_id' => (int) $record->legal_entity_id, 'kind' => (string) $record->kind, 'state' => (string) $record->state,
            'covers_from' => $record->covers_from?->toDateString(), 'covers_to' => $record->covers_to?->toDateString(),
            'prepared_by' => $record->prepared_by === null ? null : (int) $record->prepared_by,
            'approval_id' => $record->approval_id === null ? null : (int) $record->approval_id,
        ], $this->actor($request));
    }

    /** @return array<string, mixed> */
    private static function shown(LegalAccountingImport $record, EntityRecords $records, User $reader): array
    {
        return match ($record->kind) {
            LegalAccountingImport::TYPED => BookRecordShown::entry($record, $records, $reader),
            LegalAccountingImport::NOTHING_BOOKED => BookRecordShown::word($record, $records, $reader),
            default => [
                ...BookRecordShown::step($record, $reader),
                'file_name' => $record->file_name,
                'from' => $record->covers_from?->toDateString(), 'to' => $record->covers_to?->toDateString(),
                'rows' => ['read' => (int) $record->rows_read, 'new' => (int) $record->rows_new, 'repeated' => (int) $record->rows_repeated, 'refused' => (int) $record->rows_refused],
                'document' => $records->paper($record->evidenceDocument),
            ],
        };
    }
}
