<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use Brick\Math\BigDecimal;
use JsonSerializable;

/**
 * One bucket that sat far enough from its own baseline to be worth a second look.
 *
 * Says what was measured, what the rest of the series would have led you to expect, and how
 * far apart those are — never why. The brief is explicit: *"Do not infer causation from
 * correlation."* An unusual month is a question, and this object is careful to pose it
 * rather than answer it.
 */
final class Anomaly implements JsonSerializable
{
    public const HIGH = 'unusually_high';

    public const LOW = 'unusually_low';

    public function __construct(
        public readonly string $bucket,
        public readonly string $direction,
        public readonly BigDecimal $observed,
        public readonly BigDecimal $expected,
        public readonly BigDecimal $deviation,
        public readonly BigDecimal $score,
    ) {}

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'bucket' => $this->bucket,
            'direction' => $this->direction,
            'observed' => $this->observed->__toString(),
            'expected' => $this->expected->__toString(),
            'deviation' => $this->deviation->__toString(),
            // How many typical deviations away this sits. Reported so a reader can tell a
            // bucket that is merely notable from one that is extraordinary, and so the
            // threshold is a number rather than a mood.
            'score' => $this->score->__toString(),
        ];
    }
}
