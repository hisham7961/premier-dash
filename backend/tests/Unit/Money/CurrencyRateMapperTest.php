<?php

declare(strict_types=1);

namespace Tests\Unit\Money;

use App\Domain\Sync\Mappers\CurrencyRateMapper;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Which of Odoo's three rate fields is safe to read, and when.
 *
 * `res.currency.rate` carries `rate`, `company_rate` and `inverse_company_rate`. The last
 * two are quoted from a company's point of view: the row's own company when it names one,
 * and otherwise whichever company the API call ran under — for a read across several
 * companies, simply the first of `allowed_company_ids`. Reading them off a row that names
 * no company gives a number whose base currency depends on the order of a list, which is
 * how a conversion ends up wrong by exactly one exchange rate.
 */
final class CurrencyRateMapperTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_company_rate_is_read_when_the_row_says_which_company_it_belongs_to(): void
    {
        [$connection] = $this->seedCompanies();
        $resolver = new ReferenceResolver($connection->id);
        $resolver->preload('companies', [1]);

        $row = (new CurrencyRateMapper)->map([
            'id' => 10,
            'currency_id' => [2, 'AED'],
            'name' => '2026-12-01',
            'company_id' => [1, 'First Company'],
            'company_rate' => 12.25,
            'rate' => 99.0,
        ], $connection, $resolver);

        self::assertNotNull($row);
        self::assertSame('12.250000000000', $row['rate']);
        self::assertSame(
            Company::query()->where('odoo_id', 1)->value('currency_code'),
            $row['base_currency_code'],
            'the base is the currency of the company the rate was quoted for',
        );
    }

    #[Test]
    public function a_company_rate_is_ignored_on_a_row_that_names_no_company(): void
    {
        // ODO-08. The company_rate here was computed against whichever company answered the
        // call. Reading it would store 12.25 against a base currency nobody can name.
        [$connection] = $this->seedCompanies();
        $resolver = new ReferenceResolver($connection->id);

        $row = (new CurrencyRateMapper)->map([
            'id' => 11,
            'currency_id' => [2, 'AED'],
            'name' => '2026-12-01',
            'company_id' => false,
            'company_rate' => 12.25,
            'rate' => 11.75,
        ], $connection, $resolver);

        self::assertNotNull($row);
        self::assertSame('11.750000000000', $row['rate'], 'the plain rate is the one quoted against the database base');
    }

    #[Test]
    public function a_shared_row_is_quoted_against_the_company_odoo_answered_for(): void
    {
        // Odoo computes a shared row's company_rate against `allowed_company_ids[0]`, and
        // the sync engine sends that list ordered by Odoo id. So the base currency has a
        // name, and it is this one — not whichever currency the configuration happens to
        // call the reporting currency.
        [$connection] = $this->seedCompanies();
        $resolver = new ReferenceResolver($connection->id);

        $row = (new CurrencyRateMapper)->map([
            'id' => 12,
            'currency_id' => [2, 'AED'],
            'name' => '2026-12-01',
            'company_id' => false,
            'inverse_company_rate' => 0.08,
        ], $connection, $resolver);

        self::assertNotNull($row);
        self::assertSame('12.500000000000', $row['rate'], 'one over the inverse, to twelve places');
        self::assertSame(
            Company::query()->where('odoo_connection_id', $connection->id)->orderBy('odoo_id')->value('currency_code'),
            $row['base_currency_code'],
        );
        self::assertNull($row['company_id'], 'a shared row belongs to no company');
    }

    #[Test]
    public function a_rate_of_zero_is_skipped_rather_than_stored(): void
    {
        [$connection] = $this->seedCompanies();
        $resolver = new ReferenceResolver($connection->id);
        $resolver->preload('companies', [1]);

        $row = (new CurrencyRateMapper)->map([
            'id' => 13,
            'currency_id' => [2, 'AED'],
            'name' => '2026-12-01',
            'company_id' => [1, 'First Company'],
            'company_rate' => 0,
        ], $connection, $resolver);

        self::assertNull($row, 'a zero rate would divide every conversion using it by nothing');
    }
}
