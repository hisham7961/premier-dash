<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Markets\MarketsAtWork;
use App\Domain\Strategy\Officer\Rounds;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\LegalEntity;
use App\Models\StrategyMarket;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Thinks of the markets of a company again, or reads the official numbers of the one a person asked for. */
final class LookAtMarkets implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /** @var list<int> */
    public array $backoff = [120];

    public int $timeout = 600;

    public function __construct(public readonly int $legalEntityId, public readonly ?int $marketId = null, public readonly ?int $askedBy = null)
    {
        $this->onQueue($marketId === null ? 'strategy' : 'research');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return "strategy-markets:{$this->legalEntityId}:".($this->marketId ?? 'all');
    }

    public function uniqueFor(): int
    {
        return 1500;
    }

    /** A person asks for one of them. For all of them only a change asks, and that takes its place in the day of the adviser. */
    public function handle(LegalEntityContext $entities, StrategySwitch $switch, CompanyKnowledge $knowledge, MarketsAtWork $work, Rounds $rounds): void
    {
        if ($this->marketId === null) {
            TakeATurn::go($this->legalEntityId, $rounds->afterAChange($this->legalEntityId, 'strategy.markets.think'));

            return;
        }

        $entities->runOnly($this->legalEntityId, function () use ($switch, $knowledge, $work): void {
            $company = LegalEntity::query()->find($this->legalEntityId);

            if ($company === null || ! $switch->worksFor($company)) {
                return;
            }

            $who = $knowledge->of($company);

            $market = StrategyMarket::query()->whateverItNeeds()->where('kind', StrategyMarket::COUNTRY)->find($this->marketId);
            $market === null || $work->read($who, now()->addMinutes(8)->toDateTimeImmutable(), $market, $this->askedBy === null ? null : User::query()->find($this->askedBy));
        });
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('strategy.markets.not_looked_at', ['entity' => $this->legalEntityId, 'market' => $this->marketId, 'why' => $e === null ? null : $e::class]);
    }
}
