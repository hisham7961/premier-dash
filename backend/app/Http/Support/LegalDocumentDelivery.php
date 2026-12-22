<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\AuditLogger;
use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Documents\DocumentRegister;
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
    /** Not findings about the file. It was set aside, or its time was up. */
    private const EXPECTED = [['quarantined:file'], ['integrity:bytes_discarded']];

    public function __construct(
        private readonly DocumentRegister $register,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /** @param  array<string, mixed>  $via  the record it was asked for through, for the trail */
    public function hand(LegalDocument $document, User $reader, array $via = []): StreamedResponse|JsonResponse
    {
        $attachment = $document->attachment;

        abort_if($attachment === null, 404);

        if (! DocumentDisclosure::visibleTo($reader)->files) {
            return response()->json([
                'message' => 'The file can name people you may not see, so it is not handed over.',
                'message_ar' => 'قد يذكر الملف أشخاصاً لا يحق لك الاطلاع عليهم، ولذلك لا يُسلَّم لك.',
                'problems' => ['withheld:file'],
            ], 403);
        }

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

        return response()->streamDownload(static function () use ($bytes): void {
            echo $bytes;
        }, (string) $attachment->original_name, [
            'Content-Type' => (string) $attachment->mime,
            'Content-Length' => (string) strlen($bytes),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @param  list<string>  $problems
     * @param  array<string, mixed>  $via
     */
    private function refused(LegalDocument $document, User $reader, array $problems, array $via): JsonResponse
    {
        $why = match ($problems) {
            ['quarantined:file'] => AttachmentRefused::quarantined()->said,
            ['integrity:bytes_discarded'] => [
                'en' => 'The file was removed when the period it had to be kept for ended. What was recorded about it stays.',
                'ar' => 'أُزيل الملف بانتهاء المدة المقرَّرة لحفظه، وبقي ما سُجِّل عنه.',
            ],
            default => [
                'en' => 'The stored copy is not the file that arrived, so it is not handed over.',
                'ar' => 'النسخة المحفوظة ليست الملف الذي وصل، ولذلك لا تُسلَّم.',
            ],
        };

        if (! in_array($problems, self::EXPECTED, true)) {
            $this->audit->log('legal.document.integrity_failed', $document, [], [
                'legal_entity_id' => (int) $document->legal_entity_id,
                'problems' => $problems,
                ...$via,
            ], $reader);
        }

        // 409, and not 404 or 500: the document exists and the reader may have it, but there is no
        // copy this platform can stand behind.
        return response()->json(['message' => $why['en'], 'message_ar' => $why['ar'], 'problems' => $problems], 409);
    }
}
