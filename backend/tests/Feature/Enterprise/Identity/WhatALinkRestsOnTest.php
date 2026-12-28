<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Identity;

use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Identity\Joined;
use App\Domain\Fabric\Identity\Matcher;
use App\Domain\Fabric\Identity\Things;
use App\Domain\Fabric\Intake\Persons;
use App\Models\ConnectSource;
use App\Models\FabricEntityLink;
use App\Models\Permission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\ThingsOfTheWorld;
use Tests\TestCase;

/** A link says what it was found by, holds as long as that does, and comes out the same in whichever order the facts came in. */
final class WhatALinkRestsOnTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use RefreshDatabase;
    use ThingsOfTheWorld;

    /** @var array<string, ConnectSource> */
    private array $of;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-20 09:00:00');
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_COMMERCE, P::SALES_VIEW, P::SALES_VIEW_CUSTOMERS]);
        $this->of = $this->sources($this->ours);
    }

    #[Test]
    public function two_stores_with_one_order_number_have_two_sales_whether_the_second_is_seen_by_the_hour_or_by_night(): void
    {
        $this->everythingIsReadSince('2026-01-01');
        $order = $this->mirror('ours')->order('S1', '2026-05-10', []);
        DB::table('sales_orders')->where('id', $order->id)->update(['client_order_ref' => 'so-1001', 'amount_total' => '10', 'currency_code' => 'KWD']);
        $sold = ['total' => '10', 'placed_at' => '2026-05-10T10:00:00Z'];
        $this->sells($this->of['store'], 'k1', ['number' => '#SO-1001'] + $sold);
        $this->look($this->ours, 'order');
        $this->travel(5)->hours();
        $this->sells($this->of['storeTwo'], 'k9', ['number' => 'SO-1001 '] + $sold);

        foreach (['by the hour' => fn () => $this->lookByTheHour('order'), 'by night' => fn () => $this->look($this->ours, 'order')] as $when => $look) {
            $look();
            $this->assertNotSame($this->thingOf($this->ours, 'order', $this->of['store'], 'k1'), $this->thingOf($this->ours, 'order', $this->of['storeTwo'], 'k9'), $when);
            $this->assertSame(['stands_more_than_once'], array_column($this->questions($this->ours)->sole()->against, 'code'), $when);
            $this->assertSame(['20.000', '2'], [$this->said('store_sales', $this->ours), $this->said('store_order_count', $this->ours)], $when);
        }
    }

    #[Test]
    public function an_order_two_stores_name_is_nobodys_by_a_rule_though_one_of_them_named_it_long_ago(): void
    {
        $this->sells($this->of['store'], 'm-1');
        $this->sells($this->of['storeTwo'], 'a', ['number' => '7', 'refs' => ['marketplace' => 'M-1']]);
        $this->look($this->ours, 'order');
        $this->assertCount(1, array_unique($this->hanging($this->ours, 'order')));
        $this->travel(5)->hours();
        $this->sells($this->of['carrier'], 'b', ['number' => '8', 'refs' => ['marketplace' => 'M-1']]);
        $this->lookByTheHour('order');

        $this->assertCount(2, array_unique($this->hanging($this->ours, 'order')));
        $this->assertContains('stands_more_than_once', array_column($this->questions($this->ours)->sole()->against, 'code'));
    }

    #[Test]
    public function a_campaign_number_two_ad_accounts_have_makes_no_two_campaigns_one(): void
    {
        $campaign = fn (string $source) => $this->takeIn($this->of[$source], 'campaigns', [['key' => '778', 'level' => 'campaign', 'name' => 'Spring in '.$source, 'state' => 'on']]);
        $campaign('ads');
        $this->sells($this->of['store'], '1', ['came_campaign' => '778']);
        $this->look($this->ours, 'campaign');
        $campaign('adsTwo');
        $this->look($this->ours, 'campaign');

        $this->assertSame($this->thingOf($this->ours, 'campaign', $this->of['ads'], 'c:778'), $this->thingOf($this->ours, 'campaign', $this->of['store'], 'u:778'));
        $this->assertNotSame($this->thingOf($this->ours, 'campaign', $this->of['ads'], 'c:778'), $this->thingOf($this->ours, 'campaign', $this->of['adsTwo'], 'c:778'));
        $this->assertSame(['stands_more_than_once'], array_column($this->questions($this->ours)->sole()->against, 'code'));
    }

    #[Test]
    public function what_a_store_has_of_each_variant_stands_with_that_variant_and_its_code_still_joins_the_other_store(): void
    {
        foreach (['V1' => 'CREAM-50', 'V2' => 'CREAM-200'] as $variant => $sku) {
            $this->offers($this->of['store'], $variant, ['product_key' => 'P1', 'variant_key' => $variant, 'sku' => $sku, 'name' => $sku]);
        }

        // One article in one size: whatever code is told with its number, it is that one.
        $this->offers($this->of['store'], 'P2', ['name' => 'Lemon soap']);
        $this->offers($this->of['storeTwo'], 'M1', ['sku' => 'CREAM-50', 'name' => 'Cream small']);
        $place = ['on_day' => '2026-05-02', 'place_key' => 'W1', 'place_name' => 'Main'];
        $this->takeIn($this->of['store'], 'stock', [
            ['key' => 's1', 'product_key' => 'P1', 'sku' => 'CREAM-50', 'on_hand' => 7] + $place, ['key' => 's2', 'product_key' => 'P1', 'sku' => 'CREAM-200', 'on_hand' => 300] + $place,
            ['key' => 's3', 'product_key' => 'P2', 'sku' => 'SOAP', 'on_hand' => 4] + $place, ['key' => 's4', 'product_key' => 'P1', 'on_hand' => 9] + $place,
        ]);
        $this->sells($this->of['store'], '1', [], [['key' => 'a', 'product_key' => 'P1', 'sku' => 'CREAM-200', 'quantity' => 1, 'total' => '12.500']]);
        $this->look($this->ours, 'product');
        $at = fn (string $key): ?int => $this->thingOf($this->ours, 'product', $this->of['store'], $key);
        $byThing = static fn (string $dataset): array => Joined::to(DB::table("fabric_{$dataset} as f"), 'product', $dataset, 'f')->orderBy('f.id')->pluck('of_thing.fabric_entity_id')->all();

        $this->assertSame([$at('v:V1'), $at('v:V2'), $at('p:P2'), $at('p:P1')], $byThing('stock'));
        $this->assertSame([$at('v:V2')], $byThing('order_lines'));
        $this->assertCount(4, array_unique($byThing('stock')), 'what says no variant is counted under neither');
        $this->assertSame($at('v:V1'), $this->thingOf($this->ours, 'product', $this->of['storeTwo'], 'p:M1'));
        $this->assertCount(0, $this->questions($this->ours)->where('rule', '!=', 'like_name'));
    }

    #[Test]
    public function a_link_by_a_code_ends_when_the_code_is_put_right_and_a_code_goes_with_the_article_that_carries_it_now(): void
    {
        $offers = fn (string $store, string $key, string $sku, string $name) => $this->offers($this->of[$store], $key, ['sku' => $sku, 'name' => $name, 'seen_at' => now()->toIso8601String()]);
        $offers('store', 'cream', 'ABC-50', 'Rose cream');
        $offers('storeTwo', 'soap', 'ABC-50', 'Lemon soap');
        $offers('table', 'tea', 'ABC-50', 'Green tea');
        $line = static fn (string $sku): array => [['key' => 'a', 'sku' => $sku, 'quantity' => 1, 'total' => '10']];
        $this->sells($this->of['store'], '1', [], $line('ABC-50'));
        $this->look($this->ours, 'product');
        $this->assertCount(1, array_unique($this->hanging($this->ours, 'product')));

        // Under its new code the cream is still what was sold under the old one, and the other two are not it any more.
        $this->travel(1)->days();
        $offers('store', 'cream', 'OLD-50', 'Rose cream');
        $offers('storeTwo', 'soap', 'SOAP-9', 'Lemon soap');
        $this->look($this->ours, 'product');
        $at = fn (string $store, string $key): ?int => $this->thingOf($this->ours, 'product', $this->of[$store], $key);
        $this->assertSame($at('store', 'p:cream'), $at('store', 's:abc-50'));
        $this->assertCount(3, array_unique([$at('store', 'p:cream'), $at('storeTwo', 'p:soap'), $at('table', 'p:tea')]));
        $this->assertSame(1, DB::table('fabric_entity_links')->where('key', 'p:soap')->where('state', 'undone')->where('why', 'evidence_gone')->count(), 'and what was is remembered');

        // Later another article of the store gets it.
        $this->travel(1)->days();
        $offers('store', 'candle', 'ABC-50', 'Wax candle');
        $this->sells($this->of['store'], '2', ['placed_at' => '2026-05-22T09:00:00Z'], $line('ABC-50'));
        $this->look($this->ours, 'product');
        $this->assertSame($at('store', 'p:candle'), $at('store', 's:abc-50'));
        $this->assertNotSame($at('store', 'p:candle'), $at('store', 'p:cream'));
        $this->assertSame('0', Joined::covered([(int) $this->ours->id], 'product', 'order_lines', 'total', new Span(CarbonImmutable::parse('2026-05-01'), CarbonImmutable::parse('2026-05-31')))[0]['without']);

        $again = $this->look($this->ours, 'product');
        $this->assertSame([0, 0], [$again->linked, $again->joined], 'and there it stays');
    }

    #[Test]
    public function what_a_person_linked_stays_when_a_code_changes(): void
    {
        $this->offers($this->of['store'], 'a', ['sku' => 'AAA-1', 'name' => 'Rose cream']);
        $this->offers($this->of['storeTwo'], 'b', ['sku' => 'BBB-2', 'name' => 'Oak table']);
        $this->look($this->ours, 'product');
        [$a, $b] = [$this->thing($this->thingOf($this->ours, 'product', $this->of['store'], 'p:a')), $this->thing($this->thingOf($this->ours, 'product', $this->of['storeTwo'], 'p:b'))];
        $this->inCompany($this->ours, $this->owner, fn () => $this->app->make(Things::class)->join($a, $b, $b->lock_version, $this->decides($a->id)));
        $this->offers($this->of['storeTwo'], 'b', ['sku' => 'CCC-3', 'name' => 'Oak table', 'seen_at' => now()->addHour()->toIso8601String()]);
        $this->look($this->ours, 'product');

        $this->assertCount(1, array_unique($this->hanging($this->ours, 'product')));
    }

    #[Test]
    public function two_customers_known_by_two_things_are_asked_about_in_whichever_order_they_came(): void
    {
        $this->mirror('ours')->partner('A Desk', ['email' => 'one@customer.example', 'phone' => '+96555512345', 'is_customer' => true]);
        $address = $this->customerOf($this->ours, 'one@customer.example');
        $telephone = $this->unattended($this->ours, fn (): string => $this->app->make(Persons::class)->digest((int) $this->ours->id, 'phone', '+96555512345'));
        $night = fn () => $this->look($this->ours, 'customer');
        $hour = fn () => $this->lookByTheHour('customer');

        foreach (['both at once' => [$address, $telephone, null, $night], 'the telephone by the hour' => [$address, $telephone, $night, $hour], 'the address by night' => [$telephone, $address, $night, $night], 'the address by the hour' => [$telephone, $address, $night, $hour]] as $how => [$first, $second, $between, $last]) {
            DB::beginTransaction();
            $this->sells($this->of['store'], '1', ['customer' => $first]);
            $between === null || $between();
            $this->travel(5)->hours();
            $this->sells($this->of['storeTwo'], '1', ['customer' => $second]);
            $last();

            $this->assertNotSame($this->thingOf($this->ours, 'customer', $this->of['store'], $first), $this->thingOf($this->ours, 'customer', $this->of['storeTwo'], $second), $how);
            $question = $this->questions($this->ours)->sole();
            $this->assertSame(['same_record', 'likely'], [$question->rule, $question->sureness], $how);
            DB::rollBack();
        }
    }

    #[Test]
    public function a_record_of_odoo_with_another_address_goes_to_whom_it_names_now_and_makes_no_two_people_one(): void
    {
        $this->mirror('ours')->partner('Desk', ['email' => 'one@customer.example', 'is_customer' => true]);
        [$one, $two] = [$this->customerOf($this->ours, 'one@customer.example'), $this->customerOf($this->ours, 'two@customer.example')];
        $this->sells($this->of['store'], '1', ['customer' => $one]);
        $this->look($this->ours, 'customer');
        $desk = DB::table('partners')->where('name', 'Desk')->first();
        DB::table('partners')->where('id', $desk->id)->update(['email' => 'two@customer.example']);
        $this->travel(5)->hours();
        $this->sells($this->of['storeTwo'], '1', ['customer' => $two]);
        $of = fn (): array => [$this->thingOf($this->ours, 'customer', $this->of['store'], $one), $this->thingOf($this->ours, 'customer', $this->of['storeTwo'], $two), $this->thingOf($this->ours, 'customer', 'odoo:'.$desk->odoo_connection_id, (string) $desk->odoo_id)];

        // By the hour not everything is seen, so what says something else now waits for the night.
        $this->lookByTheHour('customer');
        [$first, $second, $record] = $of();
        $this->assertNotSame($first, $second);
        $this->assertSame($first, $record);

        $this->look($this->ours, 'customer');
        $this->assertSame([$first, $second, $second], $of());
        $this->assertCount(0, $this->questions($this->ours));
    }

    #[Test]
    public function what_a_person_takes_back_no_rule_does_again_and_what_came_by_it_leaves_with_it(): void
    {
        $this->offers($this->of['store'], 'a1', ['sku' => 'AAA-1', 'name' => 'Rose cream']);
        $this->offers($this->of['storeTwo'], 'b1', ['sku' => 'BBB-2', 'name' => 'Lemon soap']);
        $this->offers($this->of['carrier'], 'c1', ['sku' => 'CCC-3', 'name' => 'Oak table']);
        $this->look($this->ours, 'product');
        $at = fn (string $store, string $key): ?int => $this->thingOf($this->ours, 'product', $this->of[$store], $key);
        [$cream, $soap, $table] = [$at('store', 'p:a1'), $at('storeTwo', 'p:b1'), $at('carrier', 'p:c1')];
        $change = $this->inCompany($this->ours, $this->owner, fn () => $this->app->make(Things::class)->join($this->thing($cream), $this->thing($soap), $this->thing($soap)->lock_version, $this->decides($cream)));

        // The night hangs the article of Odoo on it by the code of the soap, one more by the cream's, and a thing that stood already.
        $ofSoap = $this->mirror('ours')->product('Lemon soap');
        DB::table('products')->where('odoo_id', $ofSoap)->update(['default_code' => 'BBB-2']);
        $this->offers($this->of['table'], 'd1', ['barcode' => self::BAR_CODE, 'name' => 'Something']);
        $this->offers($this->of['store'], 'a1', ['sku' => 'AAA-1', 'barcode' => self::BAR_CODE, 'name' => 'Rose cream', 'seen_at' => now()->addHour()->toIso8601String()]);
        $this->offers($this->of['carrier'], 'c1', ['sku' => 'BBB-2', 'name' => 'Oak table', 'seen_at' => now()->addHour()->toIso8601String()]);
        $this->look($this->ours, 'product');
        $this->assertCount(1, array_unique($this->hanging($this->ours, 'product')));

        // Three say one code. Each keeps both of the others with it, so that what is taken back does not hang on which of them was compared first.
        $hangs = DB::table('fabric_entity_links')->where('fabric_entity_id', $cream)->where('state', 'linked')->whereNull('valid_to')->get()->keyBy(fn (object $row): string => $row->origin.'|'.$row->key);
        [$of, $sold, $soaps] = ['source:'.$this->of['carrier']->id.'|p:c1', 'odoo:'.$this->books['ours']->odoo_connection_id.'|'.$ofSoap, 'source:'.$this->of['storeTwo']->id.'|p:b1'];
        $this->assertEqualsCanonicalizing([$sold, $soaps], array_keys(json_decode($hangs[$of]->told, true)));
        $this->assertEqualsCanonicalizing([$of, $soaps], array_keys(json_decode($hangs[$sold]->told, true)));

        $this->inCompany($this->ours, $this->owner, fn () => $this->app->make(Things::class)->undo($change, $this->decides($cream, 'It was a mistake')));

        foreach (['at once', 'after the night'] as $when) {
            $odoo = $this->thingOf($this->ours, 'product', 'odoo:'.$this->books['ours']->odoo_connection_id, (string) $ofSoap);
            $this->assertSame([$cream, $soap, $soap, $soap, $cream], [$at('store', 'p:a1'), $at('storeTwo', 'p:b1'), $at('carrier', 'p:c1'), $odoo, $at('table', 'p:d1')], $when);
            $this->look($this->ours, 'product');
        }

        $this->assertSame($soap, $this->thing($table)->joined_into_id);
        // Nor when a code speaks for it later.
        $this->offers($this->of['store'], 'a1', ['sku' => 'BBB-2', 'name' => 'Rose cream', 'seen_at' => now()->addHours(2)->toIso8601String()]);
        $this->look($this->ours, 'product');
        $this->assertNotSame($at('store', 'p:a1'), $at('storeTwo', 'p:b1'));
    }

    #[Test]
    public function a_thing_goes_by_what_a_source_calls_it_and_never_by_its_name_in_odoo(): void
    {
        $id = $this->mirror('ours')->product('Only named in Odoo');
        DB::table('products')->where('odoo_id', $id)->update(['default_code' => 'ABC-50']);
        $this->sells($this->of['store'], '1', [], [['key' => 'a', 'sku' => 'ABC-50', 'quantity' => 1, 'total' => '10']]);
        $this->look($this->ours, 'product');
        $this->look($this->ours, 'product');
        $reader = $this->reader(P::ENTERPRISE_MATCH, P::ENTERPRISE_VIEW_COMMERCE);
        $list = $this->actingAs($reader)->getJson("/api/v1/enterprise/companies/{$this->ours->id}/things?kind=product")->assertOk();

        $this->assertCount(2, $this->hanging($this->ours, 'product'));
        $this->assertCount(1, $list->json('data'));
        $this->assertStringNotContainsString('Only named in Odoo', (string) $list->getContent());

        $this->offers($this->of['store'], 'p1', ['sku' => 'ABC-50', 'name' => 'Rose cream']);
        $this->look($this->ours, 'product');
        $this->assertSame('Rose cream', $this->thing($this->thingOf($this->ours, 'product', $this->of['store'], 'p:p1'))->name);
    }

    #[Test]
    public function a_no_is_said_of_two_things_whichever_of_their_keys_was_asked_about(): void
    {
        $this->offers($this->of['store'], 'a1', ['sku' => 'AAA-1', 'name' => 'Rose night cream']);
        $this->look($this->ours, 'product');
        $books = $this->mirror('ours')->product('Rose night creme');
        DB::table('products')->where('odoo_id', $books)->update(['default_code' => 'BBB-2']);
        $this->offers($this->of['storeTwo'], 'b1', ['sku' => 'BBB-2', 'name' => 'Rose night creme']);
        $this->look($this->ours, 'product');
        $question = $this->questions($this->ours)->sole();
        $no = $this->inCompany($this->ours, $this->owner, fn () => $this->app->make(Things::class)->reject($question, $this->decides($question->fabric_entity_id)));

        $this->assertSame(0, $this->look($this->ours, 'product')->proposed);
        $this->assertCount(2, $this->questions($this->ours, FabricEntityLink::REJECTED));

        // Taken back, it is one question again.
        $this->inCompany($this->ours, $this->owner, fn () => $this->app->make(Things::class)->undo($no, $this->decides($no->fabric_entity_id)));
        $this->look($this->ours, 'product');
        $this->assertCount(0, $this->questions($this->ours, FabricEntityLink::REJECTED));
        $this->assertSame([$question->origin, $question->key], array_values($this->questions($this->ours)->sole()->only(['origin', 'key'])));
    }

    private function lookByTheHour(string $kind): void
    {
        $since = CarbonImmutable::now()->subHours(2);
        $this->unattended($this->ours, fn () => $this->app->make(Matcher::class)->propose((int) $this->ours->id, $kind, $since));
    }

    private function reader(string ...$rights): User
    {
        $this->insider->permissionOverrides()->sync(Permission::query()->whereIn('key', [P::ENTERPRISE_VIEW, ...$rights])->pluck('id')->mapWithKeys(static fn (int $id): array => [$id => ['granted' => true]])->all());

        return $this->insider->fresh(['companies', 'permissionOverrides']);
    }
}
