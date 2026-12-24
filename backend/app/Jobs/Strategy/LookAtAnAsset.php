<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Research\BoundedAllowance;
use App\Domain\Research\PageRead;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Registers\AssetScout;
use App\Models\LegalEntity;
use App\Models\StrategyAsset;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Reads one address of a company because somebody asked for it now. It runs as nobody, inside that company alone. */
final class LookAtAnAsset implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    private const PAGES = 5;

    public int $tries = 1;

    /** @var list<int> */
    public array $backoff = [];

    public int $timeout = 180;

    public function __construct(public int $entityId, public int $assetId)
    {
        $this->onQueue('research');
    }

    public function uniqueId(): string
    {
        return $this->entityId.':'.$this->assetId;
    }

    public function uniqueFor(): int
    {
        return 300;
    }

    public function handle(LegalEntityContext $entities, CompanyContext $companies, StrategySwitch $switch, CompanyKnowledge $knowledge, AssetScout $scout): void
    {
        $entities->runOnly($this->entityId, fn () => $companies->runOver(CompanyAuthority::companiesBehind($this->entityId), function () use ($switch, $knowledge, $scout): void {
            $company = LegalEntity::query()->find($this->entityId);
            $asset = StrategyAsset::query()->find($this->assetId);

            if ($company !== null && $asset?->address !== null && $switch->isOnFor($company)) {
                $scout->look($knowledge->of($company), $asset, BoundedAllowance::forPages(self::PAGES, 1));
            }
        }));
    }

    public function failed(?Throwable $e): void
    {
        app(LegalEntityContext::class)->runOnly($this->entityId, fn () => StrategyAsset::query()->whereKey($this->assetId)
            ->update(['look_state' => PageRead::FAILED, 'look_reason' => 'interrupted', 'looked_at' => now()]));
    }
}
