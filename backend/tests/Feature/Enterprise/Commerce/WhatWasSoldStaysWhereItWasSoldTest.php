<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Commerce;

use App\Domain\Access\Permissions as P;
use App\Domain\Connect\Runs\StreamDesk;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Views\Answer;
use App\Models\ConnectSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PlaysAScene;
use Tests\TestCase;

/**
 * A store sold for 150 dinars in May. Whatever becomes of it later, May is what it was: with the company that had it,
 * whole, and never a nought that looks like a quiet month.
 */
final class WhatWasSoldStaysWhereItWasSoldTest extends TestCase
{
    use PlaysAScene;
    use RefreshDatabase;

    /** Of these the page is about today, and today nothing is connected. */
    private const string TODAY = 'integrations.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheScene('2026-05-20 09:00:00', [P::ENTERPRISE_CONNECT, P::ENTERPRISE_ASSIGN_SOURCES, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TECHNOLOGY, P::ENTERPRISE_VIEW_TRUST, P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW_BANK_BALANCES, P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_VIEW_OPERATIONS, P::SALES_VIEW]);

        foreach (['1' => '100', '2' => '50'] as $n => $total) {
            $this->at($this->ours, 'invented_shop', 'store-1', ['orders' => [[
                'key' => (string) $n, 'number' => (string) $n, 'placed_at' => "2026-05-1{$n}T09:00:00Z", 'state' => 'completed', 'payment_state' => 'paid', 'pay_way' => 'card', 'currency' => 'KWD', 'total' => $total, 'tax' => '0', 'is_tax_inside' => false,
                'order_lines' => [['key' => 'l1', 'product_key' => 'p1', 'sku' => 'SKU-1', 'name' => 'Invented article', 'quantity' => 1, 'unit_price' => $total, 'total' => $total]],
            ]]]);
        }
    }

    #[Test]
    public function the_past_of_an_account_that_is_left_is_read_as_before(): void
    {
        $this->at($this->ours, 'invented_bank', 'main', ['movements' => [['key' => 'm-1', 'state' => 'booked', 'booked_on' => '2026-05-12', 'amount' => '90', 'currency' => 'KWD', 'kind' => 'transfer']]]);
        $left = [$this->connects($this->insider, $this->ours, 'invented_shop')['store-1'], $this->connects($this->insider, $this->ours, 'invented_bank')['main']];
        $this->anHourGoesBy(2);
        $before = $this->pages();
        self::assertSame(['150.000 KWD', Answer::READY], $this->sold('2026-05-01', '2026-05-19'));
        self::assertSame(1, $this->moves());

        $this->travel(2)->minutes();

        foreach ($left as $one) {
            $lock = $this->says($this->insider, $this->ours, 'GET', "accounts/{$one->connect_account_id}")->json('data.lock_version');
            $this->says($this->insider, $this->ours, 'POST', "accounts/{$one->connect_account_id}/disconnect", ['lock_version' => $lock, 'why' => 'The shop was closed for good'])->assertOk();
        }

        $this->anHourGoesBy();
        $silent = array_filter($this->pages(), static fn (string $state, string $key): bool => $state === Answer::UNAVAILABLE && $before[$key] !== $state && ! str_starts_with($key, self::TODAY), ARRAY_FILTER_USE_BOTH);
        self::assertSame([], array_keys($silent));
        $this->travel(2)->minutes();
        self::assertSame(['150.000 KWD', Answer::READY], $this->sold('2026-05-01', '2026-05-19'));
        self::assertSame(1, $this->moves());

        // Days after its end are nobody's, and the page says until when it was read.
        $this->travelTo('2026-06-20 09:00:00');
        self::assertSame(['150.000 KWD', Answer::STALE, 'It ended here on 20 May 2026. What was read until then stays.'], $this->sold('2026-05-01', '2026-06-10', true));
        self::assertSame(Answer::UNAVAILABLE, $this->sold('2026-06-01', '2026-06-10')[1]);
    }

    #[Test]
    public function a_page_about_days_a_store_was_elsewhere_says_so_and_is_no_quiet_month(): void
    {
        $shop = $this->connects($this->insider, $this->ours, 'invented_shop')['store-1'];
        $this->anHourGoesBy(2);
        $this->travel(1)->days();
        $this->says($this->insider, $this->ours, 'PUT', "sources/{$shop->id}/company", ['company_id' => $this->ownBooks->id, 'zone' => 'Asia/Kuwait'])->assertSuccessful();
        $new = ConnectSource::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->ownBooks->id)->where('state', ConnectSource::GIVEN)->sole();
        app(StreamDesk::class)->choose($new, 'orders', true, 60, null, $this->insider);
        $this->anHourGoesBy(2);

        $own = (string) $this->ownBooks->id;
        $why = 'It came to this company on 21 May 2026. What it told of the days before counts where it was then.';
        self::assertSame([Answer::PARTIAL, $why], array_slice($this->sold('2026-05-01', '2026-05-19', true, $own), 1));
        self::assertSame([Answer::PARTIAL, $why], array_slice($this->sold('2026-05-01', '2026-05-24', true, $own), 1));
        // With the one that had it nothing is missing, and it is counted once.
        self::assertSame('150.000 KWD', $this->sold('2026-05-01', '2026-05-19')[0]);
        self::assertSame(['150.000 KWD', Answer::READY], $this->sold('2026-05-01', '2026-05-19', companies: "{$this->ours->id},{$own}"));

        // Of the days it has it, there is nothing to say beside it.
        $this->at($this->ours, 'invented_shop', 'store-1', ['orders' => [['key' => '3', 'number' => '3', 'placed_at' => '2026-05-21T10:30:00Z', 'state' => 'completed', 'payment_state' => 'paid', 'pay_way' => 'card', 'currency' => 'KWD', 'total' => '70', 'tax' => '0', 'is_tax_inside' => false]]]);
        $this->anHourGoesBy(2);
        self::assertSame(['70.000 KWD', Answer::READY], $this->sold('2026-05-21', '2026-05-21', companies: $own));
    }

    /** @return array{0: ?string, 1: string, 2?: ?string} what it came to, how the page stands, and why the first source says no more */
    private function sold(string $start, string $end, bool $withWhy = false, ?string $companies = null): array
    {
        $page = $this->sees($this->insider, 'commerce.selling', ['companies' => $companies ?? (string) $this->ours->id, 'start' => $start, 'end' => $end, 'currency' => 'KWD']);

        return [self::tilesOf($page, 'at_a_glance')['store_sales'] ?? null, $page['state'], ...$withWhy ? [$page['coverage'][0]['why']['text'] ?? null] : []];
    }

    private function moves(): int
    {
        return count(self::rowsOf($this->sees($this->insider, 'treasury.movements', ['companies' => (string) $this->ours->id, 'start' => '2026-05-01', 'end' => '2026-05-19', 'currency' => 'KWD']), 'movements'));
    }

    /** @return array<string, string> how each page of the center stands that answers for May */
    private function pages(): array
    {
        $all = [];

        foreach (app()->tagged(Areas::VIEWS) as $view) {
            // The door lets nobody ask for every page in one minute.
            count($all) % 15 === 14 && $this->travel(61)->seconds();
            $said = $this->callAs($this->insider, 'GET', "/api/v1/enterprise/views/{$view->definition()->key}?".http_build_query(['companies' => (string) $this->ours->id, 'start' => '2026-05-01', 'end' => '2026-05-19', 'currency' => 'KWD']));
            self::assertNotSame(429, $said->status());

            if ($said->status() === 200) {
                $all[$view->definition()->key] = $said->json('data.state');
            }
        }

        return $all;
    }
}
