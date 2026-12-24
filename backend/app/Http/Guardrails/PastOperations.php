<?php

declare(strict_types=1);

namespace App\Http\Guardrails;

use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Legal\Closing\ClosingWorkspace;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Guardrails\GuardrailGate;
use App\Domain\Legal\Guardrails\PastOperation;
use App\Models\AiMessage;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\ClosingPeriod;
use App\Models\LegalCorrespondenceEvent;
use App\Models\ReportExport;
use Carbon\CarbonImmutable;

/**
 * What was really done here lately, gathered from wherever each kind of thing is written down.
 *
 * Every read is bounded by the companies and legal entities it is given, which are the reader's
 * own selection: a dry run over another company's work would be a way to read it. Nobody's name is
 * taken from any of it.
 *
 * What the assistant looked up is counted and never listed. A conversation belongs to the person
 * who had it, and in a small office "the assistant read the tax figures at 09:14" names somebody.
 */
final class PastOperations
{
    /** Per kind, newest first. More than one answer weighs, so that the count left out is honest. */
    private const READ = 2000;

    /**
     * @param  list<int>  $companyIds
     * @param  list<int>  $legalEntityIds
     * @param  list<string>|null  $operations
     * @return list<PastOperation> newest first
     */
    public function since(CarbonImmutable $from, array $companyIds, array $legalEntityIds, ?array $operations = null): array
    {
        $found = [];

        foreach ($operations ?? GuardedOperation::keys() as $operation) {
            $found = [...$found, ...match ($operation) {
                GuardedOperation::EXPORT => $this->exports($from, $companyIds, $legalEntityIds),
                GuardedOperation::APPROVAL => $this->approvals($from, $companyIds, $legalEntityIds),
                GuardedOperation::DRAFT => $this->drafts($from, $legalEntityIds),
                GuardedOperation::TOOL_CALL => $this->lookups($from, $companyIds, $legalEntityIds),
                GuardedOperation::CLOSING => $this->closing($from, $companyIds, $legalEntityIds, ClosingWorkspace::STATE_MOVED),
                GuardedOperation::REOPENING => $this->closing($from, $companyIds, $legalEntityIds, ClosingWorkspace::REOPENED),
                default => [],
            }];
        }

        usort($found, static fn (PastOperation $a, PastOperation $b): int => $b->at <=> $a->at);

        return $found;
    }

    /**
     * A file about a legal entity alone names no company, and is about somebody all the same.
     *
     * @param  list<int>  $companyIds
     * @param  list<int>  $legalEntityIds
     * @return list<PastOperation>
     */
    private function exports(CarbonImmutable $from, array $companyIds, array $legalEntityIds): array
    {
        $found = [];

        $rows = ReportExport::query()
            ->where('created_at', '>=', $from)
            ->whereNotIn('status', [ReportExport::FAILED, ReportExport::CANCELLED])
            ->latest('created_at')
            ->latest('id')
            ->limit(self::READ)
            ->get(['id', 'report_key', 'format', 'filters', 'created_at']);

        foreach ($rows as $row) {
            $covered = array_map(intval(...), (array) ($row->filters['companies'] ?? []));
            $companies = array_values(array_intersect($covered, $companyIds));
            $entities = array_values(array_intersect($row->legalEntityIds(), $legalEntityIds));

            if (($companies === [] && $entities === []) || $row->created_at === null) {
                continue;
            }

            $found[] = new PastOperation(
                operation: GuardedOperation::EXPORT,
                at: CarbonImmutable::instance($row->created_at),
                companyIds: $companies,
                legalEntityIds: $entities,
                subjectKey: 'report:'.$row->report_key,
                summary: ['report' => (string) $row->report_key, 'format' => (string) $row->format],
            );
        }

        return $found;
    }

    /**
     * Read through the approvals' own scope as well, which is the reader's.
     *
     * @param  list<int>  $companyIds
     * @param  list<int>  $legalEntityIds
     * @return list<PastOperation>
     */
    private function approvals(CarbonImmutable $from, array $companyIds, array $legalEntityIds): array
    {
        $found = [];

        $rows = Approval::query()
            ->approved()
            ->where(static fn ($whose) => $whose
                ->whereIn('company_id', $companyIds)
                ->orWhereIn('legal_entity_id', $legalEntityIds))
            ->where('decided_at', '>=', $from)
            ->latest('decided_at')
            ->latest('id')
            ->limit(self::READ)
            ->get();

        foreach ($rows as $row) {
            if (! GuardrailGate::coversApproval($row) || $row->decided_at === null) {
                continue;
            }

            $found[] = new PastOperation(
                operation: GuardedOperation::APPROVAL,
                at: CarbonImmutable::instance($row->decided_at),
                companyIds: $row->company_id === null ? [] : [(int) $row->company_id],
                legalEntityIds: $row->legal_entity_id === null ? [] : [(int) $row->legal_entity_id],
                subjectKey: 'approval:'.$row->id,
                summary: ['approval' => (int) $row->id, 'approved_operation' => (string) $row->operation],
            );
        }

        return $found;
    }

