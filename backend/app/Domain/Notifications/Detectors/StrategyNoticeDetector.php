<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use Closure;

/**
 * Says what the strategic center has to say of one kind. What that is comes in as a reading, so that the notices
 * need not know the center.
 */
final class StrategyNoticeDetector implements Detector
{
    /** @param  Closure(DetectionWindow): iterable<Candidate>  $notices */
    public function __construct(private readonly string $type, private readonly Closure $notices) {}

    public function type(): string
    {
        return $this->type;
    }

    public function detect(DetectionWindow $window): iterable
    {
        return ($this->notices)($window);
    }
}
