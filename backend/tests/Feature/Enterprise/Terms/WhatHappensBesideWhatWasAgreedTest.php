<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Terms;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Commerce\SellingAudit;
use App\Domain\Enterprise\Contracts\WhatWasAgreed;
use App\Domain\Enterprise\Terms\Terms;
use App\Domain\Intelligence\Commerce\CommercialAudit;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Models\ConnectAccount;
use App\Models\EnterpriseTerm;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AgreementsOfTheWorld;
use Tests\Support\AsksLikeAGuardian;
use Tests\Support\MirroredBooks;
use Tests\TestCase;

final class WhatHappensBesideWhatWasAgreedTest extends TestCase
{
    use AgreementsOfTheWorld;
    use AsksLikeAGuardian;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-01 09:00', 'Asia/Kuwait'));
        $this->openTheAgreements([P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_TECHNOLOGY]);
    }

    /** 60,000 and 50,000 count, 2,000 of them went back; what is cancelled, asked for or in dollars does not: 108,000, and 5 % of it is 5,400. */
    #[Test]
    public function a_rebate_is_worked_out_from_the_orders_and_names_each_that_counts_and_each_that_does_not(): void
    {
        $this->bought('PO-1', '2026-02-10', 60_000);
        $this->bought('PO-2', '2026-04-10', 50_000, line: ['refused' => 2_000, 'received' => 48_000], as: ['state' => 'received', 'received_on' => '2026-04-20']);
        $this->bought('PO-3', '2026-04-12', 900, as: ['state' => 'cancelled']);
        $this->bought('PO-4', '2026-04-13', 800, as: ['currency' => 'USD']);
        $this->bought('PO-5', '2025-12-30', 700);
        $this->linked();
        $term = $this->agreed(self::REBATE, 'rebate', ['supplier' => $this->supplier(), 'claim_days' => 60, 'body' => self::rebate()]);

        $its = $this->on('GET', "terms/{$term->id}")->assertOk()->json('data.reckoning.periods.0');
        $this->assertSame(['2026-01-01', '2026-12-31', 108000.0, 5400.0, 0.0], [$its['from'], $its['to'], (float) $its['amount']['value'], (float) $its['worked_out']['value'], (float) $its['credited']['value']]);
        $this->assertSame(['PO-2', 'PO-2', 'PO-1'], array_column($its['rests'], 'number'));
        $this->assertEqualsCanonicalizing(['cancelled', 'another_currency'], array_map(static fn (array $one): string => $one['why']['value'], $its['out']));
        $this->assertCount(1, $its['because'], 'The year still runs, and nothing else is open.');

        $page = $this->page('agreements', ['start' => '2026-01-01', 'end' => '2026-06-01']);
        $row = self::cells($page['blocks']['agreements'], 'Invented mill', 'partner');
        $this->assertSame([5400.0, 0.0], [(float) $row['worked_out']['value'], (float) $row['credited']['value']]);
        $this->assertArrayNotHasKey('beside', $page['blocks'], 'Nobody asks for what a year that still runs may bring.');
    }

    #[Test]
    public function a_newer_version_takes_over_in_the_middle_of_a_year_and_each_counts_its_own_days(): void
    {
        $this->bought('PO-1', '2026-02-10', 120_000);
        $this->bought('PO-2', '2026-05-10', 120_000);
        $this->linked();
        $paper = $this->contract(self::REBATE);
        $old = $this->agreed('', 'rebate', ['supplier' => $this->supplier(), 'body' => self::rebate()], $paper);
        $newer = $this->contract(str_replace('5%', '8%', self::REBATE), as: ['supersedes_id' => $paper->id, 'issued_on' => '2026-05-01']);
        DB::table('legal_documents')->where('id', $paper->id)->update(['state' => 'superseded', 'superseded_by_id' => $newer->id, 'superseded_at' => now()]);

        // Before anybody read the newer one the older says nothing of its days, and nothing is carried over.
        $this->assertSame('2026-04-30', Terms::lastDay($old->fresh()));
        $this->assertSame(6000.0, $this->workedOut($old));
        $new = $this->agreed('', 'rebate', ['supplier' => $this->supplier(), 'from' => '2026-05-01', 'replaces' => $old->id, 'body' => self::rebate(['steps' => [['from' => '100000', 'percent' => '8', 'is_over' => true]]])], $newer);
        $this->assertSame(['replaced', '2026-04-30'], [$old->fresh()->state, $old->fresh()->holds_to->toDateString()]);
        $this->assertSame([6000.0, 9600.0], [$this->workedOut($old), $this->workedOut($new)]);

        // Two that say the same of the same days would count one order twice.
        $third = $this->contract(self::REBATE);
        $id = $this->drafts($third)[0]['id'];
        $this->saysOf($id, ['supplier' => $this->supplier(), 'owes' => 'they', 'from' => '2026-05-01', 'body' => self::rebate()])->assertOk();
        $this->asksFor($id)->assertStatus(422)->assertJsonPath('problems.0', 'says_the_same_days');
    }

    #[Test]
    public function a_year_that_ended_leaves_what_was_not_credited_and_a_day_to_ask_by(): void
    {
        $this->bought('PO-1', '2025-06-10', 200_000);
        $this->linked();
        $term = $this->agreed(self::REBATE, 'rebate', ['supplier' => $this->supplier(), 'from' => '2025-01-01', 'to' => '2026-12-31', 'notice_days' => 30, 'claim_days' => 200, 'body' => self::rebate()]);
        $found = fn (): array => $this->on('GET', "terms/{$term->id}")->assertOk()->json('data.beside');
        $this->assertSame([['not_credited', 10000.0, '2026-07-19']], array_map(static fn (array $one): array => [$one['kind']['value'], (float) $one['worth']['value'], $one['ask_until']], $found()));

        $calendar = array_values(array_filter($this->actingAs($this->insider)->getJson('/api/v1/legal/calendar?from=2026-07-01&to=2026-12-31&kinds[]=agreed_term')->assertOk()->json('data.entries'), static fn (array $one): bool => ($one['kind']['value'] ?? $one['kind']['code']) === 'agreed_term'));
        $this->assertSame([['claim_by', '2026-07-19'], ['notice_by', '2026-12-01'], ['ends', '2026-12-31']], array_map(static fn (array $one): array => [$one['moment']['value'] ?? $one['moment']['code'], $one['on']], $calendar));

        $credit = $this->on('POST', "terms/{$term->id}/credits", ['for' => '2025-12-31', 'on' => '2026-05-20', 'amount' => '4000', 'currency' => 'KWD', 'tax' => 'net', 'number' => 'CN-1'])->assertOk()->json('data.credits.0.id');
        $this->on('POST', "terms/{$term->id}/credits", ['for' => '2025-12-31', 'on' => '2026-05-20', 'amount' => '4000', 'currency' => 'KWD', 'tax' => 'net', 'number' => 'cn-1'])->assertStatus(422)->assertJsonPath('problems.0', 'credited_already');
        $this->assertSame(6000.0, (float) $found()[0]['worth']['value']);
        $this->on('POST', "terms/{$term->id}/credits/{$credit}/take-back")->assertOk()->assertJsonPath('data.credits', []);
        $this->assertSame(10000.0, (float) $found()[0]['worth']['value']);
    }

    /** 100 pieces at 1.250 where the list says 1.200: 5 too much, found among 5,000 prices without a question for each. */
    #[Test]
    public function a_list_of_five_thousand_prices_is_kept_as_it_was_and_an_order_above_it_is_found(): void
    {
        $lists = $this->giveSource(ConnectAccount::query()->withoutGlobalScopes()->findOrFail($this->of['table']->connect_account_id), $this->ours, 'table', 'list-1');
        $this->takeIn($lists, 'listings', array_map(static fn (int $at): array => ['key' => 'k'.$at, 'product_key' => 'k'.$at, 'sku' => 'SKU-'.$at, 'name' => 'Article '.$at, 'state' => 'live', 'price' => $at === 4_321 ? '1.200' : '9.000', 'currency' => 'KWD'], range(1, 5_000)));
        $this->bought('PO-1', '2026-05-10', 100, line: ['sku' => 'SKU-4321', 'unit_price' => '1.250']);
        $this->bought('PO-2', '2026-05-11', 100, line: ['sku' => 'SKU-4321', 'unit_price' => '1.200']);
        $this->bought('PO-3', '2026-05-12', 100, line: ['sku' => 'NOT-ON-IT', 'unit_price' => '7']);
        $this->linked();
        $term = $this->agreed('8. Prices are set out in the price list in Annex A, in KWD, excluding VAT.', 'price_list', ['supplier' => $this->supplier(), 'table' => $lists->id, 'body' => ['currency' => 'KWD', 'tax' => 'net']]);
        $this->assertSame(5_000, $term->prices()->count());

        $asked = 0;
        DB::listen(static function () use (&$asked): void {
            $asked++;
        });
        $its = $this->on('GET', "terms/{$term->id}")->assertOk()->json('data');
        $this->assertLessThan(150, $asked);
        $this->assertSame([['paid_above', '2026-05-10', 5.0]], array_map(static fn (array $one): array => [$one['kind']['value'], $one['on'], (float) $one['worth']['value']], $its['beside']));
        $this->assertSame(['1 lines name an article that is not on the list.'], array_column($its['gaps'], 'text'));

        // The guardian says that it happened, and neither the price nor whose contract it is.
        [$found] = $this->ask('bought_beside_the_agreement');
        $this->assertSame(['Bought above the agreed price', 'Orders with a price above the agreed one: 1.'], [$found->title['en'], $found->body['en']]);
        $this->assertStringNotContainsString('Invented', (string) json_encode($found));

        // Another list at the source is no other agreement.
        $this->takeIn($lists, 'listings', [['key' => 'k4321', 'product_key' => 'k4321', 'sku' => 'SKU-4321', 'name' => 'Article 4321', 'state' => 'live', 'price' => '1.300', 'currency' => 'KWD']]);
        $this->assertSame('1.200000', (string) app(WhatWasAgreed::class)->priceOf($this->ours->id, 'thing:'.$this->supplier(), '9:s:sku-4321', '1', '2026-05-10', null)?->price);
    }

    /** Ordered on the first, due after 15 days, here after 30: 15 days late is two whole weeks and a begun one, 2 % each. */
    #[Test]
    public function goods_that_came_late_stand_beside_the_clause_and_the_credit_it_names(): void
    {
        $this->bought('PO-1', '2026-04-01', 1_000, as: ['state' => 'received', 'received_on' => '2026-05-01'], line: ['received' => 1_000]);
        $this->bought('PO-2', '2026-04-01', 1_000, as: ['state' => 'received', 'received_on' => '2026-04-16'], line: ['received' => 1_000]);
        $this->bought('PO-3', '2026-04-01', 1_000, as: ['state' => 'received'], line: ['received' => 1_000]);
        $this->linked();
        $delivery = $this->agreed('5. Goods are delivered within 15 days of the order.', 'delivery', ['supplier' => $this->supplier(), 'body' => ['days' => 15, 'of_work' => false]]);
        $this->agreed('6. For late delivery 2% per week or part thereof is credited, up to a maximum of 10%.', 'credit', ['supplier' => $this->supplier(), 'claim_days' => 40, 'body' => ['for' => 'late_delivery', 'percent' => '2', 'per' => 'week', 'is_begun' => true, 'most_percent' => '10']]);

        $its = $this->on('GET', "terms/{$delivery->id}")->assertOk()->json('data');
        $this->assertSame([['came_late', '2026-05-01', 60.0, '2026-06-10']], array_map(static fn (array $one): array => [$one['kind']['value'], $one['on'], (float) $one['worth']['value'], $one['ask_until']], $its['beside']));
        $this->assertStringContainsString('Order PO-1 came 15 days after 16 April 2026', $its['beside'][0]['said']['text']);
        $this->assertSame(['Of 1 orders nobody says when they came.'], array_column($its['gaps'], 'text'));
        $page = $this->page('agreements', ['start' => '2026-04-01', 'end' => '2026-06-01']);
        $this->assertSame('2026-06-10', $page['blocks']['due']['rows'][0]['cells']['day']);
        $this->assertStringContainsString('somebody qualified', $page['blocks']['beside']['says']['text']);
    }

    #[Test]
    public function what_a_payment_company_takes_is_held_against_the_contract_and_not_against_last_month(): void
    {
        for ($at = 0; $at < 20; $at++) {
            foreach (['04' => '2', '05' => '2.5'] as $month => $fee) {
                $this->takeIn($this->of['gateway'], 'charges', [['key' => "c{$month}{$at}", 'state' => 'captured', 'amount' => '100', 'captured' => '100', 'fee' => $fee, 'currency' => 'KWD', 'made_at' => "2026-{$month}-10T09:05:00Z", 'order_key' => "o{$month}{$at}", 'order_number' => "o{$month}{$at}"]]);
            }
        }

        $audit = fn (): array => array_values(array_filter(array_merge(...array_column($this->seen('commerce.audit', ['start' => '2026-05-01', 'end' => '2026-05-31', 'state' => 'fee_rose'])['blocks'], 'rows', null) ?: [[]]), static fn (array $one): bool => str_contains((string) json_encode($one), 'takes') || str_contains((string) json_encode($one), 'It takes')));
        $this->assertStringContainsString('more of a hundred than in the days before', (string) json_encode($audit()));

        $paper = $this->contract('7. The provider takes a fee of 2.5% of each payment.');
        $term = $this->agreed('', 'fee', ['source' => $this->of['gateway']->id, 'owes' => 'we', 'body' => ['per' => 'payment', 'percent' => '2.5', 'currency' => 'KWD']], $paper);
        $this->assertSame([], $audit(), 'It rose to what was agreed.');
        $this->on('POST', "terms/{$term->id}/end", ['last_day' => '2026-03-31'])->assertOk();
        $lower = $this->agreed('7. The provider takes a fee of 2.2% of each payment.', 'fee', ['source' => $this->of['gateway']->id, 'owes' => 'we', 'from' => '2026-04-01', 'body' => ['per' => 'payment', 'percent' => '2.2', 'currency' => 'KWD']]);
        $this->assertStringContainsString('It takes more than was agreed in the contract', (string) json_encode($audit()));
        // 20 payments of 100 in May, 0.300 too much of each; in April less was taken than agreed, and that is not set against it.
        $beside = $this->on('GET', "terms/{$lower->id}?start=2026-05-01&end=2026-05-31")->assertOk()->json('data.beside');
        $this->assertSame([['took_more', 6.0]], array_map(static fn (array $one): array => [$one['kind']['value'], (float) $one['worth']['value']], $beside));
    }

    #[Test]
    public function what_a_contract_says_of_a_fee_is_not_in_what_a_guardian_hears(): void
    {
        for ($at = 0; $at < 20; $at++) {
            foreach (['04' => '2', '05' => '2.5'] as $month => $fee) {
                $this->takeIn($this->of['gateway'], 'charges', [['key' => "c{$month}{$at}", 'state' => 'captured', 'amount' => '100', 'captured' => '100', 'fee' => $fee, 'currency' => 'KWD', 'made_at' => "2026-{$month}-10T09:05:00Z", 'order_key' => "o{$month}{$at}", 'order_number' => "o{$month}{$at}"]]);
            }
        }

        $this->agreed('7. The provider takes a fee of 2.2% of each payment.', 'fee', ['source' => $this->of['gateway']->id, 'owes' => 'we', 'body' => ['per' => 'payment', 'percent' => '2.2', 'currency' => 'KWD']]);
        $heard = app(InsideOneCompany::class)->run($this->ours, static fn (): array => app(SellingAudit::class)->over(MetricContext::from(app(CompanyContext::class), DateRange::of('2026-05-01', '2026-05-31'), 'KWD'), null, [CommercialAudit::FEE_ROSE]));
        $found = $heard[CommercialAudit::FEE_ROSE]->findings;
        $this->assertCount(1, $found, 'It takes more than in the days before.');
        $this->assertSame('2', rtrim(rtrim((string) $found[0]->against->decimal(), '0'), '.'), 'And it is held against those days and not against the 2.2 of the paper.');
    }

    #[Test]
    public function a_service_is_held_against_its_contract_and_the_promise_is_hidden_from_who_may_not_open_it(): void
    {
        $watcher = $this->giveSource($this->accountOf($this->ours, 'invented_cloud', ['name' => 'Invented watcher']), $this->ours, 'system', 'watcher-1');
        $this->takeIn($watcher, 'service_checks', array_map(static fn (int $day): array => ['key' => 'd'.$day, 'on_day' => sprintf('2026-05-%02d', $day), 'service_key' => 'api', 'name' => 'Invented api', 'watched_seconds' => 86_400, 'up_seconds' => $day === 4 ? 79_200 : 86_400, 'down_seconds' => $day === 4 ? 7_200 : 0], range(1, 31)));
        $term = $this->agreed('10. The service has an uptime of 99.9% in each month. Below it 5% of the monthly fee is credited.', 'service_level', ['source' => $watcher->id, 'service' => 'api', 'body' => ['percent' => '99.9', 'levels' => [['below' => '99.9', 'percent' => '5']]]]);

        $beside = $this->on('GET', "terms/{$term->id}")->assertOk()->json('data.beside.0');
        // 99.9 % of 31 days leaves 44 minutes.
        $this->assertStringContainsString('Invented api was down for 120 minutes in the month from 1 May 2026. The clause allows 44, and names a credit of 5% for it.', $beside['said']['text']);
        $this->assertNull($beside['worth']);
        $this->assertSame(['promises'], array_values(array_intersect(array_column($this->seen('technology.services')['blocks'], 'key'), ['promises'])));
        $blind = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TECHNOLOGY, P::REPORTS_VIEW_COMBINED], [$this->books['ours']->id]);
        $this->assertSame([], array_values(array_intersect(array_column($this->seen('technology.services', by: $blind)['blocks'], 'key'), ['promises'])));
    }

    #[Test]
    public function our_orders_into_a_country_we_left_to_somebody_are_named_and_his_are_not_known(): void
    {
        $order = static fn (string $key, ?string $country): array => ['key' => $key, 'number' => $key, 'placed_at' => '2026-05-10T09:00:00Z', 'state' => 'completed', 'currency' => 'KWD', 'total' => '20', 'goods' => '20', 'country' => $country, 'children' => ['order_lines' => [['key' => 'l', 'sku' => 'A', 'quantity' => 1, 'total' => '20']]]];
        $this->takeIn($this->of['store'], 'orders', [$order('S-1', 'QA'), $order('S-2', 'QA'), $order('S-3', 'KW'), $order('S-4', null)]);
        $left = $this->agreed('3. The Distributor has the exclusive right to sell in Qatar.', 'exclusive', ['partner' => 'Invented distributor', 'owes' => 'we', 'body' => ['countries' => ['QA']]]);
        $ours = $this->agreed('3. The Buyer has the exclusive right to sell in Kuwait.', 'exclusive', ['partner' => 'Invented maker', 'owes' => 'they', 'body' => ['countries' => ['KW']]]);

        $its = $this->on('GET', "terms/{$left->id}")->assertOk()->json('data');
        $this->assertSame([['sold_where_another_does', 40.0]], array_map(static fn (array $one): array => [$one['kind']['value'], (float) $one['worth']['value']], $its['beside']));
        $this->assertStringContainsString('2 orders went to Qatar', $its['beside'][0]['said']['text']);
        $this->assertSame(['For 1 orders nobody says the country.'], array_column($its['gaps'], 'text'));
        $this->assertSame(['What the other side sells there is told by nobody here.'], array_column($this->on('GET', "terms/{$ours->id}")->json('data.gaps'), 'text'));
    }

    /** 90,000 and 30,000 were billed and 10,000 went back: 5 % of 110,000. The note that pays the rebate is no return and counts once, as credited. */
    #[Test]
    public function what_is_counted_by_the_bill_comes_out_of_the_books_and_so_does_the_note_that_credits_it(): void
    {
        $books = new MirroredBooks($this->books['ours'], 7000);
        $mill = $books->partner('Invented works');
        $of = static fn (string $untaxed): array => ['partner' => $mill, 'untaxed' => $untaxed, 'tax' => '50.000'];
        $books->bill('BILL-1', '2026-02-10', $of('90000.000'));
        $late = $books->bill('BILL-2', '2026-04-10', $of('30000.000'));
        $books->bill('BILL-3', '2026-04-11', $of('500.000') + ['state' => 'draft']);
        $books->document('in_refund', 'RBILL-1', '2026-05-01', $of('10000.000'));
        $books->document('in_refund', 'RBILL-2', '2026-05-20', $of('2000.000'));
        DB::table('invoices')->update(['invoice_date_due' => DB::raw('invoice_date + 30')]);
        DB::table('invoices')->where('id', $late->id)->update(['invoice_date_due' => '2026-04-20']);
        $this->linked();
        $offered = $this->on('GET', 'terms/partners?search=works')->assertOk()->json('data.suppliers');
        $this->assertSame([['value' => 'odoo:'.$this->books['ours']->odoo_connection_id.':'.$mill, 'title' => 'Invented works']], $offered, 'nobody but the books knows this supplier');
        $with = ['supplier' => $offered[0]['value']];
        $term = $this->agreed(self::REBATE, 'rebate', $with + ['body' => self::rebate(['counts' => 'invoiced'])]);

        $its = $this->on('GET', "terms/{$term->id}")->assertOk()->json('data');
        $this->assertSame([108000.0, 5400.0], [(float) $its['reckoning']['periods'][0]['amount']['value'], (float) $its['reckoning']['periods'][0]['worked_out']['value']]);
        $this->assertSame(['RBILL-2', 'RBILL-1'], array_column($its['credit_notes'], 'number'));
        $note = $its['credit_notes'][0];
        $its = $this->on('POST', "terms/{$term->id}/credits", ['for' => '2026-06-01', 'origin' => $note['origin'], 'key' => $note['key']])->assertOk()->json('data');
        $now = $its['reckoning']['periods'][0];
        $this->assertSame([110000.0, 5500.0, 2000.0], [(float) $now['amount']['value'], (float) $now['worked_out']['value'], (float) $now['credited']['value']]);
        $this->assertSame(['RBILL-1'], array_column($its['credit_notes'], 'number'));

        $payment = $this->agreed('5. Invoices are payable within thirty (30) days of the invoice date.', 'payment', $with + ['owes' => 'we', 'body' => ['days' => '30', 'from' => 'invoice']]);
        $beside = $this->on('GET', "terms/{$payment->id}")->assertOk()->json('data.beside');
        $this->assertSame([['due_earlier', '2026-04-10']], array_map(static fn (array $one): array => [$one['kind']['value'], $one['on']], $beside));
        $this->assertStringContainsString('BILL-2', $beside[0]['said']['text']);
    }

    /** 600 of the 1,000 pieces of a quarter that is over; the one that runs is told and asked of nobody. */
    #[Test]
    public function what_was_bought_below_the_least_is_told_for_the_quarter_that_is_over(): void
    {
        $this->bought('PO-1', '2026-02-10', 600);
        $this->bought('PO-2', '2026-05-10', 100);
        $this->linked();
        $term = $this->agreed('6. The Buyer purchases not less than 1,000 pieces in each quarter.', 'least_quantity', ['supplier' => $this->supplier(), 'owes' => 'we', 'body' => ['least' => '1000', 'measure' => 'pieces', 'by' => 'quarter', 'counts' => 'ordered']]);

        $its = $this->on('GET', "terms/{$term->id}")->assertOk()->json('data');
        $this->assertSame([['2026-04-01', '900'], ['2026-01-01', '400']], array_map(static fn (array $one): array => [$one['from'], $one['short_pieces']], $its['reckoning']['periods']));
        $this->assertSame([['below_least', '2026-03-31', null]], array_map(static fn (array $one): array => [$one['kind']['value'], $one['on'], $one['worth']], $its['beside']));
    }

    /** @param  array<string, mixed>  $question  @return array<string, mixed> */
    private function seen(string $view, array $question = [], mixed $by = null): array
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($by ?? $this->insider)->getJson("/api/v1/enterprise/views/{$view}?".http_build_query($question + ['companies' => $this->ours->id, 'range' => 'custom', 'start' => '2026-05-01', 'end' => '2026-05-31']))->assertOk()->json('data');
    }

    /** One order at one for a piece. @param  array<string, mixed>  $as  @param  array<string, mixed>  $line */
    private function bought(string $number, string $on, int $pieces, array $as = [], array $line = []): void
    {
        $this->ordered($this->of['table'], $number, $on, null, $as, [$line + ['key' => 'a', 'sku' => 'ABC', 'quantity' => $pieces, 'received' => 0, 'unit_price' => '1.000']]);
    }

    private function workedOut(EnterpriseTerm $term): float
    {
        return (float) $this->on('GET', "terms/{$term->id}")->assertOk()->json('data.reckoning.periods.0.worked_out.value');
    }

    /** @return array<string, mixed> */
    private static function rebate(array $as = []): array
    {
        return $as + ['steps' => [['from' => '100000', 'percent' => '5', 'is_over' => true]], 'on' => 'whole', 'measure' => 'amount', 'by' => 'year', 'counts' => 'ordered', 'currency' => 'KWD', 'tax' => 'net', 'less_returns' => true];
    }
}
