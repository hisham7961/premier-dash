<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Guard;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Operations\Looks;
use App\Domain\Enterprise\Supply\Watch\Questions as OfSupply;
use App\Domain\Fabric\Contracts\Covered;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Strategy\Guard\Guardians;
use App\Domain\Strategy\Guard\Questions;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use ReflectionClassConstant;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\WatchedByGuardians;
use Tests\TestCase;

/** What a question of a connected company finds, and that it says so where the data are too few to tell. */
final class WhatEachQuestionFindsTest extends TestCase
{
    use MoneyOnItsWay;
    use RefreshDatabase;
    use WatchedByGuardians;

    public function test_every_question_has_a_detector_words_in_both_languages_ways_out_and_data_that_have_a_name(): void
    {
        $this->watchFrom();
        $all = array_filter(app(Questions::class)->all(), static fn ($one): bool => $one->isConnected);
        self::assertGreaterThan(40, count($all));

        foreach ($all as $question) {
            self::assertContains($question->guardian, Guardians::CONNECTED);
            self::assertSame([], array_diff($question->sources, array_keys(Datasets::all())), $question->key);
            $detector = app(Questions::class)->detector($question->key);
            $words = ["questions.{$question->key}.name", "causes.{$question->cause}", ...array_map(static fn (string $one): string => 'sources.'.$one, $question->sources)];

            if ($question->guardian !== Guardians::ENTERPRISE) {
                self::assertNotNull($detector, $question->key);
                self::assertNotSame([], app(Questions::class)->needs($question), $question->key);
                $words = [...$words, ...array_map(static fn (string $one): string => 'limits.'.$one, array_keys(app(Questions::class)->usual($question->key)))];
            }

            foreach ($words as $word) {
                foreach (['en', 'ar'] as $locale) {
                    self::assertTrue(Lang::hasForLocale('strategy_guard.'.$word, $locale), "{$locale} {$word}");
                }
            }
        }
    }

    public function test_a_question_about_supply_is_asked_by_what_its_answer_rests_on(): void
    {
        foreach (array_keys(OfSupply::ALL) as $key) {
            $detector = OfSupply::detector($key);
            $question = array_find(app(Questions::class)->all(), static fn ($one): bool => $one->key === $key);
            self::assertNotNull($question, $key);
            self::assertContains((new ReflectionClassConstant($detector, 'RESTS_ON'))->getValue(), $question->sources, $key);
        }
    }

    /** 1.100 a piece in March and 2.100 in June. Nobody here tells of orders to suppliers. */
    public function test_a_company_that_tells_of_consignments_alone_hears_that_goods_became_dearer(): void
    {
        $this->watchFrom();
        $told = fn (string $until): Closure => static fn (int $source, string $dataset): Covered => new Covered($source, $dataset, $dataset === 'freights' ? Covered::WHOLE : Covered::NOT_READ, CarbonImmutable::parse('2025-01-01'), CarbonImmutable::parse($until), wholeAt: CarbonImmutable::parse($until));
        $sent = static fn (string $key, string $day, string $price): array => ['key' => $key, 'mode' => 'sea', 'state' => 'received', 'booked_on' => $day, 'received_on' => $day, 'seen_at' => $day.'T08:00:00Z', 'children' => [
            'freight_lines' => [['key' => 'a', 'sku' => 'LIGHT', 'quantity' => 1000, 'received' => 1000, 'unit_price' => $price, 'currency' => 'KWD']], 'freight_costs' => [['key' => 'f', 'kind' => 'freight', 'amount' => '100', 'currency' => 'KWD', 'by' => 'quantity']],
        ]];
        $this->takeIn($this->of['table'], 'freights', [$sent('SEA-0', '2026-03-20', '1.000'), $sent('SEA-1', '2026-06-02', '2.000')]);
        $this->only('supply');

        $this->reads(['table' => $told('2026-06-02')]);
        $this->look();
        self::assertSame(['held', null], [$this->checks('supply')['supply_goods_cost_more_here'], $this->incident('goods_dearer')], 'What is not read to the last day is waited for.');

        $this->reads(['table' => $told('2026-06-17')]);
        $this->travelTo(CarbonImmutable::parse('2026-06-16 07:00', 'Asia/Kuwait'));
        $this->look();
        self::assertSame('found', $this->checks('supply')['supply_goods_cost_more_here']);
        self::assertStringContainsString('2.100', $this->incident('goods_dearer')->told['en']);
    }

