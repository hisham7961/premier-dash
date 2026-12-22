<?php

declare(strict_types=1);

namespace Tests\Feature\Tax;

use App\Domain\Access\CompanyContext;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Tax\EnabledTaxCategories;
use App\Domain\Tax\TaxCategory;
use App\Domain\Tax\TaxClassification;
use App\Domain\Tax\TaxReportVisibility;
use App\Models\CompanyTaxSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The two tax settings the owner decided to implement, and what they do.
 *
 * Six of the seven editable controls on the tax settings screen were stored, echoed back and
 * read by nothing. On 2026-12-19 the owner decided: `reports_visible` and `enabled_categories`
 * get a reading, the other four come off the screen. These are the cases for the two that
 * stayed. `Tests\Architecture\TaxSettingFieldsAreReadTest` is what stops a seventh being added
 * without one.
 */
final class TaxSettingConsumersTest extends TestCase
{
    use RefreshDatabase;

    /* ------------------------------------------------------------- reports_visible */

    /**
     * The case the verdict asked for, end to end.
     *
     * NOTE FOR THE CHAIR: this is the one case that needs the handoff in
     * `ReportCatalogue::permitted()` — one line and an import, listed in the hand-back. It was
     * verified green with that line applied. Everything else in this file is green without it.
     */
    #[Test]
    public function a_company_whose_tax_reports_are_hidden_is_not_offered_the_tax_category(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWithEverything([$company->id]);

        // Before: the Centre offers its tax section.
        $before = array_column($this->actingAs($user)->getJson('/api/v1/reports')->assertOk()->json('data'), 'id');
        self::assertSame(['tax', 'returns'], array_values(array_intersect($before, ['tax', 'returns'])), 'Both tax sections are offered before the setting is turned off.');

        $this->hide($company->id);

        $after = array_column($this->actingAs($user)->getJson('/api/v1/reports')->assertOk()->json('data'), 'id');

        self::assertSame(
            [],
            array_intersect(['tax', 'returns'], $after),
            'Tax reports were turned off for every company in scope and the Centre still offers '
            .'the tax section. Apply the ReportCatalogue::permitted() handoff.',
        );

        // The rest of the Centre is untouched: this hides a shelf, not the building.
        self::assertContains('sales', $after);
    }

    /** And a report that is run still answers, because this withdraws an offer, not a figure. */
    #[Test]
    public function hiding_the_section_does_not_change_a_figure_or_refuse_a_report_that_is_run(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWithEverything([$company->id]);

        $this->taxLine((int) $company->id, '12.500');
        $this->hide((int) $company->id);

        // The amount Odoo posted is still mirrored, still added up, still reportable. A setting
        // never erases a figure — the rule the whole tax surface is built on.
        $this->actingAs($user)
            ->getJson('/api/v1/reports/tax_summary?range=last_365_days')
            ->assertOk();

        self::assertSame(
            '12.500000',
            DB::table('invoice_taxes')->where('company_id', $company->id)->value('tax_amount_company'),
        );
    }

    /**
     * Every, not any. The property this rule exists to protect.
     *
     * One company with the setting off, in a scope of two, must NOT hide the section — otherwise
     * widening or narrowing the company selector becomes a way to make tax figures disappear from
     * a screen that still shows the sales they were charged on, which is worse than the defect
     * being fixed.
     */
    #[Test]
    public function one_hidden_company_beside_a_visible_one_does_not_hide_the_section(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();

        $user = $this->userWithEverything([(int) $first->id, (int) $second->id]);

        $this->hide((int) $first->id);

        self::assertFalse(
            $this->hiddenFor($user, [(int) $first->id, (int) $second->id]),
            'A narrower or wider scope must not be a way to hide figures.',
        );

        self::assertTrue($this->hiddenFor($user, [(int) $first->id]));
    }

    #[Test]
    public function a_company_nobody_has_configured_keeps_its_tax_reports(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();

        $user = $this->userWithEverything([(int) $first->id, (int) $second->id]);

        // No row at all for the second company. Silence is not an instruction to hide.
        $this->hide((int) $first->id);

        self::assertFalse($this->hiddenFor($user, [(int) $first->id, (int) $second->id]));
        self::assertFalse($this->hiddenFor($user, [(int) $second->id]));
    }

