<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Models\ReportExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Handing over the bytes of an export, once whoever is asking has been found entitled to them.
 *
 * Entitlement is not decided here. Each route that sends a file has its own reason somebody may have
 * it, and all of them record that it was taken before a byte leaves.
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
            ], 410);
        }

        $record();

        return $disk->download($export->file_path, $filename, [
            'Content-Type' => match ($export->format) {
                'csv' => 'text/csv; charset=utf-8',
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'pdf' => 'application/pdf',
                'xml' => 'application/xml; charset=utf-8',
                'json' => 'application/json; charset=utf-8',
                'zip' => 'application/zip',
                default => 'application/octet-stream',
            },
        ]);
    }
}
