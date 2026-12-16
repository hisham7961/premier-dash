<?php

declare(strict_types=1);

namespace Tests\Support;

use Brick\Math\BigDecimal;

/**
 * Arithmetic the ledger fixtures need, in a class the autoloader can find.
 *
 * This was a `bcsubCompat()` function declared at the foot of `FinancialAccuracyTest.php` and
 * called from two other test files. PHP only has a function once the file declaring it has
 * been loaded, so those two files passed in a whole-suite run and died with
 * "Call to undefined function" when run on their own. A static method on a PSR-4 class has no
 * such ordering dependency.
 *
 * `brick/math` rather than bcmath: it is what the application itself computes money with, so a
 * fixture built this way is built the same way the figure under test is.
 */
final class Ledger
{
    /**
     * A ledger line's balance: debit less credit, as Odoo stores it.
     */
    public static function balance(string $debit, string $credit): string
    {
        return (string) BigDecimal::of($debit)->minus(BigDecimal::of($credit));
    }
}
