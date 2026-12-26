<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Connect\Runs\Due;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use Illuminate\Console\Command;

/** Every minute: what is due is put into the line, what a killed worker left is taken up, and what is late is told. */
final class ReadWhatIsDue extends Command
{
    protected $signature = 'premier:connect-due';

    protected $description = 'Put the readings that are due into the line';

    public function handle(Due $due, EnterpriseSwitch $switch): int
    {
        if ($switch->isOn()) {
            $done = $due->work();
            $this->info(implode(', ', array_map(static fn (string $what, int $many): string => "{$what} {$many}", array_keys($done), $done)));
        }

        return self::SUCCESS;
    }
}
