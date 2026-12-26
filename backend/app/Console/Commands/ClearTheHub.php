<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Hooks\HookClock;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Fabric\Events\ClearEvents;
use App\Models\FabricKeepRule;
use Illuminate\Console\Command;
use Throwable;

/** Each night: the words of messages nobody needs any more, old messages, and events a company no longer keeps. */
final class ClearTheHub extends Command
{
    protected $signature = 'premier:hub-clear';

    protected $description = 'Let go of messages and events that are past what is kept';

    public function handle(HookClock $clock, ClearEvents $events, EnterpriseSwitch $switch, LegalEntityContext $entities): int
    {
        // The words of a message are let go whether the center is on or not: they were only ever kept for its work.
        $went = $clock->clear();
        $failed = false;
        $gone = 0;

        if ($switch->isOn()) {
            $companies = $entities->runUnscoped(static fn (): array => FabricKeepRule::query()->distinct()->orderBy('legal_entity_id')->pluck('legal_entity_id')->all());

            foreach ($switch->among(array_map(intval(...), $companies)) as $company) {
                try {
                    $gone += $entities->runOnly($company, static fn (): int => $events->of($company));
                } catch (Throwable $e) {
                    report($e);
                    $failed = true;
                }
            }
        }

        $this->info("{$went['words']} words, {$went['messages']} messages and {$gone} events went.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
