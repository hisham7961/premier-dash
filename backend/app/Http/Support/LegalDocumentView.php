<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Attachments\AttachmentView;
use App\Domain\Legal\Documents\Contracts\ContractStanding;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Documents\DocumentDuties;
use App\Domain\Legal\Documents\DocumentExpiry;
use App\Domain\Legal\Documents\DocumentLinks;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Domain\Legal\Documents\Reading\Clause;
use App\Domain\Legal\Modules\Evidence\ReliedOn;
use App\Models\AuditLog;
use App\Models\LegalDocument;
use App\Models\LegalDocumentDecision;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalDocumentFinding;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * A legal document as a page shows it, and whether this reader may have it at all.
 *
 * Shared by every route that answers with one, so that a document reached from the register, from a
 * letter that cites it or from an act done to it is gated and masked in one place.
 *
 * Two gates, both asked every time. The legal entity's scope finds the row. The second is here: a
 * file arrived under particular companies, and a reader who has since lost one of them has lost the
 * file, whatever they still hold of the entity.
 */
final class LegalDocumentView
{
    /** Everything a row reads; the presenter queries for nothing itself. */
    public const RELATIONS = ['attachment', 'jurisdiction:id,name,name_ar', 'authority:id,name,name_ar', 'legalEntity', 'draftedAs.text'];

    /** Opening the same page again within this long is one viewing of it. */
    private const ONE_VIEWING_MINUTES = 10;

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly DocumentRegister $register,
        private readonly DocumentLinks $links,
        private readonly DocumentDuties $duties,
        private readonly DocumentExpiry $expiry = new DocumentExpiry,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /**
     * Let the reader through to this document, or answer for them.
     *
     * A document of another legal person is not found, because that it exists is not theirs to learn.
     * One they have lost is refused with what may be said about it, on every route and not only on
     * the page: an act on a document is a way of finding out about it too.
     */
    public function admit(LegalEntity $entity, LegalDocument $document): void
    {
        abort_unless((int) $document->legal_entity_id === (int) $entity->id, 404);

        if (! $this->reaches($document)) {
            throw new HttpResponseException(response()->json(['data' => $this->withheld($document)], 403));
        }
    }

    /**
     * Whether the reader still reaches every company this file arrived under.
     *
     * What they are granted, and not what the page is narrowed to: an entity with two companies
     * would otherwise have its papers withheld from somebody looking at one of them, with a message
     * saying that access was lost when none was.
     */
    public function reaches(LegalDocument $document): bool
    {
        // A document with no stored original carries no company of its own, so the legal entity
        // grant is the whole gate. That is also the case for an entity with no company at all.
        return $document->ai_attachment_id === null || $document->stillReachedBy($this->companies->grantedIds());
    }

    /** Whether they could open the paper of this number, which is what naming it as proof of something costs. */
    public function opens(int $paper): bool
    {
        return $this->opened([$paper]) !== [];
    }

    /**
     * Of these numbers, the ones whose papers they could open.
     *
     * @param  list<int>  $papers
     * @return list<int>
     */
    public function opened(array $papers): array
    {
        return LegalDocument::query()->with('attachment:id,legal_entity_id,company_ids')
            ->whereKey($papers)->get(['id', 'legal_entity_id', 'ai_attachment_id'])
            ->filter($this->reaches(...))->map(static fn (LegalDocument $paper): int => (int) $paper->id)->values()->all();
    }

    /**
     * Whether this reader could take the file away themselves, which is what handing it to somebody
     * else costs.
     */
    public function mayHandOn(LegalDocument $document, User $reader): bool
    {
        return $this->reaches($document) && DocumentDisclosure::visibleTo($reader)->files && ContractStanding::lackedForPaper($reader, $document) === null;
    }

    /** @return array<string, mixed> */
    public function row(LegalDocument $document, User $reader, ?int $windowDays = null): array
    {
        $disclosure = DocumentDisclosure::visibleTo($reader);

        if (! $disclosure->reaches($document)) {
            return $this->withheld($document);
        }

        $shown = $disclosure->payload($document);

        return [
            ...$shown,
            // The paper of a draft says what the draft says, a price in it included.
            'may_download' => $shown['may_download'] && ContractStanding::lackedForPaper($reader, $document) === null,
            'jurisdiction' => self::named($document->jurisdiction),
            'authority' => self::named($document->authority),
            'expiry' => $this->expiry->of($document, null, $windowDays ?? DocumentExpiry::DEFAULT_WINDOW_DAYS),
        ];
    }

