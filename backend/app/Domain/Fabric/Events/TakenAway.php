<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use RuntimeException;

/** The source of an event was taken away while it was heard, so its effect is taken back with it. */
final class TakenAway extends RuntimeException {}
