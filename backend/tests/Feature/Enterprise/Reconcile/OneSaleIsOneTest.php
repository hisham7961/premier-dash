<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Reconcile;

use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Contracts\Reference;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Reconcile\Agreed;
use App\Domain\Fabric\Reconcile\Agreement;
use App\Domain\Fabric\Reconcile\OneSale;
use App\Domain\Fabric\Reconcile\Sale;
use App\Domain\Fabric\Reconcile\Word;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\ThingsOfTheWorld;
use Tests\TestCase;

/** §5.2 of V7, first and third example: what an order, its invoice, its payment and a claim each call 300 is one sale of 300, and of it 294 are expected. */
final class OneSaleIsOneTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use RefreshDatabase;
    use ThingsOfTheWorld;

    /** @var array<string, ConnectSource> */
    private array $at;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 09:00:00');
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW, P::SALES_VIEW]);
        $this->at = $this->sources($this->ours);
        $this->allWasRead();
    }

    #[Test]
    public function an_order_an_invoice_a_payment_and_a_claim_of_300_are_one_sale_of_300(): void
    {
        $invoice = $this->mirror('ours')->invoice('INV/1', '2026-05-11', ['untaxed' => '300']);
        $this->ordered($this->at['store'], '1001', '300', '2026-05-10', ['refs' => ['invoice' => 'INV/1'], 'came_campaign' => 'c-7']);
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['order_number' => '1001', 'fee' => '6']);
        $this->takeIn($this->at['ads'], 'ad_days', [['key' => 'c-7|2026-05-10', 'campaign_key' => 'c-7', 'on_day' => '2026-05-10', 'currency' => 'KWD', 'spend' => '45', 'children' => ['ad_claims' => [['key' => 'a', 'action' => 'purchase', 'window' => '7d_click', 'is_counted' => true, 'number' => '1', 'value' => '300', 'currency' => 'KWD'], ['key' => 'b', 'action' => 'purchase', 'window' => '1d_view', 'is_counted' => false, 'number' => '2', 'value' => '500', 'currency' => 'KWD']]]]]);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-31');

        // Nothing is paid out yet: 300 less 6 is expected.
        $this->assertSame(['ordered' => 'told 300', 'invoiced' => 'told 300', 'paid' => 'told 300', 'given_back' => 'none', 'paid_out' => 'expected 294', 'claimed' => 'claimed 300'], $this->words($this->sale($this->ours, $this->at['store'], '1001')));

        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-14', [['charge', 'p-1', '300', '6']], ['reference' => 'PAY2026']);
        $this->reconciled($this->ours, '2026-05-14', '2026-05-14');
        $this->assertSame('expected 294', $this->words($this->sale($this->ours, $this->at['store'], '1001'))['paid_out']);

        $this->moved($this->at['bank'], 'm-1', '294', '2026-05-16', 'PAY2026');
        $this->reconciled($this->ours, '2026-05-16', '2026-05-16');
        $this->assertSame('seen 294', $this->words($this->sale($this->ours, $this->at['store'], '1001'))['paid_out']);
        $this->assertSame([(string) $invoice->odoo_id], array_column($this->sale($this->ours, $this->at['store'], '1001')->invoiced->of, 'key'));
    }

    #[Test]
    public function an_order_two_shops_tell_of_is_counted_where_the_figure_counts_it_and_paid_once(): void
    {
        $this->ordered($this->at['storeTwo'], '1001', '300', '2026-05-10', ['refs' => ['marketplace' => 'M-9']]);
        $this->ordered($this->at['store'], 'M-9', '300', '2026-05-10');
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['order_number' => 'M-9', 'refunded' => '40', 'fee' => '6']);
        $this->look($this->ours, 'order');
        $this->reconciled($this->ours, '2026-05-01', '2026-05-31');

        foreach ([['store', 'M-9'], ['storeTwo', '1001']] as [$at, $key]) {
            $sale = $this->sale($this->ours, $this->at[$at], $key);
            $this->assertSame(['1001', ['M-9'], '300.000000', 'told 300', 'told 40'], [$sale->order->key, array_column($sale->same, 'key'), $sale->ordered->amount(), $this->words($sale)['paid'], $this->words($sale)['given_back']]);
        }

        $this->everythingIsReadSince('2026-01-01');
        $this->assertSame('300.000', self::inShort($this->told(['store_sales'], $this->ours)->totals['store_sales']));

        // The one that was counted was cancelled, and the sale stands where it was not.
        $this->ordered($this->at['storeTwo'], '1001', '300', '2026-05-10', ['refs' => ['marketplace' => 'M-9'], 'state' => 'cancelled', 'seen_at' => '2026-05-11T08:00:00Z']);
        $this->assertSame('M-9', $this->sale($this->ours, $this->at['storeTwo'], '1001')->order->key);
        $this->assertSame('300.000', self::inShort($this->told(['store_sales'], $this->ours)->totals['store_sales']));
    }

    #[Test]
    public function an_order_of_the_mirror_alone_has_the_answer_of_the_books_and_a_payment_both_know_is_one(): void
    {
        $books = $this->mirror('ours');
        $order = $books->order('S0002', '2026-05-10', []);
        DB::table('sales_orders')->where('id', $order->id)->update(['client_order_ref' => '1002', 'amount_total' => '80', 'currency_code' => 'KWD']);
        $invoice = $books->invoice('INV/2', '2026-05-12', ['untaxed' => '80']);
        DB::table('invoices')->where('id', $invoice->id)->update(['invoice_origin' => 'S0002', 'amount_residual' => '30']);
        $of = new Reference('order', 'odoo:'.$books->company->odoo_connection_id, (string) $order->odoo_id);
        $ask = fn (): ?Sale => $this->unattended($this->ours, fn (): ?Sale => OneSale::of((int) $this->ours->id, $of));
        $this->assertSame(['told 80', 'told 80', 'told 50'], array_values(array_slice($this->words($ask()), 0, 3)));

        $this->ordered($this->at['store'], '1002', '80', '2026-05-10');
        $this->charged($this->at['gateway'], 'p-2', '80', '2026-05-10', ['order_number' => '1002']);
        $this->look($this->ours, 'order');
        $this->reconciled($this->ours, '2026-05-01', '2026-05-31');
        $sale = $ask();
        $this->assertSame(['1002', 'told 80', 'told 80', 'told 80', 'unknown'], [$sale->order->key, $this->words($sale)['ordered'], $this->words($sale)['invoiced'], $this->words($sale)['paid'], $this->words($sale)['paid_out']]);
        $this->assertNull($this->unattended($this->ownBooks, fn (): ?Sale => OneSale::of((int) $this->ownBooks->id, $of)));
    }

    #[Test]
    public function how_much_hangs_together_is_told_by_number_and_money_and_what_never_could_is_told_apart(): void
    {
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['fee' => '6']);
        $this->charged($this->at['gateway'], 'p-2', '100', '2026-05-11');
        $this->charged($this->at['gateway'], 'p-t', '900', '2026-05-11', ['is_test' => true]);
        $this->charged($this->at['table'], 'p-3', '50', '2026-05-11');
        $this->charged($this->at['gateway'], 'p-4', '20', '2026-05-11', ['currency' => 'SAR']);
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-14', [['charge', 'p-1', '300', '6']]);
        $this->tied($this->ours, '2026-05-01', '2026-05-31');
        $told = $this->unattended($this->ours, fn (): array => Agreed::of((int) $this->ours->id, 'charges', new Span(CarbonImmutable::parse('2026-05-01'), CarbonImmutable::parse('2026-05-31'))));

        $this->assertSame([
            ['KWD', 3, '450.000000', 1, '300.000000', 1, '50.000000', 'source_tells_no_payouts'], ['SAR', 1, '20.000000', 0, '0', 0, '0', null],
        ], array_map(static fn (Agreement $one): array => [$one->currency, $one->count, $one->amount, $one->tied, $one->tiedAmount, $one->cannot, $one->cannotAmount, $one->why], $told));
    }

    private function sale(LegalEntity $company, ConnectSource $source, string $key): Sale
    {
        return $this->unattended($company, static fn (): Sale => OneSale::of((int) $company->id, new Reference('order', 'source:'.$source->id, $key)));
    }

    /** @return array<string, string> */
    private function words(Sale $sale): array
    {
        return array_map(static fn (Word $one): string => trim($one->state.' '.implode(' and ', array_map(static fn (array $amount): string => self::inPlain($amount['amount']), $one->amounts))), $sale->words());
    }
}
