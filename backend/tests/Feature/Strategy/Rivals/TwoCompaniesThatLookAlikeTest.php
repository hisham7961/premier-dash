<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Rivals;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Profile\Books\FactsFromTheBooks;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\LegalEntity;
use App\Models\ProductBrand;
use App\Models\StrategyBrand;
use App\Models\StrategyOffer;
use App\Models\StrategyParty;
use App\Models\StrategyRivalItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/**
 * Two companies of one owner sell a cream of one brand under one stock number, and two accounts of Odoo gave it one
 * number. Both are up against a shop of the same name at the same address. What is one's is never the other's.
 */
final class TwoCompaniesThatLookAlikeTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    private const SHOP = 'https://quay.example.test/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-15 08:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_PROFILE, P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_PREPARE, P::STRATEGY_VIEW_FINANCE, P::SALES_VIEW, P::PRODUCTS_VIEW]);
    }

    #[Test]
    public function each_has_its_own_offer_its_own_prices_and_its_own_competitor(): void
    {
        $brand = ProductBrand::query()->create(['name' => 'Dune Rose', 'slug' => 'dune-rose']);
        // One sold four for 8, the other two for 100. Their cards bear one number.
        $rows = ['ours' => $this->sells('ours', $this->ours, $brand, '8.000', '4'), 'riyadh' => $this->sells('riyadh', $this->twoBooks, $brand, '100.00', '2')];
        $this->assertNotSame($rows['ours'], $rows['riyadh']);
        $this->assertSame(1, DB::table('products')->whereIn('id', $rows)->distinct()->count('odoo_id'));

        foreach (['ours' => [$this->ours, 'KWD', '3.000', '2.400', '-20.0', '2'], 'riyadh' => [$this->twoBooks, 'AED', '60.00', '90.00', '50.0', '50']] as $which => [$company, $currency, $asks, $theyAsk, $percent, $paid]) {
            $this->unattended($company, fn () => app(FactsFromTheBooks::class)->look($company));
            [$brandHere, $offer] = $this->unattended($company, fn (): array => [StrategyBrand::query()->whateverItNeeds()->sole(), StrategyOffer::query()->whateverItNeeds()->sole()]);
            $this->say($company, 'POST', 'brands/decisions', ['what' => 'confirm', 'ids' => [$brandHere->id]])->assertSuccessful();
            $this->say($company, 'POST', 'offers/decisions', ['what' => 'confirm', 'ids' => [$offer->id]])->assertSuccessful();
            $this->say($company, 'POST', "offers/{$offer->id}/prices", ['price' => $asks, 'currency' => $currency])->assertCreated();
            $this->approves($company);
            $this->assertSame([$rows[$which]], $this->unattended($company, fn (): array => app(CompanyKnowledge::class)->of($company)->offers()[0]->value['product_ids']));

            $rival = $this->say($company, 'POST', 'rivals', ['name' => 'Quay Goods', 'address' => self::SHOP, 'markets' => ['KW']])->assertCreated()->json('data.id');
            $item = $this->say($company, 'POST', "rivals/{$rival}/items", ['seen_on' => '2027-06-12', 'kind' => 'product', 'name' => 'Night cream', 'identifiers' => ['gtin' => '4006381333931']])->assertCreated()->json('data.id');
            $this->say($company, 'POST', "rivals/{$rival}/items/{$item}/prices", ['seen_on' => '2027-06-12', 'kind' => 'list', 'amount' => $theyAsk, 'currency' => $currency, 'place' => 'KW', 'tax' => 'included', 'shipping' => 'extra'])->assertSuccessful();
        }

        foreach ([[$this->ours, '-20.0', '2'], [$this->twoBooks, '50.0', '50']] as [$company, $percent, $paid]) {
            $row = $this->say($company, 'GET', 'rival-comparisons')->assertOk()->assertJsonCount(1, 'data.rows')->json('data.rows.0');
            $this->assertSame([1, $percent], [count($row['cells']), $row['cells'][0]['pair']['percent']]);
            // The second company has two sets of books, and only one of them knows the cream.
            $was = array_values(array_filter(array_map(static fn (array $one): ?string => $one['figure']['value'], $row['realized'])));
            $this->assertCount(1, $was);
            $this->assertSame(0, bccomp($paid, (string) $was[0], 4), $was[0]);
        }
    }

    #[Test]
    public function what_one_decides_about_a_shop_both_know_changes_nothing_for_the_other(): void
    {
        $rows = [];

        foreach ([$this->ours, $this->twoBooks] as $company) {
            $first = $this->say($company, 'POST', 'rivals', ['name' => 'Quay Goods', 'address' => self::SHOP, 'markets' => ['KW']])->assertCreated()->json('data.id');
            $second = $this->say($company, 'POST', 'rivals', ['name' => 'Quay Trading', 'markets' => ['KW']])->assertCreated()->json('data.id');
            $this->assertNotSame($first, $second, 'A name that is like it is no proof.');
            $item = $this->say($company, 'POST', "rivals/{$second}/items", ['seen_on' => '2027-06-12', 'kind' => 'product', 'name' => 'Night cream'])->assertCreated()->json('data.id');
            $rows[$company->id] = [$first, $second, $item];
        }

        [[$first, $second, $item], [$firstThere, $secondThere, $itemThere]] = array_values($rows);

        // Neither can be joined to the row the other company has for the same shop.
        $this->say($this->ours, 'POST', "rivals/{$second}/decision", ['decision' => 'merge', 'into' => $firstThere, 'because' => 'The same shop'])->assertNotFound();
        $this->say($this->ours, 'POST', "rivals/{$second}/decision", ['decision' => 'merge', 'into' => $first, 'because' => 'The same shop'])->assertSuccessful();
        $this->assertSame([$first], $this->holders($this->ours, $item));
        $this->assertSame([$secondThere], $this->holders($this->twoBooks, $itemThere));

        $this->say($this->ours, 'POST', 'facts', ['section' => 'exclusions', 'value' => ['kind' => 'domain', 'name' => 'quay.example.test']])->assertSuccessful();
        $this->approves($this->ours);
        $state = fn (LegalEntity $company, int $id): string => $this->unattended($company, fn (): string => StrategyParty::query()->whateverItNeeds()->findOrFail($id)->state);
        $this->assertSame(['excluded', 'confirmed', 'confirmed'], [$state($this->ours, $first), $state($this->twoBooks, $firstThere), $state($this->twoBooks, $secondThere)]);
    }

    /** Night cream, brand and stock number and number in Odoo alike. @return int its row here */
    private function sells(string $books, LegalEntity $company, ProductBrand $brand, string $for, string $pieces): int
    {
        $mirror = $this->mirror($books);
        $number = $mirror->product('Night cream', odooId: 4711);
        $of = DB::table('products')->where('odoo_connection_id', $mirror->company->odoo_connection_id)->where('odoo_id', $number);
        $of->update(['default_code' => 'NC-1', 'barcode' => '4006381333931', 'product_brand_id' => $brand->id]);
        $mirror->order('S/1', '2027-05-10', [['product' => $number, 'subtotal' => $for, 'ordered' => $pieces]]);
        DB::statement('UPDATE sales_order_items i SET product_id = p.id, product_brand_id = p.product_brand_id FROM products p WHERE p.odoo_connection_id = i.odoo_connection_id AND p.odoo_id = i.product_odoo_id');

        return (int) $of->value('id');
    }

    /** @return list<int> whose the article is now */
    private function holders(LegalEntity $company, int $item): array
    {
        return $this->unattended($company, fn (): array => StrategyRivalItem::query()->whateverItNeeds()->whereKey($item)->pluck('strategy_party_id')->map(intval(...))->all());
    }

    private function approves(LegalEntity $company): void
    {
        $this->travel(1)->minutes();
        $this->say($company, 'POST', 'profile/versions', ['seal' => $this->say($company, 'GET', 'profile/draft')->assertOk()->json('data.seal')])->assertCreated();
    }

    /** @param  array<string, mixed>  $with */
    private function say(LegalEntity $company, string $how, string $where, array $with = []): TestResponse
    {
        return $this->actingAs($this->insider)->json($how, "/api/v1/strategy/companies/{$company->id}/{$where}", $with);
    }
}
