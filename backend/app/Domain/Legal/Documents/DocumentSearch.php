<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents;

use App\Domain\Legal\LegalFactKey;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalDocumentFinding;
use App\Models\LegalEntityFact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finding a document by what it is called, what it is, and what it says.
 *
 * ## What a search may not reveal
 *
 * A list withholds a document in place, because a contract that vanished would read as a business
 * with no contracts. A search cannot do that: the row coming back at all says the word was in it.
 * So a document whose company the reader has lost is never matched, and one whose words the reader
 * may not see is left out of the words that are searched, and counted, so the screen can say that
 * the answer does not cover it.
 *
 * Every filter behaves the same way. Narrowing a list to contracts and getting back a withheld row
 * would have told the reader that the withheld document is a contract.
 */
final class DocumentSearch
{
    public const PER_PAGE = 25;

    public const MAX_PER_PAGE = 100;

    /**
     * Letters Arabic writes more than one way, and digits written in three sets. Any one of a group
     * finds the others, whichever of them was typed.
     */
    private const SAME = [
        'اأإآٱ', 'يىئ', 'هة', 'وؤ',
        '0٠۰', '1١۱', '2٢۲', '3٣۳', '4٤۴', '5٥۵', '6٦۶', '7٧۷', '8٨۸', '9٩۹',
    ];

    public function __construct(private readonly DocumentExpiry $expiry = new DocumentExpiry) {}

    /**
     * One page of documents.
     *
     * `narrowed` says whether the rows were filtered. When they were not, a document the reader has
     * lost is among them and the caller withholds it in place.
     *
     * @param  array<string, mixed>  $filters
     * @param  list<int>  $companyIds  the companies this reader reaches now
     * @return array{rows: Collection<int, LegalDocument>, total: int, withheld: int, not_searched: int, without_words: int, narrowed: bool}
     */
    public function page(
        array $filters,
        DocumentDisclosure $disclosure,
        array $companyIds,
        ?int $entityId = null,
        int $page = 1,
        int $perPage = self::PER_PAGE,
    ): array {
        $filters = array_filter($filters, static fn (mixed $value): bool => $value !== null && $value !== '');
        $term = trim((string) ($filters['q'] ?? ''));

        $all = $this->all($entityId);
        $withheld = (clone $all)->count() - $this->reached($entityId, $companyIds)->count();
        $query = $filters === [] ? $all : $this->narrow($this->reached($entityId, $companyIds), $filters);
        [$notSearched, $withoutWords] = [0, 0];

        if ($term !== '') {
            if (! $disclosure->parties) {
                $notSearched = (clone $query)->where(self::wordsAreMasked(...))->count();
                $query->whereNot(self::wordsAreMasked(...));
            }

            // A picture nobody read, or a file since removed. Finding nothing among those is not the
            // same as it being in none of them.
            $withoutWords = (clone $query)->whereRaw('NOT '.self::latestReading('legal_documents.id', 'read.text IS NOT NULL'))->count();

            $this->matching($query, $term);
        }

        $total = (clone $query)->count();

        $query
            ->selectSub(self::proposedValues()->selectRaw('count(*)'), 'values_to_check')
            ->selectSub(self::unreviewedClauses()->selectRaw('count(*)'), 'clauses_to_check');

        isset($filters['expiry']) || isset($filters['expiring_within_days'])
            ? $query->orderBy('legal_documents.expires_on')
            : $query->orderByDesc('legal_documents.id');

        return [
            'rows' => $query->orderByDesc('legal_documents.id')->forPage($page, $perPage)->get(),
            'total' => $total,
            'withheld' => $withheld,
            'not_searched' => $notSearched,
            'without_words' => $withoutWords,
            'narrowed' => $filters !== [],
        ];
    }

    /**
     * How many documents ask for something, over the ones this reader reaches, in one place or in all.
     *
     * @param  list<int>  $companyIds
     * @return array<string, int>
     */
    public function summary(array $companyIds, ?int $entityId = null, ?int $jurisdictionId = null): array
    {
        return array_map(static fn (Builder $papers): int => $papers->count(), $this->askingForSomething($companyIds, $entityId, $jurisdictionId));
    }

    /**
     * The same, entity by entity. No figure is given for several together.
     *
     * @param  list<int>  $entityIds
     * @param  list<int>  $companyIds
     * @return array<int, array<string, int>> by the number of the entity
     */
    public function summaryOfEach(array $entityIds, array $companyIds, ?int $jurisdictionId = null): array
    {
        return self::countedForEach($entityIds, $this->askingForSomething($companyIds, null, $jurisdictionId), 'legal_documents.legal_entity_id');
    }

