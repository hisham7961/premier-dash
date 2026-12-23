<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Models\AiAttachment;
use App\Models\ClosingDocument;
use App\Models\ClosingPeriod;
use App\Models\User;

/**
 * The files that support a close, bound to the period or to one step of its checklist.
 *
 * Only the binding is here. Taking the bytes in, refusing what is not accepted and reading the text
 * belong to the attachment pipeline every upload in the platform goes through.
 */
final class ClosingDocuments
{
    public const ATTACHED = 'legal.closing_document_attached';

    public const DOWNLOADED = 'legal.closing_document_downloaded';

    public const ALTERED = 'legal.closing_document_altered';

    private readonly ClosingGuard $guard;

    public function __construct(
        private readonly CompanyContext $companies,
        ClosingReadiness $readiness,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {
        $this->guard = new ClosingGuard($companies, $readiness);
    }

    /**
     * Why a file may not be attached here. Asked before the bytes are stored.
     *
     * @return list<string>
     */
    public function problemsAttaching(ClosingPeriod $period, ?string $itemKey, User $by): array
    {
        $problems = $this->guard->problemsWriting($period, $by);

        if ($itemKey !== null && ChecklistRegistry::get($itemKey)?->appliesTo((string) $period->scope) !== true) {
            $problems[] = 'unknown:item_key';
        }

        return $problems;
    }

    /** @return array{0: ClosingDocument|null, 1: list<string>} */
    public function attach(ClosingPeriod $period, AiAttachment $file, ?string $itemKey, User $by): array
    {
        $problems = $this->problemsAttaching($period, $itemKey, $by);

        if ($problems !== []) {
            return [null, $problems];
        }

        $row = ClosingDocument::query()->create([
            'company_id' => $period->company_id,
            'closing_period_id' => $period->id,
            'item_key' => $itemKey,
            'ai_attachment_id' => $file->id,
            'attached_by' => $by->id,
            'attached_at' => now(),
        ]);

        $this->audit->log(self::ATTACHED, $row, [
            'closing_period_id' => (int) $period->id,
            'item_key' => $itemKey,
            'sha256' => (string) $file->sha256,
            ...$this->guard->worked($period, $by),
        ], actor: $by, companyId: (int) $period->company_id);

        return [$row, []];
    }

    /**
     * Take a file off a close, bytes and all.
     *
     * @return array{0: bool, 1: list<string>}
     */
    public function remove(ClosingDocument $document, User $by): array
    {
        $period = $document->period;

        if (! $period instanceof ClosingPeriod) {
            return [false, ['unknown:closing_period']];
        }

        $problems = $this->guard->problemsWriting($period, $by);

        if ($problems !== []) {
            return [false, $problems];
        }

        $this->audit->log(self::ATTACHED.'_withdrawn', $document, [
            'closing_period_id' => (int) $period->id,
            'item_key' => $document->item_key,
            'sha256' => $document->attachment?->sha256,
            ...$this->guard->worked($period, $by),
        ], actor: $by, companyId: (int) $period->company_id);

        $file = $document->attachment;
        $document->delete();
        // Off the disk as well, except where the malware scan set it aside.
        $file?->letGo();

        return [true, []];
    }

    /** @return list<array<string, mixed>> */
    public function of(ClosingPeriod $period, User $reader): array
    {
        return ClosingDocument::query()
            ->where('closing_period_id', '=', $period->id)
            ->with(['attachment', 'attacher'])
            ->orderBy('id')
            ->get()
            ->map(fn (ClosingDocument $row): array => $this->payload($row, $reader))
            ->all();
    }

    /**
     * One document by its id, for a reader who may have lost the company since.
     *
     * The scope is lifted for this one row, because the person who attached a file is owed a better
     * answer than "there is no such document" when they can no longer open it. Nobody else is told
     * that it exists.
     */
    public function find(int $id, User $reader): ?ClosingDocument
    {
        $row = ClosingDocument::query()->withoutCompanyScope()->with(['attachment', 'attacher'])->find($id);

        if (! $row instanceof ClosingDocument) {
            return null;
        }

        return $this->companies->isGranted((int) $row->company_id) || (int) $row->attached_by === (int) $reader->id
            ? $row
            : null;
    }

    /** Whether this reader may open the file: the company, and the grant every figure in it costs. */
    public function mayOpen(ClosingDocument $document, User $reader): bool
    {
        return $this->companies->isGranted((int) $document->company_id)
            && $reader->hasPermission(Permissions::FINANCE_VIEW)
            && $document->attachment?->stillReadableBy($this->companies->grantedIds()) === true;
    }

    /**
     * A document as this reader may see it.
     *
     * Withheld says only that it is withheld. Not the file's name, which is often the whole story,
     * and not which grant is missing, because telling the two apart is telling something.
     *
     * @return array<string, mixed>
     */
    public function payload(ClosingDocument $document, User $reader): array
    {
        if (! $this->mayOpen($document, $reader)) {
            return [
                'id' => (int) $document->id,
                'state' => 'withheld',
                'withheld' => true,
                'reason' => 'You cannot open this document with the access you have now.',
                'reason_ar' => 'لا يمكنك فتح هذا المستند بالصلاحيات المتاحة لك الآن.',
            ];
        }

        $file = $document->attachment;

        return [
            'id' => (int) $document->id,
            'state' => 'available',
            'withheld' => false,
            'closing_period_id' => (int) $document->closing_period_id,
            'item_key' => $document->item_key,
            'name' => (string) $file?->original_name,
            'mime' => (string) $file?->mime,
            'bytes' => (int) $file?->bytes,
            'pages' => $file?->pages,
            // Whether its text could be read, and why not. A scan is kept either way.
            'text_state' => (string) $file?->standing(),
            // A malware scan found something in it, so it is listed and not handed over.
            'set_aside' => (bool) $file?->isQuarantined(),
            // A scanner is connected and has not looked at it yet, so it does not open either.
            'awaits_a_scan' => (bool) $file?->awaitsAScan(),
            'sha256' => (string) $file?->sha256,
            'attached_by' => $document->attacher?->name,
            'attached_at' => $document->attached_at?->toIso8601String(),
        ];
    }

    public function recordDownload(ClosingDocument $document, User $by): void
    {
        $this->audit->log(self::DOWNLOADED, $document, [], [
            'closing_period_id' => (int) $document->closing_period_id,
            'sha256' => $document->attachment?->sha256,
        ], $by, (int) $document->company_id);
    }

    /** What is on the disk is not the file that was attached. */
    public function recordAltered(ClosingDocument $document, string $problem, User $by): void
    {
        $this->audit->log(self::ALTERED, $document, [], [
            'closing_period_id' => (int) $document->closing_period_id,
            'problems' => [$problem],
        ], $by, (int) $document->company_id);
    }
}
