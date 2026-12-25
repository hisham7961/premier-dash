<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use RuntimeException;

/** Takes back what was only done to see what it would change. It does not leave the desk. */
final class OnlyForeseen extends RuntimeException {}
