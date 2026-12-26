<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Ai\Attachments\AcceptedTypes;
use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\FactField;
use App\Domain\Legal\Intake\RecordsFile;
use App\Domain\Legal\Intake\RecordsImport;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\DutiesByHand;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Support\PeriodName;
use App\Domain\Support\Tables\TableFile;
use App\Http\Support\EntityRecords;
use App\Http\Support\Words;
use App\Jobs\RenewLicences;
use App\Models\AiAttachment;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use RuntimeException;
use Throwable;

/**
 * Facts, duties and evidence of a company brought in from a file it saved.
 *
 * The file is looked at first: every row, everything wrong with each, and nothing written. Taking it
 * in asks for the same file again and for its digest, so what is kept is what was looked at.
 *
 * Where a heading is not one known here, whoever sends the file may say what its column is. The file
 * itself is filed as it came, so what was said of it stands in the audit trail.
 */
final class EntityIntakeController extends EntityRecordController
{
    protected const CATALOGUE = 'legal_intake';

    private const LARGEST_KILOBYTES = 5120;

    /** How many of a company's duties are offered by name to whoever fills the file in. */
    private const DUTIES_NAMED = 200;

    private ?AiAttachment $stored = null;

    public function __construct(
        AuditLogger $audit,
        private readonly RecordsImport $imports,
        private readonly Attachments $attachments,
        private readonly DocumentRegister $documents,
    ) {
        parent::__construct($audit);
    }

    /** What a file of facts has to say: its columns, and what each kind of fact records. */
    public function facts(int $entity): JsonResponse
    {
        return $this->reach($entity) === null ? $this->notFound() : response()->json(['data' => [
            ...self::needed(RecordsFile::FACTS),
            'kinds' => array_map(static function (string $key): array {
                [$sensitive, $required, $optional] = LegalFactKey::catalogue()[$key];
                $named = static fn (array $fields): array => array_map(static fn (string $field): array => [
                    'key' => $field, ...self::nameOfField($key, $field),
                    'choices' => array_map(static fn (string $choice): array => Words::name('legal_entities.choices.'.$choice), FactField::choicesFor($key, $field)),
                ], $fields);

                return [
                    'key' => $key, ...Words::name('legal_entities.asked.'.$key), 'sensitive' => $sensitive,
                    'needs' => $named($required), 'may_have' => $named($optional),
                ];
            }, LegalFactKey::all()),
        ]]);
    }

    /** What a file of evidence has to say, and what the company's duties are called. */
    public function evidence(int $entity): JsonResponse
    {
        if ($this->reach($entity) === null) {
            return $this->notFound();
        }

        $duties = LegalObligation::query()->with('rule')->where('legal_entity_id', $entity)->where('applicability', '<>', 'no');

        return response()->json(['data' => [
            ...self::needed(RecordsFile::EVIDENCE),
            'proofs' => array_map(static fn (string $kind): array => ['key' => $kind, ...Words::name('legal_intake.proofs.'.$kind)], RecordsFile::PROOFS),
            'shows' => array_map(static fn (string $what): array => ['key' => $what, ...Words::name('legal_intake.shows.'.$what)], LegalObligationEvidence::SHOWS),
            'duties_in_all' => (clone $duties)->count(),
            'duties' => $duties->orderByRaw('due_on DESC NULLS LAST')->orderByDesc('id')->limit(self::DUTIES_NAMED)->get()->map(self::duty(...))->all(),
        ]]);
    }

    /**
     * What a list of duties has to say: its columns, the subjects, and what the rules of the company's
     * places call the duties they describe. A row by one of those names is that duty.
     */
    public function duties(int $entity, DutiesByHand $byHand, EntityClock $clock): JsonResponse
    {
        $company = $this->reach($entity);

        if ($company === null) {
            return $this->notFound();
        }

        $today = $clock->today($company);

        return response()->json(['data' => [
            ...self::needed(RecordsFile::DUTIES),
            'subjects' => array_map(static fn (array $topic): array => ['name' => $topic['en'], 'name_ar' => $topic['ar']], array_values(RuleCitation::topics())),
            'places' => array_map(static fn (array $one): array => [
                ...$one['place']->only(['id', 'name', 'name_ar']),
                'duties' => array_map(static fn (array $duty): array => [
                    'name' => (string) $duty['rule']->title,
                    'name_ar' => $duty['rule']->title_ar ?? (string) $duty['rule']->title,
                    // The one that is running, which shows how its periods are written.
                    'period_key' => collect($duty['periods'])->first(static fn (array $one): bool => (string) $one['from'] <= $today->toDateString())['key'] ?? null,
                ], $one['duties']),
            ], $byHand->offered($company, $today)),
        ]]);
    }

