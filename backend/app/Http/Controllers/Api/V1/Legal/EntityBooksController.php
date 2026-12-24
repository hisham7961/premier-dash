<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Attachments\AcceptedTypes;
use App\Domain\Legal\Books\EntriesFile;
use App\Domain\Legal\Books\EntriesImport;
use App\Domain\Legal\Books\TypedEntries;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Http\Support\BookRecordShown;
use App\Http\Support\EntityRecords;
use App\Http\Support\OwnBooksDoor;
use App\Http\Support\Words;
use App\Models\LegalAccountingEntry;
use App\Models\LegalAccountingImport;
use App\Models\LegalEntityFact;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The books of a company that keeps them somewhere else, brought in as files. */
final class EntityBooksController extends EntityRecordController
{
    protected const CATALOGUE = 'legal_books';

    /** How many lines a page shows before somebody accepts the file. */
    private const LINES_SHOWN = 25;

    private const LARGEST_KILOBYTES = 10240;

    public function __construct(AuditLogger $audit, private readonly EntriesImport $imports)
    {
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
        $records = $this->records($request);

        // Whoever only writes sees the files they brought, and those that wait for them.
        $rows = LegalAccountingImport::query()->with([...BookRecordShown::WITH, 'readBy'])
            ->where('legal_entity_id', $entity)->where('kind', LegalAccountingImport::FILE)->orderByDesc('id')->limit(100)->get()
            ->filter(static fn (LegalAccountingImport $row): bool => self::isListedFor($reader, $row));
        $needed = EntriesFile::needed();

        return response()->json([
            'data' => $rows->map(fn (LegalAccountingImport $row): array => $this->present($row, $records, $reader))->values()->all(),
            'meta' => [
                'source' => self::source(EntriesImport::sourceOf($entity), $records),
                'columns' => array_map(static fn (string $column): array => [
                    'key' => $column, ...Words::name('legal_books.columns.'.$column), 'needed' => in_array($column, $needed, true),
                ], EntriesFile::columns()),
                'account_types' => array_map(static fn (string $type): array => ['key' => $type, ...Words::name('legal_books.types.'.$type)], LegalAccountingEntry::TYPES),
                'note' => Words::text('legal_books.what_this_is'),
                'why_no_entries' => OwnBooksDoor::whyNotTheEntries($reader, $owner),
                'rights' => OwnBooksDoor::rights($reader, $entity),
            ],
        ]);
    }

    public function show(Request $request, int $entity, int $import): JsonResponse
    {
        $row = $this->reach($entity) === null ? null
            : LegalAccountingImport::query()->with(BookRecordShown::WITH)->where('legal_entity_id', $entity)->whereKey($import)->first();

        return $row === null || ! self::isListedFor($this->actor($request), $row) ? $this->notFound() : response()->json(['data' => $this->inFull($row, $this->records($request), $this->actor($request))]);
    }

    /** Read a file and show what is in it. Nothing counts until it is accepted. */
    public function store(Request $request, int $entity): JsonResponse
    {
        if ($this->reach($entity) === null) {
            return $this->notFound();
        }

        OwnBooksDoor::demand($this->actor($request), Permissions::BOOKS_PREPARE, $entity);

        $file = $request->file('file');
        $problem = match (true) {
            ! is_object($file) || ! $file->isValid() => 'missing:file',
            ! in_array(strtolower($file->getClientOriginalExtension()), EntriesFile::FORMATS, true),
            ! AcceptedTypes::holdsATable($file->getClientOriginalName(), $file->getMimeType()) => 'not_a_table:file',
            $file->getSize() > self::LARGEST_KILOBYTES * 1024 => 'too_large:file',
            default => null,
        };

        if ($problem !== null) {
            return $this->refused([$problem]);
        }

        [$import, $problems] = $this->imports->read($entity, $file->getRealPath(), $file->getClientOriginalName(), $request->all(), $this->actor($request));

        return $import === null ? $this->refused($problems) : $this->answer($request, $import, 'legal.books.read', 201);
    }

    /** Put away a file that never counted. */
    public function close(Request $request, int $entity, int $import): JsonResponse
    {
        $file = $this->file($request, $entity, $import);

        if ($file === null) {
            return $this->notFound();
        }

        $actor = $this->actor($request);
        OwnBooksDoor::demand($actor, $file->isPreparedBy($actor) ? Permissions::BOOKS_PREPARE : Permissions::BOOKS_RECORD, $entity);

        if ($file->state === LegalAccountingImport::ACCEPTED) {
            return $this->refused(['not_the_next_state:import']);
        }

        return $this->ended($request, $entity, $import);
    }

    /** Take back a file that counts, or somebody's word on quiet months, with the reason. */
    public function withdraw(Request $request, int $entity, int $import): JsonResponse
    {
        $record = $this->reach($entity) === null ? null : LegalAccountingImport::query()->where('legal_entity_id', $entity)->find($import);

        if ($record === null) {
            return $this->notFound();
        }

        $actor = $this->actor($request);
        OwnBooksDoor::demand($actor, Permissions::BOOKS_APPROVE, $entity);

        $problem = match (true) {
            $record->state !== LegalAccountingImport::ACCEPTED => 'not_the_next_state:import',
            $record->isPreparedBy($actor) && ! $record->before_the_rule => 'you_prepared_it:import',
            default => null,
        };

        return $problem === null ? $this->ended($request, $entity, $import) : $this->refused([$problem]);
    }

    private function ended(Request $request, int $entity, int $import): JsonResponse
    {
        [$closed, $problems] = $this->imports->close($entity, $import, $request->input('reason'), $this->actor($request));

        return $closed === null ? $this->refused($problems) : $this->answer(
            $request, $closed,
            $closed->kind === LegalAccountingImport::NOTHING_BOOKED ? 'legal.books.nothing_booked_withdrawn' : 'legal.books.'.$closed->state,
        );
    }

