<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Rivals\RivalBook;
use App\Domain\Strategy\Rivals\RivalsAtWork;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Works out again what the competitors of a company are to it, and reads the pages of one of them first where a person asked. */
final class LookAtRivals implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /** @var list<int> */
    public array $backoff = [120];

    public int $timeout = 600;

    public function __construct(public readonly int $legalEntityId, public readonly ?int $partyId = null, public readonly ?int $askedBy = null)
    {
        $this->onQueue($partyId === null ? 'strategy' : 'research');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "strategy-rivals:{$this->legalEntityId}:".($this->partyId ?? 'all');
    }

    public function uniqueFor(): int
    {
        return 1500;
    }

    public function handle(Turns $turns, CompanyKnowledge $knowledge, RivalsAtWork $work): void
    {
        $turns->workFor($this->legalEntityId, function (LegalEntity $company) use ($knowledge, $work): void {
            $who = $knowledge->of($company);
            $until = now()->addMinutes(8)->toDateTimeImmutable();
            $party = $this->partyId === null ? null : RivalBook::followed()->whateverItNeeds()->find($this->partyId);

            if ($this->partyId !== null && $party === null) {
                return;
            }

            $party === null || $work->read($who, $until, $party, $this->askedBy === null ? null : User::query()->find($this->askedBy));
            $work->think($who, $until, $party);
        }, $this->askedBy);
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('strategy.rivals.not_looked_at', ['entity' => $this->legalEntityId, 'party' => $this->partyId, 'why' => $e === null ? null : $e::class]);
    }
}
