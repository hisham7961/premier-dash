<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Monitoring\Watch\FilingWatcher;
use App\Domain\Legal\Monitoring\Watch\LimitWatcher;
use App\Domain\Legal\Monitoring\Watch\Look;
use App\Domain\Legal\Monitoring\Watch\Sighting;
use App\Domain\Legal\Obligations\Happening;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\ScenarioRecord;
use App\Domain\Legal\Status\EvaluationReplay;
use App\Domain\Legal\Status\MissingFacts;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\WindowOfBooks;
use App\Models\LegalAccountingImport;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalRuleVersion;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsTwoEntities;
use Tests\Support\KeepsBooksByHand;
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
    use KeepsBooksByHand;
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

    /** @return iterable<string, array{Closure(self): void, list<string>, list<string>}> */
    public static function whatBooksCanLack(): iterable
    {
        yield 'lines that were never read' => [static function (self $test): void {
            $test->sold('100', '2026-06-19');
            $test->sold('5000', '2026-06-20', line: false);
            $test->lastRead(null, 'invoice_items', 'invoice_taxes');
        }, [WindowOfBooks::LINES_NEVER_READ, WindowOfBooks::WITHOUT_LINES], ['never been read', ': 1.']];
        yield 'one document whose line is not here' => [static function (self $test): void {
            $test->sold('100', '2026-06-19');
            $test->sold('5000', '2026-06-20', line: false);
        }, [WindowOfBooks::WITHOUT_LINES], [': 1.']];
        yield 'a company nobody has confirmed' => [static function (self $test): void {
            DB::table('legal_entity_companies')->where('company_id', $test->otherCompany->id)
                ->update(['legal_entity_id' => $test->entity->id, 'link_state' => 'proposed', 'verified_by' => null, 'verified_at' => null]);
            $test->sold('600', '2026-06-20');
        }, [WindowOfBooks::NOT_CONFIRMED], ['not confirmed yet: 1.']];
        yield 'everything after the last reading' => [static function (self $test): void {
            $test->sold('600', '2026-06-20');
            $test->lastRead('2026-08-01 00:00:00');
        }, [WindowOfBooks::READ_UP_TO], ['last read on 1 August 2026']];
        yield 'the months before they begin' => [static function (self $test): void {
            $test->entity->forceFill(['formation_date' => '2019-01-01'])->saveQuietly();
            $test->sold('600', '2026-06-20');
            $test->nobodySaidAnything();
        }, [WindowOfBooks::BEGIN_LATER], ['begin on 20 June 2026']];
        yield 'those months and the day it was formed' => [static function (self $test): void {
            $test->sold('600', '2026-06-20');
            $test->nobodySaidAnything();
        }, [WindowOfBooks::BEGIN_AND_NO_FORMATION], ['no formation date is recorded']];
        yield 'any document at all' => [static fn (self $test) => $test->nobodySaidAnything(), [WindowOfBooks::NOTHING_POSTED], ['nothing was ever posted']];
        yield 'two things at once' => [static function (self $test): void {
            $test->sold('600', '2026-06-20');
            $test->lastRead('2026-08-01 00:00:00');
            $test->nobodySaidAnything();
        }, [WindowOfBooks::READ_UP_TO, WindowOfBooks::BEGIN_AND_NO_FORMATION], ['last read on 1 August 2026', 'no formation date is recorded']];
    }

    /**
     * What is under the limit is not said to be under it while the books may not hold all of it.
     *
     * @param  Closure(self): void  $world
     * @param  list<string>  $lacks
     * @param  list<string>  $said
     */
    #[Test]
    #[DataProvider('whatBooksCanLack')]
    public function books_that_lack_something_leave_the_duty_and_the_limit_open_and_say_everything_they_lack(Closure $world, array $lacks, array $said): void
    {
        $this->limitOnTurnover();
        $world($this);
        $this->night();

        $duty = $this->duty();
        self::assertSame('unknown', $duty->applicability);
        self::assertSame($lacks, array_column(array_merge(...array_values($duty->applicability_reason[LegalObligation::BOOKS_LACK])), 'code'));

        $missing = array_values(array_filter(MissingFacts::of($duty), static fn (array $one): bool => in_array($one['why']['code'], WindowOfBooks::CODES, true)));
        self::assertSame($lacks, array_column(array_column($missing, 'why'), 'code'));

        $row = $this->row();
        self::assertSame(['unknown', null, null], [$row['position'], $row['crossed'], $row['headroom']]);

        foreach ($said as $words) {
            self::assertStringContainsString($words, implode(' ', array_column(array_column($missing, 'why'), 'en')));
            self::assertStringContainsString($words, $row['because']);
        }
    }

    #[Test]
    public function a_credit_note_without_its_lines_leaves_what_was_sold_unknown_even_past_the_limit(): void
    {
        $this->limitOnTurnover();
        $this->sold('1200', '2026-03-10');
        $this->sold('300', '2026-06-15', 'out_refund', line: false);
        $this->night();

        self::assertSame('unknown', $this->duty()->applicability);
        self::assertSame(['unknown', null, null], [$this->row()['position'], $this->row()['crossed'], $this->row()['figure']['value']]);
    }

    #[Test]
    public function what_was_sold_past_the_limit_passed_it_whatever_the_books_lack_beside_it(): void
    {
        $this->limitOnTurnover();
        $this->sold('1200', '2026-06-20');
        $this->sold('10', '2026-06-21', line: false);
        $this->nobodySaidAnything();
        $this->night();

        self::assertSame('yes', $this->duty()->applicability);
        self::assertTrue($this->row()['crossed']);
        // It may have been passed on an earlier day, so none is counted from.
        self::assertSame([null, 'the_day_it_was_passed_may_be_before_the_books_begin'], [$this->row()['duty']['due_on'], $this->row()['duty']['no_date']['code']]);
    }

    /** What is supposed on top of a figure that may be more would be held against a limit as if it were all of it. */
    #[Test]
    public function nothing_is_supposed_on_top_of_a_figure_the_books_do_not_hold_whole(): void
    {
        $this->limitOnTurnover();
        $this->sold('600', '2026-06-20');
        $supposed = fn (): Metric => $this->inScope(fn (): Metric => ScenarioRecord::live()->figure($this->entity->refresh(), DerivedFigure::TURNOVER, 'rolling_12_months', CarbonImmutable::parse('2026-12-22')));
        self::assertSame('600.000000', $supposed()->money()?->toDecimalString());

        $this->nobodySaidAnything();
        self::assertSame(Unavailable::DATA_NOT_AVAILABLE, $supposed()->reason);
        self::assertStringContainsString('begin on 20 June 2026', (string) $supposed()->detail);
    }

    #[Test]
    public function the_word_of_a_person_settles_the_months_before_the_books_begin(): void
    {
        $this->limitOnTurnover();
        $this->entity->forceFill(['formation_date' => '2025-10-15'])->saveQuietly();
        $this->sold('600', '2026-06-20');
        $this->nobodySaidAnything();
        $say = fn (string $from, string $until): TestResponse => $this->ask($this->both, 'POST', "entities/{$this->entity->id}/books/quiet-months", [
            'from' => $from, 'until' => $until, 'source_note' => 'Said by its owner',
        ]);

        // The page offers the months before them and the one they begin in, and no other.
        $offered = $this->ask($this->both, 'GET', "entities/{$this->entity->id}/books/months")->assertOk()->json('meta.before_books');
        self::assertSame(['2026-06', '2025-10', 9], [$offered[0], end($offered), count($offered)]);

        // A month later than the one they begin in has documents of its own to speak for it.
        self::assertStringContainsString('booked', (string) $say('2025-10', '2026-07')->assertUnprocessable()->getContent());

        $this->counted($say('2025-10', '2026-05'), $this->both);
        self::assertStringContainsString('begin on 20 June 2026', $this->row()['because'], 'the nineteen days before the first document are still open');

        $this->counted($say('2026-06', '2026-06'), $this->both);
        $this->night();
        self::assertSame(['no', 'below', false], [$this->duty()->applicability, $this->row()['position'], $this->row()['crossed']]);
        // Its books are the ones on Odoo, as before.
        self::assertSame('600.000', $this->row()['figure']['value']);
    }

    // ------------------------------------------------------------------ passed, and left again

    #[Test]
    public function the_time_to_register_counts_from_the_first_passing_that_no_registration_followed(): void
    {
        $this->limitOnTurnover();
        $this->sold('1200', '2026-03-10');
        $this->sold('300', '2026-06-15', 'out_refund');
        $this->sold('200', '2026-11-20');
        $this->night();

        $duty = $this->duty();
        self::assertSame(['yes', '2026-04-09'], [$duty->applicability, $duty->due_on?->toDateString()]);
        self::assertEquals(['code' => Happening::LIMIT_PASSED, 'on' => '2026-03-10', 'again_on' => '2026-11-20'], $duty->applicability_reason['event']);
        self::assertStringContainsString('20 November 2026', (string) $duty->cameFrom()['en']);

        $passed = $this->row($this->taxClerk())['passed'];
        self::assertSame(['2026-11-20', '2026-03-10', '2026-06-14'], [$passed['on'], $passed['asks']['on'], $passed['asks']['ended_on']]);
        self::assertSame('2026-03-10', $this->watched()['passed_on']);

        // A registration on the way answers the first of them, and it ended before the second.
        $this->registered(['effective_from' => '2026-04-01', 'effective_to' => '2026-10-31', 'status' => 'deregistered']);
        $this->night();
        self::assertSame(['2026-12-20', '2026-11-20'], [$this->duty()->due_on?->toDateString(), $this->duty()->applicability_reason['event']['on']]);
        self::assertNull($this->row($this->taxClerk())['passed']['asks']);
    }

    #[Test]
    public function one_who_fell_back_before_registering_keeps_an_open_duty_until_something_answers_it(): void
    {
        $limit = $this->limitOnTurnover();
        $this->sold('1200', '2026-03-10');
        $this->sold('300', '2026-06-15', 'out_refund');
        $this->night();

        $duty = $this->duty();
        self::assertSame(['unknown', '2026-04-09', '2026-03-10'], [$duty->applicability, $duty->due_on?->toDateString(), $duty->applicability_reason['event']['on']]);
        self::assertSame([ObligationEngine::NOTHING_ENDED_IT], $duty->applicability_reason[LegalObligation::LEFT_OPEN_BY]);
        self::assertSame([[ObligationEngine::NOTHING_ENDED_IT, MissingFacts::SETTLE_THE_LIMIT]], array_map(
            static fn (array $one): array => [$one['why']['code'], $one['remediation']['code']], MissingFacts::of($duty),
        ));
        self::assertSame(['approaching', '2026-03-10'], [$this->row()['position'], $this->row($this->taxClerk())['passed']['asks']['on']]);
        self::assertSame('2026-03-10', $this->watched()['passed_on']);

        // The answer that was kept comes out the same when it is worked out again.
        $kept = LegalObligationEvaluation::query()->withoutGlobalScopes()->where('legal_obligation_id', $duty->id)->latest('id')->firstOrFail();
        self::assertSame(EvaluationReplay::SAME, $this->inScope(static fn (): string => app(EvaluationReplay::class)->replay($kept)['verdict']));

        // Somebody who reads no registrations is not told that none followed.
        self::assertNull($this->row()['passed']['asks']);

        $this->registered(['effective_from' => '2026-05-01', 'effective_to' => '2026-08-31', 'status' => 'deregistered']);
        $this->night();
        self::assertSame(['no', null], [$this->duty()->applicability, $this->duty()->due_on]);
    }

    #[Test]
    public function a_law_that_says_so_ends_the_duty_of_one_who_fell_back(): void
    {
        $this->limitOnTurnover(more: ['ends_when_below' => true]);
        $this->sold('1200', '2026-03-10');
        $this->sold('300', '2026-06-15', 'out_refund');
        $this->night();
        self::assertSame(['no', null], [$this->duty()->applicability, $this->row($this->taxClerk())['passed']['asks']]);

        $this->sold('200', '2026-11-20');
        $this->night();
        self::assertSame(['yes', '2026-12-20'], [$this->duty()->applicability, $this->duty()->due_on?->toDateString()]);
    }

    #[Test]
    public function a_sale_that_only_grew_older_than_the_window_ends_nothing(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-04-20 09:00:00', 'Asia/Kuwait'));
        $this->limitOnTurnover();
        $this->sold('1200', '2026-03-10');
        $this->lastRead(now()->toDateTimeString());
        $this->night('2027-04-20');

        $duty = $this->duty();
        self::assertSame(['unknown', '2026-04-09', '2026-03-10'], [$duty->applicability, $duty->due_on?->toDateString(), $duty->applicability_reason['event']['on']]);
    }

    // ------------------------------------------------------------------ helpers

    /**
     * The same limit on all that was sold, which is added up line by line, with the question asked of it.
     *
     * @param  array<string, mixed>  $more
     */
    private function limitOnTurnover(string $window = 'rolling_12_months', array $more = []): LegalRuleVersion
    {
        return $this->limit(['dated_by' => 'fixture.last_day', 'measures' => DerivedFigure::TURNOVER, 'measured_over' => $window, 'tax' => TaxType::VAT, ...$more], asks: [
            'expression' => ['compare' => ['input' => 'sales', 'op' => '>', 'value' => '1000']],
            'inputs' => ['sales' => [
                'type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_DERIVED, 'derived_key' => DerivedFigure::TURNOVER, 'unit' => 'currency:KWD', 'period' => $window,
            ]],
        ]);
    }

    private function lastRead(?string $at, string ...$steps): void
    {
        SyncCheckpoint::query()->where('odoo_connection_id', $this->company->odoo_connection_id)
            ->when($steps !== [], static fn (Builder $read) => $read->whereIn('step_key', $steps))->update(['last_success_at' => $at]);
    }

    private function nobodySaidAnything(): void
    {
        LegalAccountingImport::query()->withoutLegalEntityScope()->delete();
    }

    /**
     * An invented limit on what is sold at home, and the invented rule that counts from it.
     *
     * @param  array<string, string>  $more
     * @param  array<string, mixed>  $asks  what the rule asks, where it is not simply so
     */
    private function limit(array $more, string $effectiveFrom = '2026-01-01', array $asks = []): LegalRuleVersion
    {
        $this->approvedRule(
            $this->here, RuleOutcome::DUE_DATE, ['anchor' => 'event_date', 'offset_days' => 30],
            key: 'fixture.last_day', packCode: 'FIX.limit', effectiveFrom: $effectiveFrom, publish: false,
        );

        return $this->approvedRule($this->here, RuleOutcome::REGISTRATION_THRESHOLD, [
            'amount' => '1000', 'unit' => 'currency:KWD', 'measured_over' => 'rolling_12_months', 'measures' => DealingFigure::SALES_TO_COUNTRY, ...$more,
        ], ...['key' => 'fixture.registration', 'packCode' => 'FIX.limit', 'effectiveFrom' => $effectiveFrom, ...$asks]);
    }

    private function sold(string $amount, string $on, string $type = 'out_invoice', bool $line = true): void
    {
        $isGivenBack = $type === 'out_refund';
        $document = $this->document($this->party('KW'), $on, $type, [
            'amount_untaxed' => $amount, 'amount_total' => $amount, 'amount_untaxed_signed' => ($isGivenBack ? '-' : '').$amount, 'currency_code' => 'KWD',
        ]);
        $lines = DB::table('invoice_items')->where('invoice_id', $document);
        $line ? $lines->update([
            'price_subtotal' => $amount, 'price_total' => $amount, 'price_unit' => $amount, 'sign' => $isGivenBack ? -1 : 1, 'currency_code' => 'KWD',
        ]) : $lines->delete();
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

    private function night(string $on = '2026-12-22'): void
    {
        $this->inScope(fn () => app(ObligationEngine::class)->evaluateEntity($this->entity->refresh(), CarbonImmutable::parse($on)));
    }

    /** @return array<string, mixed> what the watch on limits says of the one that was passed */
    private function watched(): array
    {
        $found = $this->inScope(fn (): array => app(LimitWatcher::class)->look(new Look($this->entity->refresh(), [(int) $this->company->id], '2026-12-22', '2026-12-01', '2026-12-31'))->found());

        return array_values(array_filter($found, static fn (Sighting $one): bool => $one->code === LimitWatcher::PASSED))[0]->about[0];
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
