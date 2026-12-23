<?php

declare(strict_types=1);

namespace App\Domain\Support;

use RuntimeException;

/** A sealed file that no key of this application opens, or whose bytes are not the ones that were written. */
final class SealBroken extends RuntimeException {}
