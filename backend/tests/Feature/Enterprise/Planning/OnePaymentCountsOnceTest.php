<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Planning;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Planning\Commitment;
use App\Domain\Enterprise\Planning\Commitments;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Intelligence\CashFlow\TaxLiability;
use App\Domain\Intelligence\CashFlow\TaxLiabilitySource;
use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use App\Domain\Money\Money;
use App\Domain\Strategy\Guard\Questions;
use App\Models\LegalCost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksLikeAGuardian;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MirroredBooks;
use Tests\Support\PlansOfTheWorld;
use Tests\TestCase;

/** What is bound stands in the books, at a source and on papers at the same time, and is counted once. Where nobody can say whether two are one, it says so. */
final class OnePaymentCountsOnceTest extends TestCase
{
    use AsksLikeAGuardian;
    use EnterpriseWorld;
    use PlansOfTheWorld;
    use RefreshDatabase;

    private const array YEAR = ['start' => '2026-01-01', 'end' => '2026-12-31'];

    private MirroredBooks $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePlans(more: [
            P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_OPERATIONS, P::ENTERPRISE_VIEW_TECHNOLOGY, P::FINANCE_VIEW, P::FINANCE_VIEW_EXPENSES, P::FINANCE_VIEW_PAYABLES, P::FINANCE_VIEW_BANK_BALANCES, P::PURCHASES_VIEW, P::PURCHASES_VIEW_SUPPLIER_PRICING, P::LEGAL_VIEW_FINANCIAL_EXPOSURE,
        ]);
        $this->ledger = new MirroredBooks($this->books['ours'], 70000);
    }

    #[Test]
    public function a_small_service_told_by_a_source_leaves_the_hosting_of_the_books_bound(): void
    {
        $this->paysForHosting('500.000');
        $this->planned(['measure' => 'operating_expenses', 'total' => '12000', 'period_type' => 'year']);
        $this->planned(['measure' => 'paid_from_bank', 'total' => '12000', 'period_type' => 'year']);
        $before = $this->committed();
        $this->rents([['key' => 'd-1', 'kind' => 'domain', 'price_month' => '1']]);

        // Six more months of 500. What the source tells of may be some of it, and is no reason to count less.
        $this->assertSame([['3000', 'estimated'], ['3000', 'estimated']], $before);
        $this->assertSame($before, $this->committed());
        $due = $this->sees('treasury.due')['blocks'];
        $this->assertSame(['rent' => '499', 'service' => '1'], $this->byKind($due['due']['rows']));
        $this->assertStringContainsString('Of these nobody says for certain', (string) json_encode($due['to_know']));
    }

    #[Test]
    public function what_is_rented_leads_to_the_page_that_tells_of_it(): void
    {
        $this->rents([['key' => 'srv-1', 'price_month' => '40'], ['key' => 'd-1', 'kind' => 'domain', 'price_month' => '2']]);
        $links = [];
        $told = $this->sees('treasury.committed') + ['due' => $this->sees('treasury.due')];
        array_walk_recursive($told, static function (mixed $one) use (&$links): void {
            is_string($one) && str_starts_with($one, '/enterprise/technology?') && $links[] = $one;
        });
        $views = array_values(array_unique(array_map(static function (string $one): string {
            parse_str((string) parse_url($one, PHP_URL_QUERY), $asked);

            return (string) $asked['view'];
        }, $links)));
        sort($views);
        $this->assertSame(['technology.clouds', 'technology.licences'], $views);

        foreach ($views as $view) {
            $this->assertArrayHasKey('blocks', $this->sees($view), $view);
        }
    }

    #[Test]
    public function the_hosting_a_source_tells_of_itself_is_not_added_to_the_same_rent_in_the_books(): void
    {
        $this->paysForHosting('30.000', $this->ledger->partner('Invented teller'));
        $this->rents([['key' => 'srv-1', 'price_month' => '30', 'renews_on' => '2026-07-05']]);

        $this->assertSame([['rent', '0', false], ['service', '30', false]], $this->bound());
        $this->planned(['measure' => 'operating_expenses', 'total' => '12000', 'period_type' => 'year']);
        $this->assertSame([['180', 'estimated']], $this->committed(), 'A figure that knows no services has the whole rent.');
    }

    #[Test]
    public function a_service_whose_bill_came_is_owed_as_the_bill(): void
    {
        $this->rents([['key' => 'srv-1', 'price_month' => '30', 'ends_on' => '2026-06-30'], ['key' => 'srv-2', 'price_month' => '20', 'ends_on' => '2026-06-30']]);
        $this->assertSame([['service', '20', false], ['service', '30', false]], $this->bound());

        // One bill for both of them.
        $this->ledger->bill('BILL/2026/0020', '2026-06-08', ['untaxed' => '50.000', 'partner' => $this->ledger->partner('Invented teller'), 'invoice_date_due' => '2026-06-20']);
        $this->assertSame([['bill', '50', false], ['service', '0', false], ['service', '0', false]], $this->bound());
        $this->assertSame(['bill' => '50'], $this->byKind($this->sees('treasury.due')['blocks']['due']['rows']));

        $this->planned(['measure' => 'service_cost', 'total' => '1200']);
        $this->assertSame([['50', 'ok']], $this->committed(['start' => '2026-06-01', 'end' => '2026-06-30']), 'The cost of services does not count bills, so there the services stand.');
    }

    #[Test]
    public function a_bill_of_somebody_called_differently_stands_for_a_service_only_with_the_same_amount_and_says_perhaps(): void
    {
        $this->rents([['key' => 'srv-1', 'price_month' => '30', 'ends_on' => '2026-06-30']]);
        $other = $this->ledger->partner('Invented Holding');
        $this->ledger->bill('BILL/2026/0021', '2026-06-08', ['untaxed' => '44.000', 'partner' => $other]);
        $this->assertSame([['bill', '44', false], ['service', '30', false]], $this->bound());

        $this->ledger->bill('BILL/2026/0022', '2026-06-09', ['untaxed' => '30.000', 'partner' => $other]);
        $this->assertSame([['bill', '30', false], ['bill', '44', false], ['service', '0', true]], $this->bound());
    }

    #[Test]
    public function an_order_whose_bill_names_another_supplier_or_currency_counts_as_the_bill(): void
    {
        $this->ledger->rate('USD', '2026-06-01', '4');
        $this->orders('S-6', 'KWD', '3');
        $this->orders('S-7', 'USD', '40');
        $this->orders('S-8', 'EUR', '5');
        $this->assertSame([['order', '30', false], ['order', '50', false], ['order', '400', false]], $this->bound());

        $this->ledger->bill('BILL/2026/0011', '2026-06-08', ['untaxed' => '30.000', 'partner' => $this->ledger->partner('Invented Mill Co.'), 'ref' => 's-6']);
        $this->ledger->bill('BILL/2026/0013', '2026-06-08', ['untaxed' => '60.000', 'partner' => $mill = $this->ledger->partner('Invented mill'), 'invoice_origin' => 'P00001, S-7']);
        $this->ledger->bill('BILL/2026/0014', '2026-06-08', ['untaxed' => '15.000', 'partner' => $mill, 'ref' => 'S-8']);

        // 60 KWD are 240 of the 400 USD. There is no rate for EUR, and the bill names the order.
        $this->assertSame([['bill', '15', false], ['bill', '30', false], ['bill', '60', false], ['order', '0', true], ['order', '0', true], ['order', '160', false]], $this->bound());
        $this->assertStringContainsString('Of these nobody says for certain', (string) json_encode($this->sees('treasury.committed')['blocks']['to_know']));

        // The two names were linked to two suppliers: then it is another order that happens to have the number.
        [$one, $other] = [$this->supplier('k:s-1', (int) $this->of['store']->id, 'source:'.$this->of['store']->id), $this->supplier((string) DB::table('partners')->where('name', 'Invented Mill Co.')->value('odoo_id'), null, 'odoo:'.$this->books['ours']->odoo_connection_id)];
        $this->assertNotSame($one, $other);
        $this->assertContains(['order', '30', false], $this->bound());
    }

    #[Test]
    public function a_bill_that_is_entered_and_not_posted_yet_is_still_bound(): void
    {
        $mill = $this->ledger->partner('Invented mill');
        $order = $this->ledger->purchase('P00077', '2026-06-01', [['ordered' => '10', 'subtotal' => '100.000']], ['partner' => $mill, 'date_planned' => '2026-06-20']);
        // Odoo counts a bill of an order as soon as it is entered.
        DB::table('purchase_order_items')->where('purchase_order_id', $order->id)->update(['qty_invoiced' => '10']);
        $bill = $this->ledger->bill('BILL/2026/0012', '2026-06-05', ['untaxed' => '100.000', 'partner' => $mill, 'invoice_origin' => 'P00077', 'invoice_date_due' => '2026-06-25', 'state' => 'draft']);
        $this->ledger->bill('BILL/2026/0015', '2026-06-05', ['untaxed' => '7.000', 'partner' => $mill, 'invoice_origin' => 'nothing known', 'state' => 'draft']);

        $this->assertSame([['bill', '100', false]], $this->bound());
        $row = $this->sees('treasury.due')['blocks']['due']['rows'][0];
        $this->assertSame(['2026-06-25', true], [$row['cells']['day'], str_contains((string) json_encode($row['cells']['what']), 'P00077, entered and not posted yet')]);
        $this->assertSame('/invoices/'.$bill->id, $row['link']);
    }

    #[Test]
    public function an_agreed_legal_cost_and_a_bill_of_the_same_amount_in_its_month_are_perhaps_one(): void
    {
        LegalCost::query()->create(['legal_entity_id' => $this->ours->id, 'category' => LegalCostVocabulary::ADVISOR_FEE, 'state' => LegalCostVocabulary::COMMITTED, 'amount' => '120', 'currency' => 'KWD', 'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'due_on' => '2026-06-25', 'recorded_at' => now()]);
        $this->assertSame([['legal', '120', false]], $this->bound());
        $this->ledger->bill('BILL/2026/0030', '2026-06-09', ['untaxed' => '120.000', 'partner' => $this->ledger->partner('Invented advisers')]);
        $this->assertSame([['bill', '120', false], ['legal', '0', true]], $this->bound());
    }

    /** 3,000 were paid and 3,000 more are bound: together all of 6,000. That half of it is spent is known to the older guardian, and no word of this one. */
    #[Test]
    public function a_guardian_hears_that_what_is_bound_uses_up_a_budget(): void
    {
        $this->paysForHosting('500.000');
        $this->assertSame([], $this->ask('budget_passed_a_limit'));
        $this->planned(['measure' => 'operating_expenses', 'total' => '6000', 'period_type' => 'year']);

        [$found] = $this->ask('budget_passed_a_limit');
        $this->assertStringStartsWith('What is bound uses up the budget of ', $found->title['en']);
        $this->assertStringContainsString('Bound already: 3000.000 KWD', $found->body['en']);
        $this->assertContains(P::TARGETS_VIEW, app(Questions::class)->detector('budget_passed_a_limit')->alsoNeeds($found));
        $this->assertStringNotContainsString('enterprise_guard.', (string) json_encode($found));
    }

    private function paysForHosting(string $amount, ?int $to = null): void
    {
        $rent = $this->ledger->account('expense', 'Hosting', '650000');
        $bank = $this->ledger->account('asset_cash', 'Bank');

        foreach (['01', '02', '03', '04', '05', '06'] as $month) {
            $this->ledger->entry("BNK/{$month}", "2026-{$month}-05", [[$rent, $amount, '0', $to === null ? [] : ['partner_odoo_id' => $to]], [$bank, '0', $amount]]);
        }

        DB::table('expense_account_categories')->insert(['company_id' => $this->books['ours']->id, 'source' => 'manual', 'accounting_account_id' => $rent->id, 'category' => 'hosting_and_software', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @param  list<array<string, string>>  $these */
    private function rents(array $these): void
    {
        $this->assertSame([], $this->takeIn($this->giveSource($this->accountOf($this->ours, 'invented_cloud', ['name' => 'Invented teller']), $this->ours, 'system', 'cloud-1'), 'resources',
            array_map(static fn (array $one): array => $one + ['at' => '2026-06-01', 'kind' => 'server', 'name' => 'Invented '.$one['key'], 'state' => 'on', 'currency' => 'KWD', 'renews_on' => '2026-06-20'], $these))->refused);
    }

    /** An order of ten pieces that only a source tells of. */
    private function orders(string $number, string $currency, string $price): void
    {
        $this->assertSame([], $this->takeIn($this->of['store'], 'supplies', [['key' => $number, 'number' => $number, 'supplier_key' => 's-1', 'supplier_name' => 'Invented mill', 'state' => 'ordered', 'ordered_on' => '2026-06-02', 'promised_on' => '2026-06-22', 'currency' => $currency,
            'children' => ['supply_lines' => [['key' => 'a', 'sku' => 'ABC', 'quantity' => 10, 'received' => 0, 'unit_price' => $price]]]]])->refused);
    }

    private function supplier(string $key, ?int $source, string $origin): int
    {
        $thing = (int) DB::table('fabric_entities')->insertGetId(['legal_entity_id' => $this->ours->id, 'kind' => 'supplier', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('fabric_entity_links')->insert(['legal_entity_id' => $this->ours->id, 'kind' => 'supplier', 'fabric_entity_id' => $thing, 'origin' => $origin, 'connect_source_id' => $source, 'key' => $key, 'state' => 'linked', 'way' => 'person', 'rule' => 'by_hand', 'sureness' => 'certain', 'mark' => str_repeat('0', 32), 'why' => 'Invented', 'decided_by' => $this->owner->id, 'decided_at' => now()]);

        return $thing;
    }

    #[Test]
    public function a_tax_the_books_hold_as_an_entry_leaves_the_plan_standing(): void
    {
        // A cost that repeats is told which entries of the books are a tax, so that it does not count one a second time.
        // It is told by the number of the entry; handed the liability itself, the database refuses the question and the
        // page fails. One tax with an entry behind it is enough to find that.
        $this->planned(['measure' => 'operating_expenses', 'total' => '12000', 'period_type' => 'year']);
        $this->app->instance(TaxLiabilitySource::class, new class((int) $this->books['ours']->id) implements TaxLiabilitySource
        {
            public function __construct(private int $company) {}

            /** @return list<TaxLiability> */
            public function fallingDue(MetricContext $context, Horizon $horizon): array
            {
                return [new TaxLiability(
                    key: 'tax:1', ref: $this->company.':kw:vat:2026-05-01:2026-05-31', label: 'A tax', labelAr: 'ضريبة',
                    place: 'Invented place', placeAr: 'مكان مُختلق', from: '2026-05-01', to: '2026-05-31', companyId: $this->company,
                    amount: Metric::ok(Money::of('100.000', 'KWD')), on: '2026-06-15', stratum: Stratum::CONFIRMED,
                    standing: TaxLiability::OWED, kind: ['key' => 'recorded', 'label' => 'On record', 'label_ar' => 'مسجلة'],
                    isEntry: '1:7007',
                )];
            }
        });

        // `sees` holds that the page answers and that no block of it failed.
        self::assertCount(1, $this->committed());
    }

    /** @return list<array{string, string, bool}> by kind, what counts of each beside the others, and whether that is only perhaps so */
    private function bound(string $until = '2026-07-31'): array
    {
        Cache::flush();
        $all = array_map(static fn (Commitment $one): array => [$one->kind, self::plain($one->counted()->toDecimalString()), $one->isUnsure], app(Commitments::class)->of($this->ours, $until));
        sort($all);

        return $all;
    }

    /**
     * @param  array<string, string>  $with
     * @return list<array{string, string}>
     */
    private function committed(array $with = self::YEAR): array
    {
        return array_map(static fn (array $one): array => [self::bare($one['cells']['committed']), $one['cells']['committed']['state']], $this->sees('treasury.plan', with: $with)['blocks']['plans']['rows']);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, string>
     */
    private function byKind(array $rows): array
    {
        $all = [];

        foreach ($rows as $one) {
            $all[explode(':', $one['key'])[0]] = self::bare($one['cells']['amount']);
        }

        ksort($all);

        return $all;
    }
}
