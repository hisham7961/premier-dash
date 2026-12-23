<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * What Odoo recorded about tax is read by the legal centre and never written by it.
 *
 * A figure worked out from an approved rule disagrees with the books on purpose: the disagreement
 * is what a reader is looking for. Written over the recorded one, there would be nothing left to
 * disagree with. So nothing legal may write to the mirror's tax tables, and no modelled figure has
 * a column in them to be written to.
 *
 * Read off the source, one statement at a time, because a write only a rare branch reaches is the
 * one no request in a test would perform.
 */
final class LegalTaxMirrorBoundaryTest extends TestCase
{
    use RefreshDatabase;

    /** The tables Odoo's own tax facts are mirrored into, with the model that reads each. */
    private const MIRROR = [
        'invoice_taxes' => 'InvoiceTax',
        'taxes' => 'Tax',
        'tax_groups' => 'TaxGroup',
        'fiscal_positions' => 'FiscalPosition',
        'invoices' => 'Invoice',
        'invoice_items' => 'InvoiceItem',
    ];

    /** Everywhere code that belongs to the legal centre lives. */
    private const LEGAL = [
        'Domain/Legal',
        'Http/Controllers/Api/V1/Legal',
        'Providers/Legal',
    ];

    private const WRITES = 'insert|insertGetId|insertOrIgnore|insertOrIgnoreReturning|insertUsing|update|updateOrInsert|updateOrCreate|updateQuietly'
        .'|upsert|delete|deleteQuietly|forceDelete|truncate|increment|decrement|incrementEach|decrementEach|create|createQuietly|createMany|firstOrCreate'
        .'|createOrFirst|save|saveQuietly|saveOrFail|push|touch|destroy|forceCreate|restore';

    #[Test]
    public function nothing_legal_writes_to_what_odoo_recorded_about_tax(): void
    {
        $found = [];
        $read = 0;

        foreach (self::files() as $path => $source) {
            $read++;

            foreach (self::writesIn($source) as $statement) {
                $found[] = $path.': '.$statement;
            }
        }

        self::assertGreaterThan(100, $read, 'The legal centre was not found where it is, so nothing was checked.');
        self::assertSame([], $found, 'Something legal writes to a table Odoo is the only author of. Keep a modelled figure in a table of its own.');
    }

    /** @return iterable<string, array{0: string, 1: bool}> */
    public static function statements(): iterable
    {
        yield 'a builder update' => ["DB::table('taxes')->where('id', 1)->update(['amount' => '5']);", true];
        yield 'an aliased join that writes' => ["DB::table('invoice_taxes as t')->join('invoices as i', 'i.id', '=', 't.invoice_id')->delete();", true];
        yield 'a model write' => ["Tax::query()->whereKey(1)->update(['classification' => 'rated']);", true];
        yield 'a static create' => ["InvoiceTax::create(['tax_amount' => '1']);", true];
        yield 'a row it was handed' => ["function f(Tax \$tax): void { \$tax->amount = '5'; \$tax->save(); }", true];
        yield 'a row it looked up' => ["\$position = FiscalPosition::query()->first(); \$position->forceFill(['foreign_vat' => 'X'])->save();", true];
        yield 'raw sql' => ["DB::statement('update tax_groups set name = null');", true];
        yield 'raw sql over two lines' => ["DB::unprepared('delete from\n    invoice_taxes');", true];
        yield 'a truncate' => ["DB::statement('truncate table fiscal_positions');", true];

        yield 'a read' => ["DB::table('invoice_taxes as t')->whereNull('t.removed_at')->sum('t.tax_amount');", false];
        yield 'a model read' => ['$tax = Tax::query()->find(1); return $tax->amount;', false];
        yield 'a row whose number is a key' => ['function f(Invoice $one): array { return [$one->odoo_id => $one->country_code]; }', false];
        yield 'a write to a table of its own' => ["LegalTaxRemittance::query()->create(['amount' => '1']);", false];
        yield 'a comment about one' => ["// update taxes set amount = 5\n\$x = 1;", false];
    }

    /** A scan that finds nothing in anything would pass the test above for ever. */
    #[Test]
    #[DataProvider('statements')]
    public function the_scan_can_tell_a_write_from_a_read(string $statement, bool $writes): void
    {
        self::assertSame($writes, self::writesIn('<?php '.$statement) !== [], $statement);
    }

    #[Test]
    public function no_modelled_figure_has_a_column_in_the_mirror_to_be_written_to(): void
    {
        foreach (array_keys(self::MIRROR) as $table) {
            foreach (Schema::getColumnListing($table) as $column) {
                self::assertDoesNotMatchRegularExpression(
                    '/modelled|estimat|liabilit|legal_|rule_version|jurisdiction/',
                    $column,
                    "`{$table}.{$column}` puts something this platform worked out beside what Odoo recorded.",
                );
            }

            foreach (Schema::getForeignKeys($table) as $key) {
                self::assertStringStartsNotWith('legal_', (string) $key['foreign_table'], "`{$table}` points at a legal record.");
            }
        }
    }

    /**
     * Statements that write to the mirror's tax tables, comments left out.
     *
     * @return list<string>
     */
    private static function writesIn(string $source): array
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            $code .= is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1]) : $token;
        }

        $tables = implode('|', array_keys(self::MIRROR));
        $models = implode('|', self::MIRROR);
        $writes = '(?:->|::)(?:'.self::WRITES.')\s*\(';

        // A variable holding one of the mirror's rows: handed in under its type, or looked up.
        preg_match_all('/(?<![\w\\\\])(?:'.$models.')\s+\$(\w+)/', $code, $handed);
        preg_match_all('/\$(\w+)\s*=\s*(?:'.$models.')::/', $code, $looked);
        $rows = array_unique([...$handed[1], ...$looked[1]]);

        $found = [];

        foreach (explode(';', $code) as $statement) {
            $names = preg_match('/[\'"](?:'.$tables.')(?:\s+as\s+\w+)?[\'"]|(?<![\w\\\\])(?:'.$models.')::/', $statement) === 1;
            $raw = preg_match('/\b(?:insert\s+into|update|delete\s+from|truncate(?:\s+table)?|merge\s+into|alter\s+table)\s+(?:only\s+)?"?(?:'.$tables.')\b/i', $statement) === 1;
            $row = $rows !== [] && preg_match('/\$(?:'.implode('|', array_map('preg_quote', $rows)).')(?:->\w+\s*=(?![=>])|(?:->\w+\([^;]*\))*->(?:'.self::WRITES.')\s*\()/', $statement) === 1;

            if ($raw || $row || ($names && preg_match('/'.$writes.'/', $statement) === 1)) {
                $found[] = trim((string) preg_replace('/\s+/', ' ', mb_substr(trim($statement), 0, 160)));
            }
        }

        return $found;
    }

    /** @return iterable<string, string> */
    private static function files(): iterable
    {
        foreach (self::LEGAL as $directory) {
            $path = app_path($directory);

            if (! is_dir($path)) {
                continue;
            }

            /** @var SplFileInfo $file */
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path)) as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    yield str_replace(app_path().'/', '', $file->getPathname()) => (string) file_get_contents($file->getPathname());
                }
            }
        }
    }
}
