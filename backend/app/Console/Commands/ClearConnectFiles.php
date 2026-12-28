<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Files\ForAWhile;
use App\Domain\Connect\Files\Imports;
use App\Models\ConnectImport;
use App\Models\ReportExport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** A file somebody looked at and did not take stays an hour. This lets it go. */
final class ClearConnectFiles extends Command
{
    protected $signature = 'premier:connect-files-clear';

    protected $description = 'Let go of tables and statements that were looked at and not taken';

    public function handle(Imports $imports, LegalEntityContext $entities): int
    {
        // Only for which companies a file lies here is read. What goes is settled below, one company in view.
        $companies = $entities->runUnscoped(static fn (): array => ConnectImport::query()->whereNotNull('file_path')->distinct()->pluck('legal_entity_id')->all());
        $folders = array_map(static fn (string $one): int => (int) basename($one), Storage::disk(ReportExport::disk())->directories(ForAWhile::FOLDER));
        [$gone, $failed] = [0, false];

        foreach (array_unique([...array_map(intval(...), $companies), ...array_filter($folders)]) as $company) {
            // What is wrong with one company keeps no other from its turn.
            try {
                $gone += $entities->runOnly($company, static fn (): int => $imports->sweep($company));
            } catch (Throwable $e) {
                report($e);
                $failed = true;
            }
        }

        $this->info($gone.' files let go');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