    private function file(Request $request, int $entity, int $import): ?LegalAccountingImport
    {
        $row = $this->reach($entity) === null ? null : LegalAccountingImport::query()->where('legal_entity_id', $entity)->find($import);

        return $row !== null && self::isListedFor($this->actor($request), $row) ? $row : null;
    }

    /** That a file is there is told to whoever may read money at all, and to whoever it is or waits for. */
    private static function isListedFor(User $reader, LegalAccountingImport $row): bool
    {
        return $reader->hasPermission(Permissions::FINANCE_VIEW) || OwnBooksDoor::mayReadRecord($reader, $row);
    }

    private function answer(Request $request, LegalAccountingImport $import, string $action, int $status = 200): JsonResponse
    {
        // Counts and the file's digest. What is in the books stays in the books.
        $this->audit->log($action, $import, [], [
            'legal_entity_id' => (int) $import->legal_entity_id, 'file_sha256' => $import->file_sha256,
            'rows_new' => (int) $import->rows_new, 'rows_repeated' => (int) $import->rows_repeated, 'rows_refused' => (int) $import->rows_refused,
        ], $this->actor($request));

        return response()->json(['data' => $this->inFull($import->load(BookRecordShown::WITH), $this->records($request), $this->actor($request))], $status);
    }

    /** @return array<string, mixed> */
    private function inFull(LegalAccountingImport $import, EntityRecords $records, User $reader): array
    {
        $why = OwnBooksDoor::mayReadRecord($reader, $import) ? null
            : OwnBooksDoor::whyNotTheEntries($reader, $import->legalEntity) ?? OwnBooksDoor::whyNotTheClosed($reader, $import->legalEntity) ?? TaxDisclosure::withheld(Permissions::BOOKS_REVIEW, $reader);

        return [
            ...$this->present($import, $records, $reader),
            'problems' => array_map(static function (array $found): array {
                [$code, $column] = [...explode(':', (string) $found['problem'], 2), ''];

                return [
                    'line' => $found['line'],
                    'column' => in_array($column, EntriesFile::columns(), true) ? ['key' => $column, ...Words::name('legal_books.columns.'.$column)] : null,
                    ...Words::text('legal_books.problems.'.$code),
                ];
            }, $import->problems ?? []),
            'why_not' => $why,
            'totals' => $why !== null ? [] : OwnBooks::inFile((int) $import->id),
            'lines' => $why !== null ? [] : LegalAccountingEntry::query()->where('legal_accounting_import_id', $import->id)->orderBy('line')->limit(self::LINES_SHOWN)->get()
                ->map(static fn (LegalAccountingEntry $line): array => [
                    'line' => (int) $line->line, 'date' => $line->entry_date->toDateString(), 'reference' => $line->reference,
                    'account_code' => $line->account_code, 'account_name' => $line->account_name,
                    'account_type' => ['key' => $line->account_type, ...Words::name('legal_books.types.'.$line->account_type)],
                    'description' => $line->description, 'debit' => $line->debit, 'credit' => $line->credit, 'currency' => $line->currency,
                ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function present(LegalAccountingImport $import, EntityRecords $records, User $reader): array
    {
        $step = BookRecordShown::step($import, $reader);
        $asks = $step['may']['hand_in'] || $step['may']['review'] || $step['may']['approve'];

        return [
            ...$step,
            'file_name' => $import->file_name,
            'file_sha256' => $import->file_sha256,
            'currency' => $import->currency,
            'covers_from' => $import->covers_from?->toDateString(),
            'covers_to' => $import->covers_to?->toDateString(),
            // What somebody typed for the days this file covers may be in the file as well. How much that is, is
            // told to whoever reads these books or answers for the file.
            'typed_entries' => $asks && ($step['may']['review'] || $step['may']['approve'] || OwnBooksDoor::may($reader, Permissions::BOOKS_VIEW_STATEMENTS, (int) $import->legal_entity_id)) ? TypedEntries::within((int) $import->legal_entity_id, $import->covers_from, $import->covers_to) : 0,
            'rows' => ['read' => (int) $import->rows_read, 'new' => (int) $import->rows_new, 'repeated' => (int) $import->rows_repeated, 'refused' => (int) $import->rows_refused],
            'source_note' => $import->source_note,
            'document' => $records->paper($import->evidenceDocument),
            'read_by' => $import->readBy?->name,
            'read_at' => $import->created_at?->toIso8601String(),
            'accepted_by' => $import->acceptedBy?->name,
            'accepted_at' => $import->accepted_at?->toIso8601String(),
            'closed_by' => $import->closedBy?->name,
            'closed_at' => $import->closed_at?->toIso8601String(),
            'closing_reason' => $import->closing_reason,
        ];
    }

    /**
     * Where the books are kept. With whom is as protected here as it is on the page of the company.
     *
     * @return array<string, mixed>|null
     */
    private static function source(?LegalEntityFact $fact, EntityRecords $records): ?array
    {
        if ($fact === null) {
            return null;
        }

        $masked = $fact->isSensitive() && ! $records->mayReadParties();
        $told = $masked ? [] : (array) $fact->value;
        $kind = is_string($told['kind'] ?? null) ? $told['kind'] : null;

        return [
            'fact_id' => (int) $fact->id,
            'label' => $told['label'] ?? null,
            'kind' => $kind === null ? null : ['key' => $kind, ...Words::name('legal_entities.choices.'.$kind)],
            'masked' => $masked,
            'since' => $fact->effective_from?->toDateString(),
        ];
    }
}