    public function lookAtDuties(Request $request, int $entity): JsonResponse
    {
        return $this->look($request, $entity, RecordsFile::DUTIES);
    }

    public function takeDuties(Request $request, int $entity): JsonResponse
    {
        return $this->take($request, $entity, RecordsFile::DUTIES);
    }

    public function lookAtFacts(Request $request, int $entity): JsonResponse
    {
        return $this->look($request, $entity, RecordsFile::FACTS);
    }

    public function lookAtEvidence(Request $request, int $entity): JsonResponse
    {
        return $this->look($request, $entity, RecordsFile::EVIDENCE);
    }

    public function takeFacts(Request $request, int $entity): JsonResponse
    {
        return $this->take($request, $entity, RecordsFile::FACTS);
    }

    public function takeEvidence(Request $request, int $entity): JsonResponse
    {
        return $this->take($request, $entity, RecordsFile::EVIDENCE);
    }

    private function look(Request $request, int $entity, string $holds): JsonResponse
    {
        $company = $this->reach($entity);

        if ($company === null) {
            return $this->notFound();
        }

        [$found, $problems] = self::read($request, $holds);

        if ($problems !== []) {
            return $this->refused($problems);
        }

        $rows = $this->imports->preview($company, $holds, $found['rows'], $this->actor($request), fn (Collection $records): array => match ($holds) {
            RecordsFile::FACTS => $this->shownFacts($records, $this->records($request)),
            RecordsFile::EVIDENCE => $this->shownEvidence($records),
            RecordsFile::DUTIES => $this->shownDuties($records),
        });

        return response()->json(['data' => [
            'holds' => $holds,
            'file_name' => mb_substr(basename((string) $request->file('file')->getClientOriginalName()), 0, 255),
            'file_sha256' => self::digestOf($request),
            ...self::counted($rows),
            'problems' => array_map(static fn (array $problem): array => ['line' => $problem['line'], ...self::said($problem['problem'], $holds, null)], $found['problems']),
            // Those no heading settles, with what was said of each. Only whoever has the file knows.
            'columns' => $found['columns'],
            'rows' => array_map(static fn (array $row): array => [
                'line' => $row['line'],
                'state' => $row['state'],
                'shown' => $row['shown'],
                'problems' => array_map(static fn (string $problem): array => self::said($problem, $holds, $row['said']['key'] ?? null), $row['problems']),
            ], $rows),
        ]]);
    }

    private function take(Request $request, int $entity, string $holds): JsonResponse
    {
        $company = $this->reach($entity);

        if ($company === null) {
            return $this->notFound();
        }

        [$found, $problems] = self::read($request, $holds);

        if ($problems !== []) {
            return $this->refused($problems);
        }

        // What is kept is what somebody saw. A file saved again since is looked at again.
        if (! hash_equals(self::digestOf($request), (string) $request->string('file_sha256'))) {
            return $this->refused([$request->filled('file_sha256') ? 'not_the_file_you_looked_at:file' : 'look_at_it_first:file']);
        }

        if ($found['problems'] !== []) {
            return $this->refused(array_column($found['problems'], 'problem'));
        }

        try {
            [$rows, $problems] = $this->imports->take($company, $holds, $found['rows'], fn (): LegalDocument => $this->keep($request, $company, $holds, $found['rows']), $this->actor($request));
        } catch (AttachmentRefused $refused) {
            $this->stored?->delete();

            throw $refused->asValidation(app()->getLocale());
        } catch (Throwable $broken) {
            // The rows went back with the transaction. What was put on the disk did not.
            $this->stored?->delete();

            throw $broken;
        }

        if ($problems !== []) {
            $this->stored?->delete();

            return $this->refused($problems, self::counted($rows));
        }

        return $this->answer($request, $company, $holds, $rows);
    }

    /**
     * The rows of the file that was sent, or why it is none.
     *
     * @return array{0: array{rows: list<array<string, mixed>>, problems: list<array{line: ?int, problem: string}>, columns: list<array{letter: string, heading: string, read_as: ?string}>}, 1: list<string>}
     */
    private static function read(Request $request, string $holds): array
    {
        $file = $request->file('file');
        $problem = match (true) {
            ! is_object($file) || ! $file->isValid() => 'missing:file',
            ! in_array(strtolower($file->getClientOriginalExtension()), TableFile::FORMATS, true),
            ! AcceptedTypes::holdsATable($file->getClientOriginalName(), $file->getMimeType()) => 'not_a_table:file',
            $file->getSize() > self::LARGEST_KILOBYTES * 1024 => 'too_large:file',
            default => null,
        };

        return $problem !== null
            ? [['rows' => [], 'problems' => [], 'columns' => []], [$problem]]
            : [RecordsFile::read((string) $file->getRealPath(), strtolower($file->getClientOriginalExtension()), $holds, self::told($request)), []];
    }

