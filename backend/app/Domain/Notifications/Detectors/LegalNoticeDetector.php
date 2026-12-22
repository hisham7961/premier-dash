<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\LegalNotices;

/**
 * One legal alert type, answered by the compliance centre.
 *
 * It holds no query. What is due, for whom and how it is worded is decided on the other side of
 * {@see LegalNotices}; what happens to it from there on is the same path every alert takes.
 */
final class LegalNoticeDetector implements Detector
{
    public function __construct(
        private readonly string $type,
        private readonly LegalNotices $notices,
    ) {}

    public function type(): string
    {
        return $this->type;
    }

    public function detect(DetectionWindow $window): iterable
    {
        return $this->notices->candidates($this->type, $window);
    }
}
