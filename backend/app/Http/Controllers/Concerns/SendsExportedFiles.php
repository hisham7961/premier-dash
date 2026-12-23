<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Domain\Access\AuditLogger;
use App\Models\ReportExport;
use Illuminate\Http\JsonResponse;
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
        $file = $export->file();

        if ($file === null) {
            return response()->json([
                'error' => 'file_missing',
                'message' => 'The file is no longer in storage. Run the report again.',
                'message_ar' => 'لم يعد الملف محفوظاً. شغّل التقرير من جديد.',
            ], 410);
        }

        // Read to its end before a byte is sent, so that a file which is not the one that was made is
        // refused and not half handed over. What is sent afterwards is what was compared here.
        if (! $file->is($export->content_sha256)) {
            app(AuditLogger::class)->log('export.integrity_failed', $export, [], ['report' => $export->report_key, 'format' => $export->format]);

            return response()->json([
                'error' => 'file_changed',
                'message' => 'The stored file is not the one that was made, so it is not handed over. Run the report again.',
                'message_ar' => 'الملف المحفوظ ليس الملف الذي أُنشئ، ولذلك لا يُسلَّم. شغّل التقرير من جديد.',
            ], 409);
        }

        $record();

        return response()->streamDownload(static function () use ($file): void {
            foreach ($file->parts() as $part) {
                echo $part;
            }
        }, $filename, [
            'Content-Length' => (string) $file->size(),
            'Content-Type' => match (isset($export->filters['layout_id']) ? null : $export->format) {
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

    /** What the file is called after its name. A page with facts in it opens as the page it is. */
    private static function extensionOf(ReportExport $export): string
    {
        return $export->format === 'ixbrl' ? 'xhtml' : (string) $export->format;
    }
}