    /**
     * What somebody said of the columns whose heading is not known here: by the letter of each, the
     * heading it should have had, or that it is left out.
     *
     * @return array<string, string>
     */
    private static function told(Request $request): array
    {
        $told = $request->input('columns');

        return array_filter(
            is_array($told) ? $told : [],
            static fn (mixed $said, int|string $letter): bool => is_string($said) && preg_match('/^[A-Z]{1,3}$/D', (string) $letter) === 1,
            ARRAY_FILTER_USE_BOTH,
        );
    }

    private static function digestOf(Request $request): string
    {
        return (string) hash_file('sha256', (string) $request->file('file')->getRealPath());
    }

    /**
     * The file itself, among the company's papers, as what every row of it rests on.
     *
     * The same file is filed once. Its words are not kept beside it: they are the records it brought,
     * which are read where they are and by whoever may read them.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function keep(Request $request, LegalEntity $company, string $holds, array $rows): LegalDocument
    {
        $before = $this->documents->holding((int) $company->id, self::digestOf($request))->first(static fn (LegalDocument $paper): bool => $paper->state === LegalDocument::ACTIVE);

        if ($before instanceof LegalDocument) {
            return $before;
        }

        $actor = $this->actor($request);
        $today = $this->today($request);
        $this->stored = $this->attachments->storeForLegalEntity((int) $company->id, $actor, EntityBooks::verifiedCompanies($company), $request->file('file'));

        // It was scanned at the door. Where the second look says otherwise, or says nothing, it goes
        // back with everything it brought.
        if (! $this->stored->hasBeenRead()) {
            throw $this->stored->isQuarantined() ? AttachmentRefused::infected() : AttachmentRefused::scannerSilent();
        }

        $this->stored->forceFill(['text' => null])->save();

        [$paper, $problems] = $this->documents->record([
            'legal_entity_id' => (int) $company->id,
            'classification' => $holds === RecordsFile::FACTS && RecordsImport::namesAParty($rows) ? DocumentCategory::SHAREHOLDER_DOCUMENT : DocumentCategory::UNCLASSIFIED,
            'title' => __('legal_intake.titles.'.$holds, ['on' => PeriodName::day($today, 'en')], 'en'),
            'title_ar' => __('legal_intake.titles.'.$holds, ['on' => PeriodName::day($today, 'ar')], 'ar'),
        ], $actor, $this->stored);

        return $paper ?? throw new RuntimeException('The file was not filed: '.implode(', ', $problems));
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function answer(Request $request, LegalEntity $company, string $holds, array $rows): JsonResponse
    {
        $digest = self::digestOf($request);
        $new = array_values(array_filter($rows, static fn (array $row): bool => $row['state'] === RecordsImport::NEW));
        $paper = $this->documents->holding((int) $company->id, $digest)->first();
        $counts = self::counted($rows);

        // How many, of what and from which paper. What the rows say is in the registers.
        $this->audit->log('legal.records.brought_in', $company, [], [
            'legal_entity_id' => (int) $company->id, 'holds' => $holds, 'document_id' => $paper?->id, 'file_sha256' => $digest,
            'rows_new' => $counts['counts']['new'], 'rows_already_here' => $counts['counts']['already_here'],
            'kinds' => $holds === RecordsFile::FACTS ? array_count_values(array_map(static fn (array $row): string => (string) $row['said']['key'], $new)) : null,
            // The names are ours: a file is taken in only once every column was told by one of them.
            'columns' => self::told($request) ?: null,
        ], $this->actor($request));

        // Evidence is worked out where it is accepted. A duty a rule describes is put to that rule now.
        if ($holds !== RecordsFile::EVIDENCE) {
            $this->workOutAgain((int) $company->id);
        }

        if ($holds === RecordsFile::FACTS
            && array_filter($new, static fn (array $row): bool => in_array($row['said']['key'], [LegalFactKey::LICENCE, LegalFactKey::CERTIFICATE], true)) !== []) {
            RenewLicences::dispatch((int) $company->id);
        }

        return response()->json(['data' => ['holds' => $holds, ...$counts, 'document' => $this->records($request)->paper($paper)]], 201);
    }

    /**
     * @param  Collection<int, LegalEntityFact>  $facts
     * @return array<int, array<string, mixed>>
     */
    private function shownFacts(Collection $facts, EntityRecords $records): array
    {
        $shown = [];

        foreach ($records->facts($facts) as $fact) {
            // Its number is one that nothing will have: the row was written to be looked at.
            $shown[$fact['id']] = array_diff_key($fact, ['id' => true]);
        }

        return $shown;
    }

