<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Ai\Attachments\Scanning\AnswersForItself;
use App\Domain\Ai\Attachments\Scanning\ClamAvScanner;
use App\Domain\Ai\Attachments\Scanning\FileScanner;
use App\Domain\Ai\Attachments\Scanning\NoFileScanner;
use App\Domain\Ai\Attachments\Scanning\ScannerStanding;
use App\Domain\Ai\Attachments\Scanning\ScanVerdict;
use App\Domain\Ai\Attachments\Scanning\SetAside;
use App\Domain\Support\TemporaryFolder;
use App\Jobs\ReadAttachment;
use App\Models\AiAttachment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Has the scanner look at every kept file it has not looked at.
 *
 * What came in while it did not answer, and every file from before it was connected. Nobody can open
 * any of them until this has been round. Run every few minutes, and again by hand as often as anybody
 * likes: a file is looked at once.
 */
final class ScanFiles extends Command
{
    protected $signature = 'premier:scan-files {--seconds=240 : How long this round may take}';

    protected $description = 'Have the malware scanner look at every kept file it has not looked at';

    /** @var array<string, int> */
    private array $counted = ['clean' => 0, 'set aside' => 0, 'without an answer' => 0, 'not there' => 0];

    public function handle(FileScanner $scanner, ScannerStanding $standing, SetAside $aside): int
    {
        if ($scanner instanceof NoFileScanner) {
            $this->line('No malware scanner is connected, so no file is looked at.');
            $this->readWhatWaited();

            return self::SUCCESS;
        }

        $until = microtime(true) + max(1, (int) $this->option('seconds'));

        if (! self::answers($scanner, $standing)) {
            // Not a failure of this command. It would be reported as one every few minutes, and the trail has
            // it once, which is where whoever decides about files is told from.
            $this->warn('The malware scanner does not answer. Files wait and open for nobody until it does.');

            return self::SUCCESS;
        }

        // Nobody waits for this in front of a screen, so the scanner is given its time.
        $scanner = $scanner instanceof ClamAvScanner ? $scanner->patiently() : $scanner;

        foreach ($this->waiting() as $id) {
            if (microtime(true) >= $until) {
                break;
            }

            if ($this->lookAt((int) $id, $scanner, $aside) === null && ! self::answers($scanner, $standing)) {
                $this->warn('The malware scanner stopped answering. What is left waits for the next round.');

                break;
            }
        }

        $left = AiAttachment::query()->where('scan_state', ScanVerdict::NOT_SCANNED)->whereNotNull('path')->count();
        $this->info(implode(', ', array_map(static fn (int $n, string $what): string => $n.' '.$what, $this->counted, array_keys($this->counted))).'. '.$left.' still waiting.');

        return self::SUCCESS;
    }

    /** What arrived while it was silent, then what is older, and what was tried in vain at the end. */
    private function waiting(): iterable
    {
        return AiAttachment::query()
            ->where('scan_state', ScanVerdict::NOT_SCANNED)
            ->whereNotNull('path')
            ->orderByRaw('case when state = ? then 0 else 1 end', [AiAttachment::WAITING])
            ->orderByRaw('scan_tried_at asc nulls first')
            ->orderBy('id')
            ->pluck('id');
    }

    /** Null where the scanner said nothing about it. */
    private function lookAt(int $id, FileScanner $scanner, SetAside $aside): ?ScanVerdict
    {
        $file = AiAttachment::query()->find($id);
        [$bytes] = $file?->intact() ?? [null];

        if ($bytes === null) {
            // Its page says already that the file is gone or altered. There is nothing here to look at.
            AiAttachment::query()->whereKey($id)->update(['scan_tried_at' => now()]);
            $this->counted['not there']++;

            return ScanVerdict::notScanned();
        }

        $verdict = TemporaryFolder::during(static function (string $folder) use ($scanner, $bytes): ScanVerdict {
            file_put_contents($folder.'/file', $bytes);

            return $scanner->scan($folder.'/file');
        });

        $this->counted[match (true) {
            $verdict->isQuarantined() => 'set aside',
            $verdict->state === ScanVerdict::CLEAN => 'clean',
            default => 'without an answer',
        }]++;

        $file = DB::transaction(static function () use ($id, $verdict, $aside): ?AiAttachment {
            $file = AiAttachment::query()->lockForUpdate()->find($id);

            // Taken away while it was looked at, or looked at by somebody else.
            if ($file === null || $file->path === null || $file->scan_state !== ScanVerdict::NOT_SCANNED) {
                return null;
            }

            $file->forceFill([...$verdict->columns(), ...match (true) {
                $verdict->isQuarantined() => ['state' => AiAttachment::QUARANTINED, 'failure' => 'malware_found', 'text' => null, 'summary' => null, 'flags' => null],
                $verdict->state === ScanVerdict::CLEAN && $file->failure === AiAttachment::SCAN_AWAITED => ['failure' => AiAttachment::READING_QUEUED],
                default => [],
            }])->save();

            if ($verdict->isQuarantined()) {
                $aside->tell($file);
            }

            return $file;
        });

        if ($file !== null) {
            ReadAttachment::soon($file);
        }

        return $verdict->isWaiting() ? null : $verdict;
    }

    private static function answers(FileScanner $scanner, ScannerStanding $standing): bool
    {
        if (! $scanner instanceof AnswersForItself) {
            return true;
        }

        $there = $scanner->about() !== null;
        $standing->heard($there);

        return $there;
    }

    /** The scanner was switched off while files waited for it. They are read as what they are: never scanned. */
    private function readWhatWaited(): void
    {
        AiAttachment::query()
            ->where('state', AiAttachment::WAITING)
            ->where('failure', AiAttachment::SCAN_AWAITED)
            ->whereNotNull('path')
            ->each(static function (AiAttachment $file): void {
                $file->forceFill(['failure' => AiAttachment::READING_QUEUED])->save();
                ReadAttachment::soon($file);
            });
    }
}
