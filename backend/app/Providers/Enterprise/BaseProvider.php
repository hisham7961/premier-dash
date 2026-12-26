<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Enterprise\Contracts\SaysWhatIsStopped;
use Illuminate\Support\ServiceProvider;

/** What the ground of the center asks of the older ones. */
final class BaseProvider extends ServiceProvider
{
    public array $bindings = [SaysWhatIsStopped::class => StopsOfTheWorkforce::class];
}
