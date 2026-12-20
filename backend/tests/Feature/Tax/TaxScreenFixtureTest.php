<?php

declare(strict_types=1);

namespace Tests\Feature\Tax;

use App\Models\CompanyTaxSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The two payloads the tax settings screen is photographed against, captured from the API.
 *
 * `tools/screens/README.md` says to re-capture a fixture rather than edit it by hand, and
 * warns that most of them are not kept in step with the API automatically — one had sat at 43
 * metrics while the registry held 48. The tax screen could not be captured the usual way,
 * because `premier:generate-demo` produces no `account.tax` records at all: every database in
 * this environment reports zero rows in `taxes`, so a server answering from the demo dataset
 * would have photographed an empty screen.
 *
 * So the capture happens here instead, from the real controller over a ledger seeded in this
 * test, and the committed files are compared against it on every run. Set
 * `CAPTURE_SCREEN_FIXTURES=1` to rewrite them after an intended API change.
 *
 * The comparison is of shape, not of figures: the fixture is a photograph of a payload, and a
 * seeded total that happens to differ is not a defect. A key that appears or disappears is.
 *
 * ## Why the shape moved
 *
 * The committed fixtures used to carry `presentation`, `prices_include_tax`, `show_tax_columns`
 * and `reporting_currency` under `data.*.settings`, and `presentations` under `meta` — the
 * photograph of a screen offering four controls that were stored, echoed back, labelled as
 * behaviour and read by nothing. The owner decided on 2026-12-19 to remove them rather than
 * implement them, so the five keys are gone from the payload and the fixtures were re-captured
 * with `CAPTURE_SCREEN_FIXTURES=1`. A key disappearing is exactly what this test is for; it
 * disappeared because a decision was taken, not because the API drifted.
 */
final class TaxScreenFixtureTest extends TestCase
{
    use RefreshDatabase;

    private const SETTINGS = 'tools/screens/fixtures/tax-settings.json';

    private const CONSISTENCY = 'tools/screens/fixtures/tax-consistency.json';

    #[Test]
    public function the_screen_fixtures_still_match_what_the_api_answers(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        // `reports.view_combined` because this fixture is the photograph of a screen with a tab
        // per company, and reading two companies in one answer is what that permission is for.
        // Without it the resolution narrows to the reader's first company — correctly, not as a
        // defect — and the capture photographed a one-company screen while the fixture's own
        // comment said it was photographing two.
        $user = $this->userWith(
            ['finance.view', 'finance.view_tax', 'admin.manage_settings', 'reports.view_combined'],
            [$first->id, $second->id],
        );

        // One tax whose line of a return the owner has decided, one left undecided, and one
        // on the second company — which is what the screen's two tabs are for.
        $standard = $this->tax((int) $first->id, 'VAT 5%', '5.000', 'rated');
        $this->tax((int) $first->id, 'VAT 0% (Export)', '0.000', 'zero_or_exempt');
        $this->tax((int) $second->id, 'VAT 5%', '5.000', 'rated');

        $this->actingAs($user)->putJson("/api/v1/tax/settings/{$first->id}", [
            'registration_state' => CompanyTaxSetting::REGISTERED,
            'registered_from' => '2024-01-01',
            'registration_number' => '300123456789003',
            'reports_visible' => true,
            'note' => 'Registered from the start of 2024. Figures are presented net of tax.',
        ])->assertOk();

        $this->actingAs($user)->putJson("/api/v1/tax/taxes/{$standard}/category", [
            'category' => 'standard',
        ])->assertOk();

        // A tax posted for the second company, which has been left unregistered — the
        // disagreement the consistency panel exists to print.
        $this->taxLine((int) $second->id, '12.500');
        $this->actingAs($user)->putJson("/api/v1/tax/settings/{$second->id}", [
            'registration_state' => CompanyTaxSetting::NOT_REGISTERED,
            'reports_visible' => true,
        ])->assertOk();

        $settings = $this->actingAs($user)->getJson('/api/v1/tax/settings')->assertOk()->json();
        /*
         * Both companies named. Asking for neither does not mean "all": a reader who may not
         * combine companies is resolved to their first one, which is right and is why this
         * capture had quietly become a photograph of one company's tab with the other's two
         * findings missing from it.
         */
        $consistency = $this->actingAs($user)
            ->getJson('/api/v1/tax/consistency?range=last_365_days&companies[]='.$first->id.'&companies[]='.$second->id)
            ->assertOk()
            ->json();

        self::assertNotSame([], $consistency['data'], 'The capture is pointless without a finding in it.');

        if (getenv('CAPTURE_SCREEN_FIXTURES') === '1') {
            $this->write(self::SETTINGS, $settings);
            $this->write(self::CONSISTENCY, $consistency);
        }

        foreach ([self::SETTINGS => $settings, self::CONSISTENCY => $consistency] as $path => $live) {
            $file = base_path('../'.$path);

            self::assertFileExists($file, "Run with CAPTURE_SCREEN_FIXTURES=1 to write {$path}.");

            self::assertSame(
                $this->shape($live),
                $this->shape(json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR)),
                $path.' no longer has the shape the API answers with. Re-capture it.'
            );
        }
    }

    /**
     * The keys of a payload, recursively, with every list reduced to its first entry.
     *
     * A list of two companies and a list of twenty have the same shape; a company that has
     * gained a field does not.
     *
     * @return array<string, mixed>|string
     */
    private function shape(mixed $value): array|string
    {
        if (! is_array($value)) {
            return get_debug_type($value);
        }

        if ($value === []) {
            return 'empty';
        }

        if (array_is_list($value)) {
            return ['[]' => $this->shape($value[0])];
        }

        $shape = [];

        foreach ($value as $key => $item) {
            $shape[$key] = $this->shape($item);
        }

        ksort($shape);

        return $shape;
    }

    /** @param  array<string, mixed>  $payload */
    private function write(string $path, array $payload): void
    {
        file_put_contents(
            base_path('../'.$path),
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n"
        );
    }

    private function tax(int $companyId, string $name, string $amount, string $classification): int
    {
        $connectionId = DB::table('companies')->where('id', $companyId)->value('odoo_connection_id');

        return (int) DB::table('taxes')->insertGetId([
            'odoo_connection_id' => $connectionId,
            'odoo_id' => (DB::table('taxes')->max('odoo_id') ?? 0) + 401,
            'company_id' => $companyId,
            'name' => $name,
            'invoice_label' => $name,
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
        $odooId = (DB::table('invoices')->max('odoo_id') ?? 0) + 31001;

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
