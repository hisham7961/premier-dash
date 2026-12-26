<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Connect\Hooks\HookClock;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use Illuminate\Console\Command;

/** Every minute: messages and events whose turn is due, those that wait to be tried again and those a killed worker left. */
final class SendForTheHub extends Command
{
    protected $signature = 'premier:hub-due {--listen : Look besides for doors at which no message came while readings find news}';

    protected $description = 'Send for the messages and events that are due';

    public function handle(HookClock $clock, EnterpriseSwitch $switch): int
    {
        if ($switch->isOn()) {
            $sent = $clock->send();
            $this->info("messages of {$sent['messages']} companies, events of {$sent['events']}");
            $this->option('listen') && $this->info($clock->listen().' doors went quiet');
        }

        return self::SUCCESS;
    }
}
