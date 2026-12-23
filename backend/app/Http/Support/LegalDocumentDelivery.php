<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\MissingPermission;
use App\Domain\Legal\Documents\Contracts\ContractStanding;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Support\Pdf\PdfRefused;
use App\Domain\Support\Pdf\StampedPdf;
use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Handing over the original of a legal document, which happens nowhere else.
 *
 * The caller has let the reader through to the document already. What is asked here, because every
 * route that serves one comes through here, is whether they may have the words in it. Then this opens
 * the sealed file, compares it with the hash it arrived with, writes one audit row and streams that
 * same copy. In that order: a file that is no longer the one that arrived is not evidence, and is
 * not handed over with a note about it.
 */
final class LegalDocumentDelivery
{
    public function __construct(
        private readonly DocumentRegister $register,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /** @param  array<string, mixed>  $via  the record it was asked for through, for the trail */
    public function hand(LegalDocument $document, User $reader, array $via = []): StreamedResponse|JsonResponse
    {
        abort_if($document->attachment === null, 404);

        if (! DocumentDisclosure::visibleTo($reader)->files) {
            return response()->json([
                'message' => 'The file can name people you may not see, so it is not handed over.',
                'message_ar' => 'قد يذكر الملف أشخاصاً لا يحق لك الاطلاع عليهم، ولذلك لا يُسلَّم لك.',
                'problems' => ['withheld:file'],
            ], 403);
        }

        // The paper of a draft can hold a price out of the register, which costs what it costs there.
        if (($lacks = ContractStanding::lackedForPaper($reader, $document)) !== null) {
            [$english, $arabic] = MissingPermission::said($lacks, $reader);

            return response()->json(['message' => $english, 'message_ar' => $arabic, 'problems' => ['withheld:file']], 403);
        }

        return $this->give($document, $reader, $via);
    }

    /**
     * The same for one paper this reader brought in, or was given by somebody who could have taken
     * it themselves. That decision stands in the place of the rule about names, and the caller has
     * made sure there was one.
     *
     * @param  array<string, mixed>  $via
     */
    public function give(LegalDocument $document, User $reader, array $via): StreamedResponse|JsonResponse
    {
        $attachment = $document->attachment;

        abort_if($attachment === null, 404);

        [$bytes, $problems] = $this->register->openOriginal($document);

        if ($bytes === null) {
            return $this->refused($document, $reader, $problems, $via);
        }

        $this->audit->log('legal.document.downloaded', $document, [], [
            'legal_entity_id' => (int) $document->legal_entity_id,
            'classification' => (string) $document->classification,
            'sha256' => (string) $attachment->sha256,
            ...$via,
        ], $reader);

        return StoredFile::stream($attachment, $bytes);
    }

    /**
     * A copy with a stamp on every page, for somebody a room was opened to. Never the original.
     *
     * The file is held to the digest that was agreed to, so that what goes out is the version somebody
     * said yes to and not one that took its place. The caller has let the guest through to it, and
     * writes down what became of the copy.
     *
     * @param  array<string, mixed>  $via
     * @return array{0: string|null, 1: string|null} the bytes, or why there are none
     *
     * @throws MissingPdfBrowser
     */
    public function stamped(LegalDocument $document, string $agreed, RoomStamp $stamp, array $via): array
    {
        $attachment = $document->attachment;

        if ($attachment === null) {
            return [null, 'paper_has_no_file'];
        }

        [$bytes, $problems] = $this->register->openOriginal($document);

        if ($bytes === null) {
            $this->noteAFinding($document, null, $problems, $via);

            return [null, 'paper_is_not_the_one_kept'];
        }

        if (! hash_equals($agreed, hash('sha256', $bytes))) {
            return [null, 'paper_is_not_the_one_kept'];
        }

        try {
            return [StampedPdf::of(PaperPages::of($attachment, $bytes), ReportWriter::printed($stamp->html())), null];
        } catch (PdfRefused $refused) {
            return [null, 'paper_'.$refused->why];
        }
    }

    /**
     * @param  list<string>  $problems
     * @param  array<string, mixed>  $via
     */
    private function refused(LegalDocument $document, User $reader, array $problems, array $via): JsonResponse
    {
        $this->noteAFinding($document, $reader, $problems, $via);

        return StoredFile::refused($problems[0]);
    }

    /**
     * @param  list<string>  $problems
     * @param  array<string, mixed>  $via
     */
    private function noteAFinding(LegalDocument $document, ?User $reader, array $problems, array $via): void
    {
        if (StoredFile::isAFinding($problems[0])) {
            $this->audit->log('legal.document.integrity_failed', $document, [], [
                'legal_entity_id' => (int) $document->legal_entity_id,
                'problems' => $problems,
                ...$via,
            ], $reader);
        }
    }
}