    /**
     * One document with everything known about it.
     *
     * @return array<string, mixed>
     */
    public function detail(LegalDocument $document, User $reader): array
    {
        $document->load([...self::RELATIONS, 'holder:id,name', 'privilegedBy:id,name']);

        $disclosure = DocumentDisclosure::visibleTo($reader);
        $arabic = app()->getLocale() === 'ar';
        $readings = LegalDocumentExtraction::query()->where('legal_document_id', $document->id)->orderByDesc('version')->get();
        $latest = $readings->first();
        $versions = $this->chain($document);

        return $this->row($document, $reader) + [
            'file' => match (true) {
                $document->attachment === null => null,
                $document->bytes_discarded_at !== null => self::removedFile($arabic),
                default => AttachmentView::asRecord($document->attachment, $arabic),
            },
            'legal_hold_by' => $document->holder?->name,
            'privilege' => $document->privileged_at === null ? null : [
                'reason' => $document->privilege_reason,
                'by' => $document->privilegedBy?->name,
                'at' => $document->privileged_at->toIso8601String(),
                'legal_case_id' => $document->privileged_for_case_id === null ? null : (int) $document->privileged_for_case_id,
            ],
            ...$this->decisions($document, $disclosure),
            'version_chain' => $versions,
            // The draft it is the paper of, which is where its words are changed and approved.
            'drafted_as' => $document->draftedAs === null ? null : [
                'id' => (int) $document->draftedAs->legal_contract_text_id,
                'version' => (int) $document->draftedAs->version,
            ],
            ...$this->redactions($document, $disclosure),
            'readings' => $readings->map($disclosure->reading(...))->all(),
            'values' => $this->values($document, $disclosure),
            'clauses' => $latest === null ? [] : $this->clauses($document, $latest, $disclosure),
            // Which kinds of passage the latest reading was searched for, so that a page can say
            // "looked for and not found" and never has to infer it from a gap.
            'clauses_looked_for' => $latest?->text === null && $latest?->text_discarded_at === null
                ? []
                : Clause::lookedForIn((string) $document->classification),
            'renewal' => ($renewal = $this->duties->renewalOf($document)) === null ? null : [
                'obligation_id' => (int) $renewal->id,
                'due_on' => $renewal->due_on?->toDateString(),
            ],
            'links' => $this->links->of($document, $disclosure),
            'relied_on_for' => ReliedOn::across(array_column($versions, 'id'), $reader),
            'same_file_as' => $this->mentions($this->register->sameFileAs($document), $reader),
            'access_history' => $this->history($document),
        ];
    }

    /**
     * The account of a file that its retention has removed.
     *
     * Whether it could be read or was scanned is no longer the news about it, and advice on opening
     * it would send a reader looking for a file that is not there.
     *
     * @return array{state: string, readable: bool, sentence: string, warnings: list<string>, unread: list<string>, remarks: list<string>, scan: null}
     */
    private static function removedFile(bool $arabic): array
    {
        return [
            'state' => 'removed',
            'readable' => false,
            'sentence' => $arabic
                ? 'ذهب معه ما قُرئ منه وكل ما لم يؤكّده أحد، وبقي هذا السجل.'
                : 'What was read from it went with it, and so did whatever nobody had confirmed. This record stays.',
            'warnings' => [],
            'unread' => [],
            'remarks' => [],
            'scan' => null,
        ];
    }

