<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\AuditTrail;
use Illuminate\Console\Command;

/**
 * Seal the audit log entries that no seal covers yet, so that one of them going missing is noticed.
 */
final class SealAuditTrail extends Command
{
    protected $signature = 'premier:seal-audit-trail {--everywhere : Look through the whole log and not only its recent end}';

    protected $description = 'Seal the audit log entries written since the last time';

    public function handle(AuditTrail $trail): int
    {
        $this->info(sprintf('%d entries sealed.', $trail->seal((bool) $this->option('everywhere'))));

        return self::SUCCESS;
    }
}
