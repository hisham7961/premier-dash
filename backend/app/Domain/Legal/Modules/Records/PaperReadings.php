<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentReadings;
use App\Domain\Legal\Documents\Reading\AmountsInText;
use App\Domain\Legal\Documents\Reading\Clause;
use App\Domain\Legal\Documents\Reading\Folded;
use App\Domain\Legal\Documents\Reading\NoticeBeforeTheEnd;
use App\Domain\Legal\Documents\Reading\Passage;
use App\Domain\Legal\Documents\Reading\ProposedValue;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Records\RecordVocabulary as Words;
use App\Domain\Legal\Modules\WrittenAmount;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRecordReading;
use App\Models\LegalDocument;
use App\Models\LegalDocumentFinding;
use App\Models\LegalEntityFact;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What was read in the paper an entry rests on, beside what the entry says, and the one way from the
 * first to the second.
 *
 * Nothing crosses by itself. Each thing read is put in front of whoever keeps the register, with the
 * passage it was read from. They take it over or leave the entry as it is, and either is on record
 * with their name. Asking again finds the same answers: what was decided is known by what was read,
 * and not by the reading that found it.
 */
final readonly class PaperReadings
{
    /** The clauses that are something one side owes, and the kind of duty each is where the clause itself says. */
    private const DUTIES = [
        Clause::OBLIGATION => null,
        Clause::PENALTY => 'penalty',
        Clause::TERMINATION => 'termination',
        Clause::INDEMNITY => 'other',
        Clause::EXCLUSIVITY => 'other',
    ];

    /** Words a duty of each kind is written with. A sentence that speaks of two of them is left for its reader. */
    private const KIND_OF_DUTY = [
        'payment' => '/\b(?:pay|pays|payment|payments|invoices?|remit|settle|rent)\b|(?<!\p{L})(?:ال|ب|ل|و)*(?:يدفع|يسدد|تدفع|تسدد|سداد|دفع|تسديد|اجره|ايجار|فاتوره|فواتير)(?!\p{L})/ui',
        'delivery' => '/\b(?:deliver|delivers|delivery|deliveries|supply|supplies|perform|install)\b|(?<!\p{L})(?:ال|ب|ل|و)*(?:يورد|تورد|توريد|تسليم|يسلم|تسلم|تنفيذ|تركيب)(?!\p{L})/ui',
        'notice' => '/\b(?:notify|notifies|notice|inform)\b|(?<!\p{L})(?:ال|ب|ل|و)*(?:اخطار|اشعار|يخطر|تخطر|ابلاغ|يبلغ)(?!\p{L})/ui',
        'confidentiality' => '/\bconfidential|\bnon-?disclosure|سريه|عدم\s+(?:ال)?افصاح/ui',
        'data_protection' => '/\bpersonal\s+data\b|\bdata\s+protection\b|بيانات\s+(?:ال)?شخصيه|حمايه\s+(?:ال)?بيانات/ui',
        'insurance' => '/\binsur(?:e|ed|ance)\b|(?<!\p{L})(?:ال|ب|ل|و)*تامين(?!\p{L})/ui',
    ];

    private const ON_BOTH = '/\b(?:each|either|both)\s+part(?:y|ies)\b|\bthe\s+parties\s+(?:shall|must|agree|undertake)|(?:كل|اي)\s+(?:من\s+)?(?:ال)?طرف|كلا\s+(?:ال)?طرفين|(?:يلتزم|يتعهد)\s+(?:ال)?(?:طرفان|طرفين)/ui';

    public function __construct(
        private LegalEntityContext $entities,
        private ComplianceRecords $records,
        private DocumentReadings $paper,
        private AuditLogger $audit,
    ) {}

    /** Whether its paper has words anybody could read, so that a page with nothing on it can say which it is. */
    public function wereRead(ComplianceRecord $record): bool
    {
        return $record->document?->latestExtraction()->first()?->text !== null;
    }

    /**
     * Everything read that this entry has a place for, in the order its form has them.
     *
     * @return list<PaperReading>
     */
    public function of(ComplianceRecord $record): array
    {
        return $this->ofEach([$record])[(int) $record->id] ?? [];
    }

    /**
     * How much waits in the paper of each of these entries, for a list of them.
     *
     * @param  iterable<ComplianceRecord>  $records
     * @return array<int, int> only the entries where something waits
     */
    public function waitingIn(iterable $records): array
    {
        return array_filter(array_map(self::waiting(...), $this->ofEach($records)));
    }

    /** @param  list<PaperReading>  $readings */
    public static function waiting(array $readings): int
    {
        return count(array_filter($readings, static fn (PaperReading $one): bool => $one->state === PaperReading::WAITS));
    }

    /**
     * Asked once for all of them, because a register is read a page at a time.
     *
     * @param  iterable<ComplianceRecord>  $records
     * @return array<int, list<PaperReading>> by the entry's number
     */
    private function ofEach(iterable $records): array
    {
        $records = Collection::make($records)->filter(static fn (ComplianceRecord $record): bool => $record->legal_document_id !== null
            && $record->isLive() && ($record->definition()?->expires === true || self::registerOfDuties((string) $record->kind) !== null));

        if ($records->isEmpty()) {
            return [];
        }

        $papers = $records->pluck('legal_document_id')->unique()->values()->all();
        $ids = $records->pluck('id')->all();
        $facts = $this->standingIn($papers)->groupBy('legal_document_id');
        $clauses = LegalDocumentFinding::query()
            ->whereIn('legal_document_id', $papers)
            ->where('found', true)
            ->whereNotNull('quote')
            ->where('review_state', '!=', LegalDocumentFinding::REJECTED)
            ->orderByRaw('cited_page NULLS FIRST, cited_line, id')
            ->get()
            ->groupBy('legal_document_id');
        $decided = ComplianceRecordReading::query()
            ->whereIn('compliance_record_id', $ids)
            ->with('decider:id,name')
            ->get()
            ->groupBy('compliance_record_id');
        // An entry somebody typed with the same passage is the same duty, recorded already.
        $typed = ComplianceRecord::query()
            ->whereIn('parent_record_id', $ids)
            ->whereNotNull('citation')
            ->get(['id', 'legal_entity_id', 'parent_record_id', 'kind', 'citation'])
            ->groupBy('parent_record_id');

        $found = [];

        foreach ($records as $record) {
            $paper = (int) $record->legal_document_id;
            $read = $clauses->get($paper, new Collection);
            $rows = $decided->get((int) $record->id, new Collection)
                ->where('legal_document_id', $paper)
                ->keyBy(static fn (ComplianceRecordReading $row): string => $row->about.' '.$row->reading_sha256);

            $found[(int) $record->id] = [
                ...$this->fields($record, $facts->get($paper, new Collection), $read, $rows),
                ...$this->duties($record, $read, $rows, $typed->get((int) $record->id, new Collection)),
            ];
        }

        return $found;
    }

    /**
     * Take one of them over, in the words of the person who compared it.
     *
     * A date or a choice goes into the field it is about. A clause becomes an entry of its own under
     * this one, with the passage and its place, confirmed by the person who took it.
     *
     * @param  array<string, mixed>  $duty  what the form of a clause's own entry holds
     * @return array{0: ComplianceRecord|null, 1: list<string>}
     */
    public function take(ComplianceRecord $record, string $about, string $reading, array $duty, User $by): array
    {
        [$one, $problems] = $this->find($record, $about, $reading, $by);

        if ($one === null) {
            return [null, $problems];
        }

        if (in_array($one->state, [PaperReading::RECORDED, PaperReading::SAME], true)) {
            return [null, ['already_taken_over']];
        }

        return DB::transaction(function () use ($record, $one, $duty, $by): array {
            [$became, $problems] = $one->clause !== null && $record->definition()?->field($one->about) === null
                ? $this->recordTheDuty($record, $one, $duty, $by)
                : $this->fillIn($record, $one, $by);

            if ($became === null) {
                return [null, $problems];
            }

            $this->decide($record, $one, ComplianceRecordReading::TAKEN, $became->is($record) ? null : $became, $by);
            $this->settleOnThePaper($one, $by);

            return [$record->refresh(), []];
        });
    }

    /**
     * Say that it was read and that the entry stays as it is.
     *
     * @return array{0: ComplianceRecord|null, 1: list<string>}
     */
    public function leave(ComplianceRecord $record, string $about, string $reading, User $by): array
    {
        [$one, $problems] = $this->find($record, $about, $reading, $by);

        if ($one === null) {
            return [null, $problems];
        }

        if ($one->state !== PaperReading::WAITS) {
            return [null, ['already_taken_over']];
        }

        $this->decide($record, $one, ComplianceRecordReading::LEFT, null, $by);

        return [$record->refresh(), []];
    }

    /**
     * What an entry about this paper would begin with, before there is one.
     *
     * The dates and the value the paper states once, and the parties where the reader may read them. A
     * second end date on the same paper is a question for whoever records it.
     *
     * @return array<string, mixed> field => value
     */
    public function toBeginWith(LegalDocument $paper, RecordKind $kind, RecordDisclosure $may): array
    {
        $facts = $this->standingIn([(int) $paper->id]);
        $begin = [];

        foreach ($may->moneyInPapers ? $this->amountFields($kind) : [] as $read => $field) {
            $amounts = $facts->where('fact_key', LegalFactKey::DOCUMENT_AMOUNT)->where('value.kind', $read)->map(self::amountOf(...))->unique(null, true);

            if ($amounts->count() === 1) {
                ['amount' => $amount, 'currency' => $currency] = $amounts->first();
                $begin[$field->key] = ['amount' => WrittenAmount::of($amount, $currency), 'currency' => $currency];
            }
        }

        foreach ($this->dateFields($kind) as $read => $field) {
            $days = $facts->where('fact_key', LegalFactKey::DOCUMENT_DATE)->where('value.kind', $read)->pluck('value.date')->unique();

            if ($days->count() === 1) {
                $begin[$field->key] = $days->first();
            }
        }

        $parties = $kind->field('parties');

        if ($may->people && $parties?->type === RecordField::WORDS) {
            $names = $facts->where('fact_key', LegalFactKey::DOCUMENT_PARTY)->pluck('value.name')->unique()->values()->all();
            $begin += $names === [] ? [] : [$parties->key => $names];
        }

        return $begin;
    }

    /** @return array{0: PaperReading|null, 1: list<string>} */
    private function find(ComplianceRecord $record, string $about, string $reading, User $by): array
    {
        if (! $this->entities->isGranted((int) $record->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if (! $record->isLive()) {
            return [null, ['not_open:'.$record->status]];
        }

        // Comparing is reading the passage. Somebody it is withheld from has nothing to compare.
        $may = RecordDisclosure::visibleTo($by);

        if (! $may->people) {
            return [null, ['nothing_to_compare_with']];
        }

        foreach ($this->of($record) as $one) {
            if ($one->about === $about && hash_equals($one->identity, $reading)) {
                return $one->money && ! $may->moneyInPapers ? [null, ['nothing_to_compare_with']] : [$one, []];
            }
        }

        // The paper was read again, or the entry names another one now.
        return [null, ['not_what_was_read_any_more']];
    }

    /**
     * @param  Collection<int, LegalEntityFact>  $facts
     * @param  Collection<int, LegalDocumentFinding>  $clauses
     * @param  Collection<string, ComplianceRecordReading>  $decided
     * @return list<PaperReading>
     */
    private function fields(ComplianceRecord $record, Collection $facts, Collection $clauses, Collection $decided): array
    {
        $kind = $record->definition();
        $found = [];

        if ($kind === null) {
            return [];
        }

        foreach ($this->dateFields($kind) as $read => $field) {
            foreach ($facts->where('fact_key', LegalFactKey::DOCUMENT_DATE)->where('value.kind', $read) as $fact) {
                $found[] = [$field, $fact->value['date'], self::passageOf($fact), (string) ($fact->confidence ?? ProposedValue::CLEAR), null, null, (int) $fact->id, null];
            }
        }

        foreach ($this->amountFields($kind) as $read => $field) {
            foreach ($facts->where('fact_key', LegalFactKey::DOCUMENT_AMOUNT)->where('value.kind', $read) as $fact) {
                $found[] = [$field, self::amountOf($fact), self::passageOf($fact), (string) ($fact->confidence ?? ProposedValue::CLEAR), null, null, (int) $fact->id, null];
            }
        }

        $renewal = $kind->field('renewal');

        if ($renewal !== null && isset($renewal->options['automatic'])) {
            foreach ($clauses->where('clause', Clause::AUTO_RENEWAL) as $clause) {
                $found[] = [$renewal, 'automatic', self::passageOf($clause), ProposedValue::LIKELY, $clause->clause, null, null, (int) $clause->id];
            }
        }

        $lastDay = $renewal === null ? null : $kind->fieldIn('due_on');

        if ($lastDay !== null) {
            foreach ($clauses->whereIn('clause', [Clause::AUTO_RENEWAL, Clause::TERMINATION]) as $clause) {
                $notice = NoticeBeforeTheEnd::in((string) $clause->quote);

                if ($notice !== null) {
                    $counted = $this->counted($notice, $record, $facts);
                    $found[] = [$lastDay, $counted['from'] === null ? null : $notice->countedFrom($counted['from']), self::passageOf($clause), ProposedValue::LIKELY, $clause->clause, $counted, null, (int) $clause->id];
                }
            }
        }

        $readings = [];
        $answered = [];

        foreach ($found as [$field, $value, $passage, $confidence, $clause, $counted, $factId, $findingId]) {
            $identity = self::identityOf($field->key, $value ?? $counted);
            $held = self::heldBy($record, $field);
            $same = $value !== null && $held === $value;
            $answered[$field->key] = ($answered[$field->key] ?? false) || $same;
            $row = $decided->get($field->key.' '.$identity);

            $readings[$field->key.' '.$identity] ??= new PaperReading(
                about: $field->key,
                identity: $identity,
                passage: $passage,
                confidence: $confidence,
                state: match (true) {
                    $same => PaperReading::SAME,
                    $row?->outcome === ComplianceRecordReading::LEFT => PaperReading::LEFT,
                    $row?->outcome === ComplianceRecordReading::TAKEN && $held !== null => PaperReading::CHANGED,
                    default => PaperReading::WAITS,
                },
                value: $value,
                held: $held,
                clause: $clause,
                counted: $counted,
                factId: $factId,
                findingId: $findingId,
                decision: $row,
                money: $field->type === RecordField::AMOUNT,
            );
        }

        // Two end dates on one paper are one question. Once the entry carries either, it is answered.
        return array_values(array_filter(
            $readings,
            static fn (PaperReading $one): bool => $one->state !== PaperReading::WAITS || ! $answered[$one->about],
        ));
    }

    /**
     * @param  Collection<int, LegalDocumentFinding>  $clauses
     * @param  Collection<string, ComplianceRecordReading>  $decided
     * @param  Collection<int, ComplianceRecord>  $entries  what is recorded under this one with a passage
     * @return list<PaperReading>
     */
    private function duties(ComplianceRecord $record, Collection $clauses, Collection $decided, Collection $entries): array
    {
        $register = self::registerOfDuties((string) $record->kind);

        if ($register === null) {
            return [];
        }

        $typed = $entries->where('kind', $register->key)
            ->mapWithKeys(static fn (ComplianceRecord $child): array => [self::plain((string) $child->citation) => (int) $child->id]);

        $readings = [];

        foreach ($clauses->whereIn('clause', array_keys(self::DUTIES)) as $clause) {
            $identity = $clause->identity();
            $row = $decided->get($register->key.' '.$identity);
            $entry = $row?->became_record_id ?? $typed->get(self::plain((string) $clause->quote));

            $readings[$identity] ??= new PaperReading(
                about: $register->key,
                identity: $identity,
                passage: self::passageOf($clause),
                confidence: ProposedValue::LIKELY,
                state: match (true) {
                    $entry !== null, $row?->outcome === ComplianceRecordReading::TAKEN, $clause->legal_obligation_id !== null => PaperReading::RECORDED,
                    $row?->outcome === ComplianceRecordReading::LEFT => PaperReading::LEFT,
                    default => PaperReading::WAITS,
                },
                clause: (string) $clause->clause,
                suggested: self::suggested($clause, $register),
                findingId: (int) $clause->id,
                becameRecordId: $entry === null ? null : (int) $entry,
                obligationId: $clause->legal_obligation_id === null ? null : (int) $clause->legal_obligation_id,
                decision: $row,
            );
        }

        return array_values($readings);
    }

    /**
     * What the entry of a clause would begin with. What the clause does not say in so many words is
     * left open for the person who records it: who the other side of a sentence is, above all.
     *
     * @return array<string, mixed>
     */
    private static function suggested(LegalDocumentFinding $clause, RecordKind $register): array
    {
        $words = Folded::text((string) $clause->quote);
        $kinds = array_keys(array_filter(self::KIND_OF_DUTY, static fn (string $pattern): bool => preg_match($pattern, $words) === 1));
        $names = Clause::labels()[$clause->clause];
        [$en, $ar] = match (true) {
            $clause->cited_section !== null => [' in clause '.$clause->cited_section, ' في البند '.$clause->cited_section],
            $clause->cited_page !== null => [' on page '.$clause->cited_page, ' في الصفحة '.$clause->cited_page],
            default => ['', ''],
        };

        $fields = [
            'obligation_type' => self::DUTIES[$clause->clause] ?? (count($kinds) === 1 ? $kinds[0] : null),
            'owed_by' => preg_match(self::ON_BOTH, $words) === 1 ? 'both' : null,
            'wording' => trim((string) $clause->quote),
            'due_on' => $clause->stated_on?->toDateString(),
        ];

        return [
            'label' => $names['en'].$en,
            'label_ar' => $names['ar'].$ar,
            'fields' => array_filter($fields, static fn (mixed $value, string $key): bool => $value !== null && $register->field($key) !== null, ARRAY_FILTER_USE_BOTH),
        ];
    }

    /** @return array{0: ComplianceRecord|null, 1: list<string>} */
    private function fillIn(ComplianceRecord $record, PaperReading $one, User $by): array
    {
        if ($one->value === null) {
            return [null, ['cannot_be_counted_yet']];
        }

        $fields = [$one->about => $one->value];
        $kind = $record->definition();

        // An end that is written down is the end of "no end date is agreed".
        if ($kind?->field($one->about)?->column === 'ends_on' && $kind->field('open_ended') !== null && $record->fieldValue('open_ended') === true) {
            $fields['open_ended'] = null;
        }

        return $this->records->revise($record, ['fields' => $fields], $by);
    }

    /**
     * @param  array<string, mixed>  $duty
     * @return array{0: ComplianceRecord|null, 1: list<string>}
     */
    private function recordTheDuty(ComplianceRecord $record, PaperReading $one, array $duty, User $by): array
    {
        [$entry, $problems] = $this->records->create($record->legalEntity()->firstOrFail(), [
            ...array_intersect_key($duty, array_flip(['label', 'label_ar', 'owner_user_id', 'fields'])),
            'kind' => $one->about,
            'parent_record_id' => (int) $record->id,
            'legal_document_id' => (int) $record->legal_document_id,
            'provenance' => Words::EXTRACTED,
            'citation' => $one->passage->words,
            'confidence' => $one->confidence,
        ], $by, $one->passage);

        // Whoever takes it over has just read the passage beside it, so it does not wait for that again.
        return $entry === null ? [null, $problems] : $this->records->confirm($entry, $by);
    }

    /**
     * The same act settles it on the paper, for somebody who may settle it there: a date compared
     * with its passage once is not put in front of the same person a second time.
     */
    private function settleOnThePaper(PaperReading $one, User $by): void
    {
        if (! $by->hasPermission(Permissions::LEGAL_MANAGE_DOCUMENTS)) {
            return;
        }

        $fact = $one->factId === null ? null : LegalEntityFact::query()->find($one->factId);

        if ($fact instanceof LegalEntityFact && $fact->isProposal() && $fact->rejected_at === null && $fact->superseded_by_id === null) {
            $this->paper->confirmValue($fact, ProposedValue::identityOf((string) $fact->fact_key, (array) $fact->value), null, $by);
        }

        // A day counted out of a sentence says nothing about whether the clause is what it was taken for.
        $clause = $one->findingId === null || $one->counted !== null ? null : LegalDocumentFinding::query()->find($one->findingId);

        if ($clause instanceof LegalDocumentFinding && $clause->review_state === LegalDocumentFinding::PROPOSED) {
            $this->paper->reviewFinding($clause, true, null, $by);
        }
    }

    private function decide(ComplianceRecord $record, PaperReading $one, string $outcome, ?ComplianceRecord $became, User $by): void
    {
        ComplianceRecordReading::query()->updateOrCreate([
            'legal_entity_id' => (int) $record->legal_entity_id,
            'compliance_record_id' => (int) $record->id,
            'legal_document_id' => (int) $record->legal_document_id,
            'about' => $one->about,
            'reading_sha256' => $one->identity,
        ], [
            'outcome' => $outcome,
            'legal_document_finding_id' => $one->findingId,
            'became_record_id' => $became?->id,
            'decided_by' => $by->id,
            'decided_at' => now(),
        ]);

        // What it was about and which reading, never the words: a passage can name somebody.
        $this->audit->log('legal.record.reading_'.$outcome, $record, [], [
            'legal_entity_id' => (int) $record->legal_entity_id,
            'module' => $record->module_key,
            'kind' => $record->kind,
            'about' => $one->about,
            'reading_sha256' => $one->identity,
            'legal_document_id' => (int) $record->legal_document_id,
            'became' => $became === null ? null : (int) $became->id,
        ], $by);
    }

    /**
     * What the length of notice is counted back from: the day the sentence names, the end the entry
     * gives, or the one end the paper states.
     *
     * @param  Collection<int, LegalEntityFact>  $facts
     * @return array{count: int, unit: string, from: string|null, from_is: string}
     */
    private function counted(NoticeBeforeTheEnd $notice, ComplianceRecord $record, Collection $facts): array
    {
        $ends = $facts->where('fact_key', LegalFactKey::DOCUMENT_DATE)->where('value.kind', 'expires')->pluck('value.date')->unique();

        [$from, $is] = match (true) {
            $notice->before !== null => [$notice->before, 'sentence'],
            $record->ends_on !== null => [$record->ends_on->toDateString(), 'entry'],
            $ends->count() === 1 => [(string) $ends->first(), 'paper'],
            default => [null, 'unknown'],
        };

        return ['count' => $notice->count, 'unit' => $notice->unit, 'from' => $from, 'from_is' => $is];
    }

    /**
     * What stands of what was read: neither replaced nor turned down.
     *
     * @param  list<int>  $papers
     * @return Collection<int, LegalEntityFact>
     */
    private function standingIn(array $papers): Collection
    {
        return LegalEntityFact::query()
            ->whereIn('legal_document_id', $papers)
            ->whereNull('superseded_by_id')
            ->whereNull('rejected_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Which day of a paper answers which date of an entry. The end is the end whatever it is the end
     * of; the day a paper takes effect begins an agreement, and not a policy somebody reviews.
     *
     * @return array<string, RecordField> kind of date => field
     */
    private function dateFields(RecordKind $kind): array
    {
        return array_filter([
            'effective' => $kind->field('renewal') === null ? null : $kind->fieldIn('starts_on'),
            'expires' => $kind->expires ? $kind->fieldIn('ends_on') : null,
        ]);
    }

    /**
     * Which amount of a paper answers which amount of an entry. What a contract is worth is the one it
     * calls that: a fee or a rent it names is a part of it, or of another agreement.
     *
     * @return array<string, RecordField> what the amount is for => field
     */
    private function amountFields(RecordKind $kind): array
    {
        $value = $kind->key === 'contract' ? $kind->field('value') : null;

        return $value?->type === RecordField::AMOUNT ? ['contract_value' => $value] : [];
    }

    /** @return array{amount: string, currency: string} */
    private static function amountOf(LegalEntityFact $fact): array
    {
        return ['amount' => (string) $fact->value['amount'], 'currency' => (string) $fact->value['currency']];
    }

    private static function heldBy(ComplianceRecord $record, RecordField $field): mixed
    {
        if ($field->type === RecordField::AMOUNT) {
            $held = $record->amounts->firstWhere('field_key', $field->key);

            return $held === null ? null : ['amount' => AmountsInText::plain(BigDecimal::of((string) $held->amount)), 'currency' => (string) $held->currency];
        }

        $value = $record->fieldValue($field->key);

        return $field->type === RecordField::DATE && $value !== null ? CarbonImmutable::parse($value)->toDateString() : $value;
    }

    /** The register under this one whose entries are read out of papers. */
    private static function registerOfDuties(string $kind): ?RecordKind
    {
        foreach (RecordKindRegistry::under($kind) as $under) {
            if ($under->extractable) {
                return $under;
            }
        }

        return null;
    }

    private static function passageOf(LegalEntityFact|LegalDocumentFinding $read): Passage
    {
        return new Passage((string) $read->quote, (int) $read->cited_line, $read->cited_page, $read->cited_section);
    }

    private static function identityOf(string $about, mixed $value): string
    {
        return hash('sha256', $about."\n".json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private static function plain(string $words): string
    {
        return trim(preg_replace('/\s+/u', ' ', $words) ?? '');
    }
}
