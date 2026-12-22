<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFilingSubmission;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * The two stages of a filing and what each is bound to: the bytes of one document.
 *
 * The shared gate raises and decides them. What this adds is which document a signature is for, and
 * that the hash is worked out from the file as it lies in storage every time it matters.
 */
final class FilingApproval
{
    public const REVIEW = ApprovalOperation::FILING_REVIEW;

    public const APPROVE = ApprovalOperation::FILING_APPROVE;

    public const STAGES = [self::REVIEW, self::APPROVE];

    /** The document a filing stands on: the one that was handed in, and until then the last one made. */
    public static function documentOf(LegalFiling $filing): ?LegalFilingArtifact
    {
        $handedIn = $filing->isFiled()
            ? LegalFilingSubmission::query()->where('legal_filing_id', '=', $filing->id)->orderByDesc('id')->value('artifact_id')
            : null;

        return LegalFilingArtifact::query()
            ->where('legal_filing_id', '=', $filing->id)
            ->when($handedIn !== null, static fn ($query) => $query->whereKey($handedIn))
            ->with(['export', 'taxonomy'])
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Every document of the filing whose final approval was given and is still the last word on it,
     * the last one first.
     *
     * Not only the one it stands on now. The document handed in on Monday is the one approved on
     * Monday, whatever the books have done by the time somebody writes it down.
     *
     * @return Collection<int, LegalFilingArtifact>
     */
    public static function approvedDocuments(LegalFiling $filing): Collection
    {
        $approved = Approval::query()
            ->forOperation(self::APPROVE)
            ->forSubject(LegalFiling::class, (int) $filing->id)
            ->orderByDesc('id')
            ->get()
            ->unique('subject_version')
            ->filter(static fn (Approval $last): bool => $last->isApproved())
            ->pluck('subject_version')
            ->all();

        return LegalFilingArtifact::query()
            ->where('legal_filing_id', '=', $filing->id)
            ->whereIn('content_sha256', $approved)
            ->with(['export', 'taxonomy'])
            ->orderByDesc('id')
            ->get();
    }

    /** The hash of the file as it is now, or null where it cannot be read. */
    public static function hashInStorage(LegalFilingArtifact $document): ?string
    {
        /** @var ?ReportExport $export */
        $export = $document->export;
        $path = $export?->file_path;
        $disk = Storage::disk((string) config('premier.exports.disk', 'local'));

        return $path === null || ! $disk->exists($path) ? null : hash('sha256', (string) $disk->get($path));
    }

    /**
     * The decision that stands for this stage on this document, if there is one.
     *
     * The last word on it. Asking again, or being refused after a yes, leaves the earlier yes in the
     * history and nowhere else.
     */
    public static function standing(LegalFiling $filing, string $stage, ?LegalFilingArtifact $document): ?Approval
    {
        $last = $document === null ? null : Approval::query()
            ->forOperation($stage)
            ->forSubject(LegalFiling::class, (int) $filing->id)
            ->where('subject_version', '=', $document->content_sha256)
            ->orderByDesc('id')
            ->first();

        return $last?->isApproved() === true ? $last : null;
    }

    /** What is waiting for somebody to decide. */
    public static function waiting(LegalFiling $filing, ?string $stage = null): ?Approval
    {
        return Approval::query()
            ->whereIn('operation', $stage === null ? self::STAGES : [$stage])
            ->forSubject(LegalFiling::class, (int) $filing->id)
            ->pending()
            ->latest('requested_at')
            ->first();
    }

    /** Close whatever is being asked about the filing as it was. */
    public static function closeWaiting(LegalFiling $filing, ApprovalGate $gate, User $by, string $because): void
    {
        Approval::query()
            ->forSubject(LegalFiling::class, (int) $filing->id)
            ->pending()
            ->orderBy('id')
            ->get()
            ->each(static fn (Approval $waiting) => $gate->supersede((int) $waiting->id, $by, $because));
    }
}
