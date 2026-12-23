<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Correspondence;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Documents\DocumentSearch;
use App\Models\Jurisdiction;
use App\Models\LegalCorrespondence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The inbox: what authorities have written, what we have written back, and what is due next.
 *
 * It keeps the rule {@see DocumentSearch} keeps. A plain list withholds a letter in place where the
 * reader has lost its company, so that nothing vanishes without a word. A search or a filter leaves
 * such a letter out and counts it, because a row coming back would say what was in it.
 */
final class CorrespondenceSearch
{
    public const PER_PAGE = 25;

    public const MAX_PER_PAGE = 100;

    /** How far ahead "due soon" looks: the fortnight in which the grade starts to rise. */
    public const SOON_DAYS = 14;

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<int>  $companyIds  the companies this reader reaches now
     * @return array{rows: Collection<int, LegalCorrespondence>, total: int, withheld: int, not_searched: int, without_words: int}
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

        if ($term !== '' && ! $disclosure->parties) {
            // Every word of a letter is masked for this reader, so there is none to look through.
            $notSearched = (clone $query)->count();
            $query->whereRaw('false');
        } elseif ($term !== '') {
            // A letter kept as a picture, or without its paper: only what a person wrote about it is searched.
            $withoutWords = (clone $query)
                ->whereRaw('NOT '.DocumentSearch::latestReading('legal_correspondence.legal_document_id', 'read.text IS NOT NULL'))
                ->count();
            $this->matching($query, $term);
        }

        $total = (clone $query)->count();

        self::nextFirst($query);

