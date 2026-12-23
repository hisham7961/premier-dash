<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\FiledTax;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Jurisdiction;
use App\Models\LegalFiling;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Providers\Legal\BooksFilingFigures;
use App\Providers\Legal\TaxBalances;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsReceipts;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * Where the figure for what is due comes from, and when it is due.
 *
 * A return that was handed in says what it says. Where none was, what the approved rules make of the
 * period stands in its place, under another name.
 */
final class TaxBalancesTest extends TestCase
{
    use HoldsReceipts;
    use PreparesFilings;
    use RefreshDatabase;

    private ?LegalRuleVersion $filed = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
    }

    #[Test]
    public function what_a_return_said_when_it_was_handed_in_is_what_is_due(): void
    {
        self::assertSame(['worked_out', '39.000', 'estimated'], $this->dueNow());

        $filing = $this->approvedFiling();
        // Approved here is not handed in anywhere.
        self::assertSame('worked_out', $this->dueNow()[0]);

        $this->handedIn($filing)->assertCreated();
        self::assertSame(['filed', '39.000', 'ok'], $this->dueNow());

        $row = $this->balance();
        self::assertSame([$filing, 'submitted', '2026-12-10', 'FX-REF-77'], [
            $row['filing']['id'], $row['filing']['status'], $row['filing']['submitted_on'], $row['filing']['reference'],
        ]);

        // A sale nobody had read by then arrives. The rules now make more of the month: the return
        // that was handed in still says what it said.
        $this->document($this->company, '2026-11-25', '200.000', '10.000');
        self::assertSame(['filed', '39.000', 'ok'], $this->dueNow());
        self::assertSame('49.000', $this->workedOut($this->jurisdiction));
    }

    /** The amendment says more. Until it is handed in as well, the first return is what is due. */
    #[Test]
    public function an_amendment_takes_the_place_of_the_first_return_once_it_is_handed_in(): void
    {
        $first = $this->approvedFiling();
        $this->handedIn($first)->assertCreated();
        $this->document($this->company, '2026-11-25', '200.000', '10.000');

        $second = (int) $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$first.'/amendments', ['reason' => 'An invoice was posted late.'])
            ->assertCreated()->json('data.id');
        self::assertSame(['filed', '39.000', $first], [$this->balance()['basis'], $this->balance()['due']['value'], $this->balance()['filing']['id']]);

        // Written straight to the register: how an amendment is reviewed is tested where it is done.
        $this->made($second)->assertCreated();
        $document = DB::table('legal_filing_artifacts')->where('legal_filing_id', $second)->first();
        DB::table('legal_filing_submissions')->insert([
            'legal_filing_id' => $second, 'company_id' => $document->company_id, 'legal_entity_id' => $document->legal_entity_id, 'artifact_id' => $document->id,
            'channel' => 'manual', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('legal_filings')->where('id', $second)->update(['status' => LegalFiling::SUBMITTED]);

        self::assertSame([$second], array_map(
            static fn (array $filed): int => (int) $filed['filing']->id,
            FiledTax::of($this->entity, (int) $this->company->id, '2026-11-01', '2026-11-30'),
        ));
        self::assertSame(['filed', '49.000', $second], [$this->balance()['basis'], $this->balance()['due']['value'], $this->balance()['filing']['id']]);
    }

    #[Test]
    public function a_balance_on_a_return_that_was_paid_is_a_figure_and_not_an_estimate(): void
    {
        $this->handedIn($this->approvedFiling())->assertCreated();
        $this->callAs($this->owner, 'POST', '/api/v1/legal/entities/'.$this->entity->id.'/tax-payments', [
            'company_id' => $this->company->id, 'jurisdiction_id' => $this->jurisdiction->id, 'authority_id' => $this->authority->id, 'tax' => TaxType::VAT,
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'amount' => '14.000', 'currency' => 'KWD', 'paid_on' => '2026-12-09', 'reference' => 'FIX-1', 'document_id' => $this->receiptOf($this->entity),
        ])->assertCreated();

        $outstanding = $this->balance()['outstanding'];

        self::assertSame(['ok', '25.000'], [$outstanding['state'], $outstanding['value']]);
    }

    #[Test]
    public function what_a_return_declared_stays_owed_when_the_authority_turns_it_down(): void
    {
        $filing = $this->approvedFiling();
        $this->handedIn($filing)->assertCreated();
        $submission = DB::table('legal_filing_submissions')->value('id');
        $this->callAs($this->owner, 'PUT', self::FILINGS.'/submissions/'.$submission.'/outcome', [
            'outcome' => 'rejected', 'outcome_on' => '2026-12-10', 'source' => 'manual_entry', 'outcome_reason' => 'The number of the business is wrong.',
        ])->assertOk();
        self::assertSame(LegalFiling::REJECTED, $this->statusOf($filing));

        // Turned down, it is as if it had not been handed in. What it says is due is due all the same.
        self::assertSame(['filed', '39.000', 'ok'], $this->dueNow());
        self::assertSame([$filing, true, 'recorded_liability'], [$this->balance()['filing']['id'], $this->balance()['turned_down'], $this->balance()['kind']['key']]);
    }

    /** A return that asks money back is settled by nothing: the money is on its way until it is on record as received. */
    #[Test]
    public function what_a_return_asks_back_is_told_apart_from_what_is_settled(): void
    {
        $this->document($this->company, '2026-11-20', '2500.000', '125.000', 'in_invoice');
        $this->handedIn($this->approvedFiling())->assertCreated();

        $row = $this->balance();
        self::assertSame(['filed', '-11.000', 'owed_back', 'مستحق استرداده ولم يُستلم'], [$row['basis'], $row['outstanding']['value'], $row['kind']['key'], $row['kind']['label_ar']]);
    }

    /** The duty says when. Where the return names its tax, a period nobody touched has a due day too. */
    #[Test]
    public function the_day_it_is_due_is_the_duty_s_own(): void
    {
        self::assertNull($this->balance()['due_on']);

        $this->dutyNamesItsTax($this->duty, '2026-12-28');
        $this->dutyNamesItsTax($this->dutyIn($this->jurisdiction, from: '2026-12-01', to: '2026-12-31'), '2027-01-28');

        self::assertSame('2026-12-28', $this->balance()['due_on']);

        // Asked for two months, each has its own row and its own day, and there is no third for both.
        $rows = collect($this->balances('2026-11-01', '2026-12-31'))->where('tax', TaxType::VAT)->values();
        self::assertSame([['2026-11-01', '2026-12-28'], ['2026-12-01', '2027-01-28']], $rows->map(
            static fn (array $row): array => [$row['period']['from'], $row['due_on']],
        )->all());
    }

    /** Two states tax the same sales apart, and a return is handed to one of them. */
    #[Test]
    public function a_state_is_owed_its_own_tax_and_not_its_neighbours(): void
    {
        $states = [];

        foreach ([['ZZ-N', 'Northern State', 'ولاية الشمال', '4'], ['ZZ-S', 'Southern State', 'ولاية الجنوب', '6']] as [$code, $name, $nameAr, $rate]) {
            $states[$code] = $this->placeCalled($code, 'state', $name, $nameAr, $this->jurisdiction);
            $this->approvedRule($states[$code], RuleOutcome::RATE, ['rate' => $rate, 'unit' => 'percent', 'tax' => TaxType::SALES],
                key: 'sales.standard', packCode: 'FIX.sales.'.strtolower(substr($code, -1)), topic: 'sales_tax');
            $this->soldTo($name, '100.000');
        }

        self::assertSame(['4.000', '6.000'], [
            $this->workedOut($states['ZZ-N'], 'sales_tax.sales_tax_due'), $this->workedOut($states['ZZ-S'], 'sales_tax.sales_tax_due'),
        ]);

        $rows = collect($this->balances())->where('tax', TaxType::SALES)->keyBy(static fn (array $row): string => $row['place']['name']);
        self::assertSame(['4.000', '6.000'], [$rows['Northern State']['due']['value'], $rows['Southern State']['due']['value']]);
    }

    #[Test]
    public function what_is_held_back_from_suppliers_is_owed_at_home_once_a_rule_states_a_rate(): void
    {
        $owed = fn (): array => collect($this->balances())->where('tax', TaxType::WITHHOLDING)->values()->all();
        $this->boughtFrom('YY', '300.000');
        self::assertSame([], $owed());

        $this->approvedRule($this->jurisdiction, RuleOutcome::RATE, ['unit' => 'percent', 'rate' => '10', 'tax' => TaxType::WITHHOLDING],
            key: 'withholding.standard', packCode: 'FIX.withholding', topic: 'withholding_tax');
        [$row] = $owed();

        self::assertSame([(int) $this->jurisdiction->id, 'worked_out', '30.000', '30.000'], [
            $row['place']['id'], $row['basis'], $row['due']['value'], $row['outstanding']['value'],
        ]);

        // Handed over to the authority, in part.
        $this->callAs($this->owner, 'POST', '/api/v1/legal/entities/'.$this->entity->id.'/tax-payments', [
            'company_id' => $this->company->id, 'jurisdiction_id' => $this->jurisdiction->id, 'tax' => TaxType::WITHHOLDING,
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'amount' => '12.000', 'currency' => 'KWD', 'paid_on' => '2026-12-09', 'reference' => 'FIX-2', 'document_id' => $this->receiptOf($this->entity),
        ])->assertCreated();

        self::assertSame(['12.000', '18.000'], [$owed()[0]['paid']['value'], $owed()[0]['outstanding']['value']]);
    }

    /** @return iterable<string, array{string}> */
    public static function figuresOfThisCountryAlone(): iterable
    {
        yield 'value added tax' => ['vat_return.net_tax'];
        yield 'withholding' => ['withholding_tax.withholding_due'];
    }

    #[Test]
    #[DataProvider('figuresOfThisCountryAlone')]
    public function another_countrys_return_is_not_given_this_countrys_tax(string $name): void
    {
        $abroad = Jurisdiction::query()->create([
            'code' => 'YY', 'level' => 'country', 'country_code' => 'YY', 'name' => 'Otherland', 'name_ar' => 'بلاد أخرى', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $this->approvedRule($this->jurisdiction, RuleOutcome::RATE, ['unit' => 'percent', 'rate' => '10', 'tax' => TaxType::WITHHOLDING],
            key: 'withholding.standard', packCode: 'FIX.withholding', topic: 'withholding_tax');
        $this->boughtFrom('YY', '300.000');
        self::assertNotNull($this->workedOut($this->jurisdiction, $name));

        app(LegalEntityContext::class)->resolve($this->owner);
        $figure = app(BooksFilingFigures::class)->of([$name], $this->company, '2026-11-01', '2026-11-30', $abroad)['figures'][$name];

        self::assertSame(Unavailable::NO_REGISTRATION_ON_RECORD, $figure->reason);
        self::assertStringContainsString('Otherland', (string) $figure->detail);
        self::assertStringContainsString('بلاد أخرى', (string) $figure->detailAr);
    }

    #[Test]
    public function a_return_that_states_no_figure_for_the_tax_falls_back_and_says_so(): void
    {
        $filing = $this->approvedFiling();
        $this->handedIn($filing)->assertCreated();
        // The same document as if its form had never asked for the net.
        DB::statement('alter table calculation_artifacts disable trigger user');
        DB::statement("update calculation_artifacts set payload = replace(payload, 'vat_return.net_tax', 'vat_return.adjustments') where kind like '%filing%'");
        DB::statement('alter table calculation_artifacts enable trigger user');
        self::assertSame(1, DB::table('calculation_artifacts')->where('kind', 'like', '%filing%')->where('payload', 'like', '%vat_return.adjustments%')->count());

        // What it is a return of is then the duty's to say, and nobody has.
        self::assertSame([TaxBalances::WORKED_OUT, null], [$this->balance()['basis'], $this->balance()['filing']]);

        $this->dutyNamesItsTax($this->duty, '2026-12-28');
        $row = $this->balance();

        self::assertSame([TaxBalances::WORKED_OUT, '39.000', $filing], [$row['basis'], $row['due']['value'], $row['filing']['id']]);
    }

    // ------------------------------------------------------------------ helpers

    private function dutyNamesItsTax(LegalObligation $duty, string $due): void
    {
        $this->filed ??= $this->approvedRule($this->jurisdiction, RuleOutcome::FILING_REQUIREMENT, [
            'form' => 'FX-1', 'frequency' => 'month', 'tax' => TaxType::VAT,
        ], key: 'vat.return', packCode: 'FIX.filing', topic: 'governance_and_filings');

        DB::table('legal_obligations')->where('id', $duty->id)->update([
            'determined_rule_version_id' => $this->filed->id, 'due_rule_version_id' => $this->filed->id, 'due_on' => $due, 'due_timezone' => 'Asia/Kuwait',
        ]);
    }

    /** @return array{0: string, 1: ?string, 2: string} */
    private function dueNow(): array
    {
        $row = $this->balance();

        return [$row['basis'], $row['due']['value'], $row['due']['state']];
    }

    /** @return array<string, mixed> */
    private function balance(): array
    {
        $rows = collect($this->balances())->where('tax', TaxType::VAT)->values();
        self::assertCount(1, $rows);

        return $rows[0];
    }

    /** @return list<array<string, mixed>> */
    private function balances(string $from = '2026-11-01', string $to = '2026-11-30'): array
    {
        return $this->callAs($this->owner, 'GET', '/api/v1/legal/entities/'.$this->entity->id.'/tax-settlements?company_id='.$this->company->id.'&from='.$from.'&to='.$to)
            ->assertOk()->json('data.balances');
    }

    private function workedOut(Jurisdiction $place, string $name = 'vat_return.net_tax'): ?string
    {
        app(LegalEntityContext::class)->resolve($this->owner);

        return app(BooksFilingFigures::class)->of([$name], $this->company, '2026-11-01', '2026-11-30', $place)['figures'][$name]->money()?->toResponseString();
    }

    /** A supplier's document, signed as Odoo signs one: what is payable is negative. */
    private function boughtFrom(string $country, string $amount): void
    {
        $invoice = $this->document($this->company, '2026-11-15', $amount, '0.000', 'in_invoice');
        $partner = (int) DB::table('partners')->max('odoo_id') + 1;
        DB::table('partners')->insert([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => $partner, 'name' => 'Fixture supplier '.$partner,
            'country_code' => $country, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('invoices')->where('id', $invoice->id)->update([
            'partner_odoo_id' => $partner, 'commercial_partner_odoo_id' => $partner, 'amount_untaxed_signed' => '-'.$amount,
        ]);
    }

    private function soldTo(string $state, string $amount): void
    {
        $invoice = $this->document($this->company, '2026-11-15', $amount, '0.000');
        $partner = (int) DB::table('partners')->max('odoo_id') + 1;
        DB::table('partners')->insert([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => $partner, 'name' => 'Fixture customer '.$partner,
            'country_code' => 'ZZ', 'state_name' => $state, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('invoices')->where('id', $invoice->id ?? $invoice)->update(['partner_odoo_id' => $partner, 'commercial_partner_odoo_id' => $partner]);
    }
}
