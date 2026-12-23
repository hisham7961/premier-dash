<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ReportExport;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes generated report files once their retention window has passed.
 *
 * Exports contain financial detail, so they are not kept indefinitely. The database row is
 * retained (marked expired) so the audit trail still shows that an export was produced,
 * by whom and with which filters — only the file itself goes. A held file is the exception.
 *
 * A worker that was stopped can leave a file that no record names. Its record has ended and says so,
 * and what it left goes here as well.
 */
class PruneExports extends Command
{
    protected $signature = 'premier:prune-exports {--dry-run}';

    protected $description = 'Delete expired report export files';

    public function handle(): int
    {
        $retentionHours = (int) config('premier.exports.retention_hours', 48);
        $cutoff = CarbonImmutable::now()->subHours($retentionHours);
        $disk = Storage::disk(ReportExport::disk());

        $expired = ReportExport::query()
            // The states in which a file may still be on disk. This used to read
            // ['ready', 'processing', 'queued'] — three values nothing has ever written, the
            // runner having always filed a finished export as `completed`. So the query
            // matched nothing, no file was ever deleted, and the 48-hour retention the
            // product promises was not kept. `ReportExport` now holds the one vocabulary.
            ->whereIn('status', ReportExport::HOLDS_A_FILE)
            // A file a signed close or a filing rests on stays for as long as that does.
            ->whereNull('held_for')
            ->where(function ($q) use ($cutoff) {
                $q->where('expires_at', '<', CarbonImmutable::now())
                    ->orWhere('created_at', '<', $cutoff);
            })
            ->get();

        $deleted = 0;
        $missing = 0;

        foreach ($expired as $export) {
            if ($export->file_path !== null && $disk->exists($export->file_path)) {
                if (! $this->option('dry-run')) {
                    $disk->delete($export->file_path);
                }
                $deleted++;
            } elseif ($export->file_path !== null) {
                $missing++;
            }

            if (! $this->option('dry-run')) {
                $export->forceFill([
                    'status' => ReportExport::EXPIRED,
                    'file_path' => null,
                    'file_size' => null,
                ])->save();
            }
        }

        $left = $this->leftByAStoppedWorker($disk);

        if (! $this->option('dry-run') && $left !== []) {
            $disk->delete($left);

            foreach ($disk->directories('exports') as $folder) {
                if ($disk->allFiles($folder) === []) {
                    $disk->deleteDirectory($folder);
                }
            }
        }

        $this->info(($this->option('dry-run') ? '[dry-run] ' : '')
            ."{$expired->count()} export(s) past retention ({$retentionHours}h); {$deleted} file(s) deleted"
            .($missing > 0 ? ", {$missing} already gone" : '')
            .($left !== [] ? ', and '.count($left).' that a stopped worker had left' : '').'.');

        return self::SUCCESS;
    }

    /**
     * Files of a record that has ended and does not name them, once they are a day old.
     *
     * One whose record is not there is left alone, and so is one that is older than its record: they
     * belong to a database that was replaced, and it may be put back.
     *
     * @return list<string>
     */
    private function leftByAStoppedWorker(Filesystem $disk): array
    {
        $old = [];

        foreach ($disk->allFiles('exports') as $path) {
            $written = $disk->lastModified($path);

            if (preg_match('~^exports/(\d+)-~', $path, $of) === 1 && $written < CarbonImmutable::now()->subDay()->getTimestamp()) {
                $old[] = ['path' => $path, 'id' => (int) $of[1], 'written' => $written];
            }
        }

        $left = [];

        foreach (array_chunk($old, 500) as $some) {
            $ended = ReportExport::query()->whereIn('id', array_unique(array_column($some, 'id')))->whereNotIn('status', ReportExport::IN_FLIGHT)
                ->get(['id', 'file_path', 'created_at'])->keyBy('id');

            foreach ($some as ['path' => $path, 'id' => $id, 'written' => $written]) {
                $record = $ended->get($id);

                if ($record !== null && $record->file_path !== $path && $written >= (int) $record->created_at?->getTimestamp()) {
                    $left[] = $path;
                }
            }
        }

        return $left;
    }
}
