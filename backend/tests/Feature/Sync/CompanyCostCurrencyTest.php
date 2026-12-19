<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Sync\SyncRunner;
use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordingProvider;
use Tests\TestCase;

/**
 * A per-company cost must carry the currency it was read in.
 *
 * `standard_price` is company-dependent: Odoo resolves it from `allowed_company_ids[0]`, in that
 * company's own currency. `SyncRunner::syncCompanyDependentFields()` reads it once per company
 * for exactly that reason — and then wrote `product_company_costs` with a NULL
 * `currency_code`, so the amount was stored with nothing saying what it was denominated in.
 *
 * `InventoryMetrics` filled the gap with `products.currency_code`, which is the product's
 * selling currency as the FIRST company in the context reported it. On a two-company,
 * two-currency estate — the shape the platform's own reference fixture builds — the second
 * company's cost was therefore priced in the first company's currency and converted again, and
 * the error is the whole of the exchange rate.
 *
 * This asserts the sync's half: the column is written, and it is the context company's own
 * currency. The reader's half — `COALESCE(product_company_costs.currency_code,
 * products.currency_code)`, and treating a NULL-currency row as uncosted rather than converting
 * it — is in `app/Domain/Analytics` and is covered by that cluster.
 */
final class CompanyCostCurrencyTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function each_companys_cost_is_stored_in_that_companys_own_currency(): void
    {
        // seedCompanies() gives company 1 a KWD base and company 2 an AED base, which is the
        // shape DemoDatasetGenerator builds too.
        [$connection, $first, $second] = $this->seedCompanies();

        self::assertSame('KWD', $first->currency_code);
        self::assertSame('AED', $second->currency_code);

        DB::table('products')->insert([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 70, 'name' => 'Widget',
            // The product's SELLING currency, which is not the currency of either cost.
            'currency_code' => 'KWD',
            'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
        ]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 09:00:00'));

        // The main pass, then one light per-company pass each. The provider answers every
        // read from the same script; what matters is which company context asked.
        $page = [[
            'id' => 70, 'name' => 'Widget', 'standard_price' => 100,
            'write_date' => '2026-12-01 08:00:00',
        ]];

        // The main pass, then the per-company pass for each of the two companies.
        $provider = new RecordingProvider(pages: [$page, $page, $page]);

        (new SyncRunner($connection, $provider))->run('products', 'incremental');

        $rows = DB::table('product_company_costs')
            ->where('odoo_connection_id', $connection->id)
            ->orderBy('company_id')
            ->get(['company_id', 'standard_price', 'currency_code']);

        self::assertCount(2, $rows, 'one cost row per company in the connection');

        $byCompany = [];

        foreach ($rows as $row) {
            $byCompany[(int) $row->company_id] = $row->currency_code;
        }

        self::assertSame('KWD', $byCompany[$first->id] ?? null);
        self::assertSame(
            'AED',
            $byCompany[$second->id] ?? null,
            'the second company\'s cost was stored with no currency, so the reader had to guess one',
        );
    }

    #[Test]
    public function a_later_pass_corrects_a_currency_already_stored(): void
    {
        // The column is in the upsert's update list, so a backfill over rows written before it
        // existed, or a company whose base currency changed in Odoo, is repaired by an ordinary
        // sync rather than by a mirror reset.
        [$connection, , $second] = $this->seedCompanies();

        DB::table('products')->insert([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 70, 'name' => 'Widget',
            'currency_code' => 'KWD',
            'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
        ]);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 09:00:00'));

        $one = [[
            'id' => 70, 'name' => 'Widget', 'standard_price' => 100,
            'write_date' => '2026-12-01 08:00:00',
        ]];
        $pages = [$one, $one, $one];

        (new SyncRunner($connection, new RecordingProvider(pages: $pages)))->run('products', 'incremental');

        Company::query()->whereKey($second->id)->update(['currency_code' => 'SAR']);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-14 09:00:00'));

        (new SyncRunner($connection, new RecordingProvider(pages: $pages)))->run('products', 'initial');

        self::assertSame(
            'SAR',
            DB::table('product_company_costs')
                ->where('odoo_connection_id', $connection->id)
                ->where('company_id', $second->id)
                ->value('currency_code'),
        );
    }
}