    /**
     * @param  Collection<int, LegalObligationEvidence>  $evidence
     * @return array<int, array<string, mixed>>
     */
    private function shownEvidence(Collection $evidence): array
    {
        return $evidence->mapWithKeys(static fn (LegalObligationEvidence $proof): array => [(int) $proof->id => [
            'duty' => self::duty($proof->obligation->loadMissing('rule')),
            'proof' => ['key' => $proof->kind, ...Words::name('legal_intake.proofs.'.$proof->kind)],
            'shows' => ['key' => $proof->shows, ...Words::name('legal_intake.shows.'.$proof->shows)],
            'reference' => $proof->reference,
            'occurred_on' => $proof->occurred_on?->toDateString(),
            'valid_until' => $proof->valid_until?->toDateString(),
        ]])->all();
    }

    /**
     * @param  Collection<int, LegalObligation>  $duties
     * @return array<int, array<string, mixed>>
     */
    private function shownDuties(Collection $duties): array
    {
        $topics = RuleCitation::topics();

        return $duties->mapWithKeys(static fn (LegalObligation $duty): array => [(int) $duty->id => [
            ...array_diff_key(self::duty($duty->loadMissing(['rule', 'jurisdiction'])), ['number' => true]),
            // Whether a rule describes it, which is what its name was read as.
            'by_rule' => $duty->legal_rule_id !== null,
            'place' => $duty->jurisdiction?->only(['name', 'name_ar']),
            'subject' => ['name' => $topics[$duty->topic]['en'] ?? $duty->topic, 'name_ar' => $topics[$duty->topic]['ar'] ?? $duty->topic],
            'period_key' => $duty->period_key,
            'basis' => $duty->manual_provenance,
        ]])->all();
    }

    /** @return array{number: int, name: string, name_ar: string, due_on: ?string} */
    private static function duty(LegalObligation $duty): array
    {
        ['en' => $name, 'ar' => $arabic] = $duty->called();

        return ['number' => (int) $duty->id, 'name' => $name, 'name_ar' => $arabic, 'due_on' => $duty->due_on?->toDateString()];
    }

    /** @return array{columns: list<array<string, mixed>>, most_rows: int} */
    private static function needed(string $holds): array
    {
        $columns = RecordsFile::columns($holds);

        return [
            'columns' => array_map(static fn (string $column): array => [
                'key' => $column, ...Words::name("legal_intake.columns.{$holds}.{$column}"), 'needed' => $columns[$column],
            ], array_keys($columns)),
            'most_rows' => RecordsFile::MOST_ROWS,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{counts: array{read: int, new: int, already_here: int, refused: int}, may_be_taken_in: bool}
     */
    private static function counted(array $rows): array
    {
        $states = array_count_values(array_column($rows, 'state'));
        [$new, $refused] = [$states[RecordsImport::NEW] ?? 0, $states[RecordsImport::REFUSED] ?? 0];

        return [
            'counts' => ['read' => count($rows), 'new' => $new, 'already_here' => $states[RecordsImport::ALREADY_HERE] ?? 0, 'refused' => $refused],
            'may_be_taken_in' => $new > 0 && $refused === 0,
        ];
    }

    /**
     * One thing that is wrong, in words, beside the column it is about.
     *
     * @return array{code: string, column: array{name: string, name_ar: string}|null, text: string, text_ar: string}
     */
    private static function said(string $problem, string $holds, ?string $kind): array
    {
        [$code, $about] = [...explode(':', $problem, 2), ''];

        return [
            'code' => $code,
            'column' => match (true) {
                $about === '' || $about === 'file' => null,
                array_key_exists($about, RecordsFile::columns($holds)) => Words::name("legal_intake.columns.{$holds}.{$about}"),
                $kind !== null && trans()->has('legal_entities.fields.'.$about) => self::nameOfField($kind, $about),
                // A heading of the file's own, in the letters it was written in.
                default => ['name' => $about, 'name_ar' => $about],
            },
            ...Words::text(collect(['legal_intake', $holds === RecordsFile::DUTIES ? 'legal_duties' : 'legal_entities'])
                ->first(static fn (string $words): bool => trans()->has("{$words}.problems.{$code}"), 'legal_entities').'.problems.'.$code),
        ];
    }

    /** @return array{name: string, name_ar: string} */
    private static function nameOfField(string $kind, string $field): array
    {
        return Words::name(trans()->has("legal_entities.fields_of.{$kind}.{$field}") ? "legal_entities.fields_of.{$kind}.{$field}" : 'legal_entities.fields.'.$field);
    }
}
