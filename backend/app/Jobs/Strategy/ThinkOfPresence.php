<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Officer\Rounds;
use App\Domain\Strategy\Presence\Turns\ThinksOfPresenceAgain;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** The profile says something else, or a table was brought: what follows from what was read is worked out again. */
final class ThinkOfPresence implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public int $timeout = 300;

    /** @param  int|null  $askedBy  who asked for it, or null where it follows from a change */
    public function __construct(public readonly int $legalEntityId, public readonly ?int $askedBy = null)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "strategy-presence-think:{$this->legalEntityId}:".($this->askedBy ?? 'changed');
    }

    public function uniqueFor(): int
    {
        return 900;
    }

    /** What a person asked for is done at once, while they may still ask for it. What follows from a change takes its place in the day of the adviser. */
    public function handle(Turns $turns, Rounds $rounds, ThinksOfPresenceAgain $again): void
    {
        if ($this->askedBy === null) {
            TakeATurn::go($this->legalEntityId, $rounds->afterAChange($this->legalEntityId, ThinksOfPresenceAgain::NAME));

            return;
        }

        $turns->workFor($this->legalEntityId, static fn ($company) => $again->take(new Turn($company, 'asked', now()->addMinutes(4)->toDateTimeImmutable())), $this->askedBy, Permissions::STRATEGY_PREPARE);
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('strategy.presence.not_worked_out', ['entity' => $this->legalEntityId, 'why' => $e === null ? null : $e::class]);
    }
}