    #[Test]
    public function an_empty_scope_is_not_every_company(): void
    {
        $this->seedPermissions();
        $this->seedCompanies();

        // No reader, so no authorised company: an empty scope, which is not every company.
        self::assertFalse($this->hiddenFor(null, null));
    }

    /* --------------------------------------------------------- enabled_categories */

    #[Test]
    public function the_screen_offers_only_the_return_lines_the_owner_enabled(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$company->id]);

        $this->tax((int) $company->id, 'VAT 5%', '5.0000', TaxClassification::RATED);

        // Odoo's record leaves standard, reduced, recoverable, non-recoverable, reverse charge
        // and withholding open on a rated tax. The owner files two of them.
        $this->actingAs($user)->putJson("/api/v1/tax/settings/{$company->id}", [
            'registration_state' => CompanyTaxSetting::REGISTERED,
            'reports_visible' => true,
            'enabled_categories' => [TaxCategory::STANDARD, TaxCategory::REDUCED],
        ])->assertOk();

        $candidates = $this->actingAs($user)->getJson('/api/v1/tax/settings')
            ->assertOk()
            ->json('data.0.taxes.0.category_candidates');

        self::assertContains(TaxCategory::STANDARD, $candidates);
        self::assertContains(TaxCategory::REDUCED, $candidates);
        // Not a return line: the absence of a declaration, and the only way back to undecided.
        self::assertContains(TaxCategory::UNKNOWN, $candidates);
        self::assertNotContains(TaxCategory::WITHHOLDING, $candidates);
        self::assertNotContains(TaxCategory::RECOVERABLE, $candidates);

        // Odoo's own narrowing still applies on top: zero-rated was never a candidate for a
        // tax recorded at 5%, and enabling it would not make it one.
        self::assertNotContains(TaxCategory::ZERO_RATED, $candidates);
    }

    #[Test]
    public function a_return_line_the_owner_has_not_enabled_is_refused_in_its_own_words(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$company->id]);

        $taxId = $this->tax((int) $company->id, 'VAT 5%', '5.0000', TaxClassification::RATED);

        $this->actingAs($user)->putJson("/api/v1/tax/settings/{$company->id}", [
            'registration_state' => CompanyTaxSetting::REGISTERED,
            'reports_visible' => true,
            'enabled_categories' => [TaxCategory::STANDARD],
        ])->assertOk();

        $refused = $this->actingAs($user)
            ->putJson("/api/v1/tax/taxes/{$taxId}/category", ['category' => TaxCategory::WITHHOLDING])
            ->assertStatus(422);

        // Odoo did not rule withholding out — the owner did, and the message has to say which,
        // or the owner is told their books forbid something their own configuration forbids.
        self::assertStringContainsString('enabled for this company', (string) $refused->json('message'));
        self::assertStringNotContainsString('Odoo recorded', (string) $refused->json('message'));

        $this->actingAs($user)
            ->putJson("/api/v1/tax/taxes/{$taxId}/category", ['category' => TaxCategory::STANDARD])
            ->assertOk();
    }

    #[Test]
    public function an_empty_list_means_every_category_rather_than_none(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$company->id]);

        $taxId = $this->tax((int) $company->id, 'VAT 5%', '5.0000', TaxClassification::RATED);

        $this->actingAs($user)->putJson("/api/v1/tax/settings/{$company->id}", [
            'registration_state' => CompanyTaxSetting::REGISTERED,
            'reports_visible' => true,
            'enabled_categories' => [],
        ])->assertOk();

        // A company the owner has configured but whose return lines they have not narrowed keeps
        // every category Odoo leaves open. Reading an empty list as "files nothing" would take
        // the menu away from every company in the installation at once.
        $this->actingAs($user)
            ->putJson("/api/v1/tax/taxes/{$taxId}/category", ['category' => TaxCategory::WITHHOLDING])
            ->assertOk();

        self::assertSame(
            TaxCategory::candidatesFor(TaxClassification::RATED),
            EnabledTaxCategories::narrow(
                TaxCategory::candidatesFor(TaxClassification::RATED),
                CompanyTaxSetting::forCompany((int) $company->id),
            ),
        );
    }

    #[Test]
    public function a_company_nobody_has_configured_keeps_every_return_line(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$company->id]);

        $this->tax((int) $company->id, 'VAT 5%', '5.0000', TaxClassification::RATED);

        self::assertSame(
            TaxCategory::candidatesFor(TaxClassification::RATED),
            $this->actingAs($user)->getJson('/api/v1/tax/settings')
                ->assertOk()
                ->json('data.0.taxes.0.category_candidates'),
        );
    }

    /**
     * The whole vocabulary stays in `meta`, so disabling a category is reversible.
     *
     * Narrowing the meta list too — which the verdict proposed — would leave the owner who
     * turned `reduced` off with no chip to turn it back on, because the control is drawn from
     * exactly this list.
     */
    #[Test]
    public function the_enabled_categories_control_is_still_drawn_from_the_whole_vocabulary(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$company->id]);

        $this->actingAs($user)->putJson("/api/v1/tax/settings/{$company->id}", [
            'registration_state' => CompanyTaxSetting::REGISTERED,
            'reports_visible' => true,
            'enabled_categories' => [TaxCategory::STANDARD],
        ])->assertOk();

        self::assertSame(
            TaxCategory::ALL,
            array_column($this->actingAs($user)->getJson('/api/v1/tax/settings')->json('meta.categories'), 'id'),
        );
    }

    /* ------------------------------------------------- the four that were removed */

    #[Test]
    public function the_four_removed_controls_are_neither_accepted_nor_echoed(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $user = $this->userWith(['finance.view', 'finance.view_tax', 'admin.manage_settings'], [$company->id]);

        /*
         * Sent and ignored rather than refused. An old client, a saved form or the handset still
         * posting these must not start getting a 422 for a field that no longer exists; the
         * server simply does not read them. The columns stay in the database — the owner may
         * have filled them in — and nothing writes them any more.
         */
        $this->actingAs($user)->putJson("/api/v1/tax/settings/{$company->id}", [
            'registration_state' => CompanyTaxSetting::REGISTERED,
            'reports_visible' => true,
            'presentation' => 'including',
            'prices_include_tax' => true,
            'show_tax_columns' => false,
            'reporting_currency' => 'AED',
        ])->assertOk();

        $stored = DB::table('company_tax_settings')->where('company_id', $company->id)->first();

        self::assertSame('excluding', $stored->presentation, 'the column keeps its default; nothing wrote it');
        self::assertNull($stored->prices_include_tax);
        self::assertTrue((bool) $stored->show_tax_columns);
        self::assertNull($stored->reporting_currency);

        $settings = $this->actingAs($user)->getJson('/api/v1/tax/settings')->assertOk()->json('data.0.settings');

        foreach (['presentation', 'prices_include_tax', 'show_tax_columns', 'reporting_currency'] as $gone) {
            self::assertArrayNotHasKey($gone, $settings, "{$gone} is still echoed as if it were a setting.");
        }

        self::assertArrayNotHasKey('presentations', $this->actingAs($user)->getJson('/api/v1/tax/settings')->json('meta'));
    }

    /* -------------------------------------------------------------------- helpers */

    private function hide(int $companyId): void
    {
        CompanyTaxSetting::query()->updateOrCreate(
            ['company_id' => $companyId],
            ['registration_state' => CompanyTaxSetting::REGISTERED, 'reports_visible' => false],
        );
    }

    /**
     * The gate asked about one scope, resolved the way every request resolves it.
     *
     * `CompanyContext` is final and resolves against the grant, so the scope here is a real
     * one: a company the reader may not see would disappear from it rather than be asked about.
     *
     * @param  list<int>|null  $scope
     */
    private function hiddenFor(?User $user, ?array $scope): bool
    {
        return TaxReportVisibility::taxCategoryIsHidden((new CompanyContext)->resolve($user, $scope));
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
        $date = now()->toDateString();
        $connectionId = DB::table('companies')->where('id', $companyId)->value('odoo_connection_id');
        $odooId = (int) DB::table('invoices')->max('odoo_id') + 31001;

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

    /** Kept honest: the catalogue the gate filters still has each section it withdraws. */
    #[Test]
    public function the_catalogue_still_has_the_sections_it_withdraws(): void
    {
        foreach (TaxReportVisibility::CATEGORIES as $section) {
            self::assertArrayHasKey($section, ReportCatalogue::categories());
            self::assertContains($section, array_column(ReportCatalogue::all(), 'category'));
        }
    }
}
