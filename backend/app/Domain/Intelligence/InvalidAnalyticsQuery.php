<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use RuntimeException;

/**
 * A question the engine will not answer, with the field that made it illegal.
 *
 * Carries its own HTTP status so the difference between "that is not a metric" and "that metric
 * is not yours to read" survives the trip to the client: 422 for a malformed question, 403 for one
 * that is well formed but out of the reader's reach.
 *
 * `arabic` is the same sentence for a reader of Arabic, wherever a page can lead somebody to it. One
 * that only a program can cause has none, and that reader is told which field it was.
 */
final class InvalidAnalyticsQuery extends RuntimeException
{
    public function __construct(
        public readonly string $field,
        string $message,
        public readonly int $status = 422,
        public readonly ?string $arabic = null,
    ) {
        parent::__construct($message);
    }
}
