<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use RuntimeException;

/** Somebody halted this reading, or it was silent for so long that another worker took it up. What this one holds is not written. */
final class LeaseLost extends RuntimeException {}
