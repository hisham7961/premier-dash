<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use RuntimeException;

/** Another worker has this run by now. Whoever had it before writes nothing more, and what it still made is not taken. */
final class LeaseIsGone extends RuntimeException {}
