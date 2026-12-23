<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Documents\Reading\AmountsInText;
use App\Domain\Legal\Documents\Reading\ClauseReader;
use App\Domain\Legal\Documents\Reading\DocumentClassifier;
use App\Domain\Legal\Documents\Reading\DocumentText;
use App\Domain\Legal\Documents\Reading\ProposedValue;
use App\Domain\Legal\Documents\Reading\ValueReader;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\StatedAmount;
use App\Models\ComplianceRecord;
use App\Models\LegalCorrespondence;
use App\Models\LegalCorrespondenceRequirement;
use App\Models\LegalDocument;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalDocumentFinding;
use App\Models\LegalEntityFact;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of what was read out of a document, and of what a person then said about it.
 *
 * ## A reading proposes, a person decides
 *
 * Every value and every clause goes in as a proposal with its passage beside it. Confirming a value
 * does not edit the proposal: it opens a verified row in its place, as a corrected fact does, so
 * what was read and what a person then stood behind are both still there. Confirming names the value
 * by its hash, so a screen left open cannot approve something that has since changed.
 *
 * ## Reading again
 *
 * A second reading is a second row beside the first, of the same bytes. What nobody had looked at is
 * replaced by what the new reading says. What a person confirmed or rejected stands, and is not put
 * in front of them a second time.
 */
