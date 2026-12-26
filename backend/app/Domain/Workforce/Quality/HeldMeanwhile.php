<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use RuntimeException;

/** Somebody stopped the work while its result was being looked at. Nothing is said about the result: it is looked at another time. */
final class HeldMeanwhile extends RuntimeException {}