    /**
     * What each of several questions counts for each entity. One nothing was found for has a nought.
     *
     * @param  list<int>  $entityIds
     * @param  array<string, Builder<*>>  $asked
     * @return array<int, array<string, int>>
     */
    public static function countedForEach(array $entityIds, array $asked, string $entity): array
    {
        $each = array_fill_keys($entityIds, array_fill_keys(array_keys($asked), 0));

        foreach ($asked as $name => $rows) {
            foreach ($rows->toBase()->select($entity)->selectRaw('count(*) as counted')->whereIn($entity, $entityIds)->groupBy($entity)->pluck('counted', 'legal_entity_id') as $id => $count) {
                $each[(int) $id][$name] = (int) $count;
            }
        }

        return $each;
    }

    /**
     * @param  list<int>  $companyIds
     * @return array<string, Builder<LegalDocument>>
     */
    private function askingForSomething(array $companyIds, ?int $entityId, ?int $jurisdictionId): array
    {
        $papers = fn (): Builder => $this->reached($entityId, $companyIds)->when(
            $jurisdictionId !== null,
            static fn (Builder $query): Builder => $query->whereIn('legal_documents.jurisdiction_id', Jurisdiction::idsWithin((int) $jurisdictionId)),
        );
        $current = static fn (): Builder => $papers()->where('legal_documents.state', LegalDocument::ACTIVE);

        return [
            'total' => $papers(),
            'current' => $current(),
            'lapsed' => $this->expiry->standing($current()->withAuthoritativeExpiry(), DocumentExpiry::LAPSED),
            'lapsing' => $this->expiry->standing($current()->withAuthoritativeExpiry(), DocumentExpiry::LAPSING),
            'awaiting_review' => self::awaitingReview($current()),
            'on_hold' => $papers()->where('legal_documents.legal_hold', true),
        ];
    }

    /** @return Builder<LegalDocument> */
    private function all(?int $entityId): Builder
    {
        return LegalDocument::query()
            ->select('legal_documents.*')
            ->when($entityId !== null, static fn (Builder $query): Builder => $query->where('legal_documents.legal_entity_id', $entityId));
    }

    /**
     * What this reader reaches now: the entity by the scope, and every company the file arrived under.
     *
     * @param  list<int>  $companyIds
     * @return Builder<LegalDocument>
     */
    private function reached(?int $entityId, array $companyIds): Builder
    {
        return $this->all($entityId)->where(static fn (Builder $either): Builder => $either
            ->whereNull('legal_documents.ai_attachment_id')
            ->orWhereHas('attachment', static fn (Builder $files): Builder => $files->stillReadableWith($companyIds)));
    }

    /**
     * @param  Builder<LegalDocument>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<LegalDocument>
     */
    private function narrow(Builder $query, array $filters): Builder
    {
        foreach (['classification', 'state', 'authority_id'] as $column) {
            if (isset($filters[$column])) {
                $query->where('legal_documents.'.$column, $filters[$column]);
            }
        }

        if (isset($filters['jurisdiction_id'])) {
            $query->whereIn('legal_documents.jurisdiction_id', Jurisdiction::idsWithin((int) $filters['jurisdiction_id']));
        }

        if (isset($filters['held'])) {
            $query->where('legal_documents.legal_hold', (bool) $filters['held']);
        }

        if (($filters['authoritative_expiry'] ?? false) === true) {
            $query->withAuthoritativeExpiry();
        }

        if (($filters['awaiting_review'] ?? false) === true) {
            self::awaitingReview($query);
        }

        foreach (['issued' => 'issued_on', 'expires' => 'expires_on'] as $name => $column) {
            $query
                ->when($filters[$name.'_from'] ?? null, static fn (Builder $q, string $day): Builder => $q->where('legal_documents.'.$column, '>=', $day))
                ->when($filters[$name.'_to'] ?? null, static fn (Builder $q, string $day): Builder => $q->where('legal_documents.'.$column, '<=', $day));
        }

        $window = (int) ($filters['expiring_within_days'] ?? DocumentExpiry::DEFAULT_WINDOW_DAYS);

        if (isset($filters['expiry'])) {
            $this->expiry->standing($query, (string) $filters['expiry'], $window);
        } elseif (isset($filters['expiring_within_days'])) {
            // What has ended already is the first thing somebody asking what is about to end needs.
            $query->where(fn (Builder $either): Builder => $either
                ->where(fn (Builder $q): Builder => $this->expiry->standing($q, DocumentExpiry::LAPSED, $window))
                ->orWhere(fn (Builder $q): Builder => $this->expiry->standing($q, DocumentExpiry::LAPSING, $window)));
        }

        return $query;
    }

