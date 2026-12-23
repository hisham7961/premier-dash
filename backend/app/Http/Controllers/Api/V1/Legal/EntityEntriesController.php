<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Books\TypedEntries;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\WindowOfBooks;
use App\Http\Support\EntityRecords;
use App\Http\Support\OwnBooksDoor;
use App\Http\Support\Words;
use App\Models\LegalAccountingEntry;
use App\Models\LegalAccountingImport;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The books of a company that is not on Odoo, month by month, and the entries a person types into them.
 *
 * What a file brought in is read with the file. An entry typed here is written once: a mistake is
 * reversed by a second one.
 */
final class EntityEntriesController extends EntityRecordController
{
    protected const CATALOGUE = 'legal_books';

    /** How many lines of the files a month shows. The count says how many there are. */
    /** How far back a month before the books on Odoo is offered. No limit in law looks back as far. */
    private const YEARS_BEFORE = 10;

    private const LINES_SHOWN = 200;

    private const WITH = ['entries', 'acceptedBy', 'closedBy', 'evidenceDocument.'.LegalDocument::FILED_UNDER, 'reverses', 'reversal'];

    public function __construct(AuditLogger $audit, private readonly TypedEntries $entries)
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

        $today = (new EntityClock)->date($owner);
        $years = OwnBooks::years($owner, $today);
        $asked = $request->integer('year');
        $year = in_array($asked, $years, true) ? $asked : $years[0];
        $noExpenses = OwnBooksDoor::whyNotTheExpenses($this->actor($request));
        $noEntries = OwnBooksDoor::whyNotTheEntries($this->actor($request));
        // Only whoever may read entries types one, and the accounts are there to be chosen from.
        [$accounts, $inAll] = $noEntries === null ? OwnBooks::accounts($owner) : [[], 0];

