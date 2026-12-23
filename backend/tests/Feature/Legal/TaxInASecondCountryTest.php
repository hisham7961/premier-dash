<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\RateBasis;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tax\VatReturn;
use App\Models\Company;
use App\Models\CrossBorderFact;
use App\Models\CurrencyRate;
use App\Models\Invoice;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\Partner;
use App\Models\User;
use App\Providers\Legal\BooksFilingFigures;
use App\Providers\Legal\TaxBalances;
use App\Providers\Legal\TaxesAbroad;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksAScenario;
use Tests\Support\KeepsBooks;
use Tests\TestCase;

/**
 * An entity of one invented country that is registered for tax on value added in another.
 *
 * At home the rate is 5 and all of the tax on purchases comes back. Abroad it is 15, worked out in the
 * currency of that country at 12 to 1, and half of it comes back. Sold: 1,000 at home and 200 abroad.
 */
final class TaxInASecondCountryTest extends TestCase
{
    use AsksAScenario, KeepsBooks, RefreshDatabase;

    private const FROM = '2026-01-01';

    private const TO = '2026-03-31';

    private User $owner;

    private Company $company;

    private Jurisdiction $home;

    private Jurisdiction $other;

    private LegalEntity $entity;

    private Invoice $abroad;

    private Invoice $bill;

    private int $party = 70_000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-01-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->owner = $this->userWith([], [], true);
        $this->home = $this->place('ZZ', 'Fixtureland');
        $this->other = $this->place('YY', 'Otherland');
        $this->other->forceFill(['currency_code' => 'AED'])->save();
        $this->entity = $this->entityIn('Invented Entity', $this->home, (int) $this->company->id, 'KWD');

        foreach (['2026-02-10', '2026-03-30'] as $day) {
            CurrencyRate::query()->create([
                'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => ++$this->party, 'company_id' => null,
                'currency_code' => 'AED', 'base_currency_code' => 'KWD', 'rate' => '12.000000', 'inverse_rate' => '0.083333333333',
                'rate_date' => $day, 'source' => 'odoo', 'synced_at' => now(),
            ]);
        }

        $this->openBook($this->company);
        $this->booksRead($this->company, '2027-01-09 22:00:00');
        $this->tradedWith('ZZ', '2026-02-10', '1000.000', '50.000');
        $this->abroad = $this->tradedWith('YY', '2026-02-12', '200.000', '20.000');
        $this->bill = $this->tradedWith('YY', '2026-02-14', '40.000', '6.000', 'in_invoice');

