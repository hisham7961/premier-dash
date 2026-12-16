<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Money\CurrencyConverter;
use App\Models\CurrencyRate;
use App\Models\Partner;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Two independent Odoo accounts, whose records collide on every id that matters.
 *
 * `CompanyIsolationTest` proves one company's transactions never reach another company's
 * staff. That test has one connection, so it cannot see the class of defect V3 §4 is about:
 * a second Odoo account whose numeric ids are the same numbers. Two databases both number
 * their first customer 1. Nothing about the number says which database it came from.
 *
 * So the fixtures here deliberately clash. Both connections hold companies with odoo_id 1
 * and 2; both hold a partner with odoo_id 500 and a product with odoo_id 700; both publish
 * an exchange rate for the same currency on the same day. Every assertion below is about
 * what happens when the only thing distinguishing two rows is which account they came from.
 */
final class ConnectionIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
    }

    #[Test]
    public function a_contact_shared_inside_one_account_does_not_appear_in_the_other(): void
    {
        [$alpha, $alphaFirst, , $beta] = $this->seedTwoConnections();

        // Odoo shares a contact across the companies of one database by leaving company_id
        // unset. That is legitimate inside an account and must keep working.
        Partner::query()->create([
            'odoo_connection_id' => $alpha->id,
            'odoo_id' => 500,
            'company_id' => null,
            'name' => 'Shared Contact Alpha',
            'is_company' => true,
            'is_customer' => true,
            'is_supplier' => false,
            'active' => true,
            'customer_rank' => 1,
            'supplier_rank' => 0,
            'synced_at' => now(),
        ]);

        // The same id, in the other account. A different business entirely.
        Partner::query()->create([
            'odoo_connection_id' => $beta->id,
            'odoo_id' => 500,
            'company_id' => null,
            'name' => 'Shared Contact Beta',
            'is_company' => true,
            'is_customer' => true,
            'is_supplier' => false,
            'active' => true,
            'customer_rank' => 1,
            'supplier_rank' => 0,
            'synced_at' => now(),
        ]);

        $user = $this->userWith([Permissions::SALES_VIEW_CUSTOMERS], [$alphaFirst->id]);
        $this->contextFor($user, [$alphaFirst->id]);

        $names = Partner::query()->orderBy('name')->pluck('name')->all();

        self::assertSame(
            ['Shared Contact Alpha'],
            $names,
            'A shared contact belonging to another Odoo account reached a scope that has no access to that account.',
        );
    }

    #[Test]
    public function a_product_shared_inside_one_account_does_not_appear_in_the_other(): void
    {
        [$alpha, $alphaFirst, , $beta] = $this->seedTwoConnections();

        foreach ([[$alpha->id, 'Alpha Product'], [$beta->id, 'Beta Product']] as [$connectionId, $name]) {
            Product::query()->create([
                'odoo_connection_id' => $connectionId,
                'odoo_id' => 700,
                'company_id' => null,
                'name' => $name,
                'default_code' => 'SKU-700',
                'product_type' => 'product',
                'active' => true,
                'synced_at' => now(),
            ]);
        }

        $user = $this->userWith([Permissions::PRODUCTS_VIEW], [$alphaFirst->id]);
        $this->contextFor($user, [$alphaFirst->id]);

        self::assertSame(
            ['Alpha Product'],
            Product::query()->orderBy('name')->pluck('name')->all(),
            'A shared product belonging to another Odoo account reached a scope that has no access to that account.',
        );
    }

    #[Test]
    public function the_same_sku_in_two_accounts_stays_two_products(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        foreach ([$alpha->id, $beta->id] as $connectionId) {
            Product::query()->create([
                'odoo_connection_id' => $connectionId,
                'odoo_id' => 700,
                'company_id' => null,
                'name' => 'Same SKU',
                'default_code' => 'SKU-700',
                'barcode' => '1234567890123',
                'product_type' => 'product',
                'active' => true,
                'synced_at' => now(),
            ]);
        }

        self::assertSame(
            2,
            Product::query()->withoutCompanyScope()->where('default_code', 'SKU-700')->count(),
            'An SKU shared between two unrelated Odoo accounts collapsed into one product.',
        );
    }

    #[Test]
    public function one_accounts_shared_exchange_rate_cannot_overwrite_the_others(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        // A company-independent rate: Odoo serves one whenever the rate is not specific to a
        // company. Both accounts publish USD against KWD for the same day, at different rates,
        // because they are different databases maintained by different people.
        foreach ([[$alpha->id, '0.307000000000'], [$beta->id, '0.320000000000']] as [$connectionId, $rate]) {
            CurrencyRate::query()->updateOrCreate(
                [
                    'odoo_connection_id' => $connectionId,
                    'currency_code' => 'USD',
                    'company_id' => null,
                    'rate_date' => '2026-06-01',
                ],
                [
                    'base_currency_code' => 'KWD',
                    'rate' => $rate,
                    'inverse_rate' => bcdiv('1', $rate, 12),
                    'source' => 'odoo',
                    'synced_at' => now(),
                ],
            );
        }

        $rows = DB::table('currency_rates')
            ->where('currency_code', 'USD')
            ->whereNull('company_id')
            ->where('rate_date', '2026-06-01')
            ->orderBy('odoo_connection_id')
            ->pluck('rate', 'odoo_connection_id')
            ->all();

        self::assertCount(
            2,
            $rows,
            'Two accounts publishing the same currency on the same day left one row: one overwrote the other.',
        );
        self::assertSame(0, bccomp((string) $rows[$alpha->id], '0.307000000000', 12));
        self::assertSame(0, bccomp((string) $rows[$beta->id], '0.320000000000', 12));
    }

    #[Test]
    public function the_converter_reads_only_the_rates_of_the_account_it_is_asked_about(): void
    {
        [$alpha, , , $beta] = $this->seedTwoConnections();

        foreach ([[$alpha->id, '0.300000000000'], [$beta->id, '0.400000000000']] as [$connectionId, $rate]) {
            CurrencyRate::query()->create([
                'odoo_connection_id' => $connectionId,
                'currency_code' => 'USD',
                'company_id' => null,
                'base_currency_code' => 'KWD',
                'rate_date' => '2026-06-01',
                'rate' => $rate,
                'inverse_rate' => bcdiv('1', $rate, 12),
                'source' => 'odoo',
                'synced_at' => now(),
            ]);
        }

        $converter = new CurrencyConverter(31);

        $alphaRate = $converter->rateOn('USD', 'KWD', CarbonImmutable::parse('2026-06-01'), null, $alpha->id);
        $betaRate = $converter->rateOn('USD', 'KWD', CarbonImmutable::parse('2026-06-01'), null, $beta->id);

        self::assertNotNull($alphaRate);
        self::assertNotNull($betaRate);
        self::assertSame('0.300000000000', (string) $alphaRate->toScale(12));
        self::assertSame('0.400000000000', (string) $betaRate->toScale(12));
    }

    #[Test]
    public function the_resolved_scope_names_the_connections_it_covers(): void
    {
        [$alpha, $alphaFirst, , , $betaFirst] = $this->seedTwoConnections();

        $user = $this->userWith([Permissions::SALES_VIEW], [$alphaFirst->id]);
        $context = $this->contextFor($user, [$alphaFirst->id]);

        self::assertSame([$alpha->id], $context->connectionIds());
        self::assertTrue($context->allowsConnection($alpha->id));
        self::assertFalse(
            $context->allowsConnection($betaFirst->odoo_connection_id),
            'A scope built from one account claimed access to the other.',
        );
    }

    #[Test]
    public function a_company_from_an_unauthorised_account_is_dropped_from_the_scope(): void
    {
        [, $alphaFirst, , , $betaFirst] = $this->seedTwoConnections();

        $user = $this->userWith([Permissions::SALES_VIEW], [$alphaFirst->id]);

        // The client asks for a company in the other account. The server does not grant it.
        $context = app(CompanyContext::class)->resolve($user, [$alphaFirst->id, $betaFirst->id]);

        self::assertSame([$alphaFirst->id], $context->ids());
    }
}
