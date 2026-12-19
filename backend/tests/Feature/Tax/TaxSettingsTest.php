<?php

declare(strict_types=1);

namespace Tests\Feature\Tax;

use App\Domain\Tax\TaxCategory;
use App\Domain\Tax\TaxClassification;
use App\Domain\Tax\TaxConsistency;
use App\Models\CompanyTaxSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The owner's settings decide presentation. They never decide a figure.
 *
 * The rule under test throughout: *a local setting that identifies a company as
 * non-tax-registered must not silently erase tax amounts actually recorded in Odoo. Flag
 * inconsistencies for review.*
 */
final class TaxSettingsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function marking_a_company_unregistered_reports_the_tax_odoo_recorded_rather_than_hiding_it(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$company->id]);

        $this->taxLine($company->id, '12.500');

        $this->actingAs($user)->putJson("/api/v1/tax/settings/{$company->id}", [
            'registration_state' => CompanyTaxSetting::NOT_REGISTERED,
            'presentation' => 'excluding',
            'show_tax_columns' => true,
            'reports_visible' => true,
        ])->assertOk();

        $response = $this->actingAs($user)
            ->getJson('/api/v1/tax/consistency?range=last_365_days')
            ->assertOk();

        $codes = array_column($response->json('data'), 'code');
        $this->assertContains(TaxConsistency::RECORDED_WHILE_NOT_REGISTERED, $codes);
        $this->assertFalse($response->json('meta.agrees'));

        // The setting changed nothing in the books.
        $this->assertSame(
            '12.500000',
            DB::table('invoice_taxes')->where('company_id', $company->id)->value('tax_amount_company'),
        );
    }

    #[Test]
    public function two_companies_that_agree_with_their_books_report_no_disagreement(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$company->id]);

        // No taxes, no tax lines, and the owner says the company is not registered. There is
        // nothing to disagree about, and an empty list is the answer rather than silence.
        $this->actingAs($user)->putJson("/api/v1/tax/settings/{$company->id}", [
            'registration_state' => CompanyTaxSetting::NOT_REGISTERED,
            'presentation' => 'excluding',
            'show_tax_columns' => false,
            'reports_visible' => true,
        ])->assertOk();

        $this->actingAs($user)
            ->getJson('/api/v1/tax/consistency?range=last_365_days')
            ->assertOk()
            ->assertJsonPath('meta.agrees', true)
            ->assertJsonCount(0, 'data');
    }

    #[Test]
    public function a_category_odoos_record_rules_out_is_refused(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$company->id]);

        $taxId = $this->tax($company->id, 'VAT 5%', '5.0000', TaxClassification::RATED);

        // A tax Odoo recorded at 5% is not a zero-rated supply, whatever a settings screen
        // would prefer. Allowing it would let the configuration contradict the books.
        $this->actingAs($user)
            ->putJson("/api/v1/tax/taxes/{$taxId}/category", ['category' => TaxCategory::ZERO_RATED])
            ->assertStatus(422);

        $this->actingAs($user)
            ->putJson("/api/v1/tax/taxes/{$taxId}/category", ['category' => TaxCategory::STANDARD])
            ->assertOk();

        $this->assertSame(
            TaxCategory::STANDARD,
            DB::table('tax_category_assignments')->where('tax_id', $taxId)->value('category'),
        );
    }

    #[Test]
    public function a_zero_rate_may_be_called_exempt_or_zero_rated_because_odoo_cannot_tell_them_apart(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$company->id]);

        $taxId = $this->tax($company->id, 'VAT 0%', '0.0000', TaxClassification::ZERO_OR_EXEMPT);

        foreach ([TaxCategory::ZERO_RATED, TaxCategory::EXEMPT, TaxCategory::OUT_OF_SCOPE] as $category) {
            $this->actingAs($user)
                ->putJson("/api/v1/tax/taxes/{$taxId}/category", ['category' => $category])
                ->assertOk();
        }

        // But the standard rate is still ruled out: Odoo recorded zero.
        $this->actingAs($user)
            ->putJson("/api/v1/tax/taxes/{$taxId}/category", ['category' => TaxCategory::STANDARD])
            ->assertStatus(422);
    }

    #[Test]
    public function an_uncategorised_tax_is_reported_until_the_owner_decides(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$company->id]);

        $taxId = $this->tax($company->id, 'VAT 0%', '0.0000', TaxClassification::ZERO_OR_EXEMPT);

        $codes = array_column(
            $this->actingAs($user)->getJson('/api/v1/tax/consistency?range=last_365_days')->json('data'),
            'code',
        );
        $this->assertContains(TaxConsistency::UNMAPPED_TAXES, $codes);
        $this->assertContains(TaxConsistency::AMBIGUOUS_ZERO_RATE, $codes);

        $this->actingAs($user)
            ->putJson("/api/v1/tax/taxes/{$taxId}/category", ['category' => TaxCategory::ZERO_RATED])
            ->assertOk();

        $after = array_column(
            $this->actingAs($user)->getJson('/api/v1/tax/consistency?range=last_365_days')->json('data'),
            'code',
        );
        $this->assertNotContains(TaxConsistency::UNMAPPED_TAXES, $after);
        $this->assertNotContains(TaxConsistency::AMBIGUOUS_ZERO_RATE, $after);
    }

    #[Test]
    public function a_reader_cannot_see_or_change_a_company_they_have_no_access_to(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$first->id]);

        $hidden = $this->tax($second->id, 'VAT 5%', '5.0000', TaxClassification::RATED);

        $this->actingAs($user)
            ->putJson("/api/v1/tax/settings/{$second->id}", [
                'registration_state' => CompanyTaxSetting::REGISTERED,
                'presentation' => 'excluding',
                'show_tax_columns' => true,
                'reports_visible' => true,
            ])
            ->assertNotFound();

        $this->actingAs($user)
            ->putJson("/api/v1/tax/taxes/{$hidden}/category", ['category' => TaxCategory::STANDARD])
            ->assertNotFound();

        $companies = array_column($this->actingAs($user)->getJson('/api/v1/tax/settings')->json('data'), 'company_id');
        $this->assertSame([$first->id], $companies);
    }

    #[Test]
    public function reading_takes_finance_access_and_changing_takes_administrative_access(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();

        $reader = $this->userWith(['finance.view', 'finance.view_tax'], [$company->id]);
        $outsider = $this->userWith(['dashboard.view'], [$company->id]);

        $this->actingAs($reader)->getJson('/api/v1/tax/settings')->assertOk();
        $this->actingAs($outsider)->getJson('/api/v1/tax/settings')->assertForbidden();

        // Since §27's `finance.view_tax`, finance access is necessary and no longer sufficient:
        // the tax screen is its own grant on top. `NamedPermissionGateTest` is where that pair
        // is the subject; it is asserted here too so this test's name stays honest.
        $this->actingAs($this->userWith(['finance.view'], [$company->id]))
            ->getJson('/api/v1/tax/settings')
            ->assertForbidden();

        $this->actingAs($reader)->putJson("/api/v1/tax/settings/{$company->id}", [
            'registration_state' => CompanyTaxSetting::REGISTERED,
            'presentation' => 'excluding',
            'show_tax_columns' => true,
            'reports_visible' => true,
        ])->assertForbidden();
    }

    #[Test]
    public function a_company_nobody_has_configured_reads_as_unknown_rather_than_as_registered(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax'], [$company->id]);

        $this->actingAs($user)->getJson('/api/v1/tax/settings')
            ->assertOk()
            ->assertJsonPath('data.0.settings.registration_state', CompanyTaxSetting::UNKNOWN)
            ->assertJsonPath('data.0.settings.configured', false);
    }

    private function tax(int $companyId, string $name, string $amount, string $classification): int
    {
        $connectionId = DB::table('companies')->where('id', $companyId)->value('odoo_connection_id');

        return (int) DB::table('taxes')->insertGetId([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => DB::table('taxes')->max('odoo_id') + 401,
            'company_id' => $companyId,
            'name' => $name,
            'type_tax_use' => 'sale',
            'amount_type' => 'percent',
            'amount' => $amount,
            'classification' => $classification,
            'active' => true,
            'sequence' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function taxLine(int $companyId, string $amount): void
    {
        $connectionId = DB::table('companies')->where('id', $companyId)->value('odoo_connection_id');
        $odooId = DB::table('invoices')->max('odoo_id') + 31001;

        $invoiceId = DB::table('invoices')->insertGetId([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => 'INV/'.$odooId,
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'invoice_date' => now()->toDateString(),
            'date' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('invoice_taxes')->insert([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => $odooId * 10,
            'invoice_id' => $invoiceId,
            'move_odoo_id' => $odooId,
            'company_id' => $companyId,
            'tax_amount_company' => $amount,
            'tax_amount' => $amount,
            'base_amount_company' => '250.000000',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'move_type' => 'out_invoice',
            'move_state' => 'posted',
            'invoice_date' => now()->toDateString(),
            'sign' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
