<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Workforce\Governance\ApprovalNotices;
use App\Domain\Workforce\Governance\HoldBook;
use Illuminate\Console\Command;

final class GoOverWorkforceGovernance extends Command
{
    protected $signature = 'premier:workforce-governance';

    protected $description = 'Put down when the work under a pause or a stop has come to rest, and tell of decisions that wait';

    public function handle(HoldBook $book, ApprovalNotices $notices): int
    {
        $settled = $book->settle();
        $this->info($settled.' came to rest, '.$notices->tell().' decisions gone over.');

        return self::SUCCESS;
    }
}
