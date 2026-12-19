<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A record row that names a currency says how many places that currency has.
 *
 * Record rows served money as a bare string at the storage scale of six, with the currency code
 * beside it and nothing saying how to read it — so every client hard-coded three places. That
 * prints a dinar correctly and prints every dirham, euro and dollar with a fils they have not
 * got. The KPI payloads already carry `decimals`; the record payloads did not, which is why the
 * clients were guessing.
 *
 * The rule is checked here rather than per endpoint because the next presenter is the one that
 * forgets. It is deliberately narrow: only a row that names a DOCUMENT's own currency — a
 * `currency_code` column off a mirrored record — has to carry the precision. A row naming the
 * reporting currency is a summary and the figure beside it is already converted.
 */
final class RecordPrecisionTest extends TestCase
{
    /** The presenters that serve mirrored record rows with their own currency. */
    private const PRESENTERS = [
        'InvoiceController.php',
        'PaymentController.php',
        'OrderController.php',
        'PurchaseOrderController.php',
        'CustomerController.php',
        'SupplierController.php',
    ];

    #[Test]
    public function every_record_row_that_names_a_document_currency_carries_its_precision(): void
    {
        $missing = [];

        foreach (self::PRESENTERS as $file) {
            $path = app_path('Http/Controllers/Api/V1/'.$file);

            self::assertFileExists($path, "{$file} is in the list and not in the tree.");

            $source = (string) file_get_contents($path);

            /*
             * Counted per variable rather than read off the next line. A presenter is free to
             * explain itself in a comment between the two keys — one of them does, at length —
             * and counting is also what stops a header row's precision standing in for a line
             * row's: two `$invoice->currency_code` rows need two answers, not one.
             */
            preg_match_all("/'currency' => \\$(\w+)->currency_code,/", $source, $named);
            preg_match_all("/'currency_decimals' => CurrencyPrecision::for\\(\\$(\w+)->currency_code/", $source, $priced);

            foreach (array_count_values($named[1]) as $variable => $rows) {
                $answers = count(array_keys($priced[1], $variable, true));

                if ($answers < $rows) {
                    $missing[] = $file.' — '.$rows.' row(s) name $'.$variable.'->currency_code and '
                        .$answers.' say how many places it has';
                }
            }
        }

        self::assertSame(
            [],
            $missing,
            "A record row names a currency and does not say how many places it has:\n  ".implode("\n  ", $missing),
        );
    }

    /**
     * The premise of the rule above: there is something for it to find.
     *
     * A search-based assertion that matches nothing passes for ever, including after somebody
     * renames the key it looks for.
     */
    #[Test]
    public function the_rule_above_is_looking_at_rows_that_exist(): void
    {
        $found = 0;

        foreach (self::PRESENTERS as $file) {
            $found += preg_match_all(
                "/'currency_decimals' => CurrencyPrecision::for\(/",
                (string) file_get_contents(app_path('Http/Controllers/Api/V1/'.$file)),
            );
        }

        self::assertGreaterThanOrEqual(10, $found, 'The precision key has been renamed or removed.');
    }
}
