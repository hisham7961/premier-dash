<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Files\Imports;
use Illuminate\Console\Command;

/** A file somebody looked at and did not take stays an hour. This lets it go. */
final class ClearConnectFiles extends Command
{
    protected $signature = 'premier:connect-files-clear';

    protected $description = 'Let go of tables and statements that were looked at and not taken';

    public function handle(Imports $imports, LegalEntityContext $entities): int
    {
        $this->info($entities->runUnscoped(static fn (): int => $imports->sweep()).' files let go');

        return self::SUCCESS;
    }
}