    /**
     * What was decided about keeping it that the document itself no longer says: the holds that have
     * ended, the latest first, and who took it out of use. The hold that stands is on the document.
     *
     * @return array{retirement: array<string, mixed>|null, past_holds: list<array<string, mixed>>}
     */
    private function decisions(LegalDocument $document, DocumentDisclosure $disclosure): array
    {
        $decisions = LegalDocumentDecision::query()->where('legal_document_id', $document->id)->with('decider:id,name')->orderBy('id')->get();
        [$retirements, $holds] = $decisions->partition('decision', LegalDocumentDecision::RETIRED);
        $past = [];
        $standing = null;

        foreach ($holds as $decision) {
            $lifts = $decision->decision === LegalDocumentDecision::HOLD_LIFTED;

            if ($standing !== null) {
                $past[] = [
                    'placed' => $disclosure->decision($standing),
                    // Nobody lifted the one that another hold took the place of.
                    'lifted' => $lifts ? $disclosure->decision($decision) : null,
                    'ended_at' => $decision->decided_at?->toIso8601String(),
                ];
            }

            $standing = $lifts ? null : $decision;
        }

        $retired = $document->state === LegalDocument::RETIRED ? $retirements->last() : null;

        return [
            'retirement' => $retired === null ? null : $disclosure->decision($retired),
            'past_holds' => array_reverse($past),
        ];
    }

    /**
     * What it was made from by taking passages out, and the copies made from it the same way. What was
     * taken out is on record nowhere, only how much and of what kind.
     *
     * @return array{redacted_from: array<string, mixed>|null, redacted_copies: list<array<string, mixed>>, may_be_redacted: bool}
     */
    private function redactions(LegalDocument $document, DocumentDisclosure $disclosure): array
    {
        // Null as well where the source is one this reader may not know of.
        $source = $document->redacted_from_id === null ? null : $document->redactedFrom()->with('attachment')->first();
        $what = (array) $document->redaction;

        return [
            'redacted_from' => $document->redacted_from_id === null ? null : [
                'document' => $source === null || ! $this->reaches($source) ? null : $disclosure->mention($source),
                'sha256' => $document->redacted_from_sha256,
                'passages' => (int) ($what['passages'] ?? 0),
                'places' => (int) ($what['places'] ?? 0),
                'kinds' => array_map(static fn (string $kind, int $count): array => [
                    'key' => $kind, 'count' => $count, ...Words::name(RoomView::WORDS.'.redacted.kinds.'.$kind),
                ], array_keys((array) ($what['kinds'] ?? [])), array_values((array) ($what['kinds'] ?? []))),
                // Why something was taken out says who or what it was about.
                'reason' => $disclosure->parties || ($what['reason'] ?? null) === null ? $what['reason'] ?? null : DocumentDisclosure::MASK,
            ],
            'redacted_copies' => $document->redactedCopies()->with('attachment')->orderByDesc('id')->get()
                ->filter(fn (LegalDocument $copy): bool => $this->reaches($copy))
                ->map(static fn (LegalDocument $copy): array => $disclosure->mention($copy) + ['made_at' => $copy->created_at?->toIso8601String()])
                ->values()->all(),
            'may_be_redacted' => $disclosure->files && ! $document->bytesAreGone(),
        ];
    }

    /**
     * What a reader who has lost the scope sees. An allowlist of what is safe to keep.
     *
     * Built by naming what may go out rather than by removing what may not. A denylist once
     * returned a file's original name in the very answer meant to withhold it.
     *
     * @return array<string, mixed>
     */
    public function withheld(LegalDocument $document): array
    {
        return [
            'id' => (int) $document->id,
            'legal_entity_id' => (int) $document->legal_entity_id,
            'state' => LegalDocument::WITHHELD_STATE,
            'withheld' => true,
            'reason' => 'This document belongs to a company you no longer reach.',
            'reason_ar' => 'ينتمي هذا المستند إلى شركة لم تعد تصل إليها.',
        ];
    }

    /**
     * The other documents holding this same file, as this reader may be told of them.
     *
     * One they have lost is left out: that it exists would be the disclosure.
     *
     * @param  iterable<LegalDocument>  $others
     * @return list<array<string, mixed>>
     */
    public function mentions(iterable $others, User $reader): array
    {
        $disclosure = DocumentDisclosure::visibleTo($reader);

        return collect($others)
            ->filter($this->reaches(...))
            ->map($disclosure->mention(...))
            ->values()
            ->all();
    }

    /**
     * Note that somebody opened the page, once for each time they came to it.
     *
     * A refresh is not a second viewing, and a history of forty of them would hide the one a reader
     * is looking for.
     */
    public function viewed(LegalDocument $document, User $reader): void
    {
        $recently = AuditLog::query()
            ->where('action', 'legal.document.viewed')
            ->where('subject_type', LegalDocument::class)
            ->where('subject_id', (string) $document->id)
            ->where('user_id', $reader->id)
            ->where('created_at', '>=', CarbonImmutable::now()->subMinutes(self::ONE_VIEWING_MINUTES))
            ->exists();

        if (! $recently) {
            $this->audit->log('legal.document.viewed', $document, [], ['legal_entity_id' => (int) $document->legal_entity_id], $reader);
        }
    }

