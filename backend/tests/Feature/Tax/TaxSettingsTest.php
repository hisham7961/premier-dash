<?php

declare(strict_types=1);

namespace Tests\Feature\Tax;

use App\Domain\Reporting\Definition\ReportCatalogue;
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

    /**
     * The review counts the work and samples the names.
     *
     * Both findings used to publish `count($names)` from a query already capped at twenty, so an
     * owner with twenty-five uncategorised taxes read "20 of First Company's taxes have not been
     * assigned a reporting category" and could not size the job before starting it. Nothing was
     * hidden — the settings screen lists every tax — but the number beside the work was the
     * length of the example list, which is why the key is now `examples`.
     */
    #[Test]
    public function the_review_counts_every_affected_tax_and_samples_the_names(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$company->id]);

        for ($i = 1; $i <= 25; $i++) {
            $this->tax($company->id, 'VAT 0% ('.$i.')', '0.0000', TaxClassification::ZERO_OR_EXEMPT);
        }

        $findings = collect($this->actingAs($user)->getJson('/api/v1/tax/consistency?range=last_365_days')->json('data'))
            ->keyBy(static fn (array $finding): string => (string) $finding['code'])
            ->all();

        foreach ([TaxConsistency::UNMAPPED_TAXES, TaxConsistency::AMBIGUOUS_ZERO_RATE] as $code) {
            $evidence = $findings[$code]['evidence'];

            self::assertSame(25, $evidence['count'], "{$code} published the sample size as the count");
            self::assertCount(20, $evidence['examples'], "{$code} should carry twenty names as examples");
            self::assertArrayNotHasKey('names', $evidence,
                'the capped list is a sample, and `examples` is what the rest of this codebase calls one');

            self::assertStringContainsString('25', (string) $findings[$code]['detail']);
            self::assertStringNotContainsString('20 of', (string) $findings[$code]['detail']);
            self::assertStringContainsString('25', (string) $findings[$code]['detail_ar']);
        }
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

    #[Test]
    public function tax_recorded_after_a_registration_lapsed_is_reported(): void
    {
        /*
         * The mirror image of `tax_recorded_before_registration`, which has always fired. The
         * settings have collected `registered_until` since the tax work landed and
         * `CompanyTaxSetting::registeredOn()` was written to honour both ends of the window —
         * and until this test nothing called it, so a company whose registration ended and
         * which went on posting tax raised nothing at all, while one that posted tax a day
         * early raised a high-severity finding.
         */
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$company->id]);

        $lapsed = now()->subDays(60)->toDateString();
        $this->taxLine($company->id, '12.500', now()->subDays(30)->toDateString());

        $this->actingAs($user)->putJson("/api/v1/tax/settings/{$company->id}", [
            'registration_state' => CompanyTaxSetting::REGISTERED,
            'registered_from' => now()->subYears(2)->toDateString(),
            'registered_until' => $lapsed,
            'presentation' => 'excluding',
            'show_tax_columns' => true,
            'reports_visible' => true,
        ])->assertOk();

        $response = $this->actingAs($user)
            ->getJson('/api/v1/tax/consistency?range=last_365_days')
            ->assertOk();

        $findings = collect($response->json('data'))
            ->firstWhere('code', TaxConsistency::RECORDED_AFTER_REGISTRATION_LAPSED);

        self::assertNotNull($findings, 'no finding for tax posted after the registration ended');
        self::assertSame('high', $findings['severity']);
        self::assertStringContainsString($lapsed, $findings['detail']);
        self::assertSame(1, $findings['evidence']['lines']);
        self::assertFalse($response->json('meta.agrees'));
    }

    #[Test]
    public function a_registration_that_has_not_lapsed_yet_reports_nothing_about_its_end(): void
    {
        // The control. Without it the case above would pass on a check that fired for every
        // registration carrying an end date at all, which is most of them.
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$company->id]);

        $this->taxLine($company->id, '12.500');

        $this->actingAs($user)->putJson("/api/v1/tax/settings/{$company->id}", [
            'registration_state' => CompanyTaxSetting::REGISTERED,
            'registered_from' => now()->subYears(2)->toDateString(),
            'registered_until' => now()->addYear()->toDateString(),
            'presentation' => 'excluding',
            'show_tax_columns' => true,
            'reports_visible' => true,
        ])->assertOk();

        $codes = array_column(
            $this->actingAs($user)->getJson('/api/v1/tax/consistency?range=last_365_days')->json('data'),
            'code',
        );

        self::assertNotContains(TaxConsistency::RECORDED_AFTER_REGISTRATION_LAPSED, $codes);
    }

    #[Test]
    public function tax_posted_on_the_last_day_of_a_registration_is_inside_it(): void
    {
        // The boundary. `registeredOn()` reads the end date as inclusive, and the finding's
        // comparison has to agree with it or a company that stopped trading on the right day
        // would be reported for doing so.
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$company->id]);

        $lapsed = now()->subDays(60)->toDateString();
        $this->taxLine($company->id, '12.500', $lapsed);

        $this->actingAs($user)->putJson("/api/v1/tax/settings/{$company->id}", [
            'registration_state' => CompanyTaxSetting::REGISTERED,
            'registered_from' => now()->subYears(2)->toDateString(),
            'registered_until' => $lapsed,
            'presentation' => 'excluding',
            'show_tax_columns' => true,
            'reports_visible' => true,
        ])->assertOk();

        $codes = array_column(
            $this->actingAs($user)->getJson('/api/v1/tax/consistency?range=last_365_days')->json('data'),
            'code',
        );

        self::assertNotContains(TaxConsistency::RECORDED_AFTER_REGISTRATION_LAPSED, $codes);
    }

    /**
     * A finding has to say which range it was found in, because one of them is not the period.
     *
     * `tax_settings_review` is period-filtered and its methodology ended "an empty list means
     * the two agree over this period". That is not true of the registration-date checks:
     * `TaxConsistency::recordedTax()` takes a `before`/`after` boundary and then ignores the
     * range entirely, deliberately — a registration that began on a date is a fact about the
     * whole book, not about a month. The behaviour is right and the sentence above it was not,
     * and a reader narrowing the review to January could not tell whether a listed finding
     * belonged to January.
     *
     * The direction of the inaccuracy was conservative: the check shows more than the period,
     * never less. That is why this is reader-facing rather than a wrong figure.
     */
    #[Test]
    public function the_registration_date_check_states_the_history_it_scanned(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$company->id]);

        // Seven years before the registration date, and years outside the period asked for.
        $this->taxLine($company->id, '12.500', '2019-03-01');

        $this->actingAs($user)->putJson("/api/v1/tax/settings/{$company->id}", [
            'registration_state' => CompanyTaxSetting::REGISTERED,
            'registered_from' => '2026-06-01',
            'presentation' => 'excluding',
            'show_tax_columns' => true,
            'reports_visible' => true,
        ])->assertOk();

        $response = $this->actingAs($user)
            ->getJson('/api/v1/tax/consistency?start=2026-01-01&end=2026-01-31&range=custom')
            ->assertOk();

        $finding = collect($response->json('data'))
            ->firstWhere('code', TaxConsistency::RECORDED_BEFORE_REGISTRATION);

        self::assertNotNull(
            $finding,
            'the registration-date check scans the whole history on purpose and found nothing',
        );

        // The evidence says what was looked at, beside what was found in it.
        self::assertArrayHasKey('scanned', $finding['evidence']);
        self::assertArrayHasKey('scanned_ar', $finding['evidence']);
        self::assertStringContainsString('every mirrored document', $finding['evidence']['scanned']);
        self::assertStringContainsString('2026-06-01', $finding['evidence']['scanned']);
        self::assertStringContainsString('not only this period', $finding['evidence']['scanned']);
        self::assertNotSame('', $finding['evidence']['scanned_ar']);
    }

    /**
     * And a check that IS bounded by the period says the period, not the whole history.
     *
     * The control: `scanned` has to distinguish the two kinds of check, or it says nothing.
     */
    #[Test]
    public function a_period_bounded_check_states_the_period_it_scanned(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$company->id]);

        $this->taxLine($company->id, '12.500', '2026-01-15');

        $this->actingAs($user)->putJson("/api/v1/tax/settings/{$company->id}", [
            'registration_state' => CompanyTaxSetting::NOT_REGISTERED,
            'presentation' => 'excluding',
            'show_tax_columns' => true,
            'reports_visible' => true,
        ])->assertOk();

        $finding = collect(
            $this->actingAs($user)
                ->getJson('/api/v1/tax/consistency?start=2026-01-01&end=2026-01-31&range=custom')
                ->assertOk()
                ->json('data'),
        )->firstWhere('code', TaxConsistency::RECORDED_WHILE_NOT_REGISTERED);

        self::assertNotNull($finding);
        self::assertSame('2026-01-01 to 2026-01-31', $finding['evidence']['scanned']);
    }

    /**
     * And the report's own methodology says so, in both languages.
     *
     * The sentence is what a reader meets before the rows; the per-finding range above is what
     * they meet beside one. Both were needed, because the sentence was the thing that was
     * untrue.
     */
    #[Test]
    public function the_methodology_says_the_registration_check_scans_the_whole_history(): void
    {
        $report = ReportCatalogue::get('tax_settings_review');

        self::assertStringContainsString('whole book', $report->methodologyFor('en'));
        self::assertStringContainsString('whatever period is selected', $report->methodologyFor('en'));
        self::assertStringContainsString('الدفتر كله', $report->methodologyFor('ar'));

        // And it no longer claims the opposite.
        self::assertStringNotContainsString(
            'An empty list means the two agree over this period.',
            $report->methodologyFor('en'),
        );
    }

    private function taxLine(int $companyId, string $amount, ?string $date = null): void
    {
        $date ??= now()->toDateString();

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
            'invoice_date' => $date,
            'date' => $date,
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
            'invoice_date' => $date,
            'sign' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
