<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\RateBasis;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\CrossBorderFact;
use App\Models\CurrencyRate;
use App\Models\Invoice;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\Partner;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * An entity of one invented country that sells into another, where it can be registered for tax on value
 * added.
 *
 * At home the rate is 5 and all of the tax on purchases comes back. Abroad it is 15, worked out in the
 * currency of that country at 12 to 1, and half of it comes back. In February 2026 it sold 1,000 at home
 * and 200 abroad and recorded 50 and 20 of tax on them, and bought for 40 from abroad with 6 of tax.
 */
trait TaxedInASecondCountry
{
    use AsksAScenario, KeepsBooks;

    private User $owner;

    private Company $company;

    private Jurisdiction $home;

    private Jurisdiction $other;

    private LegalEntity $entity;

    private Invoice $abroad;

    private Invoice $bill;

    private int $party = 70_000;

    /** Everything but the registration, on a day on which the books were read that night. */
    private function tradesInTwoCountries(string $now): void
    {
        $this->travelTo(CarbonImmutable::parse($now, 'Asia/Kuwait'));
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
        $this->booksRead($this->company, CarbonImmutable::parse($now)->subHours(11)->toDateTimeString());
        $this->tradedWith('ZZ', '2026-02-10', '1000.000', '50.000');
        $this->abroad = $this->tradedWith('YY', '2026-02-12', '200.000', '20.000');
        $this->bill = $this->tradedWith('YY', '2026-02-14', '40.000', '6.000', 'in_invoice');

        $this->taxedAt($this->home, '5', '100');
        $this->taxedAt($this->other, '15', '50');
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
            'number' => 'FIXTURE-'.$place->code, 'effective_from' => '2026-01-01', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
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
            'supply_kind' => CrossBorderVocabulary::GOODS, 'provenance' => 'asserted', 'effective_from' => '2026-01-01',
            'recorded_by' => $this->owner->id, 'recorded_at' => now(), ...$what,
        ]);
    }
}
