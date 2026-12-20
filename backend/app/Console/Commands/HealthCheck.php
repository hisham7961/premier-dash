<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Providers\HealthServiceProvider;
use Illuminate\Console\Command;

/**
 * The same health probe as `GET /up`, for a container that serves no HTTP.
 *
 * `php` runs php-fpm and `scheduler` runs `schedule:work`; neither answers a port, so neither
 * can be asked `/up`. Both are given this command as their Docker healthcheck instead, so the
 * two roles report on the dependencies they would fail on rather than on nothing at all.
 *
 * Exit 0 when the database and Redis both answer, 1 when either does not — which is all
 * Docker reads. The failing dependency is printed for `docker inspect`'s stored output.
 */
final class HealthCheck extends Command
{
    protected $signature = 'premier:health';

    protected $description = 'Check that this container can reach the database and Redis.';

    public function handle(): int
    {
        $failures = HealthServiceProvider::probe();

        if ($failures === []) {
            $this->line('database and redis are reachable');

            return self::SUCCESS;
        }

        foreach ($failures as $failure) {
            $this->line('unreachable: '.$failure);
        }

        return self::FAILURE;
    }
}