    public function test_the_words_of_a_finding_are_there_in_both_languages_and_name_the_same_figures(): void
    {
        [$en, $ar] = [require lang_path('en/enterprise_guard.php'), require lang_path('ar/enterprise_guard.php')];

        foreach ($en as $group => $words) {
            self::assertSame(array_keys($words), array_keys($ar[$group]), $group);
            $given = static function (string $one): array {
                preg_match_all('/:[a-z_]+/', $one, $found);
                $found = array_unique($found[0]);
                sort($found);

                return $found;
            };

            foreach ($words as $key => $word) {
                // How many weeks it was compared with is said in the English sentence alone.
                self::assertSame([], array_diff($given($ar[$group][$key]), $given($word)), "{$group}.{$key}");
            }
        }

        // Every page a finding leads to is there.
        $views = array_map(static fn ($one): string => $one->definition()->key, iterator_to_array(app()->tagged(Areas::VIEWS)));
        preg_match_all("/'view' => '([a-z_.]+)'/", implode('', array_map(file_get_contents(...), glob(app_path('Domain/Enterprise/Guard/Ask/*.php')))), $led);
        self::assertSame([], array_values(array_diff(array_unique($led[1]), $views, ['technology.'])));
    }

    public function test_nothing_told_is_said_to_be_nothing_known_and_no_good_news(): void
    {
        $this->watchFrom();

        foreach (['store_sales_fell', 'orders_nobody_paid', 'less_is_left_of_a_sale', 'tool_costs_jump', 'paid_and_idle', 'contract_ends', 'project_leaves_its_plan', 'warning_got_old', 'subscribers_are_leaving', 'ads_run_without_stock', 'work_slows', 'tool_is_paid_twice'] as $key) {
            $answer = $this->ask($key);
            self::assertInstanceOf(Unavailable::class, $answer, $key);
            self::assertStringNotContainsString('enterprise_guard.', implode(' ', $answer->said));
        }
    }

    public function test_the_stores_sell_less_than_on_the_same_days_of_the_week(): void
    {
        $this->watchFrom();
        $this->everyDay('2026-04-01', '2026-06-14', fn (string $day) => $this->sells($day, 2));
        self::assertSame([], $this->ask('store_sales_fell'));
        $this->everyDay('2026-06-08', '2026-06-14', fn (string $day) => $this->sells($day, 2, '5.000'));

        // The feast of 2026 begins on 27 May: only days without one are held against each other.
        [$found] = $this->ask('store_sales_fell');
        self::assertSame('The stores sold 50% less than usual', $found->title['en']);
        self::assertStringContainsString('sold 70.000 KWD. On such days they usually sell 140.000 KWD', $found->body['en']);
        self::assertSame(['route' => '/enterprise/commerce', 'query' => ['view' => 'commerce.selling']], $found->where);
        self::assertSame([], $this->ask('store_sales_fell', ['percent' => '60']));
    }

    public function test_orders_nobody_paid_are_told_once_their_share_grew(): void
    {
        $this->watchFrom();
        $this->everyDay('2026-04-20', '2026-06-14', fn (string $day) => $this->sells($day, 2));
        self::assertSame([], $this->ask('orders_nobody_paid'));
        $this->everyDay('2026-05-25', '2026-06-08', fn (string $day) => $this->sells($day, 2, as: ['payment_state' => 'unpaid']));

        [$found] = $this->ask('orders_nobody_paid');
        self::assertStringContainsString('% of the orders are not paid', $found->title['en']);
        self::assertStringContainsString('In as many days before it was 0%', $found->body['en']);
    }

    public function test_money_that_was_due_and_did_not_come_and_money_that_came_short(): void
    {
        $this->watchFrom();
        $this->paidOut($this->of['gateway'], 'short', '294', '2026-06-01', as: ['reference' => 'SHORT-1', 'expected_on' => '2026-06-02']);
        $this->moved($this->of['bank'], 'm-1', '290', '2026-06-02', 'SHORT-1');
        $this->paidOut($this->of['gateway'], 'late', '125.500', '2026-06-01', as: ['reference' => 'LATE-1', 'expected_on' => '2026-06-03']);
        $this->reconciled($this->ours, '2026-06-01', '2026-06-14');

        [$late] = $this->ask('payout_did_not_come');
        self::assertStringContainsString('125.500', $late->title['en']);
        self::assertStringContainsString('3 June 2026', $late->body['en']);
        [$short] = $this->ask('payout_came_short');
        self::assertStringContainsString('4.000', $short->title['en']);

        $this->takeIn($this->of['gateway'], 'disputes', [['key' => 'd-1', 'amount' => '40', 'currency' => 'KWD', 'state' => 'open', 'opened_at' => '2026-06-10T08:00:00Z', 'answer_by' => '2026-06-17T08:00:00Z']]);
        [$dispute] = $this->ask('dispute_can_be_answered');
        self::assertStringContainsString('40.000', $dispute->title['en']);
        self::assertStringContainsString('17', $dispute->title['en']);
    }

