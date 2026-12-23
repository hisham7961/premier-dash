<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityFact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\NothingSoldBefore;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * Where the ERP saw a company trade, beside where its owner says it trades.
 *
 * Two connected accounts number their partners alike, so every partner here exists twice under one
 * id, in a different country each time.
 */
final class ObservedFootprintTest extends TestCase
{
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private Company $elsewhere;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company, , , $this->elsewhere] = $this->seedTwoConnections();
        $this->entity = $this->entityOf($this->company);

        foreach ([[$this->company, 1, 'AE'], [$this->company, 2, 'OM'], [$this->company, 3, null], [$this->elsewhere, 1, 'FR'], [$this->elsewhere, 2, 'FR']] as [$of, $id, $country]) {
            $this->partner($of, $id, $country);
        }

        foreach ([[$this->company, 11, 1], [$this->company, 12, 1], [$this->company, 13, 2], [$this->company, 14, 3], [$this->elsewhere, 11, 1]] as [$of, $id, $partner]) {
            $this->invoice($of, $id, $partner, '2026-05-10');
        }

        $this->invoice($this->company, 15, 2, '2024-05-10');
        $this->purchase($this->company, 21, 2);
        $this->purchase($this->elsewhere, 21, 1);
    }

    #[Test]
    public function what_was_seen_stands_beside_what_was_said_and_each_says_where_it_came_from(): void
    {
        $this->factOn($this->entity, LegalFactKey::CUSTOMER_COUNTRY, ['country' => 'AE']);
        $this->factOn($this->entity, LegalFactKey::CUSTOMER_COUNTRY, ['country' => 'SA']);

        $side = $this->side($this->trader($this->company), 'customer_country');

        $this->assertSame(['asserted'], $side['stated']['provenance']);
        $this->assertSame(['AE', 'SA'], $side['stated']['countries']);
        $this->assertSame(['observed', 'read'], [$side['observed']['provenance'], $side['observed']['state']]);
        // Two invoices to one place, one to another, and one to a customer whose country nobody
        // entered. The sale of two years ago is outside the year asked about.
        $this->assertEquals(['AE' => 2, 'OM' => 1, '' => 1], $this->counts($side, 'invoice_count'));
        $this->assertSame(['OM'], $side['seen_and_not_stated']);
        $this->assertSame(['SA'], $side['stated_and_not_seen']);
    }

    #[Test]
    public function looking_writes_nothing_into_the_record(): void
    {
        $this->factOn($this->entity, LegalFactKey::CUSTOMER_COUNTRY, ['country' => 'SA']);
        $before = $this->everythingRecorded();

        $this->side($this->trader($this->company), 'customer_country');
        $this->actingAs($this->trader($this->company))->getJson($this->entityUrl($this->entity, 'twin'))->assertOk();

        $this->assertSame($before, $this->everythingRecorded());
        $this->assertSame(['SA'], LegalEntityFact::query()->withoutLegalEntityScope()->get()->pluck('value.country')->all());
    }

    #[Test]
    public function a_partner_of_the_same_id_in_another_account_is_somebody_else(): void
    {
        // The reader holds both companies. The entity is one of them.
        $side = $this->side($this->trader($this->company, $this->elsewhere), 'customer_country');
        $this->assertArrayNotHasKey('FR', $this->counts($side, 'invoice_count'));

        // Joined to the other as well, each account keeps its own row and nothing is added up.
        $this->link($this->elsewhere, LegalEntityCompany::VERIFIED);
        $rows = $this->side($this->trader($this->company, $this->elsewhere), 'customer_country')['observed']['rows'];
        $this->assertSame([(int) $this->elsewhere->id], collect($rows)->where('country', 'FR')->pluck('company_id')->all());
        $this->assertSame([(int) $this->company->id], collect($rows)->where('country', 'AE')->pluck('company_id')->all());
    }

    #[Test]
    public function a_proposed_link_and_a_company_the_reader_does_not_hold_show_nothing_of_theirs(): void
    {
        $this->link($this->elsewhere, LegalEntityCompany::PROPOSED);
        $both = $this->trader($this->company, $this->elsewhere);
        $this->assertArrayNotHasKey('FR', $this->counts($this->side($both, 'customer_country'), 'invoice_count'));
        $this->assertSame(['linked' => 1, 'to_confirm' => 1, 'out_of_reach' => 0], $this->footprint($both)['books']);

        LegalEntityCompany::query()->withoutLegalEntityScope()->where('company_id', $this->elsewhere->id)
            ->update(['link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->someone()->id, 'verified_at' => now()]);

        // It is the entity's now, and still not this reader's to look into.
        $one = $this->trader($this->company);
        $this->assertArrayNotHasKey('FR', $this->counts($this->side($one, 'customer_country'), 'invoice_count'));
        $this->assertSame(['linked' => 2, 'to_confirm' => 0, 'out_of_reach' => 1], $this->footprint($one)['books']);
    }

    #[Test]
    public function without_the_permission_or_without_books_the_difference_is_not_known(): void
    {
        $this->factOn($this->entity, LegalFactKey::CUSTOMER_COUNTRY, ['country' => 'SA']);

        $reader = $this->side($this->readerOf($this->company), 'customer_country');
        $this->assertSame(['withheld', [], null, null], [$reader['observed']['state'], $reader['observed']['rows'], $reader['seen_and_not_stated'], $reader['stated_and_not_seen']]);

        $alone = $this->entityOf(null, ['name' => 'Example Standalone']);
        $trader = $this->trader($this->company, $alone);
        $side = collect($this->actingAs($trader)->getJson($this->entityUrl($alone, 'footprint'))->assertOk()->json('data.sides'))->firstWhere('about', 'customer_country');
        $this->assertSame(['unknown', null], [$side['observed']['state'], $side['seen_and_not_stated']]);
    }

    #[Test]
    public function suppliers_are_placed_by_the_suppliers_own_country(): void
    {
        $side = $this->side($this->trader($this->company), 'supplier_country');

        $this->assertEquals(['OM' => 1], $this->counts($side, 'purchase_order_count'));
        $this->assertSame(['OM'], $side['seen_and_not_stated']);
    }

    private function trader(Company|LegalEntity ...$held): User
    {
        return $this->granted([
            Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::SALES_VIEW, Permissions::SALES_VIEW_CUSTOMERS, Permissions::PURCHASES_VIEW,
        ], ...$held);
    }

    /** @return array<string, mixed> */
    private function footprint(User $reader): array
    {
        return $this->actingAs($reader)->getJson($this->entityUrl($this->entity, 'footprint', 'as_of=2026-06-30'))->assertOk()->json('data');
    }

    /** @return array<string, mixed> */
    private function side(User $reader, string $about): array
    {
        return collect($this->footprint($reader)['sides'])->firstWhere('about', $about);
    }

    /** @return array<string, int> country => the figure, with the unknown country under an empty key */
    private function counts(array $side, string $metric): array
    {
        return collect($side['observed']['rows'])
            ->filter(static fn (array $row): bool => ($row['figures'][$metric]['value'] ?? null) !== null)
            ->mapWithKeys(static fn (array $row): array => [(string) $row['country'] => $row['figures'][$metric]['value']])->all();
    }

    private function everythingRecorded(): array
    {
        return [
            LegalEntityFact::query()->withoutLegalEntityScope()->count(),
            LegalEntityChange::query()->withoutLegalEntityScope()->count(),
        ];
    }

    private function link(Company $company, string $state): void
    {
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $company->id, 'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => $state,
            ...($state === LegalEntityCompany::VERIFIED ? ['verified_by' => $this->someone()->id, 'verified_at' => now()] : []),
        ]);
        NothingSoldBefore::of((int) $this->entity->id);
    }

    private function partner(Company $of, int $id, ?string $country): void
    {
        DB::table('partners')->insert([
            'odoo_connection_id' => $of->odoo_connection_id, 'odoo_id' => $id, 'company_id' => $of->id, 'name' => 'Partner '.$id,
            'display_name' => 'Partner '.$id, 'is_company' => true, 'is_customer' => true, 'is_supplier' => true, 'active' => true,
            'country_code' => $country, 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function invoice(Company $of, int $id, int $partner, string $on): void
    {
        DB::table('invoices')->insert([
            'odoo_connection_id' => $of->odoo_connection_id, 'odoo_id' => $id, 'company_id' => $of->id, 'name' => 'INV/'.$id,
            'move_type' => 'out_invoice', 'state' => 'posted', 'payment_state' => 'not_paid', 'invoice_date' => $on, 'date' => $on,
            'partner_odoo_id' => $partner, 'commercial_partner_odoo_id' => $partner, 'currency_code' => $of->currency_code, 'company_currency_code' => $of->currency_code,
            'amount_untaxed' => '10', 'amount_tax' => '0', 'amount_total' => '10', 'amount_residual' => '0',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function purchase(Company $of, int $id, int $partner): void
    {
        DB::table('purchase_orders')->insert([
            'odoo_connection_id' => $of->odoo_connection_id, 'odoo_id' => $id, 'company_id' => $of->id, 'name' => 'PO/'.$id, 'partner_odoo_id' => $partner,
            'state' => 'purchase', 'date_order' => '2026-04-02 09:00:00', 'invoice_status' => 'no', 'amount_untaxed' => '10', 'amount_tax' => '0', 'amount_total' => '10',
            'currency_code' => $of->currency_code, 'company_currency_code' => $of->currency_code, 'amount_untaxed_company' => '10', 'amount_total_company' => '10',
            'rate_to_company' => '1', 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
