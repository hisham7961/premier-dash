<?php

declare(strict_types=1);

namespace App\Jobs\Strategy;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Office\BriefKinds;
use App\Domain\Strategy\Office\BriefMaker;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\StrategyBrief;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Writes one brief somebody asked for. Asked twice it is written once, and the page can ask how far it is. */
final class WriteABrief implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public const WAITING = 'waiting';

    public const FAILED = 'failed';

    public const WRITTEN = 'written';

    private const KEPT_SECONDS = 3600;

    public int $tries = 2;

    /** @var list<int> */
    public array $backoff = [30];

    public int $timeout = 840;

    public function __construct(public readonly int $entityId, public readonly string $kind, public readonly string $from, public readonly string $to, public readonly int $askedBy)
    {
        $this->onQueue('strategy');
        $this->afterCommit();
    }

    public static function ask(int $company, string $kind, DateRange $days, int $by): void
    {
        Cache::put(self::placeOf($company, $kind, BriefKinds::slot($days)), self::WAITING, self::KEPT_SECONDS);
        self::dispatch($company, $kind, $days->startDate(), $days->endDate(), $by);
    }

    /** Null where nobody asked for it lately. */
    public static function stateOf(int $company, string $kind, string $slot): ?string
    {
        return Cache::get(self::placeOf($company, $kind, $slot));
    }

    public function uniqueId(): string
    {
        return self::placeOf($this->entityId, $this->kind, $this->from.'_'.$this->to);
    }

    public function uniqueFor(): int
    {
        return 1800;
    }

    public function handle(Turns $turns, BriefMaker $maker, CompanyKnowledge $knowledge): void
    {
        // Where the center was turned off meanwhile, or their right to ask was taken away, nothing is written, and nobody waits for it.
        Cache::put($this->uniqueId(), self::FAILED, self::KEPT_SECONDS);

        $turns->workFor($this->entityId, function ($company) use ($maker, $knowledge): void {
            Cache::put($this->uniqueId(), self::WAITING, self::KEPT_SECONDS);
            $maker->make($knowledge->of($company), $this->kind, DateRange::of($this->from, $this->to), StrategyBrief::BY_A_PERSON, User::query()->find($this->askedBy));
            Cache::put($this->uniqueId(), self::WRITTEN, self::KEPT_SECONDS);
        }, $this->askedBy, Permissions::STRATEGY_PREPARE);
    }

    public function failed(?Throwable $e): void
    {
        Cache::put($this->uniqueId(), self::FAILED, self::KEPT_SECONDS);
    }

    private static function placeOf(int $company, string $kind, string $slot): string
    {
        return "strategy-brief-asked:{$company}:{$kind}:{$slot}";
    }
}
