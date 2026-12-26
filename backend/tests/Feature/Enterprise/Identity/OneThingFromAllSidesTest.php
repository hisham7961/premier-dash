<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Identity;

use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Identity\Things;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\FabricCharge;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\ThingsOfTheWorld;
use Tests\TestCase;

/** The views round one product, customer, order and payment: every side by itself, nothing added up, nobody named. */
final class OneThingFromAllSidesTest extends TestCase
{
    use EnterpriseWorld;
    use RefreshDatabase;
    use ThingsOfTheWorld;

    /** @var array<string, ConnectSource> */
    private array $of;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-10 10:00:00');
        $this->openTheEnterprise();
        $this->of = $this->sources($this->ours);
        ConnectAccount::query()->withoutLegalEntityScope()->update(['answered_at' => now()]);
    }

    #[Test]
    public function a_product_is_said_by_each_channel_and_by_odoo_beside_each_other_and_the_page_there_is_led_to(): void
    {
        $books = $this->mirror('ours');
        $connection = $this->books['ours']->odoo_connection_id;
        $id = $books->product('Rose cream');
        DB::table('products')->where('odoo_connection_id', $connection)->where('odoo_id', $id)->update(['default_code' => 'ABC']);
        $this->offers($this->of['store'], 'p1', ['sku' => 'ABC', 'price' => '5', 'name' => 'Rose cream 50 ml']);
        $this->offers($this->of['storeTwo'], 'q1', ['sku' => 'ABC', 'price' => '6.5', 'name' => 'Rose cream']);
        $line = [['key' => 'a', 'product_key' => 'p1', 'sku' => 'ABC', 'quantity' => 2, 'unit_price' => '5', 'total' => '10']];
        $this->sells($this->of['store'], '1001', [], $line);
        $this->sells($this->of['storeTwo'], '7001', ['currency' => 'USD'], [['key' => 'a', 'product_key' => 'q1', 'quantity' => 1, 'unit_price' => '20', 'total' => '20']]);
        $this->look($this->ours, 'product');
        $thing = $this->thingOf($this->ours, 'product', $this->of['store'], 'p:p1');

        $told = $this->opens('commerce.product_360', ['product' => $thing, 'range' => 'this_month']);
        $says = $this->block($told, 'says')['rows'];
        $row = DB::table('products')->where('odoo_connection_id', $connection)->where('odoo_id', $id)->value('id');

        $this->assertCount(3, $says);
        $this->assertSame("/products/{$row}", collect($says)->firstWhere('link', '!=', null)['link']);
        $this->assertCount(1, $this->block($told, 'differs')['sentences'], 'two prices in one currency');
        $sold = $this->block($told, 'sold')['rows'];
        $this->assertCount(2, $sold, 'one line for each source, and none for both');
        $this->assertSame([], array_filter($told['gaps'], static fn (array $one): bool => str_contains(json_encode($one), 'Odoo')));
        $this->assertCount(3, $this->block($told, 'linked')['rows']);

        // Who may not open products of Odoo sees that there is one and not what it says.
        $told = $this->opens('commerce.product_360', ['product' => $thing], $this->without(P::PRODUCTS_VIEW));
        $hidden = collect($this->block($told, 'says')['rows'])->first(static fn (array $one): bool => ! isset($one['cells']['there']));
        $this->assertNull($hidden['link']);
        $this->assertArrayNotHasKey('name', $hidden['cells']);
    }

    #[Test]
    public function a_customer_is_a_number_and_what_they_bought_and_never_a_name(): void
    {
        $person = $this->customerOf($this->ours, 'somebody@example.test');
        $partner = $this->mirror('ours')->partner('Noor Example', ['email' => 'somebody@example.test']);
        $this->sells($this->of['store'], '1001', ['customer' => $person, 'channel' => 'web']);
        $this->sells($this->of['storeTwo'], '1001', ['customer' => $person, 'currency' => 'USD', 'total' => '40']);
        $this->look($this->ours, 'customer');
        $this->look($this->ours, 'order');
        $thing = $this->thingOf($this->ours, 'customer', $this->of['store'], $person);

        $told = $this->opens('commerce.customer_360', ['customer' => $thing]);
        $this->assertCount(2, $this->block($told, 'bought')['rows']);
        $orders = $this->block($told, 'orders')['rows'];
        $this->assertCount(2, $orders);
        $this->assertStringContainsString('view=commerce.order_360&order=', $orders[0]['link']);
        $this->assertSame('/customers/'.$this->books['ours']->odoo_connection_id.':'.$partner, collect($this->block($told, 'says')['rows'])->firstWhere('link', '!=', null)['link']);
        $all = json_encode([$told, $this->opens('commerce.customer_360')], JSON_UNESCAPED_UNICODE);

        foreach (['Noor', 'somebody@', $person] as $never) {
            $this->assertStringNotContainsString($never, $all);
        }
    }

    #[Test]
    public function a_payment_that_names_a_number_two_stores_have_is_shown_with_neither(): void
    {
        $this->sells($this->of['store'], '1001', ['shipped_at' => '2026-03-03T09:00:00Z']);
        $this->sells($this->of['store'], '1002');
        $this->sells($this->of['storeTwo'], '1001');
        $pays = static fn (string $key, string $order): array => ['key' => $key, 'order_number' => $order, 'made_at' => '2026-03-02T09:05:00Z', 'state' => 'captured', 'currency' => 'KWD', 'amount' => '12.500', 'captured' => '12.500', 'expected_on' => '2026-03-20'];
        $this->takeIn($this->of['gateway'], 'charges', [$pays('ch1', '1001'), $pays('ch2', '1002')]);
        $this->look($this->ours, 'order');

        $told = $this->opens('commerce.order_360', ['order' => $this->thingOf($this->ours, 'order', $this->of['store'], '1002')]);
        $this->assertSame(['ch2'], array_column(array_column($this->block($told, 'paid')['rows'], 'cells'), 'payment'));

        $told = $this->opens('commerce.order_360', ['order' => $this->thingOf($this->ours, 'order', $this->of['store'], '1001')]);
        $this->assertSame([], $this->block($told, 'paid')['rows'] ?? []);
        $this->assertStringContainsString('same number', json_encode($told['gaps']));
        $this->assertCount(2, $this->block($told, 'happened')['entries']);

        $charge = FabricCharge::query()->withoutLegalEntityScope()->where('key', 'ch1')->sole();
        $told = $this->opens('treasury.payment_360', ['payment' => $charge->id]);
        $this->assertCount(2, $this->block($told, 'order')['rows']);
        $this->assertStringContainsString('not known which', json_encode($this->block($told, 'order')));
        $stands = json_encode($this->block($told, 'stands'));
        $this->assertStringContainsString('expected on', $stands);
        $this->assertStringNotContainsString('sent on', $stands);
    }

    #[Test]
    public function what_is_of_another_company_is_not_there_and_one_that_went_into_another_opens_that_one(): void
    {
        $theirs = $this->sources($this->theirs);
        $this->offers($theirs['store'], 'x1', ['sku' => 'X']);
        $this->look($this->theirs, 'product');
        $id = $this->thingOf($this->theirs, 'product', $theirs['store'], 'p:x1');
        $this->actingAs($this->owner)->getJson('/api/v1/enterprise/views/commerce.product_360?'.http_build_query(['companies' => $this->ours->id, 'product' => $id]))->assertNotFound();
        $this->getJson('/api/v1/enterprise/views/commerce.product_360?'.http_build_query(['companies' => $this->ours->id, 'product' => 'x']))->assertNotFound();

        $this->offers($this->of['store'], 'p1', ['name' => 'Rose cream']);
        $this->offers($this->of['storeTwo'], 'q1', ['name' => 'Rose cream']);
        $this->look($this->ours, 'product');
        $question = $this->questions($this->ours)->sole();
        $gone = $this->thingOf($this->ours, 'product', $question->origin, $question->key);
        $this->unattended($this->ours, fn () => app(Things::class)->link($question, $this->decides($question->fabric_entity_id)));

        $this->assertCount(2, $this->block($this->opens('commerce.product_360', ['product' => $gone]), 'says')['rows']);
    }

    /**
     * @param  array<string, mixed>  $question
     * @return array<string, mixed>
     */
    private function opens(string $key, array $question = [], ?User $by = null): array
    {
        return $this->actingAs($by ?? $this->owner)->getJson("/api/v1/enterprise/views/{$key}?".http_build_query(['companies' => $this->ours->id, ...$question]))->assertOk()->json('data');
    }

    /**
     * @param  array<string, mixed>  $told
     * @return ?array<string, mixed>
     */
    private function block(array $told, string $key): ?array
    {
        return array_find($told['blocks'], static fn (array $one): bool => $one['key'] === $key);
    }

    private function without(string $permission): User
    {
        $rights = Permission::query()->whereIn('key', [P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_COMMERCE, $permission])->pluck('id', 'key');
        $this->insider->permissionOverrides()->syncWithoutDetaching($rights->mapWithKeys(static fn (int $id, string $key): array => [$id => ['granted' => $key !== $permission]])->all());

        return $this->insider->fresh(['companies', 'permissionOverrides']);
    }
}