        return response()->json([
            'data' => array_map(static fn (array $month): array => [
                ...$month, 'state_name' => Words::name('legal_books.months.'.$month['state']),
                'expenses' => $month['expenses'] === null ? null : $noExpenses ?? $month['expenses'],
            ], OwnBooks::year($owner, $year, $today)),
            'meta' => [
                'year' => $year,
                'years' => $years,
                'currency' => OwnBooks::currencyOf($owner),
                'books' => OwnBooks::standing($owner),
                'why_no_expenses' => $noExpenses,
                'why_no_entries' => $noEntries,
                'has_entries' => OwnBooks::firstDay($owner) !== null,
                'quiet' => $this->quietMonths($request, $entity),
                'before_books' => self::monthsBeforeOdoo($owner, $today),
                'accounts' => array_map(static fn (array $account): array => [
                    ...$account, 'type_name' => Words::name('legal_books.types.'.$account['type']),
                ], $accounts),
                'accounts_in_all' => $inAll,
                'account_types' => array_map(static fn (string $type): array => ['key' => $type, ...Words::name('legal_books.types.'.$type)], LegalAccountingEntry::TYPES),
            ],
        ]);
    }

    /** What was booked in one month: each entry somebody typed, and the lines that came in files. */
    public function index(Request $request, int $entity): JsonResponse
    {
        if ($this->reach($entity) === null) {
            return $this->notFound();
        }

        $month = $request->string('month')->trim()->value();

        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month) !== 1) {
            return $this->refused([$month === '' ? 'missing:month' : 'not_a_month:month']);
        }

        $why = OwnBooksDoor::whyNotTheEntries($this->actor($request));

        if ($why !== null) {
            return response()->json(['data' => ['month' => $month, 'entries' => [], 'lines' => [], 'lines_in_all' => 0, 'why_not' => $why]]);
        }

        $from = CarbonImmutable::parse($month.'-01');
        $span = [$from->toDateString(), $from->endOfMonth()->toDateString()];
        $records = $this->records($request);

        $typed = LegalAccountingImport::query()->with(self::WITH)->counts()
            ->where('legal_entity_id', $entity)->where('kind', LegalAccountingImport::TYPED)
            ->whereBetween('covers_from', $span)->orderByDesc('covers_from')->orderByDesc('id')->get();
        $lines = LegalAccountingEntry::query()->accepted()->with('import:id,legal_entity_id,file_name')
            ->where('legal_entity_id', $entity)->whereBetween('entry_date', $span)
            ->whereHas('import', static fn (Builder $import): Builder => $import->where('kind', LegalAccountingImport::FILE));

        return response()->json([
            'data' => [
                'month' => $month,
                'entries' => $typed->map(fn (LegalAccountingImport $entry): array => $this->present($entry, $records))->all(),
                'lines' => (clone $lines)->orderByDesc('entry_date')->orderBy('id')->limit(self::LINES_SHOWN)->get()
                    ->map(static fn (LegalAccountingEntry $line): array => [
                        'id' => (int) $line->id, 'date' => $line->entry_date->toDateString(), 'reference' => $line->reference,
                        'account_code' => $line->account_code, 'account_name' => $line->account_name,
                        'account_type' => ['key' => $line->account_type, ...Words::name('legal_books.types.'.$line->account_type)],
                        'description' => $line->description, 'debit' => $line->debit, 'credit' => $line->credit, 'currency' => $line->currency,
                        'file' => ['id' => (int) $line->legal_accounting_import_id, 'name' => $line->import?->file_name],
                    ])->all(),
                'lines_in_all' => $lines->count(),
                'why_not' => null,
            ],
        ]);
    }

    /** Book one entry. It counts from now on. */
    public function store(Request $request, int $entity): JsonResponse
    {
        if ($this->reach($entity) === null) {
            return $this->notFound();
        }

        OwnBooksDoor::demandEntriesOf($this->actor($request));

        [$entry, $problems] = $this->entries->book($entity, $request->all(), $this->actor($request));

        return $entry === null ? $this->refused($problems) : $this->answer($request, $entry, 'legal.books.entry_typed');
    }

    /** Undo one entry with a second that names it. Both stay. */
    public function reverse(Request $request, int $entity, int $import): JsonResponse
    {
        if ($this->reach($entity) === null) {
            return $this->notFound();
        }

        OwnBooksDoor::demandEntriesOf($this->actor($request));

        [$entry, $problems] = $this->entries->reverse($entity, $import, $request->all(), $this->actor($request));

        return $entry === null ? $this->refused($problems) : $this->answer($request, $entry, 'legal.books.entry_reversed');
    }

    /** Record that nothing was booked in some months. */
    public function quiet(Request $request, int $entity): JsonResponse
    {
        [$word, $problems] = $this->entries->quiet($entity, $request->all(), $this->actor($request));

        if ($word === null) {
            return $this->refused($problems);
        }

        $this->written($request, $word, 'legal.books.nothing_booked');

        return response()->json(['data' => self::said($word->load(self::WITH), $this->records($request))], 201);
    }

    private function answer(Request $request, LegalAccountingImport $entry, string $action): JsonResponse
    {
        $this->written($request, $entry, $action);

        return response()->json(['data' => $this->present($entry->load(self::WITH), $this->records($request))], 201);
    }

    /** What was booked stays in the books. The trail says that it was, for which days, and on what. */
    private function written(Request $request, LegalAccountingImport $written, string $action): void
    {
        $this->audit->log($action, $written, [], [
            'legal_entity_id' => (int) $written->legal_entity_id,
            'covers_from' => $written->covers_from?->toDateString(), 'covers_to' => $written->covers_to?->toDateString(),
            'reverses_id' => $written->reverses_id === null ? null : (int) $written->reverses_id,
            'evidence_document_id' => $written->evidence_document_id === null ? null : (int) $written->evidence_document_id,
        ], $this->actor($request));
    }

    /** @return array<string, mixed> */
    private function present(LegalAccountingImport $entry, EntityRecords $records): array
    {
        $account = static fn (?LegalAccountingEntry $one): ?array => $one === null ? null : [
            'code' => $one->account_code, 'name' => $one->account_name, 'type' => ['key' => $one->account_type, ...Words::name('legal_books.types.'.$one->account_type)],
        ];
        $debit = $entry->lineOn('debit');

        return [
            'id' => (int) $entry->id,
            'date' => $debit?->entry_date->toDateString(),
            'amount' => $debit?->debit,
            'currency' => $debit?->currency,
            'debit' => $account($debit),
            'credit' => $account($entry->lineOn('credit')),
            'description' => $debit?->description,
            'reference' => $debit?->reference,
            'source_note' => $entry->source_note,
            'document' => $records->paper($entry->evidenceDocument),
            'booked_by' => $entry->acceptedBy?->name,
            'booked_at' => $entry->accepted_at?->toIso8601String(),
            'reverses' => self::other($entry->reverses),
            'reversal_reason' => $entry->reversal_reason,
            'reversed_by' => self::other($entry->reversal),
            'may_be_reversed' => $entry->reverses_id === null && $entry->reversal === null,
        ];
    }

    /** @return array{id: int, date: ?string}|null */
    private static function other(?LegalAccountingImport $entry): ?array
    {
        return $entry === null ? null : ['id' => (int) $entry->id, 'date' => $entry->covers_from?->toDateString()];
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

        return LegalAccountingImport::query()->with(['acceptedBy', 'evidenceDocument.'.LegalDocument::FILED_UNDER])->counts()
            ->where('legal_entity_id', $entity)->where('kind', LegalAccountingImport::NOTHING_BOOKED)
            ->orderByDesc('covers_from')->limit(100)->get()
            ->map(static fn (LegalAccountingImport $word): array => self::said($word, $records))->all();
    }

    /** @return array<string, mixed> */
    private static function said(LegalAccountingImport $word, EntityRecords $records): array
    {
        return [
            'id' => (int) $word->id,
            'from' => $word->covers_from?->toDateString(),
            'to' => $word->covers_to?->toDateString(),
            'source_note' => $word->source_note,
            'document' => $records->paper($word->evidenceDocument),
            'said_by' => $word->acceptedBy?->name,
            'said_at' => $word->accepted_at?->toIso8601String(),
        ];
    }
}