    /**
     * Every version of this paper, oldest first, by number and not by name.
     *
     * Walked to both ends, because the version somebody opened may be neither. Titles are left to
     * each document's own page, where they are masked by the rule for that version.
     *
     * @return list<array<string, mixed>>
     */
    private function chain(LegalDocument $document): array
    {
        $columns = ['id', 'legal_entity_id', 'version', 'state', 'superseded_at', 'supersedes_id', 'superseded_by_id', 'created_at'];
        $of = static fn (?int $id): ?LegalDocument => $id === null ? null : LegalDocument::query()
            ->where('legal_entity_id', $document->legal_entity_id)
            ->whereKey($id)
            ->first($columns);

        $versions = [$document];

        // A chain is a line and cannot loop, because a version is replaced once. The bound is there
        // so that a damaged row costs a short list and not a hung request.
        while (count($versions) < 200 && ($earlier = $of($versions[0]->supersedes_id)) !== null) {
            array_unshift($versions, $earlier);
        }

        while (count($versions) < 200 && ($later = $of($versions[count($versions) - 1]->superseded_by_id)) !== null) {
            $versions[] = $later;
        }

        return array_map(static fn (LegalDocument $row): array => [
            'id' => (int) $row->id,
            'version' => (int) $row->version,
            'state' => (string) $row->state,
            'recorded_at' => $row->created_at?->toIso8601String(),
            'superseded_at' => $row->superseded_at?->toIso8601String(),
        ], $versions);
    }

    /** @return list<array<string, mixed>> */
    private function values(LegalDocument $document, DocumentDisclosure $disclosure): array
    {
        return LegalEntityFact::query()
            ->where('legal_document_id', $document->id)
            ->whereNull('superseded_by_id')
            ->with(['extraction:id,version', 'verifiedBy:id,name', 'rejectedBy:id,name'])
            ->orderBy('cited_page')
            ->orderBy('cited_line')
            ->orderBy('id')
            ->get()
            ->map(static fn (LegalEntityFact $fact): array => $disclosure->value($fact, $document))
            ->all();
    }

    /**
     * What a person has settled, and what the latest reading put forward.
     *
     * @return list<array<string, mixed>>
     */
    private function clauses(LegalDocument $document, LegalDocumentExtraction $latest, DocumentDisclosure $disclosure): array
    {
        return LegalDocumentFinding::query()
            ->where('legal_document_id', $document->id)
            ->where(static fn ($either) => $either
                ->where('legal_document_extraction_id', $latest->id)
                ->orWhere('review_state', '<>', LegalDocumentFinding::PROPOSED))
            ->with(DocumentDisclosure::CLAUSE_WITH)
            ->orderByDesc('found')
            ->orderBy('cited_page')
            ->orderBy('cited_line')
            ->orderBy('id')
            ->get()
            ->map(static fn (LegalDocumentFinding $finding): array => $disclosure->clause($finding, $document))
            ->all();
    }

    /**
     * What happened to this document: the act, who did it and when.
     *
     * The audit row's own context is not repeated. It carries hashes and classifications, and a
     * history on a page is a list of acts and not a second way to read the audit log.
     *
     * @return list<array<string, mixed>>
     */
    private function history(LegalDocument $document): array
    {
        return AuditLog::query()
            ->where('subject_type', LegalDocument::class)
            ->where('subject_id', (string) $document->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'action', 'actor_label', 'created_at'])
            ->map(static fn (AuditLog $row): array => [
                'action' => (string) $row->action,
                'actor' => $row->actor_label,
                'at' => $row->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /** @return array{id: int, name: string, name_ar: ?string}|null */
    private static function named(mixed $row): ?array
    {
        return $row === null ? null : [
            'id' => (int) $row->id,
            'name' => (string) $row->name,
            'name_ar' => $row->name_ar === null ? null : (string) $row->name_ar,
        ];
    }
}
