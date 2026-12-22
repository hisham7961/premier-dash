<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalTaxBookEntry;
use App\Models\Partner;
use App\Models\RelatedParty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooks;
use Tests\Support\LinksALegalEntity;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * One legal entity keeps a company in each of two Odoo accounts, and both accounts count from one.
 *
 * Each has an entry 7001 and a business 55. What the entity's record says of the one is about that
 * account's and no other's.
 */
final class EvidenceFromTwoAccountsTest extends TestCase
{
    use KeepsBooks;
    use LinksALegalEntity;
    use RefreshDatabase;
    use SignsInAfresh;

    private const ENTRY = 7001;

    private const BUSINESS = 55;

    private Company $here;

    private Company $there;

    private LegalEntity $entity;

    private User $keeper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->here, , , $this->there] = $this->seedTwoConnections();
        self::assertSame((int) $this->here->odoo_id, (int) $this->there->odoo_id);

        $this->entity = $this->legalEntity($this->here);
        $this->linkCompany($this->entity, $this->there);
        $this->keeper = $this->userWithEverything([(int) $this->here->id, (int) $this->there->id]);
    }

    #[Test]
    public function an_entry_of_the_same_number_in_each_account_is_two_records(): void
    {
        $place = Jurisdiction::query()->create([
            'code' => 'ZZ', 'level' => 'country', 'country_code' => 'ZZ', 'name' => 'Fixtureland', 'name_ar' => 'بلاد التجربة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $named = [];

        foreach ([$this->here, $this->there] as $company) {
            $this->openBook($company);
            $this->journalEntry($company, '2026-12-08', [['2200', '39.000', '0'], ['2100', '0', '39.000']], name: 'TAX/2026/11', moveOdooId: self::ENTRY);

            $named[] = (int) $this->ask('POST', 'entities/'.$this->entity->id.'/tax-book-entries', [
                'company_id' => $company->id, 'jurisdiction_id' => $place->id, 'tax' => TaxType::VAT,
                'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'number' => 'TAX/2026/11',
            ])->assertCreated()->json('data.id');
        }

        self::assertSame([
            $named[0] => [(int) $this->here->odoo_connection_id, self::ENTRY, (int) $this->here->id],
            $named[1] => [(int) $this->there->odoo_connection_id, self::ENTRY, (int) $this->there->id],
        ], $this->standing());

        // Taken off for the one, it still stands for the other.
        $this->ask('DELETE', 'tax-book-entries/'.$named[0], ['reason' => 'It was the entry of another month.'])->assertNoContent();
        self::assertSame([$named[1]], array_keys($this->standing()));
    }

    /** A person is declared, and the business they stand for is looked up by its number. */
    #[Test]
    public function a_contact_stands_for_the_business_of_its_own_account(): void
    {
        $business = $declared = [];

        foreach ([[$this->here, 'Harbour Supplies'], [$this->there, 'Quarry Works']] as [$company, $name]) {
            $business[$name] = (int) $this->contact($company, self::BUSINESS, $name)->id;
            $person = $this->contact($company, self::BUSINESS + 1, 'Somebody at '.$name);

            $this->ask('POST', 'entities/'.$this->entity->id.'/related-parties', [
                'name' => $name, 'partner_id' => $person->id, 'basis' => 'control', 'effective_from' => '2026-01-01',
            ])->assertCreated();
            $declared[$name] = (int) RelatedParty::query()->withoutGlobalScopes()->where('name', $name)->sole()->partner_id;
        }

        self::assertSame($business, $declared);
    }

    /** @return array<int, array{int, int, int}> the account, the entry and the company of each that stands */
    private function standing(): array
    {
        return LegalTaxBookEntry::query()->withoutGlobalScopes()->whereNull('withdrawn_at')->orderBy('id')->get()
            ->mapWithKeys(static fn (LegalTaxBookEntry $row): array => [
                (int) $row->id => [(int) $row->odoo_connection_id, (int) $row->move_odoo_id, (int) $row->company_id],
            ])->all();
    }

    private function contact(Company $of, int $number, string $name): Partner
    {
        return Partner::query()->withoutCompanyScope()->create([
            'odoo_connection_id' => $of->odoo_connection_id, 'odoo_id' => $number, 'commercial_partner_odoo_id' => self::BUSINESS,
            'company_id' => $of->id, 'name' => $name, 'display_name' => $name, 'is_company' => $number === self::BUSINESS,
            'country_code' => $of->country_code, 'is_customer' => true, 'is_supplier' => true, 'active' => true,
        ]);
    }

    /** @param  array<string, mixed>  $body */
    private function ask(string $method, string $path, array $body): TestResponse
    {
        return $this->callAs($this->keeper, $method, $this->acrossCompanies('/api/v1/legal/'.$path), $body);
    }
}
