<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ReportExport;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes generated report files once their retention window has passed.
 *
 * Exports contain financial detail, so they are not kept indefinitely. The database row is
 * retained (marked expired) so the audit trail still shows that an export was produced,
 * by whom and with which filters — only the file itself goes. A held file is the exception.
 */
class PruneExports extends Command
{
    protected $signature = 'premier:prune-exports {--dry-run}';

    protected $description = 'Delete expired report export files';

    public function handle(): int
    {
        $retentionHours = (int) config('premier.exports.retention_hours', 48);
        $cutoff = CarbonImmutable::now()->subHours($retentionHours);
        $disk = Storage::disk(config('premier.exports.disk', 'local'));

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

        $this->info(($this->option('dry-run') ? '[dry-run] ' : '')
            ."{$expired->count()} export(s) past retention ({$retentionHours}h); {$deleted} file(s) deleted"
            .($missing > 0 ? ", {$missing} already gone" : '').'.');

        return self::SUCCESS;
    }
}
