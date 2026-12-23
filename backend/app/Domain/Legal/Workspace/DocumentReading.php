<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Documents\DocumentExpiry;
use App\Domain\Legal\LegalFactKey;
use App\Models\LegalDocument;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which filed documents there are, and whether the words of one may be given to an assistant.
 *
 * A person who may open a document is a different question from a model that may read one. A page
 * never carries a document's words at all; an assistant needs them to answer "what does this
 * certificate say", and gets them only where all of these hold: the reader asking reaches the
 * company the file arrived under and may see who is named in documents, a person has said what the
 * document is, that kind does not exist to name people or counterparties, it is not privileged, and
 * the file was neither set aside by a scanner nor still waits for one. Anything else answers with the reason instead of the words.
 */
final class DocumentReading
{
    public const MOST_LISTED = 40;

    public const NOT_FOUND = 'not_found';

    public const COMPANY_NOT_REACHED = 'its_company_is_no_longer_reached';

    public const QUARANTINED = 'set_aside_by_a_scanner';

    public const AWAITS_A_SCAN = 'its_file_waits_for_a_scanner';

    /** For whoever may open it, on its page. A model is somebody else, and telling it is telling them. */
    public const PRIVILEGED = 'it_is_privileged';

    public const NAMES_NOT_PERMITTED = 'the_reader_may_not_see_who_is_named';

    public const KIND_NOT_CONFIRMED = 'nobody_confirmed_what_it_is';

    public const NAMES_PEOPLE = 'this_kind_names_people_or_counterparties';

    public const WORDS_DISCARDED = 'its_words_were_removed_when_its_retention_ended';

    public const NOT_READ = 'nothing_was_read_from_it';

