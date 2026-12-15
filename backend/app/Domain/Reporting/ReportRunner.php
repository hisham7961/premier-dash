<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Access\AuditLogger;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Support\Redactor;
use App\Models\ReportExport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Throwable;

/**
 * Produces a report file and records it.
 *
 * Every export is written to the audit trail before anyone can download it, and the row survives
 * the file: when the file is pruned the record stays, marked expired. The question "who took a
 * copy of the receivables, and when" has to be answerable after the copy is gone.
 *
 * Files are never served from a guessable path. A download goes through a token, which is also
 * what makes a file expire on its own rather than sitting in storage indefinitely.
 */
final class ReportRunner
{
    public function __construct(
        private readonly ReportFile $data,
        private readonly ReportWriter $writer,
        private readonly AuditLogger $audit,
    ) {}

    /** What an export of a view somebody built on screen is filed under. */
    public const AD_HOC = 'analytics.view';

    /**
     * A declared report from the catalogue.
     *
     * @param  array<string, mixed>  $filters
     */
    public function run(User $user, string $key, string $format, array $filters, array $meta = []): ReportExport
    {
        return $this->record(
            $user,
            $key,
            $format,
            $filters,
            $meta,
            fn (string $locale): array => $this->data->build(
                ReportCatalogue::get($key),
                $filters,
                $user,
                $locale,
            ),
        );
    }

    /**
     * A view the reader assembled themselves — a ranking, a breakdown, an exploration.
     *
     * Same row, same token, same audit entry, same expiry as a declared report. The only
     * difference is where the columns came from, and an export that skipped the audit trail
     * because nobody had named its shape in advance would be the one worth having.
     *
     * @param  array<string, mixed>  $filters
     * @param  Closure(string): array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: \Generator, notes: list<string>}  $build
     */
    public function runView(User $user, string $format, array $filters, array $meta, Closure $build): ReportExport
    {
        return $this->record($user, self::AD_HOC, $format, $filters, $meta, $build);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  Closure(string): array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: \Generator, notes: list<string>}  $build
     */
    private function record(User $user, string $key, string $format, array $filters, array $meta, Closure $build): ReportExport
    {
        $export = ReportExport::query()->create([
            'user_id' => $user->id,
            'report_key' => $key,
            'format' => $format,
            'filters' => $filters,
            'status' => 'running',
            'download_token' => Str::random(64),
            'started_at' => CarbonImmutable::now(),
        ]);

        try {
            $built = $build((string) ($meta['locale'] ?? 'en'));

            // The sentences the report declares about itself travel with the file, so a
            // spreadsheet opened months later still says what it measured and on what basis.
            $meta['notes'] = $built['notes'];

            // So the writer can align figures to the column's edge and keep a date on one
            // line, without guessing from the text in the cell.
            $meta['column_types'] = $built['types'];

            $disk = Storage::disk((string) config('premier.exports.disk', 'local'));
            $relative = 'exports/'.$export->id.'-'.Str::random(12).'.'.$format;

            // The writers need a real filesystem path: Chromium writes the PDF itself, and the
            // spreadsheet writer streams rather than returning a string to put somewhere.
            $disk->makeDirectory('exports');
            $absolute = $disk->path($relative);

            $result = $this->writer->write(
                $format,
                $absolute,
                $built['title'],
                $built['headers'],
                $built['rows'],
                $meta,
            );

            $maxRows = (int) config('premier.exports.max_rows', 100000);

            if ($result['rows'] > $maxRows) {
                $disk->delete($relative);

                // 422 and not 500: the reader asked for more than the product will hand over in
                // one file, which is their request to change, and the sentence that says so is
                // the whole value of the answer. Measured on the benchmark mirror, asking for
                // every invoice of five years — 135,000 rows against a ceiling of 100,000 —
                // used to come back as "Something went wrong on our side."
                throw new UnprocessableEntityHttpException(
                    "The report has {$result['rows']} rows, above the {$maxRows} row limit. Narrow the date range."
                );
            }

            $export->forceFill([
                'status' => 'completed',
                'file_path' => $relative,
                'file_size' => $result['bytes'],
                'row_count' => $result['rows'],
                'expires_at' => CarbonImmutable::now()->addHours((int) config('premier.exports.retention_hours', 48)),
                'completed_at' => CarbonImmutable::now(),
            ])->save();

            $this->audit->log('export.created', $export, context: [
                'report' => $key,
                'format' => $format,
                'rows' => $result['rows'],
                'filters' => $filters,
            ]);

            return $export->fresh();
        } catch (Throwable $e) {
            $export->forceFill([
                'status' => 'failed',
                // Through the redactor: a database or transport error can carry a DSN
                // or a URL with a token in it, and this string is shown in the export
                // history (SEC-07).
                'error' => mb_substr(Redactor::string($e->getMessage()), 0, 1000),
                'completed_at' => CarbonImmutable::now(),
            ])->save();

            $this->audit->log('export.failed', $export, context: [
                'report' => $key,
                'format' => $format,
                'error_class' => $e::class,
            ]);

            throw $e;
        }
    }
}
