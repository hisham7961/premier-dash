<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Strategy\Board\BoardRoom;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Officer\Duties;
use App\Domain\Strategy\Officer\Mandates;
use App\Domain\Strategy\Officer\Terms;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\StrategyBoardSession;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Holds one meeting of the board. Sent twice, or begun again after its worker died, it is still held once. */
final class HoldTheBoard implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 540;

    public function __construct(public readonly int $entityId, public readonly int $sessionId)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public function handle(Turns $turns, BoardRoom $room, CompanyKnowledge $knowledge, Mandates $mandates): void
    {
        $turns->workFor($this->entityId, function ($company) use ($room, $knowledge, $mandates): void {
            $isAskedFor = StrategyBoardSession::query()->whateverItNeeds()->whereKey($this->sessionId)->value('called_by') !== null;

            // One the adviser called went through its day. Where the mandate ended meanwhile it waits, and is held once that is allowed.
            if (! $isAskedFor && $mandates->of($this->entityId)->modeOf(Duties::FOLLOW_UP) === Terms::OFF) {
                return;
            }

            $session = $room->claim($this->sessionId);

            if ($session !== null) {
                $room->hold($knowledge->of($company), $session);
            }
        });
    }

    /** Whoever called the board can call it again, and is told that this one came to nothing. */
    public function failed(?Throwable $e): void
    {
        app(InsideOneCompany::class)->run($this->entityId, fn () => app(BoardRoom::class)->failed($this->sessionId));
    }
}