    public function test_an_order_that_never_came_back_is_not_counted_as_work_done_again(): void
    {
        $this->watchFrom();
        $this->everyDay('2026-05-20', '2026-06-01', fn (string $day) => $this->sells($day, 1));
        $look = app(Looks::class)->of($this->ours, DateRange::of('2026-05-18', '2026-06-14'), ['order_to_cash'])['order_to_cash'];
        self::assertSame(0, $look->mined->told['back'], 'What nobody told of did not happen.');
    }

    public function test_what_runs_costs_ends_and_waits_in_technology(): void
    {
        $this->watchFrom();
        $told = fn (string $dataset, array $rows): mixed => self::assertSame([], $this->takeIn($this->of['project'], $dataset, array_map(static fn (array $one): array => $one + ['project_key' => 'Lantern'], $rows))->refused, $dataset);
        $at = static fn (string $day): string => $day.'T06:00:00Z';
        $told('cost_lines', array_map(static fn (int $n): array => ['key' => "c-{$n}", 'on_day' => $day = CarbonImmutable::parse('2026-06-14')->subDays($n)->toDateString(), 'seen_at' => $at($day), 'service' => 'Invented hosting', 'category' => 'compute', 'kind' => 'usage', 'amount' => $n < 28 ? '6' : '2', 'currency' => 'KWD'], range(0, 55)));
        $told('resources', [
            ['key' => 'lic-1', 'kind' => 'seat_plan', 'name' => 'Invented drawing tool', 'state' => 'on', 'seats' => 25, 'seats_used' => 9, 'price_month' => '300', 'currency' => 'KWD', 'renews_on' => '2026-06-20', 'seen_at' => $at('2026-06-14')],
            ['key' => 'dom-1', 'kind' => 'domain', 'name' => 'shop.example', 'state' => 'on', 'ends_on' => '2026-06-19', 'seen_at' => $at('2026-06-14')],
        ]);
        $told('incidents', [
            ['key' => 'down', 'service_key' => 'api', 'kind' => 'outage', 'severity' => 'critical', 'state' => 'open', 'opened_at' => '2026-06-15T01:00:00Z', 'seen_at' => '2026-06-15T03:50:00Z'],
            ['key' => 'hole', 'kind' => 'security', 'severity' => 'critical', 'state' => 'open', 'opened_at' => '2026-05-01T01:00:00Z', 'count' => 2, 'seen_at' => $at('2026-06-14')],
        ]);
        $told('service_checks', [['key' => 'k-1', 'on_day' => '2026-06-14', 'service_key' => 'api', 'name' => 'Invented api', 'watched_seconds' => 80_000, 'up_seconds' => 70_000, 'down_seconds' => 10_000, 'seen_at' => '2026-06-15T03:55:00Z']]);
        $told('work_items', [['key' => 'ms-1', 'kind' => 'milestone', 'number' => '1', 'title' => 'Second opening', 'state' => 'open', 'made_at' => '2026-04-01T06:00:00Z', 'due_on' => '2026-05-20', 'seen_at' => $at('2026-06-14')]]);

        $title = fn (string $key): array => is_array($its = $this->ask($key)) ? array_map(static fn ($one): string => $one->title['en'], $its) : [$its->said['en']];
        self::assertSame(['Invented hosting costs 200% more'], $title('tool_costs_jump'));
        self::assertSame(['Seats of Invented drawing tool that nobody has: 16'], $title('paid_and_idle'));
        self::assertEqualsCanonicalizing(['shop.example ends on 19 June 2026', 'Invented drawing tool is paid again on 20 June 2026'], $title('contract_ends'));
        self::assertSame(['Second opening is past its day'], $title('project_leaves_its_plan'));
        self::assertStringContainsString('Security warnings are open for', $title('warning_got_old')[0]);
        self::assertStringContainsString('is down', $title('service_is_down')[0]);
    }

    public function test_advertising_goes_on_for_what_is_out_of_stock(): void
    {
        $this->watchFrom();
        $this->everyDay('2026-05-01', '2026-06-14', fn (string $day) => $this->sells($day, 2));
        $this->spends('2026-05-01', '2026-06-14', '20');
        $stock = fn (string $day, string $left): mixed => $this->takeIn($this->of['store'], 'stock', [['key' => "{$day}-SKU-1", 'on_day' => $day, 'place_key' => 'own', 'place_kind' => 'own', 'product_key' => 'p1', 'sku' => 'SKU-1', 'on_hand' => $left, 'free' => $left]]);
        $stock('2026-06-10', '40');
        self::assertSame([], $this->ask('ads_run_without_stock'));
        $stock('2026-06-12', '0');

        [$found] = $this->ask('ads_run_without_stock');
        self::assertSame('Advertising goes on while 100% of what sells is out of stock', $found->title['en']);
    }
}
