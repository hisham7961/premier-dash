<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Books\AccountsClosed;
use App\Domain\Legal\Books\BooksInTurn;
use App\Domain\Legal\Books\TypedEntries;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\WindowOfBooks;
use App\Http\Support\BookRecordShown;
use App\Http\Support\OwnBooksDoor;
use App\Http\Support\Words;
use App\Models\LegalAccountingEntry;
use App\Models\LegalAccountingImport;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The books of a company that is not on Odoo, month by month, and the entries a person types into them.
 *
 * What a file brought in is read with the file. An entry typed here is a draft until it is handed in, and
 * from then on a mistake is reversed by a second one.
 */
final class EntityEntriesController extends EntityRecordController
{
    protected const CATALOGUE = 'legal_books';

    /** How far back a month before the books on Odoo is offered. No limit in law looks back as far. */
    private const YEARS_BEFORE = 10;

    /** How many lines of the files a month shows. The count says how many there are. */
    private const LINES_SHOWN = 200;

    public function __construct(AuditLogger $audit, private readonly TypedEntries $entries, private readonly BooksInTurn $turn)
    {
        parent::__construct($audit);
    }

    /** One year: which months are kept, what each came to, and which nobody has said anything about. */
    public function months(Request $request, int $entity): JsonResponse
    {
        $owner = $this->reach($entity);

        if ($owner === null) {
            return $this->notFound();
        }

        $reader = $this->actor($request);
        OwnBooksDoor::demandAny($reader, $entity);

        $today = (new EntityClock)->date($owner);
        $years = OwnBooks::years($owner, $today);
        $asked = $request->integer('year');
        $year = in_array($asked, $years, true) ? $asked : $years[0];
        [$first, $last] = [$year.'-01-01', $year.'-12-31'];
        $noIncome = OwnBooksDoor::whyNotTheIncome($reader, $owner, $first, $last);
        $noExpenses = OwnBooksDoor::whyNotTheExpenses($reader, $owner, $first, $last);
        $noEntries = OwnBooksDoor::whyNotTheEntries($reader, $owner);
        // Whoever only writes in these books is told nothing of what stands in them, not even which months do.
        $noMonths = OwnBooksDoor::whyNotTheIncome($reader, $owner, $last, $first);
        $rights = OwnBooksDoor::rights($reader, $entity);

        return response()->json([
            'data' => $noMonths !== null ? [] : array_map(static fn (array $month): array => [
                ...$month, 'state_name' => Words::name('legal_books.months.'.$month['state']),
                'income' => $month['income'] === null ? null : $noIncome ?? $month['income'],
                'expenses' => $month['expenses'] === null ? null : $noExpenses ?? $month['expenses'],
            ], OwnBooks::year($owner, $year, $today)),
            'meta' => [
                'year' => $year,
                'years' => $noMonths === null ? $years : [(int) $today->year],
                'currency' => OwnBooks::currencyOf($owner),
                'books' => OwnBooks::standing($owner, $noMonths === null),
                'why_no_months' => $noMonths,
                'why_no_expenses' => $noExpenses,
                'why_no_entries' => $noEntries,
                'has_entries' => $noMonths === null && OwnBooks::firstDay($owner) !== null,
                'quiet' => $noMonths === null ? $this->quietMonths($request, $entity) : [],
                'before_books' => self::monthsBeforeOdoo($owner, $today),
                'waiting' => $noMonths === null || $rights['review'] || $rights['approve'] ? BooksInTurn::waiting($entity) : null,
                'rights' => $rights,
                ...self::accountsFor($reader, $owner),
            ],
        ]);
    }

    /**
     * The accounts the next entry can name again: by code, name and kind, and never with what they hold.
     *
     * @return array{accounts: list<array<string, mixed>>, accounts_in_all: int, account_types: list<array<string, mixed>>}
     */
    public static function accountsFor(User $reader, LegalEntity $owner): array
    {
        $entity = (int) $owner->id;
        $writes = array_filter([Permissions::BOOKS_PREPARE, Permissions::BOOKS_RECORD, Permissions::BOOKS_VIEW_STATEMENTS], static fn (string $one): bool => OwnBooksDoor::may($reader, $one, $entity)) !== [];
        [$accounts, $inAll] = $writes ? OwnBooks::accounts($owner) : [[], 0];
        $closed = OwnBooksDoor::seesTheClosed($reader, $entity) ? [] : AccountsClosed::of($entity);
        $open = array_values(array_filter($accounts, static fn (array $one): bool => ! in_array(AccountsClosed::nameOf($one['code'], $one['name']), $closed, true)));

        return [
            'accounts' => array_map(static fn (array $account): array => [
                ...$account, 'type_name' => Words::name('legal_books.types.'.$account['type']),
            ], $open),
            'accounts_in_all' => $inAll - (count($accounts) - count($open)),
            'account_types' => array_map(static fn (string $type): array => ['key' => $type, ...Words::name('legal_books.types.'.$type)], LegalAccountingEntry::TYPES),
        ];
    }

