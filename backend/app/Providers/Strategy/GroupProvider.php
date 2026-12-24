<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\StandsInThePortfolio;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Group\GroupInTheCenter;
use App\Domain\Strategy\Group\Portfolio;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/** Several companies beside one another, and what each of them asks capital for. */
final class GroupProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->when(Portfolio::class)->needs('$parts')->give(static fn (Application $app): iterable => $app->tagged(StandsInThePortfolio::class));

        foreach ([SaysWhatWaits::class, TellsTheTower::class, IsFoundBySearch::class, SpeaksInABrief::class, StandsInThePortfolio::class] as $surface) {
            $this->app->tag(GroupInTheCenter::class, $surface);
        }
    }
}
