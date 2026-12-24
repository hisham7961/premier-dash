<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HoldsItsRecord;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Models\Approval;
use App\Models\LegalFiling;
use App\Models\User;

/**
 * What deciding a review or an approval means for a filing, whichever page it is decided on.
 *
 * The hash is worked out from the file as it lies in storage at the moment of the decision, and the
 * figures are worked out again. A signature on a file that has been swapped, or on figures that
 * have moved, is refused rather than recorded.
 */
final class FilingDecision implements DecisionRule, HoldsItsRecord, NamesWhoPrepared
{
    public const REVIEWED = 'legal.filing_reviewed';

    public const REVIEW_REFUSED = 'legal.filing_review_refused';

    public const APPROVED = 'legal.filing_approved';

    public const APPROVAL_REFUSED = 'legal.filing_approval_refused';

    public function __construct(
        private readonly FilingReadiness $readiness,
        private readonly FilingFigures $figures,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $filing = self::filing($request);

        if ($filing === null) {
            return ['unknown:filing'];
        }

        // Sending it back claims nothing about the document, so there is nothing to compare.
        if ($decision !== Approval::APPROVED) {
            return [];
        }

        // Nobody answers for figures they are not shown. Sending it back takes none of them.
        if (! $this->figures->mayReadAFiling($by, FilingContents::figuresNamed($filing))) {
            return ['figures_not_shown_to_you'];
        }

        $document = FilingApproval::documentOf($filing);

        if ($document === null
            || (int) $document->id !== (int) ($request->payload['document_id'] ?? 0)
            || ! hash_equals((string) ($request->payload['content_sha256'] ?? ''), (string) FilingApproval::hashInStorage($document))) {
            return ['document_changed'];
        }

        return [
            ...($filing->status === LegalFiling::IN_REVIEW ? [] : ['not_in_review']),
            ...$this->readiness->problemsAsking($filing, (string) $request->operation),
        ];
    }

    public function hold(Approval $request): void
    {
        $filing = self::filing($request);

        if ($filing !== null) {
            FilingHeld::now($filing);
        }
    }

    /** Handed in, taken back to a draft or given another document while its figures were being worked out again. */
    public function changedSince(Approval $request, User $by, string $act): array
    {
        $filing = self::filing($request);

        return match (true) {
            $filing === null => ['unknown:filing'],
            $act !== Approval::APPROVED => [],
            $filing->status !== LegalFiling::IN_REVIEW => ['not_in_review'],
            (int) FilingApproval::documentOf($filing)?->id !== (int) ($request->payload['document_id'] ?? 0) => ['document_changed'],
            default => [],
        };
    }

    /** Whoever opened this version, wrote in it, made a document of it or set the amount it states. */
    public function preparers(Approval $request): array
    {
        $filing = self::filing($request);

        return $filing === null ? [] : FilingPreparers::of($filing);
    }

    public function decided(Approval $decided, User $by): void
    {
        $filing = self::filing($decided);

        if ($filing === null) {
            return;
        }

        $final = $decided->operation === FilingApproval::APPROVE;
        $was = (string) $filing->status;
        // A review leaves it in review, because the approval is still to come.
        $becomes = match (true) {
            ! $decided->isApproved() => LegalFiling::DRAFT,
            $final => LegalFiling::APPROVED,
            default => $was,
        };

        if ($becomes !== $was && LegalFiling::may($was, $becomes)) {
            $filing->forceFill(['status' => $becomes])->save();
        }

        $this->audit->log(match (true) {
            $final => $decided->isApproved() ? self::APPROVED : self::APPROVAL_REFUSED,
            default => $decided->isApproved() ? self::REVIEWED : self::REVIEW_REFUSED,
        }, $filing, [
            'approval_id' => (int) $decided->id,
            'document_id' => $decided->payload['document_id'] ?? null,
            'status' => (string) $filing->status,
        ], actor: $by, companyId: $filing->book()->companyId);
    }

    private static function filing(Approval $request): ?LegalFiling
    {
        return $request->subject_type === LegalFiling::class && $request->subject_id !== null
            ? app(LegalEntityContext::class)->once('filing '.$request->subject_id, static fn (): ?LegalFiling => LegalFiling::query()->with(['form', 'company', 'legalEntity'])->find($request->subject_id))
            : null;
    }
}