    /**
     * @param  list<int>  $legalEntityIds
     * @return list<PastOperation>
     */
    private function drafts(CarbonImmutable $from, array $legalEntityIds): array
    {
        return LegalCorrespondenceEvent::query()
            ->whereIn('legal_entity_id', $legalEntityIds)
            ->where('to_state', CorrespondenceVocabulary::APPROVED)
            ->where('acted_at', '>=', $from)
            ->latest('acted_at')
            ->latest('id')
            ->limit(self::READ)
            ->get(['id', 'legal_correspondence_id', 'legal_entity_id', 'acted_at'])
            ->map(static fn (LegalCorrespondenceEvent $event): PastOperation => new PastOperation(
                operation: GuardedOperation::DRAFT,
                at: CarbonImmutable::instance($event->acted_at),
                companyIds: [],
                legalEntityIds: [(int) $event->legal_entity_id],
                subjectKey: 'draft:correspondence:'.$event->legal_correspondence_id,
                summary: ['draft' => 'correspondence:'.$event->legal_correspondence_id, 'state' => CorrespondenceVocabulary::APPROVED],
            ))
            ->values()
            ->all();
    }

    /**
     * Whose each was is told as the guard was told it: a lookup of the legal center is about the legal
     * entities as well, and one made where no company was in scope can be about nobody else.
     *
     * @param  list<int>  $companyIds
     * @param  list<int>  $legalEntityIds
     * @return list<PastOperation>
     */
    private function lookups(CarbonImmutable $from, array $companyIds, array $legalEntityIds): array
    {
        $found = [];

        $turns = AiMessage::query()
            ->where('created_at', '>=', $from)
            ->where('tool_calls', '>', 0)
            ->latest('created_at')
            ->latest('id')
            ->limit(self::READ)
            ->get(['id', 'company_ids', 'legal_entity_ids', 'evidence', 'created_at']);

        foreach ($turns as $turn) {
            $companies = array_values(array_intersect($turn->companyIds(), $companyIds));
            $entities = array_values(array_intersect($turn->legalEntityIds() ?? [], $legalEntityIds));

            if (($companies === [] && $entities === []) || $turn->created_at === null) {
                continue;
            }

            foreach ((array) ($turn->evidence['calls'] ?? []) as $used) {
                if (! is_array($used) || ! is_string($used['tool'] ?? null) || isset($used['refused'])) {
                    continue;
                }

                $about = $turn->companyIds() === [] || str_starts_with($used['tool'], 'legal_') ? $entities : [];

                if ($companies === [] && $about === []) {
                    continue;
                }

                $found[] = new PastOperation(
                    operation: GuardedOperation::TOOL_CALL,
                    at: CarbonImmutable::instance($turn->created_at),
                    companyIds: $companies,
                    legalEntityIds: $about,
                    subjectKey: 'tool:'.$used['tool'],
                    listed: false,
                );
            }
        }

        return $found;
    }

    /**
     * The step of a company's books is filed under the company alone. That of the own books of a legal
     * entity names the entity, whichever company it may have come under since.
     *
     * @param  list<int>  $companyIds
     * @param  list<int>  $legalEntityIds
     * @return list<PastOperation>
     */
    private function closing(CarbonImmutable $from, array $companyIds, array $legalEntityIds, string $action): array
    {
        $rows = AuditLog::query()
            ->where('action', $action)
            ->where(static fn ($whose) => $whose
                ->where(static fn ($company) => $company->whereNull('legal_entity_id')->whereIn('company_id', $companyIds))
                ->orWhereIn('legal_entity_id', $legalEntityIds))
            ->where('created_at', '>=', $from)
            ->latest('created_at')
            ->latest('id')
            ->limit(self::READ)
            ->get(['id', 'subject_id', 'company_id', 'legal_entity_id', 'changes', 'created_at']);

        $labels = ClosingPeriod::query()->whereKey($rows->pluck('subject_id')->unique()->all())->pluck('label', 'id');
        $found = [];

        foreach ($rows as $row) {
            $to = $action === ClosingWorkspace::REOPENED ? ClosingLifecycle::REOPENED : (string) ($row->changes['to'] ?? '');

            // Taking a period back a step was never what a policy is about.
            if ($action === ClosingWorkspace::STATE_MOVED && ! in_array($to, [ClosingLifecycle::IN_REVIEW, ClosingLifecycle::APPROVED], true)) {
                continue;
            }

            $found[] = new PastOperation(
                operation: $action === ClosingWorkspace::REOPENED ? GuardedOperation::REOPENING : GuardedOperation::CLOSING,
                at: CarbonImmutable::instance($row->created_at),
                companyIds: $row->legal_entity_id === null ? [(int) $row->company_id] : [],
                legalEntityIds: $row->legal_entity_id === null ? [] : [(int) $row->legal_entity_id],
                subjectKey: 'closing_period:'.$row->subject_id.':'.$to,
                summary: ['closing_period' => (string) ($labels[(int) $row->subject_id] ?? $row->subject_id), 'state' => $to],
            );
        }

        return $found;
    }
}
