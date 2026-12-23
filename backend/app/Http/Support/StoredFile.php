<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Models\AiAttachment;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A kept original on its way to a person, or the sentence that says why there is none.
 *
 * Whoever calls this has let the reader through already, and has the bytes from
 * {@see AiAttachment::toHandOver()}, which opened the file and compared it with its hash.
 */
final class StoredFile
{
    /** Not findings about the file. It was set aside, its scan has not come yet, or its time was up. */
    private const EXPECTED = ['quarantined:file', 'waiting:scan', 'integrity:bytes_discarded'];

    public static function stream(AiAttachment $file, string $bytes): StreamedResponse
    {
        return response()->streamDownload(static function () use ($bytes): void {
            echo $bytes;
        }, (string) $file->original_name, [
            'Content-Type' => (string) $file->mime,
            'Content-Length' => (string) strlen($bytes),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Whether somebody has to look into it. */
    public static function isAFinding(string $problem): bool
    {
        return ! in_array($problem, self::EXPECTED, true);
    }

    public static function refused(string $problem): JsonResponse
    {
        $why = match ($problem) {
            'quarantined:file' => AttachmentRefused::quarantined()->said,
            'waiting:scan' => AttachmentRefused::awaitsItsScan()->said,
            'integrity:bytes_discarded' => [
                'en' => 'The file was removed when the period it had to be kept for ended. What was recorded about it stays.',
                'ar' => 'أُزيل الملف بانتهاء المدة المقرَّرة لحفظه، وبقي ما سُجِّل عنه.',
            ],
            default => [
                'en' => 'The stored copy is not the file that arrived, so it is not handed over.',
                'ar' => 'النسخة المحفوظة ليست الملف الذي وصل، ولذلك لا تُسلَّم.',
            ],
        };

        // 409, and not 404 or 500: the document exists and the reader may have it, but there is no
        // copy this platform can stand behind.
        return response()->json(['message' => $why['en'], 'message_ar' => $why['ar'], 'problems' => [$problem]], 409);
    }
}