        $this->taxedAt($this->home, '5', '100');
        $this->taxedAt($this->other, '15', '50');
        $this->registeredIn($this->other);
        $this->contextFor($this->owner);
        app(LegalEntityContext::class)->resolve($this->owner);
    }

    #[Test]
    public function what_falls_there_is_worked_out_by_that_places_rules_and_in_its_currency(): void
    {
        $this->saidToFallIn('YY', $this->abroad, $this->bill);

        $row = $this->elsewhere()[0];

        // 200 at 12 is 2,400, of which 15 in a hundred. Half of the 72 charged by the supplier comes back.
        self::assertSame(['Otherland', 'AED', 'vat'], [$row['place']['name'], $row['currency'], $row['tax']]);
        self::assertSame(['360.00', '240.00', '36.00', '324.00'], $this->figures($row));
        self::assertSame([1, 0, 1, 0], [$row['documents']['sales'], $row['documents']['open_sales'], $row['documents']['purchases'], $row['documents']['open_purchases']]);
        self::assertSame([['recorded_place', 1]], array_map(static fn (array $one): array => [$one['by'], $one['sales']], $row['documents']['said_by']));
    }

    #[Test]
    public function a_document_nothing_places_is_counted_and_is_in_neither_figure(): void
    {
        $nowhere = $this->tradedWith(null, '2026-02-20', '70.000', '0.000');

        $row = $this->elsewhere()[0];

        // The one to a customer there, and the one to a customer in no country on record.
        self::assertSame([0, 2, 1], [$row['documents']['sales'], $row['documents']['open_sales'], $row['documents']['open_purchases']]);
        self::assertStringContainsString('is not settled: 2', $row['documents']['why_open']['en']);
        self::assertSame([null, '0.00', null, null], $this->figures($row));
        self::assertSame(Unavailable::WORKED_OUT_FROM_AN_UNKNOWN, $row['figures'][3]['amount']->reason);

        // Each one somebody places leaves the open ones, and one placed elsewhere is no longer asked about.
        $this->saidToFallIn('YY', $this->abroad, $this->bill);
        $this->saidToFallIn('ZZ', $nowhere);
        self::assertSame(['360.00', '240.00', '36.00', '324.00'], $this->figures($this->elsewhere()[0]));
    }

    #[Test]
    public function an_approved_rule_on_the_place_of_supply_places_a_document_by_itself(): void
    {
        $this->approvedRule(
            $this->other, RuleOutcome::CROSS_BORDER_TREATMENT,
            ['question' => CrossBorderVocabulary::PLACE_OF_SUPPLY, 'answer' => 'destination_country'],
            key: 'supply.other', packCode: 'YY.supply',
        );
        app(LegalEntityContext::class)->resolve($this->owner);
        $this->said($this->abroad, ['destination_country' => 'YY', 'dispatch_country' => 'ZZ', 'supplier_country' => 'ZZ', 'customer_country' => 'YY']);

        $row = $this->elsewhere()[0];

        self::assertSame([['approved_rule', 1]], array_map(static fn (array $one): array => [$one['by'], $one['sales']], $row['documents']['said_by']));
        self::assertSame('360.00', $row['figures'][0]['amount']->decimal());
        // The rule was asked for this answer and nothing of it was written down.
        self::assertSame(0, DB::table('cross_border_determinations')->count());
    }

    /** The home country's figures are read from the same books as before. */
    #[Test]
    public function the_entitys_own_country_is_read_as_it_was_before_there_was_a_second(): void
    {
        $url = '/api/v1/legal/entities/'.$this->entity->id.'/tax-position?from='.self::FROM.'&to='.self::TO;
        $with = $this->actingAs($this->owner)->getJson($url)->assertOk()->json('data');
        DB::table('legal_entity_registrations')->delete();
        $without = $this->getJson($url)->assertOk()->json('data');

        self::assertSame($without['figures'], $with['figures']);
        self::assertSame('60.000', $with['figures']['tax_estimated']['value']);
        self::assertSame([['vat_return', 'Otherland']], array_map(static fn (array $one): array => [$one['kind'], $one['name']], $with['registered_abroad']));
        self::assertSame([], $without['registered_abroad']);
    }

    #[Test]
    public function a_form_states_the_figures_of_the_country_it_goes_to_and_never_anothers(): void
    {
        $this->saidToFallIn('YY', $this->abroad, $this->bill);
        $third = $this->place('XX', 'Thirdland');
        $of = fn (Jurisdiction $place, string $field): Metric => app(BooksFilingFigures::class)
            ->of(['vat_return.'.$field], $this->company, self::FROM, self::TO, $place)['figures']['vat_return.'.$field];

        self::assertSame(['54.000', 'KWD'], [$of($this->home, VatReturn::NET)->decimal(), $of($this->home, VatReturn::NET)->money()->currency]);
        self::assertSame(['324.00', 'AED'], [$of($this->other, VatReturn::NET)->decimal(), $of($this->other, VatReturn::NET)->money()->currency]);
        self::assertSame(Unavailable::NO_REGISTRATION_ON_RECORD, $of($third, VatReturn::NET)->reason);
        self::assertStringContainsString('Thirdland', (string) $of($third, VatReturn::NET)->detail);
        self::assertNull($of($third, VatReturn::NET)->money());
    }

    #[Test]
    public function what_is_owed_stands_under_each_authority_in_its_own_currency(): void
    {
        $this->saidToFallIn('YY', $this->abroad, $this->bill);

        $rows = collect(app(TaxBalances::class)->of($this->entity, $this->company, self::FROM, self::TO, $this->owner))
            ->where('tax', TaxType::VAT)->mapWithKeys(static fn (array $row): array => [
                $row['place']['name'] => $row['due']->decimal().' '.$row['due']->money()->currency,
            ]);

        self::assertEquals(['Fixtureland' => '54.000 KWD', 'Otherland' => '324.00 AED'], $rows->all());
    }

    /** 324.00 of the other country's money is 27.000 at 12 to 1, and the two returns fall due apart. */
    #[Test]
    public function a_return_due_there_stands_in_the_cash_forecast_with_its_own_amount(): void
    {
        $this->saidToFallIn('YY', $this->abroad, $this->bill);
        $this->travelTo(CarbonImmutable::parse('2026-04-05 09:00:00', 'Asia/Kuwait'));

        foreach ([[$this->home, '2026-04-20'], [$this->other, '2026-04-28']] as [$place, $due]) {
            $asks = $this->approvedRule($place, RuleOutcome::FILING_REQUIREMENT, ['form' => 'FX-'.$place->code, 'frequency' => 'quarter', 'tax' => TaxType::VAT],
                key: 'return.'.strtolower($place->code), packCode: $place->code.'.returns', topic: 'governance_and_filings');
            LegalObligation::query()->withoutGlobalScopes()->create([
                'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $place->id, 'obligation_key' => 'fixture.return.'.$place->code, 'topic' => 'value_added_tax',
                'recurrence' => 'periodic', 'period_key' => '2026-Q1', 'period_start' => self::FROM, 'period_end' => self::TO, 'origin' => LegalObligation::MANUAL,
                'manual_provenance' => 'Written for this test.', 'applicability' => 'yes', 'compliance_status' => LegalObligation::UNKNOWN, 'lifecycle_state' => LegalObligation::DRAFT,
                'determined_at' => now(), 'determined_rule_version_id' => $asks->id, 'due_rule_version_id' => $asks->id, 'due_on' => $due, 'due_timezone' => 'Asia/Kuwait',
            ]);
        }

        $taxes = $this->actingAs($this->owner)->getJson('/api/v1/analytics/cash-flow?'.http_build_query([
            'horizon' => 30, 'grain' => 'day', 'basis' => 'confirmed', 'currency' => 'KWD', 'companies' => [$this->company->id],
        ]))->assertOk()->json('data.inputs.taxes');

        self::assertSame(
            [['Fixtureland', '2026-04-20', '54.000 KWD', '54.000 KWD'], ['Otherland', '2026-04-28', '324.00 AED', '27.000 KWD']],
            array_map(static fn (array $one): array => [
                $one['place'], $one['on'], $one['amount']['value'].' '.$one['amount']['currency'], $one['counted']['value'].' '.$one['counted']['currency'],
            ], $taxes['items']),
        );
        self::assertSame(['81.000', 'estimated', 2], [$taxes['worked_out']['in_window']['value'], $taxes['worked_out']['in_window']['state'], $taxes['worked_out']['count']]);
    }

    #[Test]
    public function a_working_of_that_place_is_kept_under_its_name_and_done_again(): void
    {
        $this->saidToFallIn('YY', $this->abroad, $this->bill);
        $about = ['kind' => VatReturn::KIND, 'company_id' => $this->company->id, 'from' => self::FROM, 'to' => self::TO];
        $base = '/api/v1/legal/entities/'.$this->entity->id;
        $this->actingAs($this->owner);

        $shown = $this->getJson($base.'/tax-working?'.http_build_query([...$about, 'place' => $this->other->id]))->assertOk()->json('data');
        self::assertSame(['Otherland', 'AED'], [$shown['place']['name'], $shown['currency']]);
        self::assertSame(['Otherland'], array_column($shown['places'], 'name'));

        $there = $this->postJson($base.'/tax-workings', [...$about, 'place' => $this->other->id])->assertCreated()->json('data');
        $here = $this->postJson($base.'/tax-workings', $about)->assertCreated()->json('data');
        self::assertSame(['Otherland', null], [$there['place']['name'], $here['place']]);
        self::assertNotSame($there['id'], $here['id']);
        self::assertTrue($this->getJson('/api/v1/legal/tax-workings/'.$there['id'])->assertOk()->json('data.agrees'));

        // A place without such a registration, the entity's own country among them, is not found.
        $this->getJson($base.'/tax-working?'.http_build_query([...$about, 'place' => $this->home->id]))->assertNotFound();
        $this->getJson($base.'/tax-working?'.http_build_query([...$about, 'place' => 2_000_000_000]))->assertNotFound();
    }

    #[Test]
    public function the_report_prints_that_place_beneath_the_entitys_own_country(): void
    {
        $this->saidToFallIn('YY', $this->abroad, $this->bill);

        $rows = $this->actingAs($this->owner)
            ->getJson('/api/v1/reports/vat_return?range=custom&start='.self::FROM.'&end='.self::TO.'&per_page=100&companies='.$this->company->id)
            ->assertOk()->json('data.rows');
        $at = array_search('Registered in Otherland', array_column($rows, 'line'), true);

        self::assertIsInt($at);
        self::assertSame([['54.000', 'KWD'], ['324.00', 'AED']], array_values(array_map(
            static fn (array $row): array => [$row['amount'], $row['currency']],
            array_filter($rows, static fn (array $row): bool => $row['line'] === 'Net payable or reclaimable'),
        )));
    }

    #[Test]
    public function two_registrations_in_one_country_leave_a_document_that_names_the_country_to_neither(): void
    {
        $this->saidToFallIn('YY', $this->abroad, $this->bill);
        $north = $this->place('YYN', 'North');
        $north->forceFill(['level' => 'state', 'country_code' => 'YY', 'parent_id' => $this->other->id])->save();
        $this->registeredIn($north);

        $rows = $this->elsewhere();

        self::assertSame(['Otherland', 'North'], array_column(array_column($rows, 'place'), 'name'));

        foreach ($rows as $row) {
            self::assertSame([0, 1, 0, 1], [$row['documents']['sales'], $row['documents']['open_sales'], $row['documents']['purchases'], $row['documents']['open_purchases']]);
            self::assertStringContainsString('more than one part of that country', $row['documents']['why_open']['en']);
            self::assertNull($row['figures'][3]['amount']->money());
        }
    }

    #[Test]
    public function somebody_who_may_see_one_half_is_told_which_the_other_needs(): void
    {
        $this->saidToFallIn('YY', $this->abroad, $this->bill);
        $url = '/api/v1/legal/entities/'.$this->entity->id.'/taxes-abroad?from='.self::FROM.'&to='.self::TO;
        $worked = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE], [$this->company->id]);

        $row = $this->actingAs($worked)->getJson($url)->assertOk()->json('data.0');

        self::assertSame(['360.00', null, null, null], array_column(array_column($row['figures'], 'amount'), 'value'));
        self::assertSame([null, 'not_permitted', 'not_permitted', 'not_permitted'], array_map(static fn (array $one): ?string => $one['amount']['reason'] ?? null, $row['figures']));
        // How many documents there are is read from the books, and the working says what the books say.
        self::assertNull($row['documents']);
        self::assertFalse($row['may_open']);

        $this->actingAs($this->userWith([Permissions::LEGAL_VIEW], [$this->company->id]))->getJson($url)->assertForbidden();
    }

    #[Test]
    public function a_registration_that_is_pending_or_over_works_nothing_out(): void
    {
        DB::table('legal_entity_registrations')->update(['status' => 'pending']);
        self::assertSame([], $this->elsewhere());

        DB::table('legal_entity_registrations')->update(['status' => 'deregistered', 'effective_to' => '2025-12-31', 'effective_from' => '2025-01-01']);
        self::assertSame([], $this->elsewhere());

        // One that ended inside the period counts for the days it stood.
        DB::table('legal_entity_registrations')->update(['effective_to' => '2026-02-11']);
        self::assertSame(['from' => '2026-01-01', 'to' => '2026-02-11'], $this->elsewhere()[0]['place']['registered']);
        self::assertSame(0, $this->elsewhere()[0]['documents']['open_sales']);
    }

    /** @return list<array<string, mixed>> */
    private function elsewhere(): array
    {
        return app(TaxesAbroad::class)->of($this->entity, self::FROM, self::TO, $this->owner);
    }

    /** @return list<?string> the tax on sales, the recorded tax on them, the tax that comes back, and the net */
    private function figures(array $row): array
    {
        self::assertSame([VatReturn::OUTPUT_TAX, 'sales:recorded', VatReturn::INPUT_TAX, VatReturn::NET], array_column($row['figures'], 'key'));

        return array_map(static fn (array $one): ?string => $one['amount']->money()?->toResponseString(), $row['figures']);
    }

    private function taxedAt(Jurisdiction $place, string $rate, string $comesBack): void
    {
        $this->pack($place, 'value_added_tax', [
            'vat.'.strtolower($place->code) => [RuleOutcome::RATE, ['rate' => $rate, 'unit' => 'percent', 'tax' => TaxType::VAT]],
            'vat.recovered.'.strtolower($place->code) => [RuleOutcome::RATE, ['rate' => $comesBack, 'unit' => 'percent', 'tax' => TaxType::VAT, 'basis' => RateBasis::INPUT_TAX]],
        ]);
    }

    private function registeredIn(Jurisdiction $place): void
    {
        DB::table('legal_entity_registrations')->insert([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $place->id, 'tax_domain' => TaxType::VAT, 'kind' => 'tax',
            'number' => 'FIXTURE-'.$place->code, 'effective_from' => self::FROM, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A posted document with somebody of a country, or of none on record. */
    private function tradedWith(?string $country, string $on, string $amount, string $tax, string $type = 'out_invoice'): Invoice
    {
        $invoice = $this->document($this->company, $on, $amount, $tax, $type);
        $party = Partner::query()->withoutCompanyScope()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => ++$this->party, 'commercial_partner_odoo_id' => $this->party,
            'company_id' => $this->company->id, 'name' => 'Invented party '.$this->party, 'display_name' => 'Invented party '.$this->party,
            'is_company' => true, 'country_code' => $country, 'is_customer' => true, 'is_supplier' => true, 'active' => true,
        ]);
        DB::table('invoices')->where('id', $invoice->id)->update([
            'partner_id' => $party->id, 'partner_odoo_id' => $party->odoo_id, 'commercial_partner_odoo_id' => $party->odoo_id, 'partner_name' => $party->name,
        ]);

        return $invoice;
    }

    private function saidToFallIn(string $country, Invoice ...$documents): void
    {
        foreach ($documents as $document) {
            $this->said($document, ['place_of_supply_country' => $country]);
        }
    }

    /** @param  array<string, string>  $what */
    private function said(Invoice $document, array $what): void
    {
        CrossBorderFact::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $this->entity->id, 'invoice_id' => $document->id, 'record_kind' => CrossBorderVocabulary::SUPPLY,
            'supply_kind' => CrossBorderVocabulary::GOODS, 'provenance' => 'asserted', 'effective_from' => self::FROM,
            'recorded_by' => $this->owner->id, 'recorded_at' => now(), ...$what,
        ]);
    }
}
