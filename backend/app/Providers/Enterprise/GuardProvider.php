<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Enterprise\Guard\Questions;
use App\Domain\Strategy\Contracts\AsksForAGuardian;
use Illuminate\Support\ServiceProvider;

/** The guardians of the strategy center ask what the sources of a company tell, and only there does one stand. */
final class GuardProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([Questions::class], AsksForAGuardian::TAG);
    }
}
