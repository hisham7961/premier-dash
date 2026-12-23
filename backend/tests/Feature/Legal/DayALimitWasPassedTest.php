<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Monitoring\Watch\FilingWatcher;
use App\Domain\Legal\Monitoring\Watch\LimitWatcher;
use App\Domain\Legal\Monitoring\Watch\Look;
use App\Domain\Legal\Monitoring\Watch\Sighting;
use App\Domain\Legal\Obligations\Happening;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Status\MissingFacts;
use App\Domain\Legal\Tax\TaxType;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsTwoEntities;
use Tests\Support\MirroredBooks;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\TestCase;

/**
 * The day a registration limit was passed is read out of the documents, and the last day to register is
 * counted from it by an approved rule or not at all. The limits, the days and the sales are invented.
 */
final class DayALimitWasPassedTest extends TestCase
{
    use HoldsTwoEntities;
    use RefreshDatabase;
    use SupersedesAnApprovedRule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithTwoEntities();
        (new MirroredBooks($this->company, 990_000))->readEverything();
        $this->here->forceFill(['timezone' => 'Asia/Kuwait'])->saveQuietly();
    }

    #[Test]
    public function the_last_day_to_register_is_counted_from_the_day_the_documents_passed_the_limit(): void
    {
        $this->limit(['dated_by' => 'fixture.last_day']);
        $this->sold('600', '2026-03-10');
        $this->sold('500', '2026-06-20');
        $this->sold('50', '2026-08-01');
        $this->night();

        $duty = $this->duty();
        self::assertSame(['yes', '2026-07-20'], [$duty->applicability, $duty->due_on?->toDateString()]);
        // The database keeps the keys of a record in an order of its own.
        self::assertEquals(['code' => Happening::LIMIT_PASSED, 'on' => '2026-06-20'], $duty->applicability_reason['event']);

        $row = $this->row();
        self::assertSame(['2026-06-20', true, '1100.000', null, []], [
            $row['passed']['on'], $row['passed']['is_exact'], $row['passed']['figure']['value'], $row['passed']['limit'], $row['passed']['earlier'],
        ]);
        self::assertSame([(int) $duty->id, '2026-07-20', null], [$row['duty']['id'], $row['duty']['due_on'], $row['duty']['no_date']]);
    }

    #[Test]
    public function one_who_fell_back_and_passed_it_again_is_told_of_both(): void
    {
        $this->limit(['dated_by' => 'fixture.last_day', 'measured_over' => 'quarter']);
        $this->sold('1000', '2026-02-10');
        $this->sold('1000', '2026-11-05');

        $passed = $this->row()['passed'];
        self::assertSame(['2026-11-05', true], [$passed['on'], $passed['is_exact']]);
        self::assertSame([['from' => '2026-02-10', 'to' => '2026-03-31', 'from_is_exact' => true, 'to_is_exact' => true]], $passed['earlier']);
    }

    #[Test]
    public function each_day_is_held_against_the_limit_that_was_the_law_on_it(): void
    {
        $first = $this->limit(['amount' => '2000']);
        $this->sold('1500', '2026-03-01');
        $this->supersedeApprovedRule($first, [
            'amount' => '1000', 'unit' => 'currency:KWD', 'measured_over' => 'rolling_12_months', 'measures' => DealingFigure::SALES_TO_COUNTRY,
        ], effectiveFrom: '2026-06-01');

        $passed = $this->row()['passed'];
        self::assertSame(['2026-06-01', true, '1500.000', null], [$passed['on'], $passed['is_exact'], $passed['figure']['value'], $passed['limit']]);
    }

    #[Test]
    public function where_the_books_do_not_reach_back_the_day_is_open_and_no_last_day_is_counted(): void
    {
        $this->limit(['dated_by' => 'fixture.last_day']);
        $this->sold('1200', '2026-03-01');
        SyncCheckpoint::query()->where('odoo_connection_id', $this->company->odoo_connection_id)
            ->update(['backfill_complete' => false, 'backfill_oldest_date' => '2025-12-01']);
        $this->night();

        // The first day whose twelve months have all been read. It was passed long before.
        $row = $this->row();
        self::assertSame(['2026-11-30', false], [$row['passed']['on'], $row['passed']['is_exact']]);
        self::assertNotNull($row['passed']['because']);
        self::assertSame([null, 'the_day_it_was_passed_is_in_books_not_read_yet'], [$row['duty']['due_on'], $row['duty']['no_date']['code']]);
        self::assertSame(Happening::LIMIT_PASSED_BY, $this->duty()->applicability_reason['event']['code']);
    }

    #[Test]
    public function one_who_is_registered_is_given_no_last_day_and_nothing_is_said_to_be_missing(): void
    {
        $this->limit(['dated_by' => 'fixture.last_day', 'tax' => TaxType::VAT]);
        $this->sold('1200', '2026-06-20');
        $this->registered();
        $this->night();

        $row = $this->row($this->taxClerk());
        self::assertSame(['since' => '2026-07-01'], $row['registered']);
        self::assertSame([null, null], [$row['duty']['due_on'], $row['duty']['no_date']]);
        self::assertSame(MissingFacts::NO_LAST_DAY, $this->duty()->applicability_reason['deadline']);
        self::assertSame([], MissingFacts::of($this->duty()));

        // That it is registered is told where registrations are. The duty is opened by more people than those.
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);

        foreach (['obligations/'.$this->duty()->id, "obligations?companies={$this->company->id}"] as $page) {
            $told = $this->ask($reader, 'GET', $page)->assertOk();
            self::assertStringContainsString(MissingFacts::NO_LAST_DAY, (string) $told->getContent(), $page);
            self::assertStringNotContainsString(MissingFacts::REGISTERED, (string) $told->getContent(), $page);
        }
    }

    /** Nobody looks for the day further back than usual where there is a registration, so the day could give it away as well. */
    #[Test]
    public function whoever_may_not_see_tax_registrations_is_told_the_same_whether_there_is_one_or_not(): void
    {
        config(['premier.legal.look_back_months' => 3]);
        $this->limit(['tax' => TaxType::VAT]);
        $this->sold('9000', '2026-02-10');

        $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], [(int) $this->company->id]);
        $before = $this->page($reader);
        $this->registered();
        $after = $this->page($reader);

        self::assertSame($before, $after);
        self::assertSame(['2026-02-10', true], [$after['thresholds'][0]['passed']['on'], $after['thresholds'][0]['passed']['is_exact']]);
        self::assertNull($after['thresholds'][0]['registered']);
        self::assertStringContainsString('View tax registrations and settings', $after['registrations_withheld']['en']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $after['registrations_withheld']['ar']);

        // Nor is it told to whoever may only open the centre, and it is to whoever may see registrations.
        $visitor = $this->page($this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]));
        self::assertNull($visitor['thresholds'][0]['registered']);
        self::assertNotNull($visitor['registrations_withheld']);
        $clerk = $this->page($this->taxClerk());
        self::assertSame(['since' => '2026-07-01'], $clerk['thresholds'][0]['registered']);
        self::assertFalse($clerk['thresholds'][0]['passed']['is_exact']);
        self::assertNull($clerk['registrations_withheld']);
    }

    /** That a registration ended is told where registrations are. A duty is read by more people than those. */
    #[Test]
    public function a_registration_that_ended_leaves_the_last_day_open_without_saying_that_it_ended(): void
    {
        $this->limit(['dated_by' => 'fixture.last_day', 'tax' => TaxType::VAT]);
        $this->sold('1200', '2026-06-20');
        $this->registered(['status' => 'deregistered', 'effective_to' => '2026-09-30']);
        $this->night();

        $duty = $this->row()['duty'];
        self::assertSame([null, 'its_registrations_leave_the_first_day_open'], [$duty['due_on'], $duty['no_date']['code']]);
        self::assertStringNotContainsString('ended', $duty['no_date']['en']);
        self::assertStringNotContainsString('2026-09-30', (string) json_encode($this->duty()->applicability_reason));
    }

    #[Test]
    public function a_limit_that_names_no_dating_rule_gives_no_day_and_says_so(): void
    {
        $this->limit([]);
        $this->sold('1200', '2026-06-20');
        $this->night();

        $duty = $this->row()['duty'];
        self::assertSame([null, 'the_limit_names_no_dating_rule'], [$duty['due_on'], $duty['no_date']['code']]);
    }

    #[Test]
    public function whoever_may_not_read_the_figure_is_told_neither_the_day_nor_that_there_is_one(): void
    {
        $this->limit(['dated_by' => 'fixture.last_day']);
        $this->sold('1200', '2026-06-20');
        $this->night();

        $row = $this->row($this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]));
        self::assertSame([null, null, null], [$row['passed'], $row['duty'], $row['crossed']]);
    }

    #[Test]
    public function the_notice_names_the_day_and_the_last_day_and_no_return_is_missed_for_it(): void
    {
        $this->limit(['dated_by' => 'fixture.last_day', 'measured_over' => 'calendar_year', 'tax' => TaxType::VAT]);
        $this->sold('1200', '2026-06-20');
        $this->night();

        $look = new Look($this->entity, [(int) $this->company->id], '2026-12-22', '2026-12-01', '2026-12-31');
        $limits = $this->inScope(static fn (): array => app(LimitWatcher::class)->look($look)->found());
        $passed = collect($limits)->sole(static fn (Sighting $one): bool => $one->code === LimitWatcher::PASSED);

        self::assertSame(['2026-06-20', true, '2026-07-20'], [$passed->about[0]['passed_on'], $passed->about[0]['is_exact'], $passed->about[0]['register_by']]);
        self::assertFigureNowhere('1200', $passed->about);

        // Measured over a year, and still no return of that year.
        $filings = $this->inScope(static fn (): array => app(FilingWatcher::class)->look($look)->found());
        self::assertSame(0, array_sum(array_map(static fn (Sighting $one): int => $one->count(), $filings)));
        self::assertSame(1, $this->inScope(static fn (): int => LegalObligation::query()->count()));
        self::assertSame(0, $this->inScope(static fn (): int => LegalObligation::query()->exceptToRegister()->count()));
    }

    // ------------------------------------------------------------------ helpers

    /**
     * An invented limit on what is sold at home, and the invented rule that counts from it.
     *
     * @param  array<string, string>  $more
     */
    private function limit(array $more, string $effectiveFrom = '2026-01-01'): LegalRuleVersion
    {
        $this->approvedRule(
            $this->here, RuleOutcome::DUE_DATE, ['anchor' => 'event_date', 'offset_days' => 30],
            key: 'fixture.last_day', packCode: 'FIX.limit', effectiveFrom: $effectiveFrom, publish: false,
        );

        return $this->approvedRule($this->here, RuleOutcome::REGISTRATION_THRESHOLD, [
            'amount' => '1000', 'unit' => 'currency:KWD', 'measured_over' => 'rolling_12_months', 'measures' => DealingFigure::SALES_TO_COUNTRY, ...$more,
        ], key: 'fixture.registration', packCode: 'FIX.limit', effectiveFrom: $effectiveFrom);
    }

    private function sold(string $amount, string $on): void
    {
        $this->document($this->party('KW'), $on, 'out_invoice', [
            'amount_untaxed' => $amount, 'amount_total' => $amount, 'amount_untaxed_signed' => $amount, 'currency_code' => 'KWD',
        ]);
    }

    /** @param  array<string, string>  $more */
    private function registered(array $more = []): void
    {
        LegalEntityRegistration::query()->withoutLegalEntityScope()->create($more + [
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->here->id, 'kind' => 'vat', 'number' => 'EXAMPLE-1',
            'status' => 'active', 'provenance' => 'asserted', 'effective_from' => '2026-07-01',
        ]);
    }

    /** Reads the figures and the registrations beside them. */
    private function taxClerk(): User
    {
        return $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::TAX_VIEW_REGISTRATIONS], [(int) $this->company->id]);
    }

    private function night(): void
    {
        $this->inScope(fn () => app(ObligationEngine::class)->evaluateEntity($this->entity->refresh(), CarbonImmutable::parse('2026-12-22')));
    }

    private function duty(): LegalObligation
    {
        return $this->inScope(static fn (): LegalObligation => LegalObligation::query()->where('obligation_key', 'like', '%fixture.registration%')->sole());
    }

    /** @return array<string, mixed> the limit as the page is given it */
    private function row(?User $as = null): array
    {
        return $this->page($as ?? $this->both)['thresholds'][0];
    }

    /** @return array<string, mixed> what the page of limits is given */
    private function page(User $as): array
    {
        return $this->ask($as, 'GET', "entities/{$this->entity->id}/thresholds?companies={$this->company->id}")
            ->assertOk()->json('data');
    }

    private function inScope(callable $ask): mixed
    {
        return app(LegalEntityContext::class)->runOnly((int) $this->entity->id, $ask);
    }
}