        return [
            'rows' => $query->withAnswered()->forPage($page, $perPage)->get(),
            'total' => $total,
            'withheld' => $withheld,
            'not_searched' => $notSearched,
            'without_words' => $withoutWords,
        ];
    }

    /**
     * What the inbox asks of somebody, over the letters this reader reaches, in one place or in all.
     *
     * @param  list<int>  $companyIds
     * @return array<string, int>
     */
    public function summary(array $companyIds, ?int $entityId = null, ?int $jurisdictionId = null): array
    {
        return array_map(static fn (Builder $letters): int => $letters->count(), $this->askingForSomething($companyIds, $entityId, $jurisdictionId));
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
        return DocumentSearch::countedForEach($entityIds, $this->askingForSomething($companyIds, null, $jurisdictionId), 'legal_correspondence.legal_entity_id');
    }

    /**
     * @param  list<int>  $companyIds
     * @return array<string, Builder<LegalCorrespondence>>
     */
    private function askingForSomething(array $companyIds, ?int $entityId, ?int $jurisdictionId): array
    {
        $letters = fn (): Builder => self::in($this->reached($entityId, $companyIds), $jurisdictionId);

        return [
            'total' => $letters(),
            'unanswered' => $letters()->unanswered(),
            'overdue' => ResponseDeadline::standing($letters(), ResponseDeadline::OVERDUE),
            'due_soon' => $this->within(ResponseDeadline::standing($letters(), ResponseDeadline::DUE), self::SOON_DAYS),
            'deadline_not_settled' => $this->deadlineOpen($letters()),
            'replies_in_preparation' => $letters()->beingWritten(),
        ];
    }

    /**
     * The letter to answer first: the one whose confirmed day is nearest, or furthest past.
     *
     * Asked over everything the reader reaches and not over a page, because what is most pressing
     * does not change with a filter. A place is what the whole page is about, and narrows this too.
     *
     * @param  list<int>  $companyIds
     */
    public function next(array $companyIds, ?int $entityId = null, ?int $jurisdictionId = null): ?LegalCorrespondence
    {
        $open = self::in($this->reached($entityId, $companyIds), $jurisdictionId)
            ->unanswered()
            ->whereNotNull('response_due_reviewed_at')
            ->whereNotNull('response_due_at');

        return self::nextFirst($open)->withAnswered()->first();
    }

    /**
     * What has to be answered next comes first. A date nobody confirmed does not, because it may
     * not be the date.
     *
     * @param  Builder<LegalCorrespondence>  $query
     * @return Builder<LegalCorrespondence>
     */
    private static function nextFirst(Builder $query): Builder
    {
        return $query
            ->orderByRaw('CASE WHEN legal_correspondence.response_due_reviewed_at IS NOT NULL
                AND legal_correspondence.response_due_at IS NOT NULL
                AND legal_correspondence.state NOT IN (?, ?)
                AND legal_correspondence.direction = ?
                AND NOT EXISTS (
                    SELECT 1 FROM legal_correspondence reply
                    JOIN legal_correspondence_events sent ON sent.legal_correspondence_id = reply.id AND sent.to_state = ?
                    WHERE reply.replies_to_id = legal_correspondence.id
                ) THEN legal_correspondence.response_due_at END ASC NULLS LAST', [
                ...CorrespondenceVocabulary::TERMINAL, CorrespondenceVocabulary::INCOMING, CorrespondenceVocabulary::SENT,
            ])
            ->orderByDesc('legal_correspondence.id');
    }

    /**
     * @param  Builder<LegalCorrespondence>  $letters
     * @return Builder<LegalCorrespondence>
     */
    private static function in(Builder $letters, ?int $jurisdictionId): Builder
    {
        return $jurisdictionId === null
            ? $letters
            : $letters->whereIn('legal_correspondence.jurisdiction_id', Jurisdiction::idsWithin($jurisdictionId));
    }

    /** @return Builder<LegalCorrespondence> */
    private function all(?int $entityId): Builder
    {
        return LegalCorrespondence::query()
            ->select('legal_correspondence.*')
            ->when($entityId !== null, static fn (Builder $query): Builder => $query->where('legal_correspondence.legal_entity_id', $entityId));
    }

    /**
     * What this reader reaches now: the entity by the scope, the letter's own company, and every
     * company the paper itself arrived under. For whoever was given the entity as a whole, its own
     * companies keep nothing back ({@see LegalEntityContext::givenWhole()}).
     *
     * @param  list<int>  $companyIds
     * @return Builder<LegalCorrespondence>
     */
    public function reached(?int $entityId, array $companyIds): Builder
    {
        $given = array_keys(app(LegalEntityContext::class)->givenWhole());

        return $this->all($entityId)
            ->where(static fn (Builder $either): Builder => $either
                ->whereNull('legal_correspondence.company_id')
                ->orWhereIn('legal_correspondence.company_id', $companyIds)
                ->orWhereExists(static fn (QueryBuilder $own): QueryBuilder => $own
                    ->from('legal_entity_companies as own')
                    ->whereColumn('own.legal_entity_id', 'legal_correspondence.legal_entity_id')
                    ->whereColumn('own.company_id', 'legal_correspondence.company_id')
                    ->where('own.link_state', 'verified')
                    ->whereIn('own.legal_entity_id', $given)))
            ->whereDoesntHave('document', static fn (Builder $paper): Builder => $paper
                ->whereNotNull('ai_attachment_id')
                ->whereDoesntHave('attachment', static fn (Builder $file): Builder => $file->stillReadableWith($companyIds)));
    }

    /**
     * @param  Builder<LegalCorrespondence>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<LegalCorrespondence>
     */
    private function narrow(Builder $query, array $filters): Builder
    {
        foreach (['direction', 'classification', 'severity', 'state', 'authority_id'] as $column) {
            if (isset($filters[$column])) {
                $query->where('legal_correspondence.'.$column, $filters[$column]);
            }
        }

        if (isset($filters['jurisdiction_id'])) {
            self::in($query, (int) $filters['jurisdiction_id']);
        }

        if (($filters['live'] ?? false) === true) {
            $query->live();
        }

        if (($filters['unanswered'] ?? false) === true) {
            $query->unanswered();
        }

        if (($filters['awaiting_review'] ?? false) === true) {
            $this->awaitingReview($query);
        }

        if (($filters['deadline_open'] ?? false) === true) {
            $this->deadlineOpen($query);
        }

        if (($filters['in_preparation'] ?? false) === true) {
            $query->beingWritten();
        }

        if (isset($filters['deadline'])) {
            ResponseDeadline::standing($query, (string) $filters['deadline']);
        }

        if (isset($filters['due_within_days'])) {
            // What is already late is the first thing somebody asking what is due needs to see.
            $this->within($query->unanswered(), (int) $filters['due_within_days']);
        }

        if (isset($filters['due_from']) || isset($filters['due_to'])) {
            $query->dueBetween((string) ($filters['due_from'] ?? '-infinity'), (string) ($filters['due_to'] ?? 'infinity'));
        }

        return $query;
    }

    /**
     * @param  Builder<LegalCorrespondence>  $query
     * @return Builder<LegalCorrespondence>
     */
    private function within(Builder $query, int $days): Builder
    {
        return $query
            ->whereNotNull('response_due_reviewed_at')
            ->whereRaw(
                LegalCorrespondence::DUE_ON.' <= (?::timestamptz AT TIME ZONE legal_correspondence.response_due_zone)::date + ?::int',
                [now()->toIso8601String(), $days],
            );
    }

    /**
     * Nobody has settled by when it is to be answered, or that it states no day.
     *
     * @param  Builder<LegalCorrespondence>  $query
     * @return Builder<LegalCorrespondence>
     */
    private function deadlineOpen(Builder $query): Builder
    {
        return $query->unanswered()->whereNull('response_due_reviewed_at');
    }

    /**
     * Something was read off the letter that nobody has settled.
     *
     * @param  Builder<LegalCorrespondence>  $query
     * @return Builder<LegalCorrespondence>
     */
    private function awaitingReview(Builder $query): Builder
    {
        return $query->unanswered()->where(static fn (Builder $either): Builder => $either
            ->whereNull('response_due_reviewed_at')
            ->orWhere(static fn (Builder $asked): Builder => $asked
                ->whereNotNull('requested_action')
                ->whereNull('requested_action_reviewed_at')));
    }

    /**
     * Keep the letters a term appears in, and say where in each it appeared.
     *
     * @param  Builder<LegalCorrespondence>  $query
     */
    private function matching(Builder $query, string $term): void
    {
        $pattern = DocumentSearch::pattern($term);

        $places = [
            'subject' => '(legal_correspondence.subject ~* ? OR legal_correspondence.subject_ar ~* ?)',
            'reference' => "coalesce(legal_correspondence.authority_reference, '') ~* ?",
            'demand' => "coalesce(legal_correspondence.requested_action, '') ~* ?",
            'text' => DocumentSearch::latestReading('legal_correspondence.legal_document_id', 'read.text ~* ?'),
        ];

        foreach ($places as $name => $sql) {
            $query->selectRaw($sql.' AS matched_'.$name, array_fill(0, substr_count($sql, '?'), $pattern));
        }

        $query->whereRaw('('.implode(' OR ', $places).')', array_fill(0, substr_count(implode('', $places), '?'), $pattern));
    }
}
