<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Legal\Discovery\TellsOfTheLaw;
use Illuminate\Support\ServiceProvider;

/** Tells the center of a company that a text of the law which concerns it reads otherwise than before. */
final class LawfindProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(TellsOfTheLaw::class, LawIsToldToTheCenter::class);
    }
}