    /**
     * Keep the documents a term appears in, and say where in each it appeared.
     *
     * Where, and not the words around it: a result list is not a way to read a document.
     *
     * @param  Builder<LegalDocument>  $query
     */
    private function matching(Builder $query, string $term): void
    {
        $pattern = self::pattern($term);

        $named = '(legal_documents.title ~* ? OR legal_documents.title_ar ~* ?)';
        $referred = "coalesce(legal_documents.reference, '') ~* ?";
        $said = self::latestReading('legal_documents.id', 'read.text ~* ?');
        // What a person wrote in place of a misread value is not in the text, so it is asked for here.
        $confirmed = 'EXISTS (SELECT 1 FROM legal_entity_facts stated WHERE stated.legal_document_id = legal_documents.id'
            ." AND stated.provenance = 'verified' AND stated.superseded_by_id IS NULL"
            ." AND coalesce(stated.value->>'number', stated.value->>'name', '') ~* ?)";

        $query
            ->selectRaw($named.' AS matched_title', [$pattern, $pattern])
            ->selectRaw($referred.' AS matched_reference', [$pattern])
            ->selectRaw($said.' AS matched_text', [$pattern])
            ->selectRaw($confirmed.' AS matched_value', [$pattern])
            ->whereRaw('('.implode(' OR ', [$named, $referred, $said, $confirmed]).')', array_fill(0, 5, $pattern));
    }

    /**
     * Whether the last reading of the document named by a column satisfies a condition on `read`.
     *
     * The last one only: an earlier reading may have misread a word that a better one corrected.
     */
    public static function latestReading(string $document, string $satisfies): string
    {
        return 'EXISTS (SELECT 1 FROM legal_document_extractions read WHERE read.legal_document_id = '.$document
            .' AND '.$satisfies.' AND read.version = (SELECT max(latest.version) FROM legal_document_extractions latest'
            .' WHERE latest.legal_document_id = '.$document.'))';
    }

    /**
     * A search term as a pattern that finds it however it was written.
     *
     * A letter written with a hamza in one place and without it in another is the same name to the
     * person looking for it, and so is a number in either set of digits. Everything else in the term
     * is taken literally: a reference with a full stop in it is not a pattern.
     */
    public static function pattern(string $term): string
    {
        $pattern = '';

        foreach (mb_str_split(trim(preg_replace('/\s+/u', ' ', $term) ?? $term)) as $letter) {
            // Whole characters, so looking for one's bytes in a group finds only that character.
            $same = array_values(array_filter(self::SAME, static fn (string $group): bool => str_contains($group, $letter)))[0] ?? null;

            $pattern .= match (true) {
                $same !== null => '['.$same.']',
                // Lines break where the page did, so a space matches any run of white space.
                $letter === ' ' => '\s+',
                preg_match('/[\p{L}\p{N}]/u', $letter) === 1 => $letter,
                default => '\\'.$letter,
            };
        }

        return $pattern;
    }

    /** @param  Builder<LegalDocument>  $query */
    private static function wordsAreMasked(Builder $query): void
    {
        $query
            ->whereIn('legal_documents.classification', [...DocumentCategory::NAMES_A_PARTY, DocumentCategory::UNCLASSIFIED])
            ->orWhereNotNull('legal_documents.classification_method');
    }

    /**
     * Something was read out of it, or guessed about it, that nobody has settled.
     *
     * @param  Builder<LegalDocument>  $query
     * @return Builder<LegalDocument>
     */
    private static function awaitingReview(Builder $query): Builder
    {
        return $query->where(static fn (Builder $either): Builder => $either
            ->where(static fn (Builder $kind): Builder => $kind
                ->whereNotNull('legal_documents.classification_method')
                ->whereNull('legal_documents.bytes_discarded_at'))
            ->orWhereExists(self::proposedValues()->selectRaw('1'))
            ->orWhereExists(self::unreviewedClauses()->selectRaw('1')));
    }

    /** @return Builder<LegalEntityFact> what was read out of one document and nobody has settled */
    private static function proposedValues(): Builder
    {
        return LegalEntityFact::query()
            ->whereColumn('legal_entity_facts.legal_document_id', 'legal_documents.id')
            ->where('provenance', LegalFactKey::AI_PROPOSED)
            ->whereNull('superseded_by_id')
            ->whereNull('rejected_at');
    }

    /**
     * The passages of one document nobody has agreed with or refused.
     *
     * A clause that was looked for and not found is kept on record and asks nothing of anybody:
     * there is no passage to agree with.
     *
     * @return Builder<LegalDocumentFinding>
     */
    private static function unreviewedClauses(): Builder
    {
        return LegalDocumentFinding::query()
            ->whereColumn('legal_document_findings.legal_document_id', 'legal_documents.id')
            ->where('found', true)
            ->awaitingReview();
    }

    /** How many things about a document of {@see page()} are waiting for a person. */
    public static function toCheck(LegalDocument $document): int
    {
        return ($document->kindAwaitsAPerson() ? 1 : 0)
            + (int) $document->getAttribute('values_to_check')
            + (int) $document->getAttribute('clauses_to_check');
    }
}
