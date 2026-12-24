<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Know;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Profile\Books\FactsFromTheBooks;
use App\Domain\Strategy\Profile\Books\Looked;
use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\ProductBrand;
use App\Models\StrategyBrand;
use App\Models\StrategyBrandRole;
use App\Models\StrategyOffer;
use App\Models\StrategyProfileFact;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\MirroredBooks;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** What the books propose about a company, what they do not conclude, and that a refusal is remembered. */
final class WhatTheBooksSayTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2027-06-15 09:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_PROFILE]);
    }

    /** Three products of one invented brand, sold for 600, 300 and 100: together 1000. */
    private function sell(MirroredBooks $books, string $brand = 'Dune Rose'): ProductBrand
    {
        $of = ProductBrand::query()->firstOrCreate(['name' => $brand], ['slug' => 'dune-rose']);
        $customer = $books->partner('Invented customer', ['country_code' => 'KW', 'is_supplier' => false]);
        $lines = [];

        foreach (['Night cream' => ['600.000', 'NC-1'], 'Day cream' => ['300.000', 'DC-1'], 'Soap' => ['100.000', 'SO-1']] as $name => [$amount, $sku]) {
            $product = $books->product($name);
            DB::table('products')->where('odoo_connection_id', $books->company->odoo_connection_id)->where('odoo_id', $product)->update(['default_code' => $sku, 'product_brand_id' => $of->id, 'uom_name' => 'Units']);
            $lines[] = ['product' => $product, 'subtotal' => $amount, 'ordered' => '1'];
        }

        $books->order('S/1', '2027-05-10', $lines, ['partner' => $customer]);
        // A line that was synchronised knows the row of its product here, and its brand.
        DB::statement('UPDATE sales_order_items i SET product_id = p.id, product_brand_id = p.product_brand_id FROM products p WHERE p.odoo_connection_id = i.odoo_connection_id AND p.odoo_id = i.product_odoo_id');

        return $of;
    }

    private function look(LegalEntity $company): Looked
    {
        return $this->unattended($company, fn (): Looked => app(FactsFromTheBooks::class)->look($company));
    }

    private function fact(LegalEntity $company, string $section, string $key): ?StrategyProfileFact
    {
        return $this->unattended($company, static fn (): ?StrategyProfileFact => StrategyProfileFact::query()->whateverItNeeds()->where('section', $section)->where('key', $key)->latest('id')->first());
    }

    #[Test]
    public function brands_products_countries_and_best_sellers_are_proposed_and_nothing_is_decided(): void
    {
        $this->sell($this->mirror('ours'));
        $looked = $this->look($this->ours);

        self::assertGreaterThan(0, $looked->counts()[FactBook::NEW]);
        $this->unattended($this->ours, function (): void {
            $brand = StrategyBrand::query()->whateverItNeeds()->sole();
            self::assertSame(['Dune Rose', 'proposed', 'books'], [$brand->name, $brand->state, $brand->origin]);
            // It is sold here. What the company is to it nobody has said, and no sale says it.
            self::assertSame(0, StrategyBrandRole::query()->whateverItNeeds()->count());

            $offers = StrategyOffer::query()->whateverItNeeds()->orderBy('id')->get();
            self::assertSame(['NC-1', 'DC-1', 'SO-1'], $offers->pluck('sku')->all());
            self::assertSame([(int) $brand->id], $offers->pluck('strategy_brand_id')->unique()->map(intval(...))->all());
            self::assertSame(0, StrategyProfileFact::query()->whateverItNeeds()->where('state', '<>', 'proposed')->count());
        });

        $best = $this->fact($this->ours, 'operations', 'operation:best_sellers');
        self::assertSame(['60.0', '30.0', '10.0'], array_column($best->value['items'], 'share'));
        self::assertSame(['Night cream', 'Day cream', 'Soap'], array_column($best->value['items'], 'name'));
        self::assertNotSame([], $best->needs);
        // The first two stand before 80 of a hundred are reached. The third begins at 90.
        self::assertSame(['a', 'a', 'b'], array_column($best->value['items'], 'class'));
        self::assertStringEndsWith('In class A of the ABC analysis: 2 of 3', Said::fromKept($best->found_as)->in('en'));

        $band = $this->fact($this->ours, 'operations', 'operation:price_band');
        self::assertSame('inferred', $band->standing);
        self::assertSame(3, $band->value['figures']['products']);
        self::assertSame('KW', $this->fact($this->ours, 'markets', 'market:KW')->value['country']);
        self::assertSame('verified_internal', $this->fact($this->ours, 'identity', 'legal_name')->standing);
    }

    #[Test]
    public function asked_again_the_books_say_nothing_new(): void
    {
        $this->sell($this->mirror('ours'));
        $first = $this->look($this->ours);
        $again = $this->look($this->ours);

        self::assertSame(0, $again->counts()[FactBook::NEW]);
        self::assertSame($first->counts()[FactBook::NEW], $again->counts()[FactBook::KNOWN]);
    }

    #[Test]
    public function what_a_person_refused_is_not_proposed_again(): void
    {
        $this->sell($this->mirror('ours'));
        $this->look($this->ours);
        $market = $this->fact($this->ours, 'markets', 'market:KW');
        $this->unattended($this->ours, function () use ($market): void {
            self::assertSame([], app(FactBook::class)->decide($this->ours, $market, false, $this->insider));
        });

        $again = $this->look($this->ours);

        self::assertGreaterThanOrEqual(1, $again->counts()[FactBook::TURNED_DOWN]);
        self::assertSame('refused', $this->fact($this->ours, 'markets', 'market:KW')->state);
    }

    #[Test]
    public function two_companies_with_the_same_brand_and_code_each_have_their_own(): void
    {
        $brand = $this->sell($this->mirror('ours'));
        $this->sell($this->mirror('theirs'));
        $this->look($this->ours);
        $this->look($this->theirs);

        $of = fn (LegalEntity $company): StrategyBrand => $this->unattended($company, static fn (): StrategyBrand => StrategyBrand::query()->whateverItNeeds()->sole());
        [$ours, $theirs] = [$of($this->ours), $of($this->theirs)];
        self::assertSame([(int) $brand->id, (int) $brand->id], [(int) $ours->product_brand_id, (int) $theirs->product_brand_id]);
        self::assertNotSame($ours->id, $theirs->id);

        $links = $this->unattended($this->theirs, static fn (): array => StrategyOffer::query()->whateverItNeeds()->where('sku', 'NC-1')->sole()->links);
        self::assertSame((int) $this->books['theirs']->odoo_connection_id, $links[0]['account']);
    }

    #[Test]
    public function a_company_with_two_accounts_has_one_list_and_two_readings(): void
    {
        $this->sell($this->mirror('gulf'));
        $this->sell($this->mirror('riyadh'));
        $this->look($this->twoBooks);

        $this->unattended($this->twoBooks, function (): void {
            $offers = StrategyOffer::query()->whateverItNeeds()->get();
            self::assertCount(3, $offers);
            self::assertSame([2, 2, 2], $offers->map(static fn (StrategyOffer $one): int => count($one->links))->all());
            self::assertSame(2, StrategyProfileFact::query()->whateverItNeeds()->where('key', 'like', 'operation:best_sellers-%')->count());
        });
    }

    #[Test]
    public function a_planned_company_has_its_record_and_is_told_why_there_is_no_more(): void
    {
        $looked = $this->look($this->planned);

        self::assertSame('owner_stated', $this->fact($this->planned, 'identity', 'legal_name')->standing);
        self::assertNotSame([], $looked->couldNot());
        $this->unattended($this->planned, static function (): void {
            self::assertSame(0, StrategyBrand::query()->whateverItNeeds()->count() + StrategyOffer::query()->whateverItNeeds()->count());
        });

        foreach ($looked->couldNot() as $why) {
            self::assertStringNotContainsString('strategy_know', $why->in('ar').$why->in('en'));
        }
    }

    #[Test]
    public function who_may_not_read_purchases_is_not_shown_that_suppliers_were_found(): void
    {
        $books = $this->mirror('ours');
        $supplier = $books->partner('Invented supplier', ['is_customer' => false]);
        $books->purchase('P/1', '2027-05-02', [['product' => $books->product('Oil'), 'subtotal' => '80.000']], ['partner' => $supplier]);
        $this->look($this->ours);

        self::assertSame('100.0', $this->fact($this->ours, 'operations', 'operation:suppliers')?->value['items'][0]['share'] ?? null);
        $seen = $this->callAs($this->insider, 'GET', "/api/v1/strategy/companies/{$this->ours->id}/facts?state=all")->assertOk();
        self::assertStringNotContainsString('Invented supplier', (string) $seen->getContent());
    }

    #[Test]
    public function the_first_of_a_long_list_are_told_as_the_first_of_it(): void
    {
        $books = $this->mirror('ours');
        $customer = $books->partner('Invented customer', ['country_code' => 'KW', 'is_supplier' => false]);
        $lines = [];

        // Sold once each for 1000, 999 and so on to 931, so that the sixtieth of them is the one for 941.
        foreach (range(0, 69) as $at) {
            $lines[] = ['product' => $books->product('Invented thing '.$at), 'subtotal' => (1000 - $at).'.000', 'ordered' => '1'];
        }

        $books->order('S/1', '2027-05-10', $lines, ['partner' => $customer]);
        DB::statement('UPDATE sales_order_items i SET product_id = p.id FROM products p WHERE p.odoo_connection_id = i.odoo_connection_id AND p.odoo_id = i.product_odoo_id');
        $told = array_map(static fn (Said $one): string => $one->in('en'), $this->look($this->ours)->couldNot());

        self::assertContains('Read in part: products. The first 60 of 70 were read.', $told);
        $band = $this->unattended($this->ours, static fn () => StrategyProfileFact::query()->whereLike('key', 'operation:price_band%')->firstOrFail());
        self::assertSame(['941.000', '1000.000', 60, 70], [$band->value['figures']['low'], $band->value['figures']['high'], $band->value['figures']['products'], $band->value['figures']['of']]);
        self::assertStringContainsString('Products compared: 60 of 70', Said::fromKept($band->found_as)->in('en'));
    }

    #[Test]
    public function a_segment_is_confirmed_without_the_share_it_was_concluded_from(): void
    {
        $this->sell($this->mirror('ours'));
        DB::table('partners')->update(['is_company' => true]);
        $this->look($this->ours);
        $found = $this->unattended($this->ours, static fn () => StrategyProfileFact::query()->where('section', 'segments')->firstOrFail());
        self::assertSame([], $this->unattended($this->ours, fn (): array => app(FactBook::class)->decide($this->ours, $found, true, $this->insider)));

        $reader = $this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]);
        $told = $this->callAs($reader, 'GET', "/api/v1/strategy/companies/{$this->ours->id}/facts/{$found->id}")->assertOk()->assertJsonPath('data.key', 'segment:business')->assertJsonPath('data.evidence.withheld', true);
        self::assertDoesNotMatchRegularExpression('/100[.,]0|share/i', (string) $told->getContent());
    }
}
