<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\PartOfTrade;
use App\Domain\Legal\Derived\Traded;
use App\Domain\Legal\Derived\TradeInTheBooks;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Simulation\SupposedEvidence;
use App\Domain\Legal\Simulation\Supposition;
use App\Domain\Money\CurrencyConverter;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsTwoEntities;
use Tests\Support\MirroredBooks;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * What an entity sold and bought, kind by kind, as its page shows it and as a rule is told it: a figure
 * is certain only of what somebody said or Odoo says, and what nobody said leaves a rule open only where
 * it could change the answer. Every product, amount and party is invented.
 */
final class WhatIsTradedTest extends TestCase
{
    use HoldsTwoEntities;
    use RefreshDatabase;

    private const FROM = '2026-01-01';

    private const TO = '2026-12-22';

    private MirroredBooks $books;

    private int $goods;

    private int $repair;

    private int $home;

    private int $abroad;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithTwoEntities();

        $this->books = (new MirroredBooks($this->company, 990_000))->readEverything()->read('subscription_plans');
        $this->goods = $this->books->product('Example goods');
        $this->repair = $this->books->product('Example repair', 'service');
        $this->home = $this->books->partner('Example, at home', ['country_code' => 'KW']);
        $this->abroad = $this->books->partner('Example, abroad', ['country_code' => 'AE']);
    }

    #[Test]
    public function what_a_line_was_is_told_by_a_person_before_odoo_and_by_nobody_stays_open(): void
    {
        $lesson = $this->books->product('Example lesson', 'service');
        $this->classify($lesson, 'electronically_supplied');
        $this->line('out_invoice', $this->home, $this->goods, '1000');
        $this->line('out_refund', $this->home, $this->goods, '100');
        $this->line('out_invoice', $this->home, $this->repair, '200');
        $this->line('out_invoice', $this->abroad, $lesson, '300');
        $unsaid = $this->line('out_invoice', $this->home, null, '50');

        self::assertSame(['1450.000', null], $this->told('turnover'));
        self::assertSame(['900.000 to 950.000', Traded::KIND_NOT_SAID], $this->told('turnover:goods'));
        self::assertSame(['500.000 to 550.000', Traded::KIND_NOT_SAID], $this->told('turnover:services'));
        // Odoo knows a service and not how it is supplied, so the repair stays open beside the line nobody described.
        self::assertSame('300.000 to 550.000', $this->told('turnover:services_online')[0]);

        $goods = fn (string $limit): array => $this->answer(DerivedFigure::TURNOVER, '>', $limit, ['of' => PartOfTrade::GOODS]);
        self::assertSame(['yes', 'unknown', 'no'], [$goods('899')['answer'], $goods('920')['answer'], $goods('950')['answer']]);
        self::assertSame(Traded::KIND_NOT_SAID, $goods('920')['gap']);

        $this->describe($unsaid, ['supply_kind' => 'goods']);

        self::assertSame(['950.000', null], $this->told('turnover:goods'));
        self::assertSame(['500.000', null], $this->told('turnover:services'));
        self::assertSame(['300.000 to 500.000', Traded::ONLINE_NOT_SAID], $this->told('turnover:services_online'));
        self::assertSame('yes', $goods('920')['answer']);
    }

    #[Test]
    public function a_category_takes_in_what_is_filed_below_it_and_nothing_that_is_only_spelled_like_it(): void
    {
        DB::table('product_categories')->insert([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 7, 'name' => 'Food', 'complete_name' => 'All / Food',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('products')->where('odoo_connection_id', $this->company->odoo_connection_id)->where('odoo_id', $this->goods)->update(['category_odoo_id' => 7]);
        $this->line('out_invoice', $this->home, $this->goods, '900');
        $this->line('out_invoice', $this->home, $this->repair, '40');

        $of = fn (string $category, string $limit): string => $this->answer(DerivedFigure::TURNOVER, '>=', $limit, ['of' => PartOfTrade::CATEGORY, 'category' => $category])['answer'];

        self::assertSame(['yes', 'yes', 'unknown', 'no'], [$of('All', '900'), $of('all / food', '900'), $of('All / Food', '940'), $of('All / Food', '941')]);
        // The one line without a category may be of any of them. The nine hundred are not of this one.
        self::assertSame(['unknown', 'no'], [$of('All / Fo', '40'), $of('All / Fo', '41')]);

        $shown = $this->page()->json('data.categories');
        self::assertSame([['All / Food'], '900.000', null, '40.000'], [
            array_column($shown['rows'], 'category'), $shown['rows'][0]['amount']['value'], $shown['others'], $shown['none']['amount']['value'],
        ]);
    }

    #[Test]
    public function goods_are_imports_where_somebody_said_they_came_in_and_not_by_the_suppliers_address(): void
    {
        $undescribed = $this->line('in_invoice', $this->abroad, $this->goods, '700');
        $this->describe($this->line('in_invoice', $this->abroad, $this->goods, '400'), ['supply_kind' => 'goods', 'dispatch_country' => 'AE', 'destination_country' => 'KW']);
        $this->line('in_invoice', $this->home, $this->goods, '90');
        $this->line('in_invoice', $this->abroad, $this->repair, '60');

        self::assertSame(['1160.000', null], $this->told(DealingFigure::PURCHASES_FROM_ABROAD));
        self::assertSame(['400.000 to 1100.000', Traded::ORIGIN_NOT_SAID], $this->told(DealingFigure::GOODS_BROUGHT_IN));

        $imports = fn (string $limit): string => $this->answer(DealingFigure::GOODS_BROUGHT_IN, '>', $limit)['answer'];
        self::assertSame(['yes', 'unknown', 'no'], [$imports('399'), $imports('500'), $imports('1100')]);

        // Bought abroad and delivered to a customer there, they never came in.
        $this->describe($undescribed, ['supply_kind' => 'goods', 'dispatch_country' => 'AE', 'destination_country' => 'SA']);
        self::assertSame(['400.000', null], $this->told(DealingFigure::GOODS_BROUGHT_IN));
    }

    #[Test]
    public function a_purchase_the_buyer_owes_the_tax_on_is_counted_once_and_one_without_a_tax_is_not_a_no(): void
    {
        $tax = $this->books->tax('Example tax the buyer owes', null, 'purchase');
        $bill = $this->books->document('in_invoice', 'BILL/1', '2026-11-10', [
            'partner' => $this->abroad, 'untaxed' => '800', 'tax' => '40', 'tax_odoo_id' => $tax, 'tax_odoo_ids' => [$tax], 'product' => $this->repair,
        ]);
        // The other half, and only part of the first may be recovered.
        $half = (array) DB::table('invoice_taxes')->where('invoice_id', $bill->id)->first();
        DB::table('invoice_taxes')->insert([...array_diff_key($half, ['id' => 0]), 'odoo_id' => $this->books->odooId(), 'tax_amount_company' => '-40', 'tax_amount' => '-40']);
        DB::table('invoice_taxes')->where('id', $half['id'])->update(['base_amount_company' => '500', 'tax_amount_company' => '25', 'tax_amount' => '25']);

        $this->line('in_invoice', $this->home, $this->goods, '90');
        self::assertSame(['800.000', null], $this->told(DealingFigure::UNDER_REVERSE_CHARGE));

        $bare = $this->line('in_invoice', $this->abroad, $this->repair, '300');
        self::assertSame(['800.000 to 1100.000', Traded::ABROAD_WITHOUT_A_TAX], $this->told(DealingFigure::UNDER_REVERSE_CHARGE));
        self::assertSame(['yes', 'unknown'], [
            $this->answer(DealingFigure::UNDER_REVERSE_CHARGE, '>=', '800')['answer'], $this->answer(DealingFigure::UNDER_REVERSE_CHARGE, '>', '800')['answer'],
        ]);

        // Once the books say which tax it carries, there is nothing left to ask about it.
        DB::table('invoice_items')->where('invoice_id', $bare)->update(['tax_odoo_ids' => json_encode([$tax])]);
        self::assertSame(['800.000', null], $this->told(DealingFigure::UNDER_REVERSE_CHARGE));
    }

    #[Test]
    public function orders_and_expenses_are_the_figures_the_rest_of_the_platform_publishes(): void
    {
        $this->books->rate('KWD', '2026-11-01', '1');
        $this->books->rate('AED', '2026-11-01', '12');
        $order = $this->books->purchase('P/1', '2026-11-05', [['subtotal' => '96']], ['currency_code' => 'AED']);
        DB::table('purchase_order_items')->where('purchase_order_id', $order->id)->update(['currency_code' => 'AED']);
        $this->books->purchase('P/2', '2026-11-05', [['subtotal' => '5000']], ['state' => 'draft']);
        $this->line('in_invoice', $this->home, $this->repair, '700');
        $this->books->entry('MISC/1', '2026-11-20', [
            [$this->books->account('expense', 'Example wages'), '55', '0'], [$this->books->account('asset_cash', 'Example bank'), '0', '55'],
        ]);

        $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW_EXPENSES, Permissions::PURCHASES_VIEW], [(int) $this->company->id]);
        $lines = $this->lines($this->page($reader));
        app(CompanyContext::class)->resolve($reader, [(int) $this->company->id]);
        $days = DateRange::of(CarbonImmutable::parse(self::FROM), CarbonImmutable::parse(self::TO));
        $trade = new Traded(app(TradeInTheBooks::class));

        foreach (['purchase_cost' => [DealingFigure::PURCHASES_ORDERED, '8.000'], 'operating_expenses' => [DealingFigure::OPERATING_EXPENSES, '755.000']] as $metric => [$figure, $comesTo]) {
            $engine = app(QueryEngine::class)->run(
                AnalyticsQuery::fromArray(['metrics' => [$metric], 'dimensions' => ['company']], $reader, $days),
                MetricContext::from(app(CompanyContext::class), $days, 'KWD'),
            )->totals[$metric]->money()->toResponseString();

            self::assertSame($comesTo, $engine);
            self::assertSame([$metric, 'KWD', $engine], [$lines[$figure]['metric'], $lines[$figure]['amount']['currency'], $lines[$figure]['amount']['value']]);

            // At rates given to it, which here are the same ones, the same rows come to the same.
            $given = $trade->figure($figure, $this->entity, [(int) $this->company->id], CarbonImmutable::parse(self::FROM), CarbonImmutable::parse(self::TO), 'KWD', at: CurrencyConverter::make());
            self::assertSame($engine, $given->amount->money()?->toResponseString());
        }
    }

    #[Test]
    public function a_company_with_subscriptions_has_a_figure_and_one_without_is_unknown_and_not_none(): void
    {
        $live = DealingFigure::LIVE_SUBSCRIPTIONS;
        $none = $this->answer($live, '<', '1');

        self::assertSame(['unknown', Traded::NONE_ARE_KEPT], [$none['answer'], $none['gap']]);

        $this->books->watched('2026-12-20', self::TO);
        $this->books->subscription('S/1', ['2026-03-01' => ['3_progress', '20']]);
        $this->books->subscription('S/2', ['2026-03-01' => ['6_churn', '20']]);

        // One is live and one has ended. More may be kept somewhere else, so no number is too many.
        self::assertSame(['yes', 'unknown', 'unknown'], [
            $this->answer($live, '>=', '1')['answer'], $this->answer($live, '>=', '2')['answer'], $this->answer($live, '<', '2')['answer'],
        ]);

        $line = $this->lines($this->page($this->userWith([Permissions::LEGAL_VIEW, Permissions::SALES_VIEW, Permissions::SALES_VIEW_SUBSCRIPTIONS], [(int) $this->company->id])))[$live];
        self::assertSame([1, true, Traded::ONLY_THOSE_IN_ODOO, 'subscriptions'], [$line['amount']['value'], $line['at_least'], $line['because']['code'], $line['source']['code']]);

        // The other company of the same Odoo account is told nothing about this one's.
        self::assertSame('unknown', $this->answer($live, '>=', '1', of: $this->sister)['answer']);
    }

    #[Test]
    public function each_line_costs_what_the_same_figure_costs_elsewhere(): void
    {
        $this->line('out_invoice', $this->home, $this->goods, '1311');
        $this->line('in_invoice', $this->home, $this->repair, '1277');
        $this->books->purchase('P/1', '2026-11-05', [['subtotal' => '1433']]);

        $page = $this->page();
        $lines = $this->lines($page);
        self::assertSame(['1311.000', '1277.000'], [$lines['turnover']['amount']['value'], $lines['purchases']['amount']['value']]);

        foreach ([DealingFigure::PURCHASES_ORDERED, DealingFigure::OPERATING_EXPENSES, DealingFigure::LIVE_SUBSCRIPTIONS] as $closed) {
            self::assertSame([false, null, null], [$lines[$closed]['is_open'], $lines[$closed]['amount'], $lines[$closed]['because']], $closed);
        }

        self::assertFigureNowhere('1433', $page->getContent());

        $nothing = $this->page($this->reader);
        self::assertSame([false], array_values(array_unique(array_column($this->lines($nothing), 'is_open'))));
        self::assertFalse($nothing->json('data.categories.is_open'));

        foreach (['1311', '1277', '1433'] as $figure) {
            self::assertFigureNowhere($figure, $nothing->getContent());
        }
    }

    #[Test]
    public function what_two_companies_come_to_is_told_only_to_whoever_holds_both(): void
    {
        $third = Company::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 3, 'name' => 'Third Company',
            'currency_code' => 'KWD', 'country_code' => 'KW', 'is_active' => true, 'sequence' => 3,
        ]);
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $third->id, 'odoo_connection_id' => $third->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->userWith([], [], true)->id, 'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $this->entity->id);
        $this->line('out_invoice', $this->home, $this->goods, '1311');
        $this->line('out_invoice', $this->home, $this->goods, '1700', new MirroredBooks($third, 995_000));

        $whole = $this->page();
        self::assertSame(Unavailable::NOT_PERMITTED, $this->lines($whole)['turnover']['amount']['reason']);
        self::assertFigureNowhere('3011', $whole->getContent());
        self::assertFigureNowhere('1311', $whole->getContent());

        $own = $this->ask($this->both, 'GET', $this->address()."&companies={$this->company->id}&company={$this->company->id}")->assertOk();
        self::assertSame('1311.000', $this->lines($own)['turnover']['amount']['value']);
        $this->ask($this->both, 'GET', $this->address()."&companies={$this->company->id}&company={$third->id}")->assertNotFound();

        $holder = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::REPORTS_VIEW_COMBINED], [(int) $this->company->id, (int) $third->id]);
        self::assertSame('3011.000', $this->lines($this->page($holder, "{$this->company->id},{$third->id}"))['turnover']['amount']['value']);
    }

    #[Test]
    public function what_a_scenario_supposes_is_sold_in_all_says_nothing_of_a_part_of_it(): void
    {
        $supposed = new SupposedEvidence(
            new Supposition(figures: [DerivedFigure::TURNOVER => Supposition::money('5000', 'KWD')]), CarbonImmutable::parse(self::TO),
        );
        $asked = ['type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_DERIVED, 'derived_key' => DerivedFigure::TURNOVER, 'unit' => 'currency:KWD', 'period' => 'calendar_year'];
        $version = new LegalRuleVersion;
        $version->inputs = ['all' => $asked, 'services' => [...$asked, 'of' => PartOfTrade::SERVICES]];

        $answered = $supposed->for($version);

        self::assertSame(['all'], array_keys($answered['evidence']));
        self::assertSame(['services'], array_keys($answered['gaps']));
    }

    // ------------------------------------------------------------------ helpers

    /** One line of one document, of a product or of none. */
    private function line(string $type, int $partner, ?int $product, string $amount, ?MirroredBooks $in = null): int
    {
        $books = $in ?? $this->books;

        return (int) $books->document($type, 'SYN/'.$books->odooId(), '2026-11-10', [
            'partner' => $partner, 'untaxed' => $amount, ...($product === null ? [] : ['product' => $product]),
        ])->id;
    }

    /** What somebody said a product is, as the page of what is sold records it. */
    private function classify(int $product, string $kind): void
    {
        $this->ask($this->clerk, 'POST', $this->crossings('classifications'), [
            'product_id' => (int) DB::table('products')->where('odoo_connection_id', $this->company->odoo_connection_id)->where('odoo_id', $product)->value('id'),
            'kind' => $kind, 'basis' => 'Synthetic basis', 'effective_from' => self::FROM,
        ])->assertCreated();
    }

    private function address(): string
    {
        return "entities/{$this->entity->id}/dealings/traded?from=".self::FROM.'&to='.self::TO;
    }

    private function page(?User $as = null, ?string $companies = null): mixed
    {
        return $this->ask($as ?? $this->both, 'GET', $this->address().'&companies='.($companies ?? $this->company->id))->assertOk();
    }

    /** @return array<string, array<string, mixed>> by the key of each line */
    private function lines(mixed $page): array
    {
        return array_column([...$page->json('data.sold'), ...$page->json('data.bought')], null, 'key');
    }

    /** @return array{string, string|null} what a line comes to on the page, and why that is not certain */
    private function told(string $key): array
    {
        $line = $this->lines($this->page())[$key];
        $amount = $line['amount'];

        return [$amount['state'] === 'range' ? $amount['low'].' to '.$amount['high'] : (string) ($amount['value'] ?? $amount['reason']), $line['because']['code'] ?? null];
    }

    /**
     * One question about one figure, over this calendar year or as things stand today.
     *
     * @param  array<string, mixed>  $more
     * @return array{answer: string, gap: string|null}
     */
    private function answer(string $figure, string $operator, string $value, array $more = [], ?LegalEntity $of = null): array
    {
        $inputs = ['asked' => [
            'type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_DERIVED, 'derived_key' => $figure,
            'unit' => DealingFigure::isANumber($figure) ? 'count' : 'currency:KWD',
            ...(DealingFigure::isOfADay($figure) ? [] : ['period' => 'calendar_year']), ...$more,
        ]];
        self::assertSame([], RuleInputs::problemsWith($inputs));

        [$evidence, $gaps] = app(LegalEntityContext::class)->runOnly((int) ($of ?? $this->entity)->id, fn (): array => FactEvidence::gather($of ?? $this->entity, $inputs, CarbonImmutable::parse(self::TO)));

        return [
            'answer' => RuleEvaluator::evaluate(['compare' => ['input' => 'asked', 'op' => $operator, 'value' => $value]], $inputs, $evidence)->answer,
            'gap' => $gaps['asked'] ?? null,
        ];
    }
}
