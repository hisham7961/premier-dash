<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\Reading\Clause;
use App\Models\LegalDocument;
use App\Models\LegalDocumentFinding;
use Illuminate\Support\Collection;

/**
 * What the platform found in a contract, clause by clause, with where in the paper each one is.
 *
 * Whoever opens the contract's page may read its words there. They are not here for anybody: a
 * contract exists to name the other side and what was agreed with them, so what is handed over is
 * which clauses were looked for, which were found, on what page, and whether a person agreed. A
 * privileged paper is not reviewed here at all, because telling a model is telling somebody.
 */
final readonly class ContractReading
{
    public const NOT_A_CONTRACT = 'it_is_not_a_contract';

    public const PRIVILEGED = 'it_is_privileged';

    public const NOT_READ = 'nothing_was_read_from_it';

    public const SET_ASIDE = 'set_aside_by_a_scanner';

    public const AWAITS_A_SCAN = 'its_file_waits_for_a_scanner';

    public const A_DRAFT = 'it_is_a_draft';

    /** @var array<string, array{en: string, ar: string}> */
    public const WHY = [
        self::NOT_A_CONTRACT => ['en' => 'This document is not filed as a contract.', 'ar' => 'هذا المستند غير محفوظ بصفته عقداً.'],
        self::PRIVILEGED => ['en' => 'This contract is privileged, so nothing about it is given to an assistant.', 'ar' => 'هذا العقد مشمول بالسرية المهنية، فلا يُعطى شيء عنه لأي مساعد.'],
        self::NOT_READ => ['en' => 'Nothing has been read from this contract yet, so there are no clauses to review.', 'ar' => 'لم يُقرأ شيء من هذا العقد بعد، فلا بنود لمراجعتها.'],
        self::A_DRAFT => ['en' => 'This is the draft of a contract, which nobody has signed. Its clauses are on the draft\'s own page.', 'ar' => 'هذه مسودة عقد لم يوقّعه أحد، وبنودها في صفحة المسودة.'],
        self::SET_ASIDE => ['en' => 'A scanner set this file aside, so it was not read.', 'ar' => 'عزل الفاحص هذا الملف، فلم يُقرأ.'],
        self::AWAITS_A_SCAN => ['en' => 'This file is waiting for the virus check. Its clauses can be reviewed once that is done.', 'ar' => 'هذا الملف بانتظار فحص الفيروسات، ويمكن مراجعة بنوده بعد انتهائه.'],
    ];

    public function __construct(private LegalEntityContext $entities, private CompanyContext $companies) {}

    /** The contract, where this reader may open it, and null wherever they may not, whatever the reason. */
    public function find(int $id): ?LegalDocument
    {
        $document = LegalDocument::query()
            ->with(['attachment', 'latestExtraction'])
            ->whereIn('legal_entity_id', $this->entities->ids())
            ->find($id);

        return $document instanceof LegalDocument
            && ($document->attachment === null || $document->attachment->stillReadableBy($this->companies->grantedIds()))
                ? $document
                : null;
    }

    /** Why there is nothing to review, or null where there is. */
    public function refusal(LegalDocument $document): ?string
    {
        return match (true) {
            $document->privileged_at !== null => self::PRIVILEGED,
            $document->classification !== DocumentCategory::CONTRACT => self::NOT_A_CONTRACT,
            $document->isADraft() => self::A_DRAFT,
            $document->attachment?->isQuarantined() === true => self::SET_ASIDE,
            $document->attachment?->awaitsAScan() === true => self::AWAITS_A_SCAN,
            $document->latestExtraction === null => self::NOT_READ,
            default => null,
        };
    }

    /**
     * Every clause that was looked for, the ones worth a second look first.
     *
     * @return list<array{clause: string, label: array{en: string, ar: string}, found: bool, worth_a_look: bool, finding_id: ?int, page: ?int, line: ?int, section: ?string, stated_on: ?string, stated_days: ?int, review_state: ?string, obligation_id: ?int}>
     */
    public function clauses(LegalDocument $document): array
    {
        /** @var Collection<string, Collection<int, LegalDocumentFinding>> $found */
        $found = LegalDocumentFinding::query()
            ->where('legal_document_id', $document->id)
            ->where('review_state', '<>', LegalDocumentFinding::REJECTED)
            ->where(static fn ($query) => $query
                ->where('legal_document_extraction_id', $document->latestExtraction?->id)
                ->orWhere('review_state', LegalDocumentFinding::CONFIRMED))
            ->orderBy('id')
            ->get()
            ->groupBy('clause');
        $labels = Clause::labels();
        $lines = [];

        foreach (Clause::IN_A_CONTRACT as $clause) {
            $here = $found->get($clause, collect())->where('found', true);

            // Looked for and not found is a finding too, and it is not the same as not there.
            foreach ($here->isEmpty() ? [null] : $here as $one) {
                $lines[] = [
                    'clause' => $clause,
                    'label' => $labels[$clause],
                    'found' => $one !== null,
                    'worth_a_look' => $one !== null && Clause::isRisky($clause),
                    'finding_id' => $one === null ? null : (int) $one->id,
                    'page' => $one?->cited_page === null ? null : (int) $one->cited_page,
                    'line' => $one?->cited_line === null ? null : (int) $one->cited_line,
                    'section' => $one?->cited_section,
                    'stated_on' => $one?->stated_on?->toDateString(),
                    'stated_days' => $one?->stated_days === null ? null : (int) $one->stated_days,
                    'review_state' => $one?->review_state,
                    'obligation_id' => $one?->legal_obligation_id === null ? null : (int) $one->legal_obligation_id,
                ];
            }
        }

        usort($lines, static fn (array $a, array $b): int => [$b['worth_a_look'], $b['found']] <=> [$a['worth_a_look'], $a['found']]);

        return $lines;
    }
}