    /** What was booked in one month: each entry somebody typed, and the lines that came in files. */
    public function index(Request $request, int $entity): JsonResponse
    {
        $owner = $this->reach($entity);

        if ($owner === null) {
            return $this->notFound();
        }

        OwnBooksDoor::demandAny($this->actor($request), $entity);

        $month = $request->string('month')->trim()->value();

        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month) !== 1) {
            return $this->refused([$month === '' ? 'missing:month' : 'not_a_month:month']);
        }

        $why = OwnBooksDoor::whyNotTheEntries($this->actor($request), $owner);

        if ($why !== null) {
            return response()->json(['data' => ['month' => $month, 'entries' => [], 'lines' => [], 'lines_in_all' => 0, 'closed' => false, 'why_not' => $why]]);
        }

        $from = CarbonImmutable::parse($month.'-01');
        $span = [$from->toDateString(), $from->endOfMonth()->toDateString()];
        $records = $this->records($request);

        $reader = $this->actor($request);
        // One side of an entry tells the other, so an entry on an account that is closed is closed with it.
        $closed = OwnBooksDoor::seesTheClosed($reader, $entity) ? [] : AccountsClosed::of($entity);
        $open = static fn (Builder $all): Builder => $closed === [] ? $all : $all->whereNotIn('id', AccountsClosed::only(LegalAccountingEntry::query()->where('legal_entity_id', $entity), $closed)->select('legal_accounting_import_id'));

        $typed = LegalAccountingImport::query()->with(BookRecordShown::WITH)->counts()->tap($open)
            ->where('legal_entity_id', $entity)->where('kind', LegalAccountingImport::TYPED)
            ->whereBetween('covers_from', $span)->orderByDesc('covers_from')->orderByDesc('id')->get();
        $lines = LegalAccountingEntry::query()->accepted()->with('import:id,legal_entity_id,file_name')
            ->where('legal_entity_id', $entity)->whereBetween('entry_date', $span)
            ->whereHas('import', static fn (Builder $import): Builder => $import->where('kind', LegalAccountingImport::FILE))
            ->when($closed !== [], static fn (Builder $all): Builder => $all->whereNotIn('id', AccountsClosed::only(LegalAccountingEntry::query()->where('legal_entity_id', $entity), $closed)->select('id')));

        return response()->json([
            'data' => [
                'month' => $month,
                'entries' => $typed->map(fn (LegalAccountingImport $entry): array => BookRecordShown::entry($entry, $records, $reader))->all(),
                'lines' => (clone $lines)->orderByDesc('entry_date')->orderBy('id')->limit(self::LINES_SHOWN)->get()
                    ->map(static fn (LegalAccountingEntry $line): array => [
                        'id' => (int) $line->id, 'date' => $line->entry_date->toDateString(), 'reference' => $line->reference,
                        'account_code' => $line->account_code, 'account_name' => $line->account_name,
                        'account_type' => ['key' => $line->account_type, ...Words::name('legal_books.types.'.$line->account_type)],
                        'description' => $line->description, 'debit' => $line->debit, 'credit' => $line->credit, 'currency' => $line->currency,
                        'file' => ['id' => (int) $line->legal_accounting_import_id, 'name' => $line->import?->file_name],
                    ])->all(),
                'lines_in_all' => $lines->count(),
                'closed' => $closed !== [] && AccountsClosed::areUsed($owner, ...$span),
                'why_not' => null,
            ],
        ]);
    }

    /** Write one entry. It counts once two others have reviewed and approved it. */
    public function store(Request $request, int $entity): JsonResponse
    {
        $owner = $this->reach($entity);

        if ($owner === null) {
            return $this->notFound();
        }

        $actor = $this->actor($request);
        OwnBooksDoor::demand($actor, Permissions::BOOKS_PREPARE, $entity);

        [$entry, $problems] = $this->entries->book($entity, $request->all(), $actor, OwnBooksDoor::whyNotTheEntries($actor, $owner) === null);

        return $this->handedIn($request, $entry, $problems, 'legal.books.entry_typed');
    }

    /** Put right an entry that is not handed in, or was sent back. */
    public function update(Request $request, int $entity, int $import): JsonResponse
    {
        $owner = $this->reach($entity);
        $draft = $owner === null ? null : LegalAccountingImport::query()->where('legal_entity_id', $entity)->where('kind', LegalAccountingImport::TYPED)->find($import);
        $actor = $this->actor($request);

        // Somebody else's record is not said to be there to whoever may not read it.
        if ($draft === null || ! OwnBooksDoor::mayReadRecord($actor, $draft)) {
            return $this->notFound();
        }

        OwnBooksDoor::demand($actor, $draft->isPreparedBy($actor) ? Permissions::BOOKS_PREPARE : Permissions::BOOKS_RECORD, $entity);

        [$entry, $problems] = $this->entries->change($entity, $import, $request->all(), $actor, OwnBooksDoor::whyNotTheEntries($actor, $owner) === null);

        return $this->handedIn($request, $entry, $problems, 'legal.books.entry_changed', 200);
    }

    /** Ask for one entry to be undone by a second that names it. Both stay. */
    public function reverse(Request $request, int $entity, int $import): JsonResponse
    {
        $first = $this->reach($entity) === null ? null : LegalAccountingImport::query()->where('legal_entity_id', $entity)->find($import);
        $actor = $this->actor($request);

        if ($first === null || ! OwnBooksDoor::mayReadRecord($actor, $first)) {
            return $this->notFound();
        }

        OwnBooksDoor::demand($actor, Permissions::BOOKS_RECORD, $entity);

        [$entry, $problems] = $this->entries->reverse($entity, $import, $request->all(), $actor);

        return $this->handedIn($request, $entry, $problems, 'legal.books.entry_reversed', always: true);
    }

    /** Record that nothing was booked in some months. It is asked for like an entry, and counts like one. */
    public function quiet(Request $request, int $entity): JsonResponse
    {
        if ($this->reach($entity) === null) {
            return $this->notFound();
        }

        OwnBooksDoor::demand($this->actor($request), Permissions::BOOKS_PREPARE, $entity);

        [$word, $problems] = $this->entries->quiet($entity, $request->all(), $this->actor($request));

        return $this->handedIn($request, $word, $problems, 'legal.books.nothing_booked', always: true);
    }

    /**
     * What was written, and handed in with it where that was asked for.
     *
     * @param  list<string>  $problems
     * @param  bool  $always  for something that has no draft to go on with
     */
    private function handedIn(Request $request, ?LegalAccountingImport $entry, array $problems, string $action, int $status = 201, bool $always = false): JsonResponse
    {
        if ($entry === null) {
            return $this->refused($problems);
        }

        $actor = $this->actor($request);

        if ($always || $request->boolean('hand_in')) {
            [$given, $problems] = $this->turn->handIn((int) $entry->legal_entity_id, (int) $entry->id, $actor);

            if ($given === null) {
                // Nothing is left behind that the page would not show.
                if ($status === 201) {
                    $this->entries->discard((int) $entry->legal_entity_id, (int) $entry->id);
                }

                return $this->refused($problems);
            }

            $entry = $given;
        }

        $this->written($request, $entry, $action);
        $entry->load(BookRecordShown::WITH);

        return response()->json(['data' => $entry->kind === LegalAccountingImport::NOTHING_BOOKED
            ? BookRecordShown::word($entry, $this->records($request), $actor)
            : BookRecordShown::entry($entry, $this->records($request), $actor)], $status);
    }

    /** What was booked stays in the books. The trail says that it was, for which days, and on what. */
    private function written(Request $request, LegalAccountingImport $written, string $action): void
    {
        $this->audit->log($action, $written, [], [
            'legal_entity_id' => (int) $written->legal_entity_id, 'state' => (string) $written->state,
            'covers_from' => $written->covers_from?->toDateString(), 'covers_to' => $written->covers_to?->toDateString(),
            'reverses_id' => $written->reverses_id === null ? null : (int) $written->reverses_id,
            'evidence_document_id' => $written->evidence_document_id === null ? null : (int) $written->evidence_document_id,
        ], $this->actor($request));
    }

    /**
     * The months somebody can speak for where the books are on Odoo: those before the first document there,
     * and the one it is in. Null for a company that keeps no
     * books there, and for whoever may not open every one of them.
     *
     * @return list<string>|null the latest first
     */
    private static function monthsBeforeOdoo(LegalEntity $entity, CarbonImmutable $today): ?array
    {
        $companies = EntityBooks::verifiedCompanies($entity);

        // When the books begin is told to whoever may open all of them.
        if ($companies === [] || EntityBooks::whyNotReadable($companies) !== null) {
            return null;
        }

        $begins = WindowOfBooks::of($entity)->beginOn();
        $last = min($begins === null ? $today->startOfMonth()->subMonth() : CarbonImmutable::parse($begins)->startOfMonth(), $today->startOfMonth()->subMonth());
        $first = $entity->formation_date === null ? $last->subYears(self::YEARS_BEFORE) : max(CarbonImmutable::parse($entity->formation_date)->startOfMonth(), $last->subYears(self::YEARS_BEFORE));
        $months = [];

        for ($month = $last; $month->greaterThanOrEqualTo($first); $month = $month->subMonth()) {
            $months[] = $month->format('Y-m');
        }

        return $months;
    }

    /**
     * Everything somebody said of quiet months that still stands, whichever year is looked at.
     *
     * @return list<array<string, mixed>>
     */
    private function quietMonths(Request $request, int $entity): array
    {
        $records = $this->records($request);

        return LegalAccountingImport::query()->with(BookRecordShown::WITH)->counts()
            ->where('legal_entity_id', $entity)->where('kind', LegalAccountingImport::NOTHING_BOOKED)
            ->orderByDesc('covers_from')->limit(100)->get()
            ->map(fn (LegalAccountingImport $word): array => BookRecordShown::word($word, $records, $this->actor($request)))->all();
    }
}
