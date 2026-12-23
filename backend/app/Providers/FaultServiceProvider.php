<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Support\Faults\FailedJobs;
use App\Domain\Support\Faults\QuietPostgres;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Connection;
use Illuminate\Queue\Failed\DatabaseUuidFailedJobProvider;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Support\ServiceProvider;

/** What a fault may say, wherever it is kept. What a log makes of one is in `config/logging.php`. */
final class FaultServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // A trace says which calls led there, and not what they were called with.
        ini_set('zend.exception_ignore_args', '1');

        Connection::resolverFor('pgsql', static fn (mixed ...$connection): QuietPostgres => new QuietPostgres(...$connection));

        $this->app->extend('queue.failer', static fn (FailedJobProviderInterface $kept, Application $app): FailedJobProviderInterface => $kept instanceof DatabaseUuidFailedJobProvider
            ? new FailedJobs($app['db'], $app['config']['queue.failed.database'], $app['config']['queue.failed.table'])
            : $kept);
    }
}
