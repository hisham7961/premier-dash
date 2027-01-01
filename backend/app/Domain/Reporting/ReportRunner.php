<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\AuthorityInView;
use App\Domain\Access\MissingPermission;
use App\Domain\Intelligence\Told\Overheard;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Domain\Reporting\Files\ReportShape;
use App\Domain\Reporting\Files\XbrlFacts;
use App\Domain\Support\ArtifactClass;
use App\Domain\Support\KeptFile;
use App\Domain\Support\Redactor;
use App\Domain\Support\ReviewAid;
use App\Domain\Support\TemporaryFolder;
use App\Jobs\RunReportExport;
use App\Models\ReportExport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Generator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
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
 *
 * A file is sealed before it is among the stored ones, and its digest is of what is in it.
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
    public function run(User $user, string $key, string $format, array $filters, array $meta = [], ?ReportExport $export = null): ReportExport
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
            $export,
        );
    }

    /**
     * Hand a declared report to a worker instead of building it inside the request.
     *
     * The row exists immediately, in `queued`, so the client has something to poll and
     * something to cancel before any work has started. Everything the worker needs is on the
     * row — report, format, filters, owner — which is why only declared reports can be
     * queued, and what a {@see MadeLater} can put together from its row: a view the reader
     * assembled on screen is a closure, and a closure is not a row. Those stay inline, where
     * `AnalyticsQuery::MAX_LIMIT` already bounds them.
     *
     * @param  array<string, mixed>  $filters
     */
    public function queue(User $user, string $key, string $format, array $filters): ReportExport
    {
        $export = ReportExport::query()->create([
            'user_id' => $user->id,
            'report_key' => $key,
            'format' => $format,
            'filters' => $filters,
            'status' => ReportExport::QUEUED,
            'download_token' => Str::random(64),
            'queued_at' => CarbonImmutable::now(),
        ]);

        // That a copy was asked for, whatever becomes of it: what is written is on the trail again.
        $this->audit->log('export.requested', $export, context: ['report' => $key, 'format' => $format, 'filters' => $filters]);

        // After the row is there to be read. A guardrail that releases an export does so in one
        // transaction with it, and a worker that started sooner would find nothing.
        RunReportExport::dispatch($export->id)->afterCommit();

        return $export;
    }

    /**
     * A view the reader assembled themselves — a ranking, a breakdown, an exploration.
     *
     * Same row, same token, same audit entry, same expiry as a declared report. The only
     * difference is where the columns came from, and an export that skipped the audit trail
     * because nobody had named its shape in advance would be the one worth having.
     *
     * @param  array<string, mixed>  $filters
     * @param  Closure(string): array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: Generator, notes: list<string>}  $build
     * @param  ReportExport|null  $export  the row it was asked for with, where it waited for a worker
     */
    public function runView(User $user, string $format, array $filters, array $meta, Closure $build, ?ReportExport $export = null): ReportExport
    {
        return $this->record($user, self::AD_HOC, $format, $filters, $meta, $build, $export);
    }

    /**
     * A package or a filing, named in {@see ReportPackages} and put together by whoever may read
     * both halves of it. The same row, link, audit entry and expiry as any other export.
     *
     * @param  array<string, mixed>  $filters
     * @param  Closure(string): array{title: string, rows: Generator, class: string, columns?: list<string>, types?: list<string>, headers?: list<string>, notes?: list<string>, shape?: ?ReportShape, manifest?: array<string, mixed>, facts?: ?XbrlFacts}  $build
     * @param  ReportExport|null  $export  the row it was asked for with, where it waited for a worker
     */
    public function runPackage(User $user, string $key, string $format, array $filters, array $meta, Closure $build, ?ReportExport $export = null): ReportExport
    {
        if (! ReportPackages::has($key)) {
            // Without a declared list of who may open it, nobody could be refused it later.
            throw new InvalidArgumentException("There is no package called '{$key}'.");
        }

        return $this->record($user, $key, $format, $filters, $meta, $build, $export);
    }

    /**
     * Keep a file past the retention window because something rests on it.
     *
     * It stops expiring at the same moment: a file that is kept and cannot be opened is kept for
     * nobody. Who may open it is asked again on every download, as always.
     */
    public function hold(ReportExport $export, string $for): void
    {
        $export->forceFill([
            'held_for' => $for,
            'held_at' => CarbonImmutable::now(),
            'expires_at' => null,
        ])->save();

        $this->audit->log('export.held', $export, context: ['report' => $export->report_key, 'for' => $for]);
    }

    /**
     * Every file that says something about what the law asks of somebody says that it is a review aid
     * and not a determination. Added here and not by whoever puts a file together, so that no maker of
     * one can leave it out.
     *
     * @param  list<mixed>  $notes
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>  $filters
     * @return list<mixed>
     */
    private static function withWhatItIs(array $notes, string $key, array $meta, array $filters): array
    {
        $aboutTheLaw = in_array($key, ReportPackages::ALL, true)
            || ($meta['entity'] ?? null) !== null
            || ($meta['rules'] ?? null) !== null
            || ($filters['legal_entity_id'] ?? null) !== null
            || ($filters['legal_entity_ids'] ?? []) !== [];
        $said = ReviewAid::statement()[($meta['locale'] ?? 'en') === 'ar' ? 'ar' : 'en'];

        return $aboutTheLaw && ! in_array($said, $notes, true) ? [...$notes, $said] : $notes;
    }

    /**
     * What its reader sees on the page and may not take along is not in the file, and the file says so.
     *
     * @param  array<string, mixed>  $meta
     * @return list<string>
     */
    private static function whatWasLeftOut(array $meta): array
    {
        $leftOut = app(AuthorityInView::class)->leftOut();

        return array_map(
            static fn (string $what, string $permission): string => MissingPermission::leftOut($permission, $what)[($meta['locale'] ?? 'en') === 'ar' ? 1 : 0],
            array_keys($leftOut),
            $leftOut,
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  Closure(string): array<string, mixed>  $build
     */
    private function record(User $user, string $key, string $format, array $filters, array $meta, Closure $build, ?ReportExport $export = null): ReportExport
    {
        // The rows are read while they are written, so the whole of it is asked as a file.
        [$made, $figures] = Overheard::during(fn (): ReportExport => app(AuthorityInView::class)->forAFile(
            fn (): ReportExport => $this->write($user, $key, $format, $filters, $meta, $build, $export),
        ));

        if ($figures !== [] && $made->status === ReportExport::COMPLETED) {
            event(new AReportWasMade($made, $figures));
        }

        return $made;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  Closure(string): array<string, mixed>  $build
     */
    private function write(User $user, string $key, string $format, array $filters, array $meta, Closure $build, ?ReportExport $export): ReportExport
    {
        // A queued export already has its row, and the client may already be watching it.
        $export = $export === null
            ? ReportExport::query()->create([
                'user_id' => $user->id,
                'report_key' => $key,
                'format' => $format,
                'filters' => $filters,
                'status' => ReportExport::RUNNING,
                'download_token' => Str::random(64),
                'started_at' => CarbonImmutable::now(),
            ])
            : tap($export, static function (ReportExport $row): void {
                $row->forceFill([
                    'status' => ReportExport::RUNNING,
                    'started_at' => CarbonImmutable::now(),
                    'progress_rows' => 0,
                    'error' => null,
                    'attempts' => $row->attempts + 1,
                ])->save();
            });

        $maxRows = $format === 'zip'
            ? (int) config('premier.exports.package_max_rows', 500000)
            : (int) config('premier.exports.max_rows', 100000);
        $relative = null;

        try {
            $built = $build((string) ($meta['locale'] ?? 'en'));

            // A computed report asks for its figures when its first row is read, and only then is it
            // known what is left out of the file. The sentence that says so stands above the rows. One
            // that has nothing to give is over with that question, and cannot be gone through again.
            if (($built['rows'] ?? null) instanceof Generator && ! $built['rows']->valid()) {
                $built['rows'] = (static fn (): Generator => yield from [])();
            }

            // The sentences the report declares about itself travel with the file, so a
            // spreadsheet opened months later still says what it measured and on what basis.
            // What only the figures know: whose they are and which rules they came from.
            $meta = [...$meta, ...($built['about'] ?? [])];
            // And what is asked again of whoever opens the file later, kept where that is asked.
            $filters = [...$filters, ...array_filter(array_intersect_key($built['about'] ?? [], array_flip(['legal_entity_ids', 'relies_on', 'tax_numbers_of'])))];
            $meta['notes'] = self::withWhatItIs([...($built['notes'] ?? []), ...self::whatWasLeftOut($meta)], $key, $meta, $filters);

            // So the writer can align figures to the column's edge and keep a date on one
            // line, without guessing from the text in the cell.
            $meta['column_types'] = $built['types'] ?? [];
            $meta['columns'] = $built['columns'] ?? [];
            $meta['words'] = $built['words'] ?? [];
            $meta['shape'] = $built['shape'] ?? null;
            $meta['is_of_tables'] = $built['is_of_tables'] ?? false;
            $meta['artifact_class'] = $built['class'] ?? ArtifactClass::MANAGEMENT_REPORT;
            $meta['manifest'] = $built['manifest'] ?? [];
            $meta['facts'] = $built['facts'] ?? null;
            $meta['layout'] = $built['layout'] ?? null;

            if (($built['unavailable'] ?? false) && in_array($format, ['xml', 'json'], true)) {
                // The reason is among the notes. A program is given the report it asked for with no
                // rows in it, not a different table with a sentence where a figure should be.
                $built['rows'] = (static fn (): Generator => yield from [])();
            }

            $relative = 'exports/'.$export->id.'-'.Str::random(12).'.'.$format;

            // The writers need a real filesystem path: Chromium writes the PDF itself, and the
            // spreadsheet writer streams rather than returning a string to put somewhere. So they
            // write into a folder that goes with the work, and what is stored is sealed by then.
            [$result, $digest] = TemporaryFolder::during(function (string $folder) use ($format, $relative, $built, $export, $maxRows, $meta): array {
                $absolute = $folder.'/'.basename($relative);
                $result = $this->writer->write(
                    $format,
                    $absolute,
                    $built['title'],
                    $built['headers'] ?? [],
                    // Progress, cancellation and the time budget all live between two rows.
                    BoundedRows::wrap(
                        $built['rows'],
                        $export,
                        $maxRows,
                        (int) config('premier.exports.budget_seconds', 600),
                    ),
                    $meta,
                );

                return [$result, KeptFile::put(ReportExport::disk(), $relative, $absolute)];
            });

            $export->forceFill([
                'status' => ReportExport::COMPLETED,
                'filters' => $filters,
                'file_path' => $relative,
                'encryption' => ReportExport::SEALED_WITH_APP_KEY,
                'progress_rows' => $result['rows'],
                'file_size' => $result['bytes'],
                'row_count' => $result['rows'],
                'expires_at' => CarbonImmutable::now()->addHours((int) config('premier.exports.retention_hours', 48)),
                'completed_at' => CarbonImmutable::now(),
                'artifact_class' => $meta['artifact_class'],
                'content_sha256' => $digest,
                'validation' => $result['validation'] ?? null,
            ])->save();

            $this->audit->log('export.created', $export, context: [
                'report' => $key,
                'format' => $format,
                'rows' => $result['rows'],
                'filters' => $filters,
            ]);

            return $export->fresh();
        } catch (ReportCancelled $e) {
            // Asked to stop, and it stopped. Not a failure: the partial file goes, the row
            // says cancelled, and the audit trail records that a copy was started and never
            // handed over.
            self::discard($relative);

            $export->forceFill([
                'status' => ReportExport::CANCELLED,
                'error' => mb_substr(Redactor::string($e->getMessage()), 0, 1000),
                'completed_at' => CarbonImmutable::now(),
            ])->save();

            $this->audit->log('export.cancelled', $export, context: [
                'report' => $key,
                'format' => $format,
                'rows' => $export->progress_rows,
            ]);

            return $export->fresh();
        } catch (Throwable $e) {
            self::discard($relative);

            $export->forceFill([
                'status' => ReportExport::FAILED,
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

    /**
     * A half-written file is not a report and must not sit in storage waiting for the pruner to notice it.
     *
     * The storage may be the very thing that failed. Then nothing is on it, and the report still has to say
     * that it failed instead of going on being written for as long as anybody looks.
     */
    private static function discard(?string $relative): void
    {
        if ($relative === null) {
            return;
        }

        try {
            Storage::disk(ReportExport::disk())->delete($relative);
        } catch (Throwable) {
            // What made the report fail is what is told, and it is told below.
        }
    }
}
