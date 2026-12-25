<?php

declare(strict_types=1);

namespace App\Providers\Workforce;

use App\Domain\Workforce\Contracts;
use App\Domain\Workforce\Quality\Gates;
use App\Domain\Workforce\Quality\ReviewDesk;
use Illuminate\Support\ServiceProvider;

/** What is checked before and after a piece of work, and who looks at what came out of it. */
final class QualityProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Contracts\Gates::class, Gates::class);
        $this->app->bind(Contracts\ReviewDesk::class, ReviewDesk::class);
    }
}
