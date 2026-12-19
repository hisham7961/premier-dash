<?php

declare(strict_types=1);

namespace App\Domain\Money;

use RuntimeException;

/**
 * Thrown when code attempts to add amounts in different currencies.
 *
 * This is always a bug, never a user error: summing currencies without conversion produces
 * a number that looks plausible and means nothing.
 */
final class MixedCurrencyException extends RuntimeException {}
