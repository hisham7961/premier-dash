<?php

declare(strict_types=1);

namespace App\Domain\Support\Faults;

use App\Domain\Support\Redactor;
use Illuminate\Log\Logger;
use Monolog\LogRecord;
use Throwable;

/**
 * Every fault a log is given is written down without credentials and without what a row held.
 *
 * The framework logs what nothing caught, in the words of whoever threw it. Only the message and the
 * faults themselves are cleaned. What this platform puts beside them it has composed itself, and some of
 * it has to be kept whole: the seal of the audit trail is read back out of the security log.
 */
final class CleanLog
{
    public function __invoke(Logger $logger): void
    {
        $logger->pushProcessor(self::cleaned(...));
    }

    public static function cleaned(LogRecord $record): LogRecord
    {
        return $record->with(
            message: Redactor::string($record->message),
            context: array_map(
                static fn (mixed $value): mixed => $value instanceof Throwable ? Redactor::string((string) $value) : $value,
                $record->context,
            ),
        );
    }
}
