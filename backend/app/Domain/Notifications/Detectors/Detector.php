<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;

/**
 * One kind of thing worth telling somebody about.
 *
 * A detector reads the local mirror and nothing else. It never calls Odoo: by the time an
 * alert is worth raising the data is already here, and a detector that reached out would
 * make the alerting path depend on an external service being up.
 */
interface Detector
{
    /** The notification type this detector produces, from NotificationTypes. */
    public function type(): string;

    /**
     * @return iterable<Candidate>
     */
    public function detect(DetectionWindow $window): iterable;
}
