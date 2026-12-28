<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Metrics;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\TestCase;

/** Figures over what sources told, each against the sum written beside it. */
final class FiguresAgainstATableTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 09:00:00');
        $this->openTheEnterprise([
            P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_MARKETING, P::ENTERPRISE_VIEW_SUPPLY, P::ENTERPRISE_VIEW_TECHNOLOGY, P::SALES_VIEW, P::FINANCE_VIEW, P::FINANCE_VIEW_BANK_BALANCES,
        ]);
    }

    /** 10.500 KWD, 32.50 USD at 3.25 to the dinar and 1,000 JPY at 500 to it: 10.500 + 10.000 + 2.000 = 22.500. */
    #[Test]
    public function three_currencies_with_three_decimals_two_and_none(): void
    {
        $store = $this->sources($this->ours)['store'];
        $this->everythingIsReadSince('2026-01-01');
        $this->orders($store, ['1' => ['total' => '10.500'], '2' => ['total' => '32.50', 'currency' => 'USD'], '3' => ['total' => '1000', 'currency' => 'JPY']]);

        $this->mirror('ours')->rate('USD', '2026-05-01', '3.25');
        $this->mirror('ours')->rate('JPY', '2026-05-01', '500');

        $this->assertSame('22.500', $this->said('store_sales', $this->ours));
        $this->assertSame(['JPY' => '2.000', 'KWD' => '10.500', 'USD' => '10.000'], $this->by('store_sales', 'currency', $this->ours));
        $this->assertSame('73.13', $this->said('store_sales', $this->ours, in: 'USD'));

        // Nothing is turned over at a rate nobody published.
        $this->orders($store, ['4' => ['total' => '5', 'currency' => 'EUR']]);
        $this->assertSame('none: missing_exchange_rate', $this->said('store_sales', $this->ours));
    }

    /** 105 of which 5 is tax, 100 without any, and 50 that does not say: before tax 100 + 100 + 50, and that is an estimate. */
    #[Test]
    public function tax_inside_outside_and_not_told(): void
    {
        $store = $this->sources($this->ours)['store'];
        $this->everythingIsReadSince('2026-01-01');
        $this->orders($store, ['1' => ['total' => '105', 'tax' => '5', 'is_tax_inside' => true], '2' => ['total' => '100', 'tax' => '0']]);
        $this->assertSame(['205.000', '200.000', '5.000'], [$this->said('store_sales', $this->ours), $this->said('store_sales_net', $this->ours), $this->said('store_tax', $this->ours)]);

        $this->orders($store, ['3' => ['total' => '50']]);
        $figure = $this->figure('store_sales_net', $this->ours);
        $this->assertSame('estimated 250.000', self::inShort($figure));
        $this->assertSame(['The tax is not told for 1 of 3 orders.', 'لا يذكر 1 من أصل 3 من الطلبات ضريبته.'], [$figure->basisIn('en'), $figure->basisIn('ar')]);

        // Where nobody says it at all, there is no nought.
        $this->orders($store, ['4' => ['total' => '9', 'placed_at' => '2026-04-10T10:00:00Z']]);
        $this->assertSame('none: nobody_recorded_it', $this->said('store_tax', $this->ours, from: '2026-04-01', to: '2026-04-30'));
    }

    /** In Kuwait it is June three hours before it is June in London. */
    #[Test]
    public function the_edge_of_a_month_is_that_of_kuwait(): void
    {
        $store = $this->sources($this->ours)['store'];
        $this->everythingIsReadSince('2026-01-01');
        $this->orders($store, ['1' => ['placed_at' => '2026-04-30T20:59:59Z', 'total' => '1'], '2' => ['placed_at' => '2026-04-30T21:00:00Z', 'total' => '10'], '3' => ['placed_at' => '2026-05-31T20:59:59Z', 'total' => '100'], '4' => ['placed_at' => '2026-05-31T21:00:00Z', 'total' => '1000']]);

        $this->assertSame('110.000', $this->said('store_sales', $this->ours));
        $this->assertSame(['2026-04-01' => '1.000', '2026-05-01' => '110.000', '2026-06-01' => '1000.000'], $this->months('store_sales', $this->ours, '2026-04-01', '2026-06-30'));
    }

    /** Cancelled, failed, tested and gone are four reasons not to be a sale. */
    #[Test]
    public function what_was_never_sold_is_in_no_sale(): void
    {
        $store = $this->sources($this->ours)['store'];
        $this->everythingIsReadSince('2026-01-01');
        $this->orders($store, ['1' => ['total' => '7', 'seen_at' => '2026-05-10T10:00:00Z'], '2' => ['state' => 'cancelled'], '3' => ['state' => 'failed'], '4' => ['is_test' => true], '5' => ['state' => 'returned', 'total' => '3']]);
        $this->takeIn($store, 'orders', [['key' => '1', 'seen_at' => '2026-05-20T00:00:00Z', 'is_gone' => true]]);

        $names = ['store_sales', 'store_order_count', 'store_orders_placed', 'store_orders_cancelled', 'store_cancel_rate', 'average_store_order'];
        $this->assertSame(['3.000', '1', '2', '1', '50.00', '3.000'], array_map(fn (string $one): string => $this->said($one, $this->ours), $names));
    }

    /** One order of 100: 60 went back, and then 70 more. What was given back is 130, and nobody makes it 100. */
    #[Test]
    public function more_can_go_back_than_was_left_of_an_order(): void
    {
        $at = $this->sources($this->ours);
        $this->everythingIsReadSince('2026-01-01');
        $this->orders($at['store'], ['1' => ['total' => '100']]);
        $this->takeIn($at['store'], 'returns', array_map(static fn (string $key, string $amount): array => ['key' => $key, 'order_key' => '1', 'kind' => 'refund', 'stage' => 'refunded', 'amount' => $amount, 'currency' => 'KWD', 'made_at' => '2026-05-12T10:00:00Z'], ['r1', 'r2'], ['60', '70']));

        $this->assertSame(['130.000', '100.000'], [$this->said('store_refunded', $this->ours), $this->said('store_sales', $this->ours)]);
    }

    /** Two orders of 100, one of them a trial. Of each 60 went back: 60 is what was given back, and not 120. */
    #[Test]
    public function what_goes_back_of_a_trial_is_not_given_back(): void
    {
        $at = $this->sources($this->ours);
        $this->everythingIsReadSince('2026-01-01');
        $this->orders($at['store'], ['1' => ['total' => '100'], '2' => ['total' => '100', 'is_test' => true]]);
        $this->takeIn($at['store'], 'returns', array_map(static fn (string $key, string $of): array => ['key' => $key, 'order_key' => $of, 'kind' => 'refund', 'stage' => 'refunded', 'amount' => '60', 'currency' => 'KWD', 'made_at' => '2026-05-12T10:00:00Z'], ['r1', 'r2'], ['1', '2']));

        $this->assertSame(['60.000', '100.000'], [$this->said('store_refunded', $this->ours), $this->said('store_sales', $this->ours)]);
    }

    #[Test]
    public function an_unknown_on_one_side_leaves_no_share_and_no_nought(): void
    {
        $at = $this->sources($this->ours);
        $this->everythingIsReadSince('2026-01-01');
        $this->takeIn($at['ads'], 'ad_days', [['key' => 'd', 'on_day' => '2026-05-10', 'campaign_key' => 'c', 'currency' => 'KWD', 'spend' => '20', 'shown' => 0, 'clicks' => 0]]);

        $names = ['ad_spend', 'marketing_efficiency', 'platform_roas', 'attributed_revenue', 'ad_cost_per_click'];
        $this->assertSame(['20.000', 'none: no_source_tells_it', 'none: no_source_tells_it', 'none: no_source_tells_it', 'none: no_activity'], array_map(fn (string $one): string => $this->said($one, $this->ours), $names));
    }

    /** Ours sold 10 and is in Odoo; own books sold 4 and is not. The books say nothing of the second, and that is not nought. */
    #[Test]
    public function two_companies_of_which_one_is_not_in_odoo(): void
    {
        $this->everythingIsReadSince('2026-01-01');
        $this->orders($this->sources($this->ours)['store'], [self::SAME_ORDER => ['total' => '10']], [['key' => 'l', 'sku' => self::SAME_ARTICLE, 'quantity' => '1', 'total' => '10']]);
        $this->orders($this->sources($this->ownBooks)['store'], [self::SAME_ORDER => ['total' => '4']], [['key' => 'l', 'sku' => self::SAME_ARTICLE, 'quantity' => '1', 'total' => '4']]);

        $this->assertSame(['10.000', '4.000', '14.000'], [$this->said('store_sales', $this->ours), $this->said('store_sales', $this->ownBooks), $this->said('store_sales', [$this->ours, $this->ownBooks])]);
        $this->assertSame([(string) $this->ours->id => '10.000', (string) $this->ownBooks->id => '4.000'], $this->by('store_sales', 'business', [$this->ours, $this->ownBooks]));
        $this->assertCount(2, $this->by('store_line_sales', 'listing', [$this->ours, $this->ownBooks]));

        foreach (['revenue', 'invoiced_revenue', 'ledger_revenue'] as $ofTheBooks) {
            $this->assertSame('none: no_accounts_connected', $this->said($ofTheBooks, $this->ownBooks));
        }

        // Dollars of a company without books have no rate of their own, and those of another company's account are not theirs.
        $this->orders($this->sources($this->ownBooks)['store'], ['2' => ['total' => '5', 'currency' => 'USD']]);
        $this->assertSame('none: missing_exchange_rate', $this->said('store_sales', $this->ownBooks));
    }

    #[Test]
    public function a_company_nobody_tells_of_is_named_beside_the_figure_of_the_others(): void
    {
        $this->everythingIsReadSince('2026-01-01');
        $this->orders($this->sources($this->ours)['store'], ['1' => ['total' => '10']]);
        $figure = $this->figure('store_sales', [$this->ours, $this->ownBooks]);

        $this->assertSame('estimated 10.000', self::inShort($figure));
        $this->assertSame('1 of the 2 companies asked about have no source that tells it, so they are not in it.', $figure->basisIn('en'));
        $this->assertSame('none: no_source_tells_it', $this->said('store_sales', $this->ownBooks));
    }

    /** Known since 10 April: March is not nought, April is said to be a part, May had one order and June none. */
    #[Test]
    public function a_day_nobody_read_is_not_a_day_without_sales(): void
    {
        $this->everythingIsReadSince('2026-04-10');
        $this->orders($this->sources($this->ours)['store'], ['1' => ['total' => '8', 'placed_at' => '2026-05-10T10:00:00Z']]);

        $this->assertSame(
            ['2026-03-01' => 'none: before_coverage', '2026-04-01' => 'estimated 0.000', '2026-05-01' => '8.000', '2026-06-01' => '0.000'],
            $this->months('store_sales', $this->ours, '2026-03-01', '2026-06-30'),
        );
        $figure = $this->figure('store_sales', $this->ours, from: '2026-03-01');
        $this->assertSame(['Known from 10 April 2026 to 15 June 2026 only. What was outside of these days is not in it.', 'المعروف من 10 أبريل 2026 إلى 15 يونيو 2026 فقط. وما كان خارج هذه الأيام غير داخل فيه.'], [$figure->basisIn('en'), $figure->basisIn('ar')]);
        $this->assertSame('none: before_coverage', $this->said('store_sales', $this->ours, from: '2026-03-01', to: '2026-03-31'));
    }

    /** Today is 15 June. Tomorrow is missing for no fault of a source, and a month that has begun is told as far as it went. */
    #[Test]
    public function a_day_that_has_not_come_is_told_as_that_and_not_as_one_nobody_read(): void
    {
        $this->everythingIsReadSince('2026-04-10');
        $this->orders($this->sources($this->ours)['store'], ['1' => ['total' => '8', 'placed_at' => '2026-06-10T10:00:00Z']]);

        $ahead = $this->figure('store_sales', $this->ours, from: '2026-06-16', to: '2026-06-30');
        $this->assertSame(['no_activity', 'These days have not come yet.', 'لم تأتِ هذه الأيام بعد.'], [$ahead->reason, $ahead->detail, $ahead->detailAr]);
        $this->assertSame(['2026-06-01' => '8.000', '2026-07-01' => 'none: no_activity'], $this->months('store_sales', $this->ours, '2026-06-01', '2026-07-31'));
        $this->assertSame('none: before_coverage', $this->said('store_sales', $this->ours, from: '2026-03-01', to: '2026-03-31'));
    }

    /** A marketplace order the shop also carries is one sale. The same number in another shop is another. */
    #[Test]
    public function an_order_two_sources_tell_of_is_one_only_where_one_names_the_other(): void
    {
        $this->everythingIsReadSince('2026-01-01');
        $at = $this->sources($this->ours);
        $this->orders($at['store'], [self::SAME_ORDER => ['total' => '10']]);
        $this->orders($at['storeTwo'], [self::SAME_ORDER => ['total' => '5']]);
        $this->assertSame('15.000', $this->said('store_sales', $this->ours));

        // A table brought in beside a shop is not counted, and said to be there.
        $this->orders($at['table'], ['9' => ['total' => '1']]);
        $figure = $this->figure('store_sales', $this->ours);
        $this->assertSame('estimated 15.000', self::inShort($figure));
        $this->assertStringContainsString('Invented tab-1', (string) $figure->basisIn('en'));
    }

    #[Test]
    public function what_a_reader_may_not_see_is_refused_and_not_shown_as_nought(): void
    {
        $this->everythingIsReadSince('2026-01-01');
        $this->orders($this->sources($this->ours)['store'], ['1' => ['total' => '10']], [['key' => 'l', 'quantity' => '2', 'total' => '10', 'cost' => '3']]);
        $this->assertSame('6.000', $this->said('store_cost_of_goods', $this->ours, reader: $this->owner));

        $this->expectException(InvalidAnalyticsQuery::class);
        $this->figure('store_cost_of_goods', $this->ours);
    }

    /** While the center is off for a company, nothing its sources told is in any figure. */
    #[Test]
    public function a_company_that_is_turned_off_tells_nothing(): void
    {
        $this->everythingIsReadSince('2026-01-01');
        $this->orders($this->sources($this->ours)['store'], ['1' => ['total' => '10']]);
        $this->turnTheEnterprise(false, $this->ours);
        $this->assertFalse($this->figure('store_sales', $this->ours)->isAvailable());
    }

    /**
     * Out of two tries 1, 2 days on the way; 3 parcels, one came back. 30 due at the door, of it 20 taken and 12 handed over.
     */
    #[Test]
    public function parcels_and_the_cash_they_bring(): void
    {
        $this->everythingIsReadSince('2026-01-01');
        $parcel = static fn (string $key, array $as): array => $as + ['key' => $key, 'direction' => 'out', 'made_at' => '2026-05-10T06:00:00Z', 'price' => '1.500', 'currency' => 'KWD', 'cod_currency' => 'KWD', 'carrier' => 'invented'];
        $this->takeIn($this->sources($this->ours)['carrier'], 'parcels', [
            $parcel('p1', ['state' => 'delivered', 'picked_at' => '2026-05-10T10:00:00Z', 'delivered_at' => '2026-05-11T10:00:00Z', 'tries' => 1, 'cod_amount' => '12', 'cod_collected_at' => '2026-05-11T10:00:00Z', 'cod_payout_key' => 'x']),
            $parcel('p2', ['state' => 'delivered', 'picked_at' => '2026-05-10T10:00:00Z', 'delivered_at' => '2026-05-13T10:00:00Z', 'tries' => 2, 'cod_amount' => '8', 'cod_collected_at' => '2026-05-13T10:00:00Z']),
            $parcel('p3', ['state' => 'returned', 'tries' => 3, 'cod_amount' => '10']),
            $parcel('p4', ['state' => 'cancelled', 'cod_amount' => '99']),
        ]);

        $names = ['parcels_sent', 'parcels_delivered', 'parcel_first_try_rate', 'average_parcel_days', 'parcel_return_rate', 'parcel_cost', 'cod_to_collect', 'cod_collected', 'cod_handed_over', 'cod_with_carriers'];
        $this->assertSame(['3', '2', '50.00', '2.00', '33.33', '4.500', '20.000', '20.000', '12.000', '8.000'], array_map(fn (string $one): string => $this->said($one, $this->ours), $names));
    }

    /** Priced 120 a year, 10 a month and 26 a quarter with 2 off: 10 + 10 + 8 = 28. A trial is not among them. */
    #[Test]
    public function what_subscribers_pay_is_counted_by_the_month(): void
    {
        // How long somebody has stayed is counted by the clock of the database.
        $aYearAgo = CarbonImmutable::parse((string) DB::scalar('select '.BusinessTime::todaySql()))->subDays(365)->setTime(12, 0)->toIso8601String();
        $plan = static fn (string $key, string $price, string $every, int $count = 1, array $as = []): array => $as + ['key' => $key, 'state' => 'active', 'started_at' => $aYearAgo, 'price' => $price, 'currency' => 'KWD', 'every' => $every, 'every_count' => $count];
        $this->takeIn($this->sources($this->ours)['project'], 'subscriptions', [
            $plan('a', '120', 'year'), $plan('b', '10', 'month'), $plan('c', '26', 'month', 3, ['reduction' => '2', 'state' => 'overdue']), $plan('d', '50', 'month', 1, ['state' => 'trial']),
        ]);

        $this->assertSame(['3', '28.000', '1', '12.00'], array_map(fn (string $one): string => $this->said($one, $this->ours), ['subscribers', 'subscriber_revenue_monthly', 'subscribers_on_trial', 'average_subscriber_months']));
    }

    /** 7 a week is 30.437 in an average month, as in the subscriptions of the books. */
    #[Test]
    public function what_is_paid_by_the_week_is_counted_by_the_days_of_a_month(): void
    {
        $this->takeIn($this->sources($this->ours)['project'], 'subscriptions', [['key' => 'a', 'state' => 'active', 'started_at' => '2026-05-01T00:00:00Z', 'price' => '7', 'currency' => 'KWD', 'every' => 'week', 'every_count' => 1]]);

        $this->assertSame('30.437', $this->said('subscriber_revenue_monthly', $this->ours));
    }

    /** 76.500 a month for all six seats with 15.300 off is 61.200, whatever the number of seats. */
    #[Test]
    public function what_a_subscription_costs_holds_all_its_seats(): void
    {
        $this->takeIn($this->sources($this->ours)['project'], 'subscriptions', [['key' => 'a', 'state' => 'active', 'started_at' => '2026-05-01T00:00:00Z', 'price' => '76.500', 'reduction' => '15.300', 'seats' => 6, 'currency' => 'KWD', 'every' => 'month', 'every_count' => 1]]);

        $this->assertSame('61.200', $this->said('subscriber_revenue_monthly', $this->ours));
    }

    /** Watched for 1,000 seconds and up for 990 is 99%. Two measures are never one number. */
    #[Test]
    public function services_cost_are_used_and_answer(): void
    {
        $this->everythingIsReadSince('2026-01-01');
        $project = $this->sources($this->ours)['project'];
        $this->takeIn($project, 'service_checks', [['key' => 'c', 'on_day' => '2026-05-02', 'service_key' => 'api', 'name' => 'API', 'watched_seconds' => 1000, 'up_seconds' => 990]]);
        $this->takeIn($project, 'cost_lines', [['key' => 'k1', 'on_day' => '2026-05-02', 'service' => 'host', 'category' => 'compute', 'amount' => '9', 'currency' => 'KWD', 'kind' => 'usage'], ['key' => 'k2', 'on_day' => '2026-05-02', 'service' => 'host', 'category' => 'ai', 'amount' => '1', 'currency' => 'KWD', 'kind' => 'usage', 'is_estimate' => true]]);
        $this->takeIn($project, 'usage_days', [['key' => 'u1', 'on_day' => '2026-05-02', 'measure' => 'calls', 'value' => '5'], ['key' => 'u2', 'on_day' => '2026-05-03', 'measure' => 'calls', 'value' => '6'], ['key' => 'u3', 'on_day' => '2026-05-02', 'measure' => 'tokens_in', 'value' => '7000']]);

        $this->assertSame(['99.00', 'estimated 10.000', 'none: units_do_not_convert'], [$this->said('service_uptime', $this->ours), $this->said('service_cost', $this->ours), $this->said('service_use', $this->ours)]);
        $this->assertSame(['calls' => '11', 'tokens_in' => '7000'], $this->by('service_use', 'usage_measure', $this->ours));
        $this->assertSame(['ai' => 'estimated 1.000', 'compute' => '9.000'], $this->by('service_cost', 'cost_category', $this->ours));
    }

    /** Day by day a place tells what it holds; the last day counts. 5 end within 30 days, 7 do not say when. */
    #[Test]
    public function stock_with_others_stands_as_they_last_told_it(): void
    {
        // Which day it is, is asked of the database.
        $soon = CarbonImmutable::parse((string) DB::scalar('select '.BusinessTime::todaySql()))->addDays(16)->toDateString();
        $row = static fn (string $key, string $day, string $hand, ?string $ends): array => ['key' => $key, 'on_day' => $day, 'place_key' => 'w', 'place_name' => 'Invented hall', 'place_kind' => 'carrier', 'sku' => $key, 'on_hand' => $hand, 'expires_on' => $ends];
        $this->takeIn($this->sources($this->ours)['carrier'], 'stock', [$row('old', '2026-06-13', '100', null), $row('x', '2026-06-14', '5', $soon), $row('y', '2026-06-14', '7', null)]);

        $this->assertSame('12', rtrim(rtrim($this->said('stock_with_others', $this->ours, from: '2026-01-01', to: '2026-01-31'), '0'), '.'));
        $this->assertSame(['no_expiry', 'within_30'], array_keys($this->by('stock_with_others', 'expiry_window', $this->ours)));
    }

    /** 100 in, 5 of it a fee of the bank and 30 paid out; 50 came by mistake and was taken back. */
    #[Test]
    public function what_the_bank_booked_and_took_back(): void
    {
        $this->everythingIsReadSince('2026-01-01');
        $move = static fn (string $key, string $amount, array $as = []): array => $as + ['key' => $key, 'state' => 'booked', 'booked_on' => '2026-05-10', 'amount' => $amount, 'currency' => 'KWD', 'kind' => 'transfer'];
        $this->takeIn($this->sources($this->ours)['bank'], 'movements', [
            $move('m1', '100', ['kind' => 'payout']), $move('m2', '-5', ['kind' => 'fee']), $move('m3', '-30'), $move('m4', '50', ['state' => 'reversed']), $move('m5', '-50', ['reverses_key' => 'm4']), $move('m6', '70', ['state' => 'pending']),
        ]);

        $this->assertSame(['100.000', '100.000', '35.000', '65.000', '5.000'], array_map(fn (string $one): string => $this->said($one, $this->ours), ['received', 'received_from_payouts', 'paid_from_bank', 'bank_net', 'bank_fees']));
    }

    /** 50 taken back whole, 20 of 80 taken back, and the bank leaves both as booked: 100 + 60 came, 160 are there. */
    #[Test]
    public function what_a_bank_took_back_is_not_received_although_the_first_stays_booked(): void
    {
        $this->everythingIsReadSince('2026-01-01');
        $move = static fn (string $key, string $amount, array $as = []): array => $as + ['key' => $key, 'state' => 'booked', 'booked_on' => '2026-05-10', 'amount' => $amount, 'currency' => 'KWD', 'kind' => 'transfer'];
        $this->takeIn($this->sources($this->ours)['bank'], 'movements', [
            $move('m1', '100'), $move('m2', '50'), $move('m3', '-50', ['reverses_key' => 'm2']), $move('m4', '80', ['kind' => 'payout']), $move('m5', '-20', ['reverses_key' => 'm4']),
            $move('m6', '-3', ['kind' => 'fee']), $move('m7', '3', ['reverses_key' => 'm6']),
        ]);

        $this->assertSame(['160.000', '60.000', '0.000', '160.000', '0.000'], array_map(fn (string $one): string => $this->said($one, $this->ours), ['received', 'received_from_payouts', 'paid_from_bank', 'bank_net', 'bank_fees']));
    }

    /** 105 with 5 inside and 100 with 5 on top are 200 without tax. A third of 50 does not say how much is inside. */
    #[Test]
    public function lines_are_added_up_without_tax(): void
    {
        $at = $this->sources($this->ours);
        $this->everythingIsReadSince('2026-01-01');
        $this->orders($at['store'], ['1' => ['total' => '105', 'tax' => '5', 'is_tax_inside' => true]], [['key' => 'l', 'sku' => 'x', 'quantity' => '1', 'total' => '105', 'tax' => '5']]);
        $this->orders($at['store'], ['2' => ['total' => '105', 'tax' => '5', 'is_tax_inside' => false]], [['key' => 'l', 'sku' => 'x', 'quantity' => '1', 'total' => '100', 'tax' => '5']]);
        $this->assertSame(['200.000', '200.000', 'net'], [$this->said('store_line_sales', $this->ours), $this->said('store_sales_net', $this->ours), MetricRegistry::get('store_line_sales')->taxBasis]);

        $this->orders($at['store'], ['3' => ['total' => '50', 'is_tax_inside' => true]], [['key' => 'l', 'sku' => 'x', 'quantity' => '1', 'total' => '50']]);
        $this->assertSame('estimated 250.000', $this->said('store_line_sales', $this->ours));
    }

    /** 115 a month with tax inside and 100 without. How much tax that is nobody says, so it is no 200 and not called one. */
    #[Test]
    public function a_price_with_tax_inside_is_not_told_as_one_without(): void
    {
        $plan = static fn (string $key, string $price, bool $inside): array => ['key' => $key, 'state' => 'active', 'started_at' => '2026-05-01T10:00:00Z', 'price' => $price, 'currency' => 'KWD', 'every' => 'month', 'is_tax_inside' => $inside];
        $project = $this->sources($this->ours)['project'];
        $this->takeIn($project, 'subscriptions', [$plan('b', '100', false)]);
        $this->assertSame('100.000', $this->said('subscriber_revenue_monthly', $this->ours));

        $this->takeIn($project, 'subscriptions', [$plan('a', '115', true)]);
        $figure = $this->figure('subscriber_revenue_monthly', $this->ours);
        $this->assertSame(['estimated 215.000', 'as_told', 'estimated 107.500'], [self::inShort($figure), MetricRegistry::get('subscriber_revenue_monthly')->taxBasis, $this->said('average_subscriber_revenue', $this->ours)]);
        $this->assertStringContainsString('1 of 2', (string) $figure->basisIn('en'));
    }

    /** Calls are 5 and 6. A rating is 4 and then 4.5, and that is no 8.5; of two platforms it is none for both; what nobody knows is told for one day. */
    #[Test]
    public function only_what_adds_up_is_added_up_over_days_and_things(): void
    {
        $this->everythingIsReadSince('2026-01-01');
        $project = $this->sources($this->ours)['project'];
        $use = static fn (string $measure, int $day, string $value, array $as = []): array => $as + ['key' => $measure.$day.implode('', $as), 'on_day' => '2026-05-0'.$day, 'measure' => $measure, 'value' => $value];
        $this->takeIn($project, 'usage_days', [$use('calls', 1, '5'), $use('calls', 2, '6'), $use('rating', 1, '4'), $use('rating', 2, '4.5'), $use('active_people', 1, '100', ['platform' => 'ios']), $use('active_people', 1, '80', ['platform' => 'android']), $use('feature:export', 1, '3'), $use('feature:export', 2, '4')]);

        $this->assertSame(['active_people' => 'none: data_not_available', 'calls' => '11', 'feature:export' => 'none: data_not_available', 'rating' => '4.5'], $this->by('service_use', 'usage_measure', $this->ours));
        $this->assertSame('3', $this->said('service_use', $this->ours, more: ['filters' => ['usage_measure' => ['feature:export']]], to: '2026-05-01'));
    }

    /** The last day is what stands. A row of it that was withdrawn does not make a day of its own. */
    #[Test]
    public function stock_stands_as_of_the_last_day_that_is_still_told(): void
    {
        $carrier = $this->sources($this->ours)['carrier'];
        $row = static fn (string $key, string $day, string $hand): array => ['key' => $key, 'on_day' => $day, 'place_key' => 'w', 'sku' => $key, 'on_hand' => $hand];
        $this->takeIn($carrier, 'stock', [$row('x', '2026-06-13', '100'), $row('y', '2026-06-14', '5')]);
        $this->assertSame('5', $this->said('stock_with_others', $this->ours));
        $this->takeIn($carrier, 'stock', [['key' => 'y', 'on_day' => '2026-06-14', 'place_key' => 'w', 'is_gone' => true]]);
        $this->assertSame('100', $this->said('stock_with_others', $this->ours));

        // The reading of the 15th broke off after one article. Until it comes to its end the 13th stands.
        $this->app->bind(SaysHowFarItIsRead::class, fn (): SaysHowFarItIsRead => new readonly class(new Reach((int) $this->ours->id, (int) $carrier->id, 'Invented', '2026-01-01', '2026-06-13', '2026-06-14')) implements SaysHowFarItIsRead
        {
            public function __construct(private Reach $one) {}

            public function ahead(array $companies, array $datasets): void {}

            public function of(array $companies, string $dataset): array
            {
                return [$this->one];
            }
        });
        $this->takeIn($carrier, 'stock', [$row('z', '2026-06-15', '1')]);
        $this->assertSame('100', $this->said('stock_with_others', $this->ours));
    }

    /** East was counted on the 13th and Main on the 14th: two files of one hall are 105 pieces. Read whole on the 14th, East is empty. */
    #[Test]
    public function a_store_stands_with_its_own_last_count_unless_its_source_was_read_whole_without_it(): void
    {
        $carrier = $this->sources($this->ours)['carrier'];
        $row = static fn (string $key, string $place, string $day, string $hand): array => ['key' => $key, 'on_day' => $day, 'place_key' => $place, 'sku' => $key, 'on_hand' => $hand];
        $this->takeIn($carrier, 'stock', [$row('a', 'east', '2026-06-12', '70'), $row('x', 'east', '2026-06-13', '100'), $row('y', 'main', '2026-06-14', '5')]);
        $this->assertSame('105', $this->said('stock_with_others', $this->ours));

        $this->app->bind(SaysHowFarItIsRead::class, fn (): SaysHowFarItIsRead => new readonly class(new Reach((int) $this->ours->id, (int) $carrier->id, 'Invented', '2026-01-01', '2026-06-13', '2026-06-14')) implements SaysHowFarItIsRead
        {
            public function __construct(private Reach $one) {}

            public function ahead(array $companies, array $datasets): void {}

            public function of(array $companies, string $dataset): array
            {
                return [$this->one];
            }
        });
        $this->assertSame('5', $this->said('stock_with_others', $this->ours));
    }

    /** Two hundred days of a hundred articles, just brought into a table the engine knows as almost empty. Asked for the last day beside every row, this took minutes. */
    #[Test]
    public function what_lies_with_others_is_told_at_once_however_often_it_was_counted(): void
    {
        $this->takeIn($this->sources($this->ours)['carrier'], 'stock', [['key' => 'x', 'on_day' => '2025-11-01', 'place_key' => 'w', 'sku' => 'x', 'on_hand' => '2']]);
        DB::statement('analyze fabric_stock');
        DB::statement(<<<'SQL'
            insert into fabric_stock select (jsonb_populate_record(null::fabric_stock, to_jsonb(one) || jsonb_build_object('id', nextval('fabric_stock_id_seq'), 'key', at || '/' || article, 'sku', 'x' || article, 'on_day', date '2025-11-02' + at))).*
            from fabric_stock one cross join generate_series(1, 200) at cross join generate_series(1, 100) article
            SQL);
        $before = hrtime(true);
        $this->assertSame('200', $this->said('stock_with_others', $this->ours));
        $this->assertLessThan(5.0, (hrtime(true) - $before) / 1e9);
    }

    /** Of four parcels two are priced, 2.000 each; of two payments of 100 one says its fee, 3.000. Neither is spread over those that say nothing. */
    #[Test]
    public function what_a_parcel_costs_and_what_a_payment_costs_are_told_over_those_that_say_it(): void
    {
        $this->everythingIsReadSince('2026-01-01');
        $at = $this->sources($this->ours);
        $this->takeIn($at['carrier'], 'parcels', array_map(static fn (int $one): array => ['key' => "p{$one}", 'direction' => 'out', 'state' => 'delivered', 'made_at' => '2026-05-10T06:00:00Z', 'price' => $one < 3 ? '2.000' : null, 'currency' => 'KWD', 'carrier' => 'invented'], range(1, 4)));
        $this->takeIn($at['gateway'], 'charges', array_map(static fn (int $one): array => ['key' => "c{$one}", 'state' => 'captured', 'made_at' => '2026-05-10T06:00:00Z', 'amount' => '100', 'fee' => $one < 2 ? '3' : null, 'currency' => 'KWD'], range(1, 2)));

        $this->assertSame(['4', '2', 'estimated 4.000', 'estimated 2.000', '200.000', '100.000', 'estimated 3.000', 'estimated 3.00'], array_map(fn (string $one): string => $this->said($one, $this->ours), [
            'parcels_sent', 'parcels_priced', 'parcel_cost', 'average_parcel_cost', 'captured', 'captured_with_fee', 'payment_fees', 'payment_fee_rate',
        ]));
    }

    /**
     * @param  array<string, array<string, mixed>>  $orders  by their key
     * @param  list<array<string, mixed>>  $lines  of each of them
     */
    private function orders(ConnectSource $store, array $orders, array $lines = []): void
    {
        $rows = [];

        foreach ($orders as $key => $as) {
            $rows[] = $as + ['key' => (string) $key, 'number' => (string) $key, 'placed_at' => '2026-05-10T10:00:00Z', 'state' => 'completed', 'currency' => 'KWD', 'total' => '99', 'children' => $lines === [] ? [] : ['order_lines' => $lines]];
        }

        $this->takeIn($store, 'orders', $rows);
    }

    /** @return array<string, string> */
    private function by(string $metric, string $dimension, LegalEntity|array $of): array
    {
        $found = [];

        foreach ($this->told([$metric], $of, ['dimensions' => [$dimension]])->rows as $row) {
            $found[(string) $row->keys[$dimension]] = self::inShort($row->metrics[$metric]);
        }

        ksort($found);

        return $found;
    }

    /** @return array<string, string> */
    private function months(string $metric, LegalEntity $of, string $from, string $to): array
    {
        $rows = $this->told([$metric], $of, ['grain' => 'month'], $from, $to)->rows;

        $found = array_combine(array_map(static fn (ResultRow $row): string => substr((string) $row->bucket, 0, 10), $rows), array_map(static fn (ResultRow $row): string => self::inShort($row->metrics[$metric]), $rows));
        ksort($found);

        return $found;
    }
}
