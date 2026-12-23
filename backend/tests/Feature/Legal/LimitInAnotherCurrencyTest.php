<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\ThresholdPosition;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Models\Company;
use App\Models\CurrencyRate;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksAScenario;
use Tests\Support\KeepsBooks;
use Tests\Support\PublishesExchangeRates;
use Tests\TestCase;

/**
 * A registration limit written in another currency than the books are kept in.
 *
 * The rule says at which day's exchange rate the two are compared, and whose. Every rate and amount is
 * invented. In the books: 20,000.000 sold on 10 March and 15,000.000 on 20 November. One dinar was 12 of
 * the other currency on the first day, 11 on the second, 10.5 on 30 June and 10 yesterday, so that each
 * way of comparing gives a figure of its own.
 */
final class LimitInAnotherCurrencyTest extends TestCase
{
    use AsksAScenario, KeepsBooks, PublishesExchangeRates, RefreshDatabase;

    private User $owner;

    private Company $company;

    private Jurisdiction $home;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-01-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->owner = $this->userWith([], [], true);
        $this->home = $this->place('ZZ', 'Fixtureland');
        $this->entity = $this->entityIn('Invented Entity', $this->home, (int) $this->company->id, 'KWD');
        $this->entity->update(['formation_date' => '2026-01-01']);
        $this->openBook($this->company);
        $this->booksRead($this->company, '2027-01-10 05:50:00');

        $this->oneDinarWas(['2026-03-10' => '12', '2026-11-20' => '11', '2026-06-30' => '10.5', '2027-01-09' => '10']);

