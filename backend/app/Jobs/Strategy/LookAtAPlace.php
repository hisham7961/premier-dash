<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Presence\PresenceAtWork;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\LegalEntity;
use App\Models\StrategyPresencePlace;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Somebody would like one site or one channel looked at now. */
final class LookAtAPlace implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public int $timeout = 300;

    public function __construct(public readonly int $legalEntityId, public readonly int $placeId, public readonly ?int $askedBy = null)
    {
        $this->onQueue('research');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "strategy-presence-place:{$this->placeId}";
    }

    public function uniqueFor(): int
    {
        return 900;
    }

    public function handle(Turns $turns, CompanyKnowledge $knowledge, PresenceAtWork $work): void
    {
        $turns->workFor($this->legalEntityId, function (LegalEntity $company) use ($knowledge, $work): void {
            $place = StrategyPresencePlace::query()->whateverItNeeds()->where('is_followed', true)->find($this->placeId);

            if ($place !== null) {
                $who = $knowledge->of($company);
                $work->read($who, now()->addSeconds(240)->toDateTimeImmutable(), $place, $this->askedBy === null ? null : User::query()->find($this->askedBy));
                $work->think($who);
            }
        }, $this->askedBy);
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('strategy.presence.place_not_read', ['entity' => $this->legalEntityId, 'why' => $e === null ? null : $e::class]);
    }
}
