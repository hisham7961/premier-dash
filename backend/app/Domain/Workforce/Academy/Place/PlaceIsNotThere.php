<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Place;

use RuntimeException;

/** The invented office could not be set up. Nothing was tried in it, which is no result of whoever was to be tried. */
final class PlaceIsNotThere extends RuntimeException {}