    /**
     * Kinds whose words never reach a model, whoever is asking.
     *
     * Papers that exist to name somebody, and the ones a company is founded on: those list the
     * partners, their nationalities and their identity numbers. An authority's letter is not one of
     * them. What it asks for is what a reader wants explained, and the names in it are taken out.
     *
     * @var list<string>
     */
    public const NEVER_QUOTED = [
        DocumentCategory::CONTRACT,
        DocumentCategory::BANK_DOCUMENT,
        DocumentCategory::SHAREHOLDER_DOCUMENT,
        DocumentCategory::LEGAL_OPINION,
        DocumentCategory::INCORPORATION_DOCUMENT,
    ];

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly CompanyContext $companies,
        private readonly DocumentExpiry $expiry = new DocumentExpiry,
    ) {}

    /**
     * The current documents of the legal entities in scope, newest first.
     *
     * @return array{documents: list<array<string, mixed>>, total: int, withheld: int}
     */
    public function listed(User $reader): array
    {
        $current = fn (): Builder => LegalDocument::query()
            ->whereIn('legal_entity_id', $this->entities->ids())
            ->where('state', LegalDocument::ACTIVE);
        $reached = $current()
            ->where(fn (Builder $query): Builder => $query->whereNull('ai_attachment_id')
                ->orWhereHas('attachment', fn (Builder $file): Builder => $file->stillReadableWith($this->companies->grantedIds())));
        $total = (clone $reached)->count();

        return [
            'documents' => $reached->with(['attachment', 'latestExtraction', 'legalEntity'])->orderByDesc('id')->limit(self::MOST_LISTED)->get()
                ->map(fn (LegalDocument $document): array => $this->line($document, $reader))
                ->all(),
            'total' => $total,
            'withheld' => $current()->count() - $total,
        ];
    }

    /**
     * One document's latest reading, or why its words are not given.
     *
     * @return array{document: ?LegalDocument, reading: ?LegalDocumentExtraction, why: ?string}
     */
    public function words(int $id, User $reader): array
    {
        $document = LegalDocument::query()
            ->with(['attachment', 'latestExtraction'])
            ->whereIn('legal_entity_id', $this->entities->ids())
            ->find($id);

        if (! $document instanceof LegalDocument) {
            return ['document' => null, 'reading' => null, 'why' => self::NOT_FOUND];
        }

        $why = $this->refusal($document, $reader);

        return [
            'document' => $document,
            'reading' => $why === null ? $document->latestExtraction : null,
            'why' => $why,
        ];
    }

    /**
     * Everybody this document is known to name, so that they can be taken out before it leaves.
     *
     * The legal entity itself and each name read off the page, whatever became of the proposal: a
     * name a person rejected as a value is still a name in the text. Of an entity's two names the
     * one in the reader's language comes last, because the last one learned is the one put back.
     *
     * @return list<array{kind: string, id: int, name: string}>
     */
    public function namedIn(LegalDocument $document, bool $arabic): array
    {
        $entity = LegalEntity::query()->find($document->legal_entity_id);
        $names = $entity === null ? [] : [(string) $entity->name, (string) $entity->name_ar];
        $named = array_map(
            static fn (string $name): array => ['kind' => 'legal_entity', 'id' => (int) $entity?->id, 'name' => $name],
            array_values(array_filter($arabic ? $names : array_reverse($names))),
        );

        return [...$named, ...$this->partiesOf([(int) $document->id])];
    }

    /**
     * Each name read off these papers.
     *
     * @param  list<int>  $documents
     * @return list<array{kind: string, id: int, name: string}>
     */
    public function partiesOf(array $documents): array
    {
        if ($documents === []) {
            return [];
        }

        return LegalEntityFact::query()
            ->whereIn('legal_document_id', $documents)
            ->where('fact_key', LegalFactKey::DOCUMENT_PARTY)
            ->orderBy('id')
            ->get()
            ->map(static fn (LegalEntityFact $party): array => [
                'kind' => 'counterparty', 'id' => (int) $party->id, 'name' => trim((string) (((array) $party->value)['name'] ?? '')),
            ])
            ->filter(static fn (array $one): bool => $one['name'] !== '')
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function line(LegalDocument $document, User $reader): array
    {
        $expiry = $this->expiry->of($document);
        $why = $this->refusal($document, $reader);

        return [
            'document_id' => (int) $document->id,
            'legal_entity_id' => (int) $document->legal_entity_id,
            'kind' => (string) $document->classification,
            'kind_was_confirmed_by_a_person' => ! $document->classifiedByMachine(),
            'version' => (int) $document->version,
            'issued_on' => $document->issued_on?->toDateString(),
            'expires_on' => $document->expires_on?->toDateString(),
            'expiry_position' => $expiry['position'],
            // A date read by a machine is a suggestion until a person stands behind it.
            'expiry_was_confirmed_by_a_person' => $document->expiryIsAuthoritative(),
            'words_can_be_read' => $why === null,
            'why_not' => $why,
        ];
    }

    private function refusal(LegalDocument $document, User $reader): ?string
    {
        $file = $document->attachment;
        $reading = $document->latestExtraction;

        return match (true) {
            $file !== null && ! $file->stillReadableBy($this->companies->grantedIds()) => self::COMPANY_NOT_REACHED,
            $file !== null && $file->isQuarantined() => self::QUARANTINED,
            $file !== null && $file->awaitsAScan() => self::AWAITS_A_SCAN,
            $document->privileged_at !== null => self::PRIVILEGED,
            // Before the reasons somebody could settle: no answer about its kind brings the words back.
            $reading?->text_discarded_at !== null => self::WORDS_DISCARDED,
            in_array($document->classification, self::NEVER_QUOTED, true) => self::NAMES_PEOPLE,
            $document->classifiedByMachine(), $document->classification === DocumentCategory::UNCLASSIFIED => self::KIND_NOT_CONFIRMED,
            ! DocumentDisclosure::visibleTo($reader)->parties => self::NAMES_NOT_PERMITTED,
            $reading === null || trim((string) $reading->text) === '' => self::NOT_READ,
            default => null,
        };
    }
}
