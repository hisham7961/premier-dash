<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Exchange\PublishedRates;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Money\MissingExchangeRateException;
use App\Models\Company;
use App\Models\CurrencyRate;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalExchangeRateList;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksAScenario;
use Tests\Support\KeepsBooks;
use Tests\Support\PublishesExchangeRates;
use Tests\TestCase;

/**
 * The exchange rates an authority itself publishes: recorded from its paper, said yes to, and used where a rule asks for them.
 *
 * Every place, rate and amount is invented. The books hold a rate of their own for the same day, which is
 * another one, so a figure worked out at the wrong rate is seen at once.
 */
final class PublishedExchangeRatesTest extends TestCase
{
    use AsksAScenario, KeepsBooks, PublishesExchangeRates, RefreshDatabase;

    private const FROM = '2026-01-01';

    private const TO = '2026-03-31';

    private User $owner;

    private Company $company;

    private Jurisdiction $home;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-04-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->owner = $this->userWith([], [], true);
        $this->home = $this->place('ZZ', 'Fixtureland');
        $this->entity = $this->entityIn('Invented Entity', $this->home, (int) $this->company->id, 'KWD');
        $this->entity->update(['formation_date' => self::FROM]);
        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-04-09 22:00:00');

        // What the books say a dinar bought that day: 0.3077 of it for a dollar, and not what the authority says.
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 71_001, 'company_id' => null,
            'currency_code' => 'USD', 'base_currency_code' => 'KWD', 'rate' => '3.250000', 'inverse_rate' => '0.307692307692',
            'rate_date' => '2026-02-10', 'source' => 'odoo', 'synced_at' => now(),
        ]);
    }

    #[Test]
    public function a_list_is_recorded_from_a_text_said_yes_to_and_used_and_each_step_is_on_the_trail(): void
    {
        $this->soldInDollarsAndInDinars();
        $this->taxed('authority_published');

        // Nobody recorded what the authority publishes. The rate of the books does not stand in for it.
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $this->line('sales:0')['reason']);

        $list = $this->recorded($this->owner, $this->home, [self::rateOf('100 usd', '30.75 KWD', '2026-02-01', '2026-02-28')])
            ->assertCreated()
            ->assertJsonPath('data.state.code', LegalExchangeRateList::PROPOSED)
            ->assertJsonPath('data.rates.0.said.en', '100 USD = 30.75 KWD from 1 February 2026 to 28 February 2026')
            ->assertJsonPath('data.source_locator', 'Table 2')
            ->assertJsonPath('data.recorded_by', $this->owner->name)
            ->json('data.id');

        // Recorded is not in use.
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $this->line('sales:0')['reason']);

        $this->act($list, 'approve', ['note' => 'Read twice.'])
            ->assertOk()
            ->assertJsonPath('data.state.code', LegalExchangeRateList::APPROVED)
            ->assertJsonPath('data.decision_note', 'Read twice.');

        // 1,000 dollars are 307.500 of the books, and 500.000 more were sold in it: a tenth of 807.500.
        self::assertSame(['80.750', 'KWD'], [$this->line('output_tax')['value'], $this->line('output_tax')['currency']]);

        $this->act($list, 'withdraw', ['reason' => 'It was the table of another month.'])
            ->assertOk()
            ->assertJsonPath('data.state.code', LegalExchangeRateList::WITHDRAWN)
            ->assertJsonPath('data.withdrawn_because', 'It was the table of another month.');
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $this->line('sales:0')['reason']);

        self::assertSame(
            ['legal.exchange_rates.recorded', 'legal.exchange_rates.approved', 'legal.exchange_rates.withdrawn'],
            DB::table('audit_logs')->where('action', 'like', 'legal.exchange_rates.%')->orderBy('id')->pluck('action')->all(),
        );
    }

    #[Test]
    public function what_was_printed_is_refused_where_it_cannot_be_right_and_says_which_line(): void
    {
        $answer = $this->recorded($this->owner, $this->home, [
            self::rateOf('100 USD', '30.75 KWD', '2026-02-01', '2026-02-28'),
            self::rateOf('1 KWD', '3.3 USD', '2026-02-20', '2026-02-10'),
            self::rateOf('1 USD', '0.31 KWD', '2026-02-15', '2026-02-15'),
            self::rateOf('1 USD', '2 USD', '2026-02-15', '2026-02-15'),
        ])->assertUnprocessable();

        $said = implode(' ', array_column($answer->json('details'), 'en'));
        self::assertStringContainsString('ends before it begins', $said);
        self::assertStringContainsString('two rates', $said);
        self::assertStringContainsString('same currency twice', $said);
        self::assertSame(count($answer->json('details')), count(array_filter(array_column($answer->json('details'), 'ar'))));
        self::assertSame(0, LegalExchangeRateList::query()->count());
    }

    #[Test]
    public function a_text_nobody_accepted_or_compared_carries_no_rate(): void
    {
        $compared = $this->acceptedSourceText();
        $source = $compared->source->replicate()->fill(['url' => 'https://tax.example.gov/fixture/not-compared']);
        $source->save();
        $text = $compared->replicate()->fill(['legal_source_id' => $source->id, 'verification_state' => LegalSourceVersion::UNVERIFIED]);
        $text->save();

        $list = $this->recorded($this->owner, $this->home, [self::rateOf('100 USD', '30.75 KWD', '2026-02-01', '2026-02-28')], (int) $text->id)
            ->assertCreated()->assertJsonPath('data.text.was_compared', false)->json('data.id');
        $this->act($list, 'approve')->assertUnprocessable()
            ->assertJsonPath('details.0.en', 'Nobody has compared the text these rates were read from with the original. Compare it on the page of its source first.');

        self::assertSame(LegalExchangeRateList::PROPOSED, LegalExchangeRateList::query()->findOrFail($list)->state);
    }

    #[Test]
    public function one_place_has_one_standing_rate_for_a_pair_and_a_day_and_a_decided_list_stays_as_it_was(): void
    {
        $this->published($this->owner, $this->home, [self::rateOf('100 USD', '30.75 KWD', '2026-02-01', '2026-02-28')]);
        $second = $this->recorded($this->owner, $this->home, [self::rateOf('1 KWD', '3.3 USD', '2026-02-28', '2026-03-31')])->json('data.id');

        // The same two currencies written the other way round are the same pair.
        $this->act($second, 'approve')->assertUnprocessable()
            ->assertJsonPath('details.0.en', 'Another list in use has a rate of KWD and USD for 28 February 2026. Take that list back first, or leave the day out of this one.');

        // While it waits it may be corrected, and then it no longer meets the first.
        $this->callAs($this->owner, 'PUT', $this->address($second), [
            'legal_source_version_id' => $this->acceptedSourceText()->id, 'rates' => [self::rateOf('1 KWD', '3.3 USD', '2026-03-01', '2026-03-31')],
        ])->assertOk();
        $this->act($second, 'approve')->assertOk();

        $this->callAs($this->owner, 'PUT', $this->address($second), [
            'legal_source_version_id' => $this->acceptedSourceText()->id, 'rates' => [self::rateOf('1 KWD', '3.4 USD', '2026-03-01', '2026-03-31')],
        ])->assertUnprocessable();

        $this->expectException(QueryException::class);
        DB::table('legal_exchange_rates')->where('legal_exchange_rate_list_id', $second)->update(['in_amount' => '3.4']);
    }

    #[Test]
    public function a_rate_answers_for_its_own_days_and_its_own_two_currencies_and_for_nothing_else(): void
    {
        $this->published($this->owner, $this->home, [
            self::rateOf('100 USD', '30.75 KWD', '2026-02-10', '2026-02-10'),
            self::rateOf('1 AED', '0.0838 KWD', '2026-02-10', '2026-02-10'),
        ]);
        $rates = PublishedRates::of($this->home);
        $day = static fn (string $on): CarbonImmutable => CarbonImmutable::parse($on);

        self::assertSame('307.50', $rates->convertRaw('1000', 'USD', 'KWD', $day('2026-02-10'))->rounded(2)->toDecimalString());
        self::assertSame('1000.00', $rates->convertRaw('307.5', 'KWD', 'USD', $day('2026-02-10'))->rounded(2)->toDecimalString());

        // Not the day after, and not from dollars to dirhams through the dinar, which the authority never said.
        foreach ([['USD', 'KWD', '2026-02-11'], ['USD', 'AED', '2026-02-10']] as [$from, $to, $on]) {
            try {
                $rates->convertRaw('1000', $from, $to, $day($on));
                self::fail("A rate from $from to $to on $on was made up.");
            } catch (MissingExchangeRateException) {
                // As it should be.
            }
        }
    }

    #[Test]
    public function the_rate_of_the_last_day_of_the_period_brings_in_all_of_it_and_a_profit_as_well(): void
    {
        $this->soldInDollarsAndInDinars();
        $this->taxed('authority_period_end');
        $this->pack($this->home, 'corporate_tax', ['profit.rate' => [RuleOutcome::RATE, [
            'rate' => '20', 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME, 'tax_currency' => 'USD', 'conversion_basis' => 'authority_period_end',
        ]]]);
        // A profit is made of what was sold less what it cost: 1,500.000 less 300.000 in the books.
        $this->journalEntry($this->company, '2026-02-12', [['5000', '300', '0'], ['1200', '0', '300']]);

        // February is published and the last day of March is not.
        $this->published($this->owner, $this->home, [self::rateOf('100 USD', '30.75 KWD', '2026-02-01', '2026-02-28')]);
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $this->line('sales:0')['reason']);
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $this->line('tax_on_profit', 'corporate_tax')['reason']);

        $this->published($this->owner, $this->home, [self::rateOf('100 USD', '30 KWD', '2026-03-31', '2026-03-31')]);

        // 1,000 dollars at 0.30 are 300.000, and a tenth of 800.000 is 80.000.
        self::assertSame('80.000', $this->line('output_tax')['value']);
        // The profit of the books at the same rate: 1,200.000 are 4,000 dollars, and a fifth of them is 800.
        self::assertSame(['800.00', 'USD'], [$this->line('tax_on_profit', 'corporate_tax')['value'], $this->line('tax_on_profit', 'corporate_tax')['currency']]);
    }

    #[Test]
    public function a_place_takes_the_rates_of_the_place_it_belongs_to_until_it_has_its_own(): void
    {
        $union = Jurisdiction::query()->create([
            'code' => 'ZB', 'country_code' => 'ZB', 'level' => 'economic_bloc', 'name' => 'Fixture Union', 'name_ar' => 'Fixture Union', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $this->home->update(['parent_id' => $union->id]);
        $this->soldInDollarsAndInDinars();
        $this->taxed('authority_published');

        $this->published($this->owner, $union, [self::rateOf('100 USD', '30 KWD', '2026-02-01', '2026-02-28')]);
        self::assertSame('80.000', $this->line('output_tax')['value']);

        $this->published($this->owner, $this->home, [self::rateOf('100 USD', '31 KWD', '2026-02-10', '2026-02-10')]);
        self::assertSame('81.000', $this->line('output_tax')['value']);
    }

    #[Test]
    public function who_may_record_and_who_may_say_yes_are_two_permissions_and_the_law_is_read_by_all(): void
    {
        $companies = [(int) $this->company->id];
        $reader = $this->userWith([Permissions::LEGAL_VIEW], $companies);
        $keeper = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS], $companies);
        $approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES], $companies);
        $rates = [self::rateOf('100 USD', '30.75 KWD', '2026-02-01', '2026-02-28')];

        $this->recorded($reader, $this->home, $rates)->assertForbidden();
        $list = $this->recorded($keeper, $this->home, $rates)->assertCreated()->json('data.id');

        $this->callAs($keeper, 'POST', $this->address($list).'/approve')->assertForbidden();
        // The password is asked for again where a figure is about to change.
        $this->callAs($approver, 'POST', $this->address($list).'/approve', [], freshPassword: false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        $this->callAs($approver, 'POST', $this->address($list).'/approve')->assertOk();

        $this->callAs($reader, 'GET', $this->address())->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.rates.0.of_currency', 'USD')
            ->assertJsonPath('data.0.text.is_accepted', true);

        // Under the page of another place it is not there, whoever asks.
        $elsewhere = $this->place('YY', 'Otherland');
        $this->callAs($this->owner, 'POST', '/api/v1/legal/jurisdictions/'.$elsewhere->id.'/exchange-rates/'.$list.'/withdraw', ['reason' => 'x'])->assertNotFound();
    }

    /** 1,000 dollars and 500 dinars, both on the tenth of February and neither with a tax in the books. */
    private function soldInDollarsAndInDinars(): void
    {
        $abroad = $this->document($this->company, '2026-02-10', '1000.00', '0.00');
        DB::table('invoices')->where('id', $abroad->id)->update(['currency_code' => 'USD']);
        DB::table('invoice_items')->where('invoice_id', $abroad->id)->update(['currency_code' => 'USD']);
        DB::table('invoice_taxes')->where('invoice_id', $abroad->id)->update(['currency_code' => 'USD']);
        $this->document($this->company, '2026-02-10', '500.000', '0.000');
    }

    private function taxed(string $conversion): void
    {
        $this->pack($this->home, 'value_added_tax', ['vat.standard' => [RuleOutcome::RATE, [
            'rate' => '10', 'unit' => 'percent', 'tax' => TaxType::VAT, 'conversion_basis' => $conversion,
        ]]]);
    }

    /** @return array<string, mixed> what one line of how a tax was worked out comes to, or why it does not */
    private function line(string $code, string $kind = 'vat_return'): array
    {
        $answer = $this->callAs($this->owner, 'GET', '/api/v1/legal/entities/'.$this->entity->id.'/tax-working?'.http_build_query([
            'kind' => $kind, 'company_id' => $this->company->id, 'from' => self::FROM, 'to' => self::TO,
        ]))->assertOk();

        return collect($answer->json('data.lines'))->firstWhere('key', $code)['amount'];
    }

    private function address(?int $list = null): string
    {
        return '/api/v1/legal/jurisdictions/'.$this->home->id.'/exchange-rates'.($list === null ? '' : '/'.$list);
    }

    /** @param  array<string, string>  $body */
    private function act(int $list, string $act, array $body = []): TestResponse
    {
        return $this->callAs($this->owner, 'POST', $this->address($list).'/'.$act, $body);
    }
}
