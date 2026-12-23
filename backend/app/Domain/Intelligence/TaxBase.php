<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

/**
 * What a posted tax was charged on, counted once.
 *
 * Odoo posts a tax that is shared out between accounts, and one the buyer both owes and recovers, in
 * several parts, and writes the whole base on every one of them. The tax adds up over the parts and the
 * base does not. So the base is taken from one part, and from every line of it: a part without an account
 * of its own is posted once for each account behind the document, each line with its own share.
 *
 * A line that does not say which part it is counts for itself.
 */
final class TaxBase
{
    /** The base of a tax line as SQL, and nought where another part of the same tax names it. */
    public static function once(string $line = 'f'): string
    {
        return self::from($line, '');
    }

    /**
     * The same where what is owed and what is recovered are told apart by their sign, as a return asks for
     * it: each side then has the base once, and neither takes it from the other.
     */
    public static function onceOnItsSide(string $line = 'f'): string
    {
        return self::from($line, " and (part.tax_amount_company < 0) = ({$line}.tax_amount_company < 0)");
    }

    private static function from(string $line, string $andAlso): string
    {
        return 'case when exists (select 1 from invoice_taxes as part'
            ." where part.invoice_id = {$line}.invoice_id and part.tax_odoo_id = {$line}.tax_odoo_id"
            ." and part.tax_part_odoo_id < {$line}.tax_part_odoo_id and part.removed_at is null{$andAlso})"
            ." then 0 else {$line}.base_amount_company end";
    }
}
