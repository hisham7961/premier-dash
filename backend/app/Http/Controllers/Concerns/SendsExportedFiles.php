<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Domain\Access\AuditLogger;
use App\Models\ReportExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Handing over the bytes of an export, once whoever is asking has been found entitled to them.
 *
 * Entitlement is not decided here. Each route that sends a file has its own reason somebody may have
 * it, and all of them record that it was taken before a byte leaves. What leaves is the file that was
 * made, by its digest, or nothing.
 */
trait SendsExportedFiles
{
    /** @param callable(): void $record writes the audit entry */
    private function sendExportedFile(ReportExport $export, string $filename, callable $record): StreamedResponse|JsonResponse
    {
        $disk = Storage::disk((string) config('premier.exports.disk', 'local'));

        if ($export->file_path === null || ! $disk->exists($export->file_path)) {
            return response()->json([
                'error' => 'file_missing',
                'message' => 'The file is no longer in storage. Run the report again.',
                'message_ar' => 'لم يعد الملف محفوظاً. شغّل التقرير من جديد.',
            ], 410);
        }

        $file = self::theOneMade($disk->readStream($export->file_path), $export->content_sha256);

        if ($file === null) {
            app(AuditLogger::class)->log('export.integrity_failed', $export, [], ['report' => $export->report_key, 'format' => $export->format]);

            return response()->json([
                'error' => 'file_changed',
                'message' => 'The stored file is not the one that was made, so it is not handed over. Run the report again.',
                'message_ar' => 'الملف المحفوظ ليس الملف الذي أُنشئ، ولذلك لا يُسلَّم. شغّل التقرير من جديد.',
            ], 409);
        }

        $record();

        return response()->streamDownload(static function () use ($file): void {
            fpassthru($file);
            fclose($file);
        }, $filename, [
            'Content-Length' => (string) fstat($file)['size'],
            'Content-Type' => match ($export->format) {
                'csv' => 'text/csv; charset=utf-8',
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'pdf' => 'application/pdf',
                'xml' => 'application/xml; charset=utf-8',
                'json' => 'application/json; charset=utf-8',
                'zip' => 'application/zip',
                'xbrl' => 'application/xml; charset=utf-8',
                'ixbrl' => 'application/xhtml+xml; charset=utf-8',
                default => 'application/octet-stream',
            },
        ]);
    }

    /**
     * The stored bytes, set aside as they are compared, so that what is handed over is what was compared.
     *
     * @param  resource|null  $stored
     * @return resource|null null when they are not the ones that were made
     */
    private static function theOneMade($stored, ?string $promised)
    {
        if ($stored === null) {
            return null;
        }

        $file = fopen('php://temp', 'w+b');
        $digest = hash_init('sha256');

        while (! feof($stored)) {
            $part = (string) fread($stored, 1 << 20);
            hash_update($digest, $part);
            fwrite($file, $part);
        }

        fclose($stored);
        rewind($file);

        // A file from before digests were taken has none to be compared with.
        return $promised === null || hash_equals($promised, hash_final($digest)) ? $file : null;
    }

    /** What the file is called after its name. A page with facts in it opens as the page it is. */
    private static function extensionOf(ReportExport $export): string
    {
        return $export->format === 'ixbrl' ? 'xhtml' : (string) $export->format;
    }
}