final class DocumentReadings
{
    /** Kinds of number that are the document's own, so confirming one can fill in its reference. */
    private const OWN_NUMBER = [
        DocumentCategory::COMMERCIAL_LICENCE => 'licence',
        DocumentCategory::TAX_CERTIFICATE => 'tax_registration',
        DocumentCategory::PRODUCT_CERTIFICATE => 'certificate',
        DocumentCategory::REGULATORY_APPROVAL => 'approval',
        DocumentCategory::CONTRACT => 'contract',
        DocumentCategory::GOVERNMENT_CORRESPONDENCE => 'letter',
    ];

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly AuditLogger $audit = new AuditLogger,
        private readonly DocumentClassifier $classifier = new DocumentClassifier,
        private readonly ValueReader $values = new ValueReader,
        private readonly ClauseReader $clauses = new ClauseReader,
    ) {}

    /** What this text reads like, for whoever has to file it. @return array<string, ?string> */
    public function suggest(DocumentText $text, string $name = ''): array
    {
        return $this->classifier->suggest($text, $name);
    }

    /**
     * Keep a reading, and put forward what it found.
     *
     * Called with the document already locked or newly made, inside the caller's transaction where
     * there is one. The bytes are named by hash: a reading of anything but the file on record is
     * refused, because it would be filed as what this document says.
     *
     * @param  bool  $afterFiling  it was on file already, and nobody could be told then what it reads like
     * @return array{0: LegalDocumentExtraction|null, 1: list<string>}
     */
    public function record(LegalDocument $document, DocumentText $text, ?User $by, bool $afterFiling = false): array
    {
        if (! hash_equals((string) $document->attachment?->sha256, $text->sourceSha256)) {
            return [null, ['integrity:other_bytes']];
        }

        $before = (string) $document->classification;

        $extraction = DB::transaction(function () use ($document, $text, $by, $afterFiling): LegalDocumentExtraction {
            // One reading at a time per document, so two cannot both be version 2.
            LegalDocument::query()->whereKey($document->id)->lockForUpdate()->first();

            $suggestion = $this->suggest($text, (string) $document->attachment?->original_name);
            $words = $text->hasWords() ? (string) $text->text : null;

            $extraction = LegalDocumentExtraction::query()->create([
                'legal_entity_id' => (int) $document->legal_entity_id,
                'legal_document_id' => (int) $document->id,
                'version' => 1 + (int) LegalDocumentExtraction::query()->where('legal_document_id', $document->id)->max('version'),
                // Said to have been extracted and carrying no words is a contradiction the table refuses.
                'state' => $text->state === DocumentText::EXTRACTED && $words === null ? 'empty' : $text->state,
                'failure' => $text->failure,
                'reader' => $text->reader,
                'reader_version' => $text->readerVersion,
                'recogniser' => $text->recogniser,
                'recogniser_version' => $text->recogniserVersion,
                'pages' => $text->pages,
                'paged' => $text->paged,
                'characters' => $words === null ? 0 : mb_strlen($words),
                'truncated' => $text->truncated,
                'text' => $words,
                'text_sha256' => $words === null ? null : hash('sha256', $words),
                'source_sha256' => $text->sourceSha256,
                'flags' => $text->flags,
                'recognition' => $text->recognition,
                'suggested_classification' => $suggestion['classification'],
                'classifier' => $suggestion['method'],
                'classifier_version' => $suggestion['version'],
                'classifier_confidence' => $suggestion['confidence'],
                'read_by' => $by?->id,
                'read_at' => CarbonImmutable::now(),
            ]);

            if ($afterFiling && $words !== null) {
                $this->suggestTheKind($document, $extraction);
            }

            $this->propose($document, $extraction);

            return $extraction;
        });

        $after = (string) $document->classification;

        $this->audit->log(
            'legal.document.read',
            $document,
            $before === $after ? [] : ['classification' => ['from' => $before, 'to' => $after]],
            [
                'legal_entity_id' => (int) $document->legal_entity_id,
                'extraction_version' => (int) $extraction->version,
                'state' => (string) $extraction->state,
                'reader' => $extraction->reader,
                'reader_version' => $extraction->reader_version,
                'recogniser' => $extraction->recogniser,
                'source_sha256' => (string) $extraction->source_sha256,
            ],
            $by,
        );

        return [$extraction, []];
    }

    /**
     * Say what kind of paper it reads like, as is done on filing where the words are there by then.
     *
     * One that waited for the malware scan or for something that can read a picture was filed unread. Only
     * the first reading with words does this, and only where nobody has said what it is.
     */
    private function suggestTheKind(LegalDocument $document, LegalDocumentExtraction $first): void
    {
        $kind = (string) $first->suggested_classification;

        if ((string) $document->classification !== DocumentCategory::UNCLASSIFIED || $document->classification_method !== null
            || ($document->expires_on !== null && ! DocumentCategory::expires($kind))
            || LegalDocumentExtraction::query()->where('legal_document_id', $document->id)
                ->where('version', '<', $first->version)->where('state', DocumentText::EXTRACTED)->exists()) {
            return;
        }

        $document->forceFill([
            'classification' => $kind,
            'classification_method' => $first->classifier,
            'classification_version' => $first->classifier_version,
            'classification_confidence' => $first->classifier_confidence,
        ])->save();
    }

    /**
     * Look through the words again, after a person said what kind of document this is.
     *
     * A contract is read for clauses and a letter for what it asks. No new reading is recorded,
     * because nothing was read: the same words were looked through for different things.
     */
    public function proposeAgain(LegalDocument $document): void
    {
        $extraction = $document->latestExtraction()->first();

        if ($extraction instanceof LegalDocumentExtraction && $extraction->text !== null) {
            $this->propose($document, $extraction);
        }
    }

    /**
     * A person says a value is right, or corrects it and says that is right.
     *
     * @param  string  $shown  the hash of the value the person was looking at
     * @param  array<string, mixed>|null  $corrected  the value as the paper has it, where it was misread
     * @return array{0: LegalEntityFact|null, 1: list<string>}
     */
    public function confirmValue(LegalEntityFact $proposal, string $shown, ?array $corrected, User $by): array
    {
        $problems = $this->problemsDeciding($proposal, $shown);

        $read = (array) $proposal->value;
        $value = $corrected === null ? $read : self::asKept((string) $proposal->fact_key, [...$read, ...$corrected]);
        array_push($problems, ...self::problemsWithValue((string) $proposal->fact_key, $value));

        if ($corrected !== null && ($value['kind'] ?? null) !== ($read['kind'] ?? null)) {
            // Turning an issue date into an expiry date is a new statement and not a correction.
            $problems[] = 'not_changeable:kind';
        }

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        $verified = DB::transaction(function () use ($proposal, $value, $by): ?LegalEntityFact {
            $locked = LegalEntityFact::query()->whereKey($proposal->id)->lockForUpdate()->first();

            if ($locked === null || $locked->superseded_by_id !== null || $locked->rejected_at !== null) {
                return null;
            }

            $verified = LegalEntityFact::query()->create([
                'legal_entity_id' => (int) $proposal->legal_entity_id,
                'legal_document_id' => (int) $proposal->legal_document_id,
                'legal_document_extraction_id' => (int) $proposal->legal_document_extraction_id,
                'fact_key' => (string) $proposal->fact_key,
                'value' => $value,
                'provenance' => LegalFactKey::VERIFIED,
                'cited_page' => $proposal->cited_page,
                'cited_line' => $proposal->cited_line,
                'cited_section' => $proposal->cited_section,
                'quote' => $proposal->quote,
                'recorded_by' => $by->id,
                'verified_by' => $by->id,
                'verified_at' => CarbonImmutable::now(),
            ]);

            $locked->forceFill(['superseded_by_id' => $verified->id])->save();
            $this->fillInTheRegister($verified, $by);

            return $verified;
        });

        if ($verified === null) {
            return [null, ['already_decided:value']];
        }

        $this->audit->log(
            'legal.document.value_confirmed',
            $verified->document()->first(),
            [],
            [
                'legal_entity_id' => (int) $verified->legal_entity_id,
                'fact_id' => (int) $verified->id,
                'fact_key' => (string) $verified->fact_key,
                'kind' => $value['kind'] ?? $value['role'] ?? null,
                // What was approved, by hash. The value may be somebody's name.
                'value_sha256' => ProposedValue::identityOf((string) $verified->fact_key, $value),
                'corrected' => $value !== $read,
            ],
            $by,
        );

        return [$verified, []];
    }

    /** @return array{0: LegalEntityFact|null, 1: list<string>} */
    public function rejectValue(LegalEntityFact $proposal, string $shown, ?string $reason, User $by): array
    {
        $problems = $this->problemsDeciding($proposal, $shown);

        if ($problems !== []) {
            return [null, $problems];
        }

        DB::transaction(function () use ($proposal, $reason, $by): void {
            $proposal->forceFill([
                'rejected_at' => CarbonImmutable::now(),
                'rejected_by' => $by->id,
                'rejection_reason' => $reason === null || trim($reason) === '' ? null : trim($reason),
            ])->save();

            $this->proposeExpiry(LegalDocument::query()->whereKey($proposal->legal_document_id)->lockForUpdate()->firstOrFail());
        });

        $this->audit->log('legal.document.value_rejected', $proposal->document()->first(), [], [
            'legal_entity_id' => (int) $proposal->legal_entity_id,
            'fact_id' => (int) $proposal->id,
            'fact_key' => (string) $proposal->fact_key,
            'value_sha256' => $shown,
        ], $by);

        return [$proposal, []];
    }

    /**
     * A person says a clause is what it was taken for, or that it is not.
     *
     * The same act settles a "not found": confirming it says the person looked and agrees.
     *
     * @return array{0: LegalDocumentFinding|null, 1: list<string>}
     */
    public function reviewFinding(LegalDocumentFinding $finding, bool $confirmed, ?string $note, User $by): array
    {
        if (! $this->entities->isGranted((int) $finding->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if ($finding->legal_obligation_id !== null) {
            return [null, ['already_recorded:obligation']];
        }

        if ($finding->discarded_at !== null) {
            return [null, ['retention:words_discarded']];
        }

        $before = (string) $finding->review_state;

        $finding->forceFill([
            'review_state' => $confirmed ? LegalDocumentFinding::CONFIRMED : LegalDocumentFinding::REJECTED,
            'reviewed_by' => $by->id,
            'reviewed_at' => CarbonImmutable::now(),
            'review_note' => $note === null || trim($note) === '' ? null : trim($note),
        ])->save();

        $this->audit->log(
            'legal.document.clause_reviewed',
            $finding->document()->first(),
            ['review_state' => ['from' => $before, 'to' => (string) $finding->review_state]],
            [
                'legal_entity_id' => (int) $finding->legal_entity_id,
                'finding_id' => (int) $finding->id,
                'clause' => (string) $finding->clause,
                'found' => (bool) $finding->found,
            ],
            $by,
        );

        return [$finding, []];
    }

    /**
     * Take the words away with the bytes, when a document's retention ends.
     *
     * A proposal nobody confirmed goes entirely, value or clause: it was a copy of part of the file,
     * and there is no longer anything to check it against. What a person confirmed stays, because
     * they stand behind it, and loses the passage quoted beside it.
     */
    public function discardWords(LegalDocument $document): void
    {
        $now = CarbonImmutable::now();

        LegalDocumentExtraction::query()
            ->where('legal_document_id', $document->id)
            ->whereNotNull('text')
            ->update(['text' => null, 'text_discarded_at' => $now]);

        LegalEntityFact::query()
            ->where('legal_document_id', $document->id)
            ->where('provenance', LegalFactKey::AI_PROPOSED)
            ->delete();

        LegalEntityFact::query()
            ->where('legal_document_id', $document->id)
            ->update(['quote' => null]);

        $found = LegalDocumentFinding::query()->where('legal_document_id', $document->id)->where('found', true);
        (clone $found)->awaitingReview()->delete();
        $found->update(['quote' => null, 'discarded_at' => $now]);

        // An entry of a register that was read from this paper keeps the place and loses the words.
        ComplianceRecord::query()
            ->where('legal_document_id', $document->id)
            ->whereNotNull('cited_line')
            ->update(['citation' => null]);

        self::takeLinesBack([(int) $document->id]);
        $this->proposeExpiry($document);
    }

    /**
     * Take back the lines copied out of some documents into the letters they are the text of: what a
     * letter asks for, unless somebody confirmed it there, and the words an item on its list was taken from.
     *
     * @param  list<int>  $documents
     */
    public static function takeLinesBack(array $documents): void
    {
        $letters = LegalCorrespondence::query()->whereIn('legal_document_id', $documents);

        LegalCorrespondenceRequirement::query()
            ->whereIn('legal_correspondence_id', (clone $letters)->select('id'))
            ->whereNotNull('quote')
            ->update(['quote' => null]);
        $letters->whereNotNull('requested_action_confidence')
            ->whereNull('requested_action_reviewed_at')
            ->update(['requested_action' => null, 'requested_action_citation' => null, 'requested_action_confidence' => null]);
    }

    /**
     * What is wrong with a value of this kind, or an empty list.
     *
     * @param  array<string, mixed>  $value
     * @return list<string>
     */
    public static function problemsWithValue(string $key, array $value): array
    {
        $shape = LegalFactKey::documentShape($key);

        if ($shape === null) {
            return ['unknown:fact_key'];
        }

        $problems = [];

        foreach ($shape as $field) {
            if (trim((string) ($value[$field] ?? '')) === '') {
                $problems[] = 'required:'.$field;
            }
        }

        foreach (array_keys($value) as $field) {
            if (! in_array($field, $shape, true)) {
                $problems[] = 'unexpected:'.$field;
            }
        }

        if (isset($value['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value['date']) !== 1) {
            $problems[] = 'not_a_date:date';
        } elseif (isset($value['date']) && ! checkdate((int) substr((string) $value['date'], 5, 2), (int) substr((string) $value['date'], 8, 2), (int) substr((string) $value['date'], 0, 4))) {
            $problems[] = 'not_a_date:date';
        }

        if (isset($value['days']) && (filter_var($value['days'], FILTER_VALIDATE_INT) === false || (int) $value['days'] < 1)) {
            $problems[] = 'out_of_range:days';
        }

        if (isset($value['amount']) && StatedAmount::of((string) $value['amount'])?->isPositive() !== true) {
            $problems[] = 'out_of_range:amount';
        }

        if (isset($value['currency']) && preg_match('/^[A-Z]{3}$/', (string) $value['currency']) !== 1) {
            $problems[] = 'unknown:currency';
        }

        return $problems;
    }

    /**
     * An amount is written one way however it was typed, so that the same amount is the same value.
     *
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    private static function asKept(string $key, array $value): array
    {
        $amount = $key === LegalFactKey::DOCUMENT_AMOUNT ? StatedAmount::of($value['amount'] ?? null) : null;

        return $amount === null ? $value : [
            ...$value,
            'amount' => AmountsInText::plain($amount),
            'currency' => mb_strtoupper((string) ($value['currency'] ?? '')),
        ];
    }

    private function propose(LegalDocument $document, LegalDocumentExtraction $extraction): void
    {
        // Nobody has agreed to the words of a draft, so there is no date and no duty to take from them.
        if ($document->isADraft()) {
            return;
        }

        $text = $extraction->asText();
        $category = (string) $document->classification;

        $this->proposeValues($document, $extraction, $this->values->read($text, $category, self::homeCurrencyOf($document)));
        $this->proposeClauses($document, $extraction, $text, $category);
        $this->proposeExpiry($document);
    }

    /** What "dinar" or "$" on this paper most likely is: the money of its place, or else the company's own. */
    private static function homeCurrencyOf(LegalDocument $document): ?string
    {
        foreach ($document->jurisdiction?->lineage() ?? [] as $place) {
            if (trim((string) $place->currency_code) !== '') {
                return (string) $place->currency_code;
            }
        }

        return $document->legalEntity?->functional_currency;
    }

    /** @param  list<ProposedValue>  $read */
    private function proposeValues(LegalDocument $document, LegalDocumentExtraction $extraction, array $read): void
    {
        /** @var Collection<int, LegalEntityFact> $standing */
        $standing = LegalEntityFact::query()
            ->where('legal_document_id', $document->id)
            ->whereNull('superseded_by_id')
            ->get();

        $undecided = $standing->filter(static fn (LegalEntityFact $fact): bool => $fact->isProposal() && $fact->rejected_at === null);
        $decided = $standing->diff($undecided)
            ->map(static fn (LegalEntityFact $fact): string => ProposedValue::identityOf((string) $fact->fact_key, (array) $fact->value));

        // A value a person corrected is decided under what was read as well as under what they wrote.
        $corrected = LegalEntityFact::query()
            ->where('legal_document_id', $document->id)
            ->where('provenance', LegalFactKey::AI_PROPOSED)
            ->whereIn('superseded_by_id', $standing->where('provenance', LegalFactKey::VERIFIED)->modelKeys())
            ->get()
            ->map(static fn (LegalEntityFact $fact): string => ProposedValue::identityOf((string) $fact->fact_key, (array) $fact->value));

        $settled = $decided->merge($corrected)->flip();
        $replaced = [];

        foreach ($read as $value) {
            if ($settled->has($value->identity())) {
                continue;
            }

            $fact = LegalEntityFact::query()->create([
                'legal_entity_id' => (int) $document->legal_entity_id,
                'legal_document_id' => (int) $document->id,
                'legal_document_extraction_id' => (int) $extraction->id,
                'fact_key' => $value->key,
                'value' => $value->value,
                'provenance' => LegalFactKey::AI_PROPOSED,
                'confidence' => $value->confidence,
                ...$value->passage->columns(),
            ]);

            $replaced[$value->identity()] = (int) $fact->id;
        }

        foreach ($undecided as $old) {
            $successor = $replaced[ProposedValue::identityOf((string) $old->fact_key, (array) $old->value)] ?? null;

            // The new reading either says the same, and takes its place, or no longer says it.
            $successor === null ? $old->delete() : $old->forceFill(['superseded_by_id' => $successor])->save();
        }
    }

    private function proposeClauses(LegalDocument $document, LegalDocumentExtraction $extraction, DocumentText $text, string $category): void
    {
        LegalDocumentFinding::query()
            ->where('legal_document_id', $document->id)
            ->awaitingReview()
            ->delete();

        $settled = LegalDocumentFinding::query()
            ->where('legal_document_id', $document->id)
            ->get()
            ->mapWithKeys(static fn (LegalDocumentFinding $finding): array => [$finding->identity() => true]);

        foreach ($this->clauses->read($text, $category) as $finding) {
            if ($settled->has(LegalDocumentFinding::identityOf($finding->clause, $finding->passage?->words))) {
                continue;
            }

            LegalDocumentFinding::query()->create([
                'legal_entity_id' => (int) $document->legal_entity_id,
                'legal_document_id' => (int) $document->id,
                'legal_document_extraction_id' => (int) $extraction->id,
                'clause' => $finding->clause,
                'found' => $finding->passage !== null,
                ...($finding->passage?->columns() ?? []),
                'stated_on' => $finding->statedOn,
                'stated_days' => $finding->statedDays,
                'method' => ClauseReader::METHOD,
                'method_version' => ClauseReader::VERSION,
            ]);
        }
    }

    /**
     * Keep the unconfirmed expiry date on the document in step with what was read and still stands.
     *
     * Only where nobody recorded one and the paper states exactly one. A licence printing two
     * different end dates is a question for a person and not a choice for this class. A date that was
     * turned down, or that went with the file, is not left behind for somebody to confirm.
     */
    private function proposeExpiry(LegalDocument $document): void
    {
        $proposed = $document->expiry_provenance === LegalDocument::AI_PROPOSED;

        if (! DocumentCategory::expires((string) $document->classification) || ($document->expires_on !== null && ! $proposed)) {
            return;
        }

        $dates = LegalEntityFact::query()
            ->where('legal_document_id', $document->id)
            ->whereNull('superseded_by_id')
            ->whereNull('rejected_at')
            ->where('fact_key', LegalFactKey::DOCUMENT_DATE)
            ->where('value->kind', 'expires')
            ->get();

        $only = $dates->pluck('value.date')->unique()->count() === 1 ? $dates->first() : null;

        if ($only instanceof LegalEntityFact && $only->isProposal()) {
            $document->forceFill([
                'expires_on' => $only->value['date'],
                'expiry_provenance' => LegalDocument::AI_PROPOSED,
                'expiry_confidence' => $only->confidence,
                'expiry_citation' => self::cited($only),
            ])->save();
        } elseif ($proposed) {
            $document->forceFill([
                'expires_on' => null,
                'expiry_provenance' => null,
                'expiry_confidence' => null,
                'expiry_citation' => null,
            ])->save();
        }
    }

    /**
     * A confirmed value fills in the register where the register is empty.
     *
     * One act and not two: somebody who has just confirmed the expiry date on a licence should not
     * have to type it into the licence. What a person already recorded is never overwritten.
     */
    private function fillInTheRegister(LegalEntityFact $fact, User $by): void
    {
        $document = LegalDocument::query()->whereKey($fact->legal_document_id)->lockForUpdate()->first();

        if (! $document instanceof LegalDocument) {
            return;
        }

        $value = (array) $fact->value;
        $kind = (string) ($value['kind'] ?? '');
        $category = (string) $document->classification;

        if ($fact->fact_key === LegalFactKey::DOCUMENT_DATE && $kind === 'expires' && DocumentCategory::expires($category)
            && ($document->expires_on === null || $document->expiry_provenance === LegalDocument::AI_PROPOSED)) {
            $document->forceFill([
                'expires_on' => $value['date'],
                'expiry_provenance' => LegalDocument::VERIFIED,
                'expiry_confidence' => null,
                'expiry_citation' => self::cited($fact),
                'expiry_verified_by' => $by->id,
                'expiry_verified_at' => CarbonImmutable::now(),
            ]);
        }

        if ($fact->fact_key === LegalFactKey::DOCUMENT_DATE && in_array($kind, ['issued', 'dated'], true) && $document->issued_on === null) {
            $document->forceFill(['issued_on' => $value['date']]);
        }

        if ($fact->fact_key === LegalFactKey::DOCUMENT_IDENTIFIER && ($document->reference ?? '') === ''
            && (self::OWN_NUMBER[$category] ?? null) === $kind) {
            $document->forceFill(['reference' => $value['number']]);
        }

        if ($document->isDirty()) {
            $document->save();
        }
    }

    /** @return list<string> */
    private function problemsDeciding(LegalEntityFact $proposal, string $shown): array
    {
        if (! $this->entities->isGranted((int) $proposal->legal_entity_id)) {
            return ['unknown:legal_entity'];
        }

        if ($proposal->legal_document_id === null || ! $proposal->isProposal()
            || $proposal->rejected_at !== null || $proposal->superseded_by_id !== null) {
            return ['already_decided:value'];
        }

        $held = ProposedValue::identityOf((string) $proposal->fact_key, (array) $proposal->value);

        return hash_equals($held, $shown) ? [] : ['stale:value'];
    }

    /** "page 2, line 14", for the one column on the document that holds a place in words. */
    private static function cited(LegalEntityFact $fact): string
    {
        return ($fact->cited_page === null ? '' : 'page '.$fact->cited_page.', ').'line '.$fact->cited_line;
    }
}
