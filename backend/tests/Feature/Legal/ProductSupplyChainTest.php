<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\LegalFactKey;
use App\Models\AuditLog;
use App\Models\ProductParty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsProductFiles;
use Tests\TestCase;

/**
 * Who stands behind a product, where it is made, and what those places are certified for.
 */
final class ProductSupplyChainTest extends TestCase
{
    use KeepsProductFiles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithOneProduct();
        $this->travelTo('2026-12-22 09:00:00');
    }

    private function party(string $name = 'Synthetic Labs', string $country = 'KW'): int
    {
        return (int) $this->ask($this->clerk, 'POST', "entities/{$this->entity->id}/product-parties", [
            'company_id' => $this->company->id, 'name' => $name, 'country_code' => $country,
        ])->assertCreated()->json('data.id');
    }

    private function site(int $party): int
    {
        return (int) $this->ask($this->clerk, 'POST', "product-parties/{$party}/sites", [
            'name' => 'Synthetic plant one', 'country_code' => 'KW', 'address' => 'A fixture street',
        ])->assertCreated()->json('data.sites.0.id');
    }

    private function certificate(int $site, array $more = []): int
    {
        return (int) $this->ask($this->clerk, 'POST', "product-sites/{$site}/certificates", [
            'kind' => 'good_manufacturing_practice', 'standard_reference' => 'FIXTURE GMP 1', 'number' => 'GMP-1',
            'issued_by' => 'A fixture body', 'issued_on' => '2026-01-01', 'expires_on' => '2027-01-31', ...$more,
        ])->assertCreated()->json('data.id');
    }

    #[Test]
    public function one_party_holds_different_roles_in_two_markets_and_is_one_row(): void
    {
        $party = $this->party();

        // Typed again with other capitals, it is the same party.
        self::assertSame($party, $this->party('SYNTHETIC labs'));

        $here = $this->openFile($this->here);
        $there = $this->openFile($this->there);

        $assign = fn (int $file, string $role) => $this->ask($this->clerk, 'POST', "product-files/{$file}/parties", [
            'product_party_id' => $party, 'role' => $role,
        ])->assertCreated();

        $assign($here, 'manufacturer');
        $assign($there, 'importer');
        $assign($there, 'authorised_representative');

        $roles = fn (int $file) => array_column($this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.parties'), 'role');

        self::assertSame(['manufacturer'], $roles($here));
        self::assertSame(['importer', 'authorised_representative'], $roles($there));
        self::assertSame(1, ProductParty::query()->withoutGlobalScopes()->count());

        self::assertSame(['this_party_already_holds_this_role'], $this->ask($this->clerk, 'POST', "product-files/{$there}/parties", [
            'product_party_id' => $party, 'role' => 'importer',
        ])->assertUnprocessable()->json('problems'));
    }

    #[Test]
    public function an_appointment_that_ended_stays_on_the_file_and_no_longer_counts(): void
    {
        $this->productRule($this->here, ['subject' => 'party', 'requirement' => 'required', 'names' => 'authorised_representative']);
        $file = $this->openFile();
        $state = fn () => $this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.requirements.rows.0.state');

        self::assertSame('not_recorded', $state());

        $held = $this->ask($this->clerk, 'POST', "product-files/{$file}/parties", [
            'product_party_id' => $this->party(), 'role' => 'authorised_representative', 'effective_from' => '2026-01-01',
        ])->assertCreated()->json('data.parties.0.id');

        self::assertSame('met', $state());

        $this->ask($this->clerk, 'PATCH', "product-files/{$file}/parties/{$held}", ['effective_to' => '2026-12-21'])->assertOk();

        self::assertSame('lapsed', $state());
        self::assertFalse($this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.parties.0.in_force'));
    }

    #[Test]
    public function a_site_certificate_covers_a_product_only_where_somebody_read_that_it_does(): void
    {
        $this->productRule($this->here, ['subject' => 'site_certificate', 'requirement' => 'required', 'names' => 'fixture gmp 1']);

        $party = $this->party();
        $site = $this->site($party);
        $certificate = $this->certificate($site);
        $file = $this->openFile();
        $other = $this->openFile($this->there);

        $answer = fn (int $of) => $this->ask($this->reader, 'GET', "product-files/{$of}")->json('data.site_certification');
        $cover = fn (int $of) => $this->ask($this->clerk, 'POST', "product-files/{$of}/site-certificates", ['product_site_certificate_id' => $certificate]);

        self::assertSame(['not_covered', 'no_site_is_recorded_as_making_it'], [$answer($file)['state'], $answer($file)['finding']]);

        // The site has nothing to do with the product yet, so its certificate covers nothing.
        self::assertSame(['the_product_is_not_recorded_as_made_at_that_site'], $cover($file)->assertUnprocessable()->json('problems'));

        foreach ([$file, $other] as $of) {
            $this->ask($this->clerk, 'POST', "product-files/{$of}/parties", [
                'product_party_id' => $party, 'role' => 'manufacturer', 'product_site_id' => $site,
            ])->assertCreated();
        }

        // Made there, certified there, and still not covered: nobody has read the scope.
        self::assertSame('no_certificate_is_recorded_as_reaching_this_market', $answer($file)['finding']);

        $cover($file)->assertCreated();
        self::assertSame('covered', $answer($file)['state']);
        self::assertSame('2027-01-31', $answer($file)['expires_on']);

        // One market's reading is not the next market's.
        self::assertSame('not_covered', $answer($other)['state']);

        $this->travelTo('2027-02-01 09:00:00');
        self::assertSame('lapsed', $answer($file)['state']);
        self::assertSame('lapsed', $this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.requirements.rows.0.state'));
    }

    #[Test]
    public function a_withdrawn_certificate_stops_covering_the_day_it_is_withdrawn(): void
    {
        $party = $this->party();
        $site = $this->site($party);
        $certificate = $this->certificate($site);
        $file = $this->openFile();

        $this->ask($this->clerk, 'POST', "product-files/{$file}/parties", [
            'product_party_id' => $party, 'role' => 'manufacturer', 'product_site_id' => $site,
        ])->assertCreated();
        $this->ask($this->clerk, 'POST', "product-files/{$file}/site-certificates", ['product_site_certificate_id' => $certificate])->assertCreated();

        $this->ask($this->clerk, 'PATCH', "product-site-certificates/{$certificate}", ['withdrawn_on' => '2026-12-22'])->assertOk();

        self::assertSame('lapsed', $this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.site_certification.state'));
    }

    #[Test]
    public function a_party_s_name_is_masked_without_the_permission_and_cannot_be_found_by_searching(): void
    {
        $party = $this->party('Synthetic Labs');
        $this->site($party);

        $list = $this->ask($this->reader, 'GET', 'product-parties')->assertOk();

        self::assertSame(LegalFactKey::MASK, $list->json('data.0.name'));
        self::assertSame(LegalFactKey::MASK, $list->json('data.0.sites.0.name'));
        self::assertSame('KW', $list->json('data.0.country_code'));
        self::assertTrue($list->json('meta.names_withheld'));

        // A search by a hidden name answers the same whether or not the name is right.
        $right = $this->ask($this->reader, 'GET', 'product-parties?search=Synthetic');
        $wrong = $this->ask($this->reader, 'GET', 'product-parties?search=nobody-at-all');
        self::assertSame($right->json('data'), $wrong->json('data'));
        self::assertTrue($wrong->json('meta.search_ignored'));

        self::assertSame(['Synthetic Labs'], array_column($this->ask($this->clerk, 'GET', 'product-parties?search=labs')->json('data'), 'name'));
        self::assertSame([], $this->ask($this->clerk, 'GET', 'product-parties?search=nobody-at-all')->json('data'));

        self::assertStringNotContainsString('Synthetic Labs', AuditLog::query()->get()->toJson());
    }
}
