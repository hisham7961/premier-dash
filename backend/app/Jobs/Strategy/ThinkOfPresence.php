<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Presence\PresenceAtWork;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\LegalEntity;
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

    public function __construct(public readonly int $legalEntityId)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "strategy-presence-think:{$this->legalEntityId}";
    }

    public function uniqueFor(): int
    {
        return 900;
    }

    public function handle(LegalEntityContext $entities, StrategySwitch $switch, CompanyKnowledge $knowledge, PresenceAtWork $work): void
    {
        $entities->runOnly($this->legalEntityId, function () use ($switch, $knowledge, $work): void {
            $company = LegalEntity::query()->find($this->legalEntityId);

            if ($company === null || ! $switch->worksFor($company)) {
                return;
            }

            $work->think($knowledge->of($company), anew: true);
        });
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('strategy.presence.not_worked_out', ['entity' => $this->legalEntityId, 'why' => $e === null ? null : $e::class]);
    }
}
