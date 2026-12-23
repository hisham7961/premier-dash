<?php

declare(strict_types=1);

namespace App\Domain\Support\Faults;

use App\Domain\Support\Redactor;
use Illuminate\Queue\Failed\DatabaseUuidFailedJobProvider;

/** Work that failed, kept with why, and the why cleaned as it is everywhere else that keeps one. */
final class FailedJobs extends DatabaseUuidFailedJobProvider
{
    public function log($connection, $queue, $payload, $exception)
    {
        return parent::log($connection, $queue, $payload, Redactor::string((string) $exception));
    }
}