        $this->document($this->company, '2026-03-10', '20000.000', '0.000');
        $this->document($this->company, '2026-11-20', '15000.000', '0.000');
        $this->contextFor($this->owner);
        app(LegalEntityContext::class)->resolve($this->owner);
    }

    /** @return iterable<string, array{array<string, string>, string, bool, string}> */
    public static function atTheRatesOfTheBooks(): iterable
    {
        // 20,000 at 12 and 15,000 at 11, each at the rate of its own day.
        yield 'each sale at the rate of its day' => [['conversion_basis' => 'transaction_date'], '405000.00', true, 'at the exchange rate of its own day'];
        // All 35,000 at the rate of the last day looked at.
        yield 'all of it at the rate of the last day' => [['conversion_basis' => 'period_end'], '350000.00', false, 'the last day of the period'];
        // All 35,000 at the rate of the day the law names, whatever has become of it since.
        yield 'all of it at the rate of a day the law names' => [['conversion_basis' => 'named_day', 'conversion_day' => '2026-06-30'], '367500.00', false, 'the exchange rate of 30 June 2026'];
    }

    /** @param  array<string, string>  $says */
    #[Test]
    #[DataProvider('atTheRatesOfTheBooks')]
    public function the_books_are_brought_into_the_currency_of_the_limit_at_the_rate_its_rule_names(array $says, string $comesTo, bool $isPassed, string $how): void
    {
        $this->limits(['the.limit' => $says]);

        $row = $this->stand();

        self::assertSame([$comesTo, 'AED'], [$row['figure']->money()?->toResponseString(), $row['figure']->money()?->currency]);
        self::assertSame($isPassed, $row['crossed']);
        self::assertStringContainsString($how, $row['converted']['en']);
        self::assertNotSame('', $row['converted']['ar']);
        self::assertSame('currency:AED', $row['unit']);
    }

    #[Test]
    public function without_a_rate_in_the_rule_nothing_is_compared_and_the_page_says_what_is_missing(): void
    {
        $this->limits(['the.limit' => []]);

        $row = $this->stand();

        self::assertNull($row['crossed']);
        self::assertNull($row['converted']);
        self::assertSame('35000.000', $row['figure']->money()?->toResponseString());
        self::assertStringContainsString('does not say at which day\'s exchange rate', (string) $row['reason']);
    }

    #[Test]
    public function the_rates_an_authority_publishes_are_taken_where_the_rule_asks_for_them_and_no_other_stands_in(): void
    {
        $this->limits([
            'by.day' => ['conversion_basis' => 'authority_published'],
            'by.named.day' => ['conversion_basis' => 'authority_named_day', 'conversion_day' => '2026-06-30'],
        ]);

        // The books have a rate for each of these days, and it is not the one the law means.
        foreach (['by.day', 'by.named.day'] as $rule) {
            self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $this->stand($rule)['figure']->reason);
            self::assertStringContainsString('the exchange rates the authority publishes', (string) $this->stand($rule)['reason']);
        }

        $this->published($this->owner, $this->home, [
            self::rateOf('100 KWD', '1250 AED', '2026-03-01', '2026-03-31'),
            self::rateOf('1 KWD', '11.5 AED', '2026-06-30', '2026-06-30'),
        ]);

        // One of the two sales is on a day nobody published yet, so their sum is still not known.
        self::assertNull($this->stand('by.day')['crossed']);
        self::assertStringContainsString('20 November 2026', (string) $this->stand('by.day')['reason']);
        self::assertSame(['402500.00', true], [$this->stand('by.named.day')['figure']->money()?->toResponseString(), $this->stand('by.named.day')['crossed']]);
        self::assertSame('11.5', rtrim((string) $this->stand('by.named.day')['converted']['rates'][0]['rate'], '0'));

        $this->published($this->owner, $this->home, [self::rateOf('1 KWD', '10.25 AED', '2026-11-01', '2026-11-30')]);

        // 20,000 at 12.5 and 15,000 at 10.25.
        self::assertSame(['403750.00', true], [$this->stand('by.day')['figure']->money()?->toResponseString(), $this->stand('by.day')['crossed']]);
    }

    #[Test]
    public function the_duty_is_decided_on_the_figure_the_page_shows(): void
    {
        $this->limits([
            'is.passed' => ['conversion_basis' => 'transaction_date'],
            'not.passed' => ['conversion_basis' => 'named_day', 'conversion_day' => '2026-06-30'],
            'was.passed' => ['conversion_basis' => 'period_end'],
            'says.nothing' => [],
        ], [
            ['compare' => ['input' => 'turnover', 'op' => '>=', 'value' => '375000']],
            ['turnover' => [
                'type' => RuleInputs::DECIMAL, 'unit' => 'currency:AED', 'source' => RuleInputs::FROM_DERIVED,
                'derived_key' => DerivedFigure::TURNOVER, 'period' => 'rolling_12_months',
            ]],
        ]);

        app(ObligationEngine::class)->evaluateEntity($this->entity, CarbonImmutable::parse('2027-01-10'));
        $answers = LegalObligation::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->entity->id)->pluck('applicability', 'obligation_key')->all();

        self::assertSame('yes', $answers['value_added_tax:is.passed']);
        self::assertSame('no', $answers['value_added_tax:not.passed']);
        // Over it from November on, and under it since the rate of yesterday. No rule says that this ends the duty.
        self::assertSame('unknown', $answers['value_added_tax:was.passed']);
        self::assertSame('unknown', $answers['value_added_tax:says.nothing']);
    }

    #[Test]
    public function the_day_a_limit_was_passed_is_found_at_the_rate_its_rule_names(): void
    {
        $this->limits([
            'by.day' => ['conversion_basis' => 'transaction_date'],
            'by.last.day' => ['conversion_basis' => 'period_end'],
            'by.named.day' => ['conversion_basis' => 'named_day', 'conversion_day' => '2026-06-30'],
            'says.nothing' => [],
        ]);
        // The books take no rate that is more than a month old, so the days around it need one of their own.
        $this->oneDinarWas(['2026-11-19' => '10.5', '2026-12-20' => '11']);

        $position = app(LegalEntityContext::class)->runOnly((int) $this->entity->id, fn (): array => (new ThresholdPosition)->for($this->entity, CarbonImmutable::parse('2027-01-10'), sinceWhen: true));
        $passed = collect($position['thresholds'])->keyBy('rule_key')->map(static fn (array $row): array => (array) $row['passed']);

        // 240,000 in March, and 165,000 more on 20 November.
        self::assertSame(['2026-11-20', true, '405000.00', 'AED'], [
            $passed['by.day']['on'], $passed['by.day']['is_exact'], $passed['by.day']['figure']->money()?->toResponseString(), $passed['by.day']['figure']->money()?->currency,
        ]);
        // At 11 all of it came to 385,000 from that day on. At 10 it has been 350,000 since yesterday.
        self::assertNull($passed['by.last.day']['on']);
        self::assertSame([['from' => '2026-11-20', 'to' => '2027-01-08', 'from_is_exact' => true, 'to_is_exact' => true]], $passed['by.last.day']['earlier']);
        // At 10.5 it never was more than 367,500.
        self::assertSame([null, []], [$passed['by.named.day']['on'], $passed['by.named.day']['earlier']]);
        self::assertSame([null, []], [$passed['says.nothing']['on'], $passed['says.nothing']['earlier']]);
    }

    #[Test]
    public function the_months_ahead_are_drawn_in_the_currency_of_the_limit_and_not_at_all_without_a_rate(): void
    {
        $this->limits(['by.day' => ['conversion_basis' => 'transaction_date'], 'by.last.day' => ['conversion_basis' => 'period_end'], 'says.nothing' => []]);

        $answer = $this->callAs($this->owner, 'GET', '/api/v1/legal/entities/'.$this->entity->id.'/thresholds/forecast?horizon=6&history_months=12')->assertOk();
        $forecasts = collect($answer->json('data.forecasts'))->keyBy('rule_key');

        self::assertSame(['240000', '165000'], array_map(static fn (string $month): string => bcadd((string) $forecasts['by.day']['series'][$month], '0', 0), ['2026-03', '2026-11']));
        self::assertSame(['200000', '150000'], array_map(static fn (string $month): string => bcadd((string) $forecasts['by.last.day']['series'][$month], '0', 0), ['2026-03', '2026-11']));
        self::assertSame('AED', $forecasts['by.day']['coverage']['currency']);
        self::assertStringContainsString('For the months to come, the rate of 10 January 2027 is taken.', $forecasts['by.last.day']['converted']['en']);

        // Dinars were folded towards a limit in dirhams before, and a month was named for it.
        self::assertNull($forecasts['says.nothing']['projection']);
        self::assertNull($forecasts['says.nothing']['crossing']);
        self::assertStringContainsString('does not say at which day\'s exchange rate', (string) $forecasts['says.nothing']['reason']);
    }

    #[Test]
    public function somebody_who_may_not_see_finance_reads_the_limit_and_how_it_is_compared_but_no_rate_and_no_figure(): void
    {
        $this->limits(['the.limit' => ['conversion_basis' => 'named_day', 'conversion_day' => '2026-06-30']]);
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);

        $row = $this->callAs($reader, 'GET', '/api/v1/legal/entities/'.$this->entity->id.'/thresholds')->assertOk()->json('data.thresholds.0');

        self::assertSame(0, bccomp('375000', (string) $row['amount'], 6));
        self::assertSame(Unavailable::NOT_PERMITTED, $row['figure']['reason']);
        self::assertNull($row['crossed']);
        self::assertStringContainsString('30 June 2026', $row['converted']['en']);
        self::assertNull($row['converted']['rates']);
    }

    #[Test]
    public function what_is_supposed_is_brought_in_the_same_way_and_the_day_whose_rate_was_taken_is_named(): void
    {
        $this->limits([
            'by.last.day' => ['conversion_basis' => 'period_end'],
            'by.named.day' => ['conversion_basis' => 'named_day', 'conversion_day' => '2026-06-30'],
            'says.nothing' => [],
        ]);

        $answer = $this->answered($this->planner([(int) $this->company->id]), LegalScenarioType::THRESHOLD_CROSSING, [
            'as_of' => '2027-01-10', 'jurisdiction_ids' => [$this->home->id],
            'supposed_turnover' => '36000', 'supposed_monthly_turnover' => '5000', 'currency' => 'KWD',
        ]);
        $lines = collect($answer['legal_impact'])->where('kind', RuleOutcome::REGISTRATION_THRESHOLD)->keyBy('rule_key');

        // 36,000 at 10 are below 375,000, and at 10.5 they are 378,000.
        self::assertSame([false, '360000.00', '15000.00'], [$lines['by.last.day']['crossed'], $lines['by.last.day']['converted']['amount']['value'], $lines['by.last.day']['headroom']['value']]);
        self::assertSame([true, '378000.00'], [$lines['by.named.day']['crossed'], $lines['by.named.day']['converted']['amount']['value']]);
        // 5,000 a month are 50,000, and the eighth of them passes 375,000.
        self::assertSame('2027-08', $lines['by.last.day']['crossing']['month']);

        self::assertNull($lines['says.nothing']['crossed']);
        self::assertSame(Unavailable::UNITS_DO_NOT_CONVERT, $lines['says.nothing']['unavailable']['reason']);
        self::assertStringContainsString('10 January 2027', implode(' ', array_column($answer['taken_as'], 'en')));
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> */
    public static function whatALimitMaySay(): iterable
    {
        yield 'a day the law names, with the day' => [['conversion_basis' => 'named_day', 'conversion_day' => '2026-06-30'], []];
        yield 'the last day of the period' => [['conversion_basis' => 'period_end'], []];
        yield 'nothing of it' => [[], []];
        yield 'a day the law names, without the day' => [['conversion_basis' => 'authority_named_day'], ['a_named_day_needs_its_date:registration_threshold']];
        yield 'a day beside a rate that has none' => [['conversion_basis' => 'period_end', 'conversion_day' => '2026-06-30'], ['a_date_is_for_a_named_day:registration_threshold']];
        yield 'a day nobody has seen' => [['conversion_basis' => 'named_day', 'conversion_day' => '2026-02-31'], ['not_a_date:conversion_day']];
        yield 'a rate this platform does not know' => [['conversion_basis' => 'the_usual_one'], ['malformed:conversion_basis']];
        yield 'a number of sales' => [
            ['conversion_basis' => 'period_end', 'unit' => 'count', 'measures' => DealingFigure::NUMBER_OF_SALES],
            ['a_number_has_no_exchange_rate:registration_threshold'],
        ];
    }

    /**
     * @param  array<string, mixed>  $says
     * @param  list<string>  $problems
     */
    #[Test]
    #[DataProvider('whatALimitMaySay')]
    public function half_an_exchange_rate_is_refused_before_a_rule_is_written(array $says, array $problems): void
    {
        self::assertSame($problems, RuleOutcome::problemsWith(RuleOutcome::REGISTRATION_THRESHOLD, [
            'amount' => '375000', 'unit' => 'currency:AED', 'measures' => DerivedFigure::TURNOVER, 'measured_over' => 'rolling_12_months', ...$says,
        ]));
    }

    /**
     * Limits of 375,000 on the sales of the last twelve months, each in a rule of its own.
     *
     * @param  array<string, array<string, string>>  $says  what each rule says of the exchange rate, by its key
     * @param  array{0: array<string, mixed>, 1: array<string, mixed>}|array{}  $asks  their condition and what that reads
     */
    private function limits(array $says, array $asks = []): void
    {
        $this->pack($this->home, 'value_added_tax', array_map(static fn (array $of): array => [RuleOutcome::REGISTRATION_THRESHOLD, [
            'amount' => '375000', 'unit' => 'currency:AED', 'measures' => DerivedFigure::TURNOVER, 'measured_over' => 'rolling_12_months', ...$of,
        ], ...$asks], $says));
    }

    /** @param  array<string, string>  $rates  how much of the other currency, by the day the books have it for */
    private function oneDinarWas(array $rates): void
    {
        foreach ($rates as $day => $rate) {
            CurrencyRate::query()->create([
                'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 71_000 + (int) CarbonImmutable::parse($day)->dayOfYear, 'company_id' => null,
                'currency_code' => 'AED', 'base_currency_code' => 'KWD', 'rate' => $rate, 'inverse_rate' => bcdiv('1', $rate, 12),
                'rate_date' => $day, 'source' => 'odoo', 'synced_at' => now(),
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function stand(string $key = 'the.limit'): array
    {
        $position = app(LegalEntityContext::class)->runOnly((int) $this->entity->id, fn (): array => (new ThresholdPosition)->for($this->entity, CarbonImmutable::parse('2027-01-10')));

        return collect($position['thresholds'])->firstWhere('rule_key', $key);
    }
}
