<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Money\CurrencyPrecision;
use App\Domain\Support\Figures;
use App\Domain\Sync\Mappers\CurrencyMapper;
use App\Domain\Sync\PostSyncPasses;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\Company;
use App\Models\Currency;
use App\Models\OdooConnection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A currency's precision belongs to the account that published it — AUD/money-rates.
 *
 * `currencies` was keyed on the ISO code alone, so one row served every Odoo account and the
 * last `res.currency` sync to run won every column of it. `decimal_places` is the column that
 * matters: `CurrencyPrecision::for()` reads it to decide how many places EVERY figure on the
 * platform prints at, and `FinancialReconciler` derives the Odoo-agreement tolerance from it.
 * So a second account whose administrator had stored KWD at two decimals took the first
 * account's dinars down to two places and widened its reconciliation tolerance tenfold, with
 * no screen and no quality check showing that it had happened.
 *
 * These tests write through the mapper and the same upsert `SyncRunner::writePage()` derives
 * from `uniqueBy()`, because the defect lived in that derivation and not in any one column.
 */
final class CurrencyPerConnectionTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $alpha;

    private OdooConnection $beta;

    protected function setUp(): void
    {
        parent::setUp();

        [$alpha] = $this->seedCompanies();
        $this->alpha = $alpha;
        $this->beta = $this->secondConnection();

        // The shared fixture seeds currencies with no account at all, which is the pre-migration
        // and locally-seeded shape. Each of these tests is about accounts that claim their own
        // rows, so the unattributed KWD row would otherwise answer first and hide the defect.
        Currency::query()->whereNull('odoo_connection_id')->delete();
        CurrencyPrecision::flush();
    }

    #[Test]
    public function two_accounts_each_keep_their_own_precision_for_one_currency(): void
    {
        $this->syncCurrency($this->alpha, decimalPlaces: 3);
        $this->syncCurrency($this->beta, decimalPlaces: 2);

        self::assertSame(
            2,
            Currency::query()->where('code', 'KWD')->count(),
            'two accounts mirroring KWD are two rows; one row means the second sync overwrote the first',
        );

        self::assertSame(3, CurrencyPrecision::for('KWD', $this->alpha));
        self::assertSame(2, CurrencyPrecision::for('KWD', $this->beta));

        // And by the company, which is how a reader actually arrives: a company names its account.
        $alphaCompany = Company::query()->where('odoo_connection_id', $this->alpha->id)->firstOrFail();
        $betaCompany = $this->companyOf($this->beta);

        self::assertSame(3, CurrencyPrecision::for('KWD', $alphaCompany));
        self::assertSame(2, CurrencyPrecision::for('KWD', $betaCompany));
    }

    #[Test]
    public function a_dinar_renders_three_decimals_after_a_second_account_calls_it_two(): void
    {
        $this->syncCurrency($this->alpha, decimalPlaces: 3);
        $this->syncCurrency($this->beta, decimalPlaces: 2);

        // No scope: a figure that does not name an account prints at the WIDEST precision any
        // account publishes, because a trailing zero costs nothing and a dropped fils column
        // costs a thousandth of a dinar. Before the fix this returned 1,234.57.
        self::assertSame('1,234.567 KWD', Figures::money('1234.5670', 'KWD'));
        self::assertSame(3, CurrencyPrecision::for('KWD'));
    }

    #[Test]
    public function an_account_that_has_not_mirrored_a_currency_falls_back_and_not_to_two(): void
    {
        // Only alpha has synced. Beta's reader still has to print a dinar correctly.
        $this->syncCurrency($this->alpha, decimalPlaces: 3);

        self::assertSame(3, CurrencyPrecision::for('KWD', $this->beta));
    }

    #[Test]
    public function an_unattributed_row_answers_for_an_account_with_no_row_of_its_own(): void
    {
        Currency::query()->create([
            'code' => 'BHD',
            'name' => 'Bahraini Dinar',
            'symbol' => 'BD',
            'decimal_places' => 3,
            'is_active' => true,
        ]);
        CurrencyPrecision::flush();

        self::assertSame(3, CurrencyPrecision::for('BHD', $this->alpha));
        self::assertSame(3, CurrencyPrecision::for('BHD'));
    }

    /** A worker that has printed a figure before does not go on printing it in the old decimals. */
    #[Test]
    public function the_decimals_an_account_just_gave_are_the_ones_printed_from_then_on(): void
    {
        self::assertSame(2, CurrencyPrecision::for('AED', $this->beta));

        (new Currency)->forceFill(['odoo_connection_id' => $this->beta->id, 'code' => 'AED', 'name' => 'AED', 'decimal_places' => 3])->save();
        (new PostSyncPasses($this->beta))->runAll();

        self::assertSame(3, CurrencyPrecision::for('AED', $this->beta));
    }

    #[Test]
    public function re_syncing_one_account_updates_its_row_rather_than_adding_one(): void
    {
        $this->syncCurrency($this->alpha, decimalPlaces: 3);
        $this->syncCurrency($this->alpha, decimalPlaces: 3);

        self::assertSame(1, Currency::query()->where('code', 'KWD')->count());
    }

    #[Test]
    public function the_database_refuses_a_second_row_for_one_account_and_code(): void
    {
        $this->syncCurrency($this->alpha, decimalPlaces: 3);

        $this->expectException(QueryException::class);

        DB::table('currencies')->insert([
            'odoo_connection_id' => $this->alpha->id,
            'code' => 'KWD',
            'decimal_places' => 2,
            'rounding' => '0.01',
            'position' => 'before',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    #[Test]
    public function the_database_refuses_a_second_unattributed_row_for_one_code(): void
    {
        Currency::query()->create([
            'code' => 'OMR',
            'name' => 'Omani Rial',
            'decimal_places' => 3,
            'is_active' => true,
        ]);

        // A plain unique index counts two NULLs as different values, so the unattributed row
        // would double on every sync. The index is NULLS NOT DISTINCT for that reason.
        $this->expectException(QueryException::class);

        DB::table('currencies')->insert([
            'odoo_connection_id' => null,
            'code' => 'OMR',
            'decimal_places' => 2,
            'rounding' => '0.01',
            'position' => 'before',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Write one `res.currency` record the way the sync engine does: through the mapper, then
     * through the upsert whose conflict target and update list `SyncRunner::writePage()`
     * derives from `uniqueBy()` (SyncRunner.php:718-719, :734).
     */
    private function syncCurrency(OdooConnection $connection, int $decimalPlaces, string $code = 'KWD'): void
    {
        $mapper = new CurrencyMapper;

        $row = $mapper->map([
            'id' => 23,
            'name' => $code,
            'full_name' => $code,
            'symbol' => $code,
            'decimal_places' => $decimalPlaces,
            'rounding' => 0.001,
            'position' => 'after',
            'active' => true,
        ], $connection, new ReferenceResolver($connection->id));

        self::assertNotNull($row);

        $uniqueBy = $mapper->uniqueBy();
        $update = array_values(array_diff(array_keys($row), [...$uniqueBy, 'created_at']));

        DB::table('currencies')->upsert([$row], $uniqueBy, $update);

        CurrencyPrecision::flush();
    }

    private function companyOf(OdooConnection $connection): Company
    {
        return Company::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 91,
            'name' => 'Second account company',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 1,
        ]);
    }

    private function secondConnection(): OdooConnection
    {
        return OdooConnection::query()->create([
            'name' => 'Second account',
            'base_url' => 'https://second.odoo.example',
            'provider' => 'mock',
            'is_active' => true,
            'timeout_seconds' => 30,
            'max_concurrency' => 2,
            'max_retries' => 1,
            'page_size' => 100,
            'circuit_state' => 'closed',
            'consecutive_failures' => 0,
            'health_state' => 'unknown',
        ]);
    }
}
