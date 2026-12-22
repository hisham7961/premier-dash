<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Business\ExpenseCategory;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\BooksReading;
use App\Domain\Intelligence\Audit\BooksSweep;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\Checks\DocumentReferences;
use App\Domain\Intelligence\Audit\Checks\EntriesBalance;
use App\Domain\Intelligence\Audit\Checks\UnclassifiedExpenses;
use App\Domain\Intelligence\Audit\LedgerCheck;
use App\Models\BooksAuditFinding;
use App\Models\BooksAuditMethod;
use App\Models\BooksAuditSweep;
use App\Models\BooksAuditUnit;
use App\Models\Company;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\DefectiveBooks;
use Tests\Support\InterruptedCheck;
use Tests\Support\MirroredBooks;

/**
 * The checks run again and again over one company, and what is remembered between the runs.
 *
 * Nobody is signed in anywhere in this file: the runs are the scheduler's.
 */
final class BooksSweepTest extends AuditTestCase
{
    // ─── A run can stop anywhere ───

    #[Test]
    public function every_check_is_written_down_before_any_is_asked(): void
    {
        $sweep = $this->sweeps()->openRecent((int) $this->home->id);
        $checks = count(app(BooksAudit::class)->checks());

        self::assertSame($checks, $sweep->units_total);
        self::assertSame(['not_attempted' => $checks], $this->states($sweep));
        self::assertSame(['2025-07-01', '2026-07-15'], [$sweep->covers_from->toDateString(), $sweep->covers_to->toDateString()]);
        self::assertTrue($sweep->isOpen());
    }

    #[Test]
    public function a_run_that_stops_is_carried_on_from_where_it_stopped(): void
    {
        $this->books->entry('OFF/1', '2026-03-10', [[$this->bank(), '10.000', '0'], [$this->accrual(), '0', '9.000']]);
        $sweep = $this->sweeps()->openRecent((int) $this->home->id);

        $sweep = $this->sweeps()->advance($sweep, 5);
        $settled = $this->units($sweep)->whereNotNull('settled_at')->pluck('settled_at', 'check_key')->all();

        self::assertCount(5, $settled);
        self::assertSame('entries_balance', array_key_first($settled));
        self::assertTrue($sweep->isOpen());
        self::assertSame(1, $this->findings()->count(), 'What was reached is already kept.');

        $this->travel(5)->minutes();
        $sweep = $this->finish($sweep);

        self::assertSame(BooksAuditSweep::COMPLETE, $sweep->state);
        self::assertArrayNotHasKey('not_attempted', $this->states($sweep));
        self::assertEquals($settled, $this->units($sweep)->whereIn('check_key', array_keys($settled))->pluck('settled_at', 'check_key')->all(), 'Nothing settled is asked again.');
        self::assertSame(1, $this->findings()->count());
    }

    /** A run that nobody finishes says what it never reached. That is not the same as clean. */
    #[Test]
    public function what_an_abandoned_run_never_reached_is_not_called_clean(): void
    {
        $this->books->invoice('INV/1', '2026-03-10');
        $sweep = $this->sweeps()->advance($this->sweeps()->openRecent((int) $this->home->id), 3);

        $sweep = $this->sweeps()->abandon($sweep);

        self::assertSame(BooksAuditSweep::ABANDONED, $sweep->state);
        self::assertSame(count(app(BooksAudit::class)->checks()) - 3, $this->states($sweep)['not_attempted']);
        self::assertSame(BooksAuditSweep::ABANDONED, $this->sweeps()->advance($sweep)->state, 'And it is not taken up again.');
        self::assertNull($this->sweeps()->latest((int) $this->home->id, BooksAuditSweep::RECENT));
    }

    #[Test]
    public function the_scheduler_opens_one_run_a_day_and_a_person_may_ask_for_another(): void
    {
        $home = (int) $this->home->id;
        $first = $this->sweeps()->openRecent($home);

        self::assertSame($first->id, $this->sweeps()->openRecent($home)->id, 'It is open.');
        self::assertSame($first->id, $this->sweeps()->openRecent($home, $this->userWith([], [$home]))->id, 'For a person too.');

        $this->finish($first);
        self::assertSame($first->id, $this->sweeps()->openRecent($home)->id, 'It is done for today.');

        $person = $this->userWith([], [$home]);
        $second = $this->sweeps()->openRecent($home, $person);
        self::assertNotSame($first->id, $second->id);
        self::assertSame($person->id, $second->opened_by);

        $this->sweeps()->advance($second, 1);
        $this->travel(1)->days();
        $third = $this->sweeps()->openRecent($home);

        self::assertNotSame($second->id, $third->id);
        self::assertSame(BooksAuditSweep::ABANDONED, $this->fresh($second)->state, 'Yesterday\'s is closed as it stands.');
        self::assertSame('2026-07-16', $third->covers_to->toDateString());
    }

    // ─── A check that cannot finish ───

    #[Test]
    public function a_check_that_stops_is_said_to_have_stopped_and_the_rest_are_asked(): void
    {
        // The second of them inside the database, which leaves the transaction unusable.
        $this->breaks(EntriesBalance::class, static fn () => throw new \LogicException('Fixture secret 4711'));
        $this->breaks(DocumentReferences::class, static fn () => DB::select('select no_such_column from invoices'));
        $this->books->invoice('INV/1', '2026-03-10', ['payment_state' => 'paid']);

        $sweep = $this->finish($this->sweeps()->openRecent((int) $this->home->id));
        $units = $this->units($sweep)->get()->keyBy('check_key');

        foreach (['entries_balance', 'document_references'] as $stopped) {
            self::assertSame(BooksAuditUnit::NOT_CHECKED, $units[$stopped]->state);
            self::assertSame(CheckResult::FAILED, $units[$stopped]->code);
            self::assertStringNotContainsString('4711', self::written($units[$stopped]->toArray()));
        }

        self::assertSame(BooksAuditUnit::FOUND, $units['payment_status_agreement']->state);
        self::assertSame(BooksAuditSweep::COMPLETE, $sweep->state);
    }

    /** A worker that is killed records nothing, so the check that killed it is begun again. Not for ever. */
    #[Test]
    public function a_check_that_takes_its_worker_down_does_not_hold_the_run_for_ever(): void
    {
        $sweep = $this->sweeps()->openRecent((int) $this->home->id);
        $this->sweeps()->advance($sweep, 1);
        self::assertSame(1, $this->units($sweep)->where('check_key', 'entries_balance')->sole()->attempts);

        // Begun three times and never settled.
        $this->units($sweep)->where('check_key', 'reconciliation_consistency')->update(['attempts' => 3]);
        $this->finish($sweep);

        $units = $this->units($sweep)->get()->keyBy('check_key');
        self::assertSame(CheckResult::FAILED, $units['reconciliation_consistency']->code);
        self::assertSame(1, $this->units($sweep)->where('code', CheckResult::FAILED)->count());
        self::assertSame(BooksAuditSweep::COMPLETE, $this->fresh($sweep)->state);
    }

    /** It said nothing about the record, so the record is not said to have gone. */
    #[Test]
    public function a_check_that_stops_closes_nothing_it_found_before(): void
    {
        $this->books->entry('OFF/1', '2026-03-10', [[$this->bank(), '10.000', '0'], [$this->accrual(), '0', '9.000']]);
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        $this->travel(1)->days();
        $this->breaks(EntriesBalance::class, static fn () => throw new \LogicException('stopped'));
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        self::assertNull($this->findings()->sole()->gone_at);
    }

    // ─── What is new, what is gone ───

    #[Test]
    public function the_same_record_found_again_is_the_same_finding(): void
    {
        $this->books->invoice('INV/1', '2026-03-10', ['payment_state' => 'paid']);
        $first = $this->finish($this->sweeps()->openRecent((int) $this->home->id));
        $finding = $this->of('payment_status_agreement')->sole();

        self::assertSame(['INV/1'], $this->newIn($first), 'Everything is new the first time.');

        $this->travel(1)->days();
        $this->books->invoice('INV/2', '2026-07-16', ['payment_state' => 'paid']);
        $second = $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        self::assertSame(['INV/2'], $this->newIn($second));
        $again = $finding->fresh();
        self::assertEquals($finding->first_seen_at, $again->first_seen_at);
        self::assertTrue($again->last_seen_at->greaterThan($finding->last_seen_at));
        self::assertSame($second->id, $again->last_sweep_id);
        self::assertSame(1, BooksAuditMethod::query()->where('check_key', 'payment_status_agreement')->count());
    }

    /** Whoever asked to look back has read it already, and the daily run did not go near that year. */
    #[Test]
    public function what_a_look_back_over_the_years_found_is_not_news_of_the_next_daily_run(): void
    {
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        $this->travel(1)->hours();
        $this->books->invoice('INV/OLD', '2024-03-10', ['payment_state' => 'paid']);
        $this->finish($this->history('2024-01-01'));
        self::assertSame(['INV/OLD'], $this->of('payment_status_agreement')->pluck('reference')->all());

        $this->travel(1)->days();
        $this->books->invoice('INV/NEW', '2026-07-16', ['payment_state' => 'paid']);
        $daily = $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        self::assertSame(['INV/NEW'], $this->newIn($daily));
    }

    #[Test]
    public function what_is_put_right_is_closed_and_opened_again_if_it_comes_back(): void
    {
        $invoice = $this->books->invoice('INV/1', '2026-03-10', ['payment_state' => 'paid']);
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        $this->travel(1)->days();
        DB::table('invoices')->where('id', $invoice->id)->update(['payment_state' => 'not_paid']);
        $second = $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        $finding = $this->of('payment_status_agreement')->sole();
        self::assertNotNull($finding->gone_at);
        self::assertFalse($finding->isOpen());
        self::assertSame([], $this->newIn($second));

        $this->travel(1)->days();
        DB::table('invoices')->where('id', $invoice->id)->update(['payment_state' => 'paid']);
        $third = $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        $finding = $this->of('payment_status_agreement')->sole();
        self::assertNull($finding->gone_at);
        self::assertTrue($finding->isOpen());
        self::assertSame(['INV/1'], $this->newIn($third), 'It is news again.');
    }

    /** The invoice that was wrong is deleted, and the period holds none at all. */
    #[Test]
    public function a_finding_goes_with_the_only_record_of_its_period(): void
    {
        $invoice = $this->books->invoice('INV/1', '2026-03-10', ['payment_state' => 'paid']);
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        $this->travel(1)->days();
        DB::table('invoices')->where('id', $invoice->id)->update(['removed_at' => now()]);
        $sweep = $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        self::assertSame(CheckResult::NOTHING_TO_EXAMINE, $this->units($sweep)->where('check_key', 'payment_status_agreement')->sole()->code);
        self::assertNotNull($this->of('payment_status_agreement')->sole()->gone_at);
    }

    /** The daily run does not look at last year, so it has nothing to say about it. */
    #[Test]
    public function a_run_closes_only_what_it_looked_at_again(): void
    {
        $old = $this->books->invoice('INV/OLD', '2024-03-10', ['payment_state' => 'paid']);
        $this->finish($this->history('2024-01-01'));
        self::assertSame(['INV/OLD'], $this->of('payment_status_agreement')->pluck('reference')->all());

        $this->travel(1)->days();
        DB::table('invoices')->where('id', $old->id)->update(['payment_state' => 'not_paid']);
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));
        self::assertNull($this->of('payment_status_agreement')->sole()->gone_at, 'Nobody has looked at 2024 since.');

        $this->travel(1)->days();
        $this->finish($this->history('2024-01-01'));
        self::assertNotNull($this->of('payment_status_agreement')->sole()->gone_at);
    }

    /** A check that found more than it could name says nothing about the ones it did not name. */
    #[Test]
    public function a_check_that_could_not_name_everything_closes_nothing(): void
    {
        foreach (range(1, 3) as $number) {
            $this->books->invoice('INV/'.$number, '2026-03-10', ['payment_state' => 'paid']);
        }

        $sweep = $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        $this->travel(1)->days();
        $second = $this->sweeps()->openRecent((int) $this->home->id);
        // As a set of books with three hundred and one of them would leave it.
        $this->finish($second, function () use ($second): void {
            BooksAuditUnit::query()->withoutCompanyScope()->where('books_audit_sweep_id', $second->id)->update(['evidence_capped' => true]);
            BooksAuditFinding::query()->withoutCompanyScope()->where('reference', 'INV/3')->update(['last_seen_at' => now()->subDay()]);
        });

        self::assertSame(3, $this->of('payment_status_agreement')->whereNull('gone_at')->count());
        self::assertSame(BooksAuditSweep::COMPLETE, $this->fresh($sweep)->state);
    }

    /** The run over the years saw it after the daily one began. Neither has seen it go. */
    #[Test]
    public function a_finding_another_run_has_just_seen_is_not_closed(): void
    {
        $this->books->invoice('INV/1', '2026-03-10', ['payment_state' => 'paid']);
        $daily = $this->sweeps()->openRecent((int) $this->home->id);

        $this->travel(1)->minutes();
        $years = $this->finish($this->history('2026-01-01'));
        self::assertSame($years->id, $this->of('payment_status_agreement')->sole()->last_sweep_id);

        // The daily run reaches the check, and by the time it closes the other has been there again.
        $this->finish($daily, fn () => BooksAuditFinding::query()->withoutCompanyScope()->update(['last_sweep_id' => $years->id]));

        self::assertNull($this->of('payment_status_agreement')->sole()->gone_at);
    }

    // ─── What somebody said about it ───

    #[Test]
    public function an_explanation_answers_for_the_amount_it_was_written_about(): void
    {
        $invoice = $this->books->invoice('INV/1', '2026-03-10', ['payment_state' => 'paid']);
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));
        $finding = $this->of('payment_status_agreement')->sole();
        $finding->forceFill([
            'explanation' => 'Settled in cash on the day.', 'explained_at' => now(), 'explained_amount' => $finding->amount,
            'explained_by' => $this->userWith([], [(int) $this->home->id])->id,
        ])->save();

        $this->travel(1)->days();
        $second = $this->finish($this->sweeps()->openRecent((int) $this->home->id));
        self::assertTrue($finding->refresh()->isExplained());
        self::assertSame([], $this->newIn($second));

        $this->travel(1)->days();
        DB::table('invoices')->where('id', $invoice->id)->update(['amount_total' => '900.000', 'amount_residual' => '900.000', 'amount_untaxed' => '900.000']);
        $third = $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        self::assertFalse($finding->refresh()->isExplained(), 'It was about another amount.');
        self::assertSame('Settled in cash on the day.', $finding->explanation, 'And what was said is not lost.');
        self::assertSame(['INV/1'], $this->newIn($third));
        self::assertSame(1, BooksAuditFinding::query()->withoutCompanyScope()->stillOpen()->where('check_key', 'payment_status_agreement')->count());
    }

    /** A check that is reworded goes on saying how it found what it found before. */
    #[Test]
    public function a_finding_keeps_the_method_it_was_found_by(): void
    {
        $this->books->invoice('INV/OLD', '2024-03-10', ['payment_state' => 'paid']);
        $this->finish($this->history('2024-01-01'));
        $how = $this->of('payment_status_agreement')->with('how')->sole()->how;
        $check = app(BooksAudit::class)->check('payment_status_agreement');

        self::assertSame($check->method(), ['en' => $how->method, 'ar' => $how->method_ar]);
        self::assertSame($check->remediation(), ['en' => $how->remediation, 'ar' => $how->remediation_ar]);
        self::assertSame([$check->severity(), $check->confidence()], [$how->severity, $how->confidence]);

        $how->forceFill(['method' => 'As it used to be done.', 'digest' => str_repeat('0', 64)])->save();
        $this->travel(1)->days();
        $this->books->invoice('INV/NEW', '2026-07-16', ['payment_state' => 'paid']);
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        $methods = $this->of('payment_status_agreement')->with('how')->get()->mapWithKeys(static fn ($finding): array => [$finding->reference => $finding->how->method]);
        self::assertSame('As it used to be done.', $methods['INV/OLD']);
        self::assertSame($check->method()['en'], $methods['INV/NEW']);
    }

    // ─── Over the years ───

    #[Test]
    public function the_years_before_the_first_record_are_said_to_be_not_covered(): void
    {
        $this->books->invoice('INV/1', '2025-05-10', ['payment_state' => 'paid']);

        [$sweep] = $this->sweeps()->openHistory((int) $this->home->id, null, '2023-04-01');
        $sweep = $this->finish($sweep);

        self::assertSame(BooksAuditSweep::FORMATION, $sweep->starts_at);
        self::assertSame('2025-05-10', $sweep->earliest_record->toDateString());

        $stretches = $this->units($sweep)->where('check_key', 'payment_status_agreement')->orderBy('starts_on')->get()
            ->map(static fn ($unit): array => [$unit->starts_on->toDateString(), $unit->ends_on->toDateString(), $unit->state, $unit->code])->all();

        self::assertSame([
            ['2023-04-01', '2023-12-31', 'not_checked', CheckResult::OUTSIDE_COVERAGE],
            ['2024-01-01', '2024-12-31', 'not_checked', CheckResult::OUTSIDE_COVERAGE],
            ['2025-01-01', '2025-12-31', 'found', null],
            ['2026-01-01', '2026-07-15', 'not_checked', CheckResult::NOTHING_TO_EXAMINE],
        ], $stretches);
        self::assertSame(
            [2023 => true, 2024 => true],
            $this->units($sweep)->whereIn(DB::raw('extract(year from starts_on)::int'), [2023, 2024])->get()
                ->groupBy(static fn ($unit): int => $unit->starts_on->year)
                ->map(static fn ($year): bool => $year->every(static fn ($unit): bool => $unit->state === 'not_checked'))->sortKeys()->all(),
            'No check calls a year nobody has a record of clean.',
        );
    }

    #[Test]
    public function a_run_over_the_years_begins_where_it_was_asked_to(): void
    {
        $home = (int) $this->home->id;

        self::assertSame([null, ['nothing_is_held_for_this_company']], $this->sweeps()->openHistory($home, null));

        $this->books->invoice('INV/1', '2024-05-10');
        self::assertSame([null, ['starts_after_today']], $this->sweeps()->openHistory($home, '2026-07-16'));
        self::assertSame([null, ['too_far_back:40']], $this->sweeps()->openHistory($home, '1986-07-15'));

        [$sweep] = $this->sweeps()->openHistory($home, null);
        self::assertSame([BooksAuditSweep::EARLIEST_RECORD, '2024-05-10'], [$sweep->starts_at, $sweep->covers_from->toDateString()]);
        self::assertSame([null, ['one_is_already_running']], $this->sweeps()->openHistory($home, '2025-01-01'));

        // The latest year first: it is the one somebody is waiting for.
        $sweep = $this->sweeps()->advance($sweep, 1);
        self::assertSame(['2026-01-01'], $this->units($sweep)->whereNotNull('settled_at')->get()->map(static fn ($unit): string => $unit->starts_on->toDateString())->all());
    }

    /** One fault in a whole series, seen a year at a time, is one finding about both years. */
    #[Test]
    public function what_two_years_say_of_one_series_is_put_together(): void
    {
        $series = static function (MirroredBooks $books, int $first, string $year): void {
            foreach (range(0, 9) as $step) {
                $books->invoice(sprintf('INV/%05d', $first + $step * 3), $year.'-0'.(1 + intdiv($step, 2)).'-10');
            }
        };
        $series($this->books, 1, '2025');
        $series($this->books, 61, '2026');

        $this->finish($this->history('2025-01-01'));

        $finding = $this->of('document_numbering')->where('condition', 'series_often_broken')->sole();
        self::assertSame(
            ['2025-01', '2025-02', '2025-03', '2025-04', '2025-05', '2026-01', '2026-02', '2026-03', '2026-04', '2026-05'],
            $finding->affected_periods,
        );
        self::assertSame('2026-05-31', $finding->ends_on->toDateString());
        self::assertSame('INV/00088', self::values($finding->evidence)[4], 'What stands behind it is the later year\'s, though the earlier was looked at after it.');
    }

    /**
     * An account has no date of its own. Its amount is of the days it names, and of no others.
     */
    #[Test]
    public function an_account_found_in_every_year_is_one_finding_with_the_amount_of_the_latest(): void
    {
        $account = $this->books->account('expense', 'Fixture sundries', '690000');

        foreach (['2024-02-10' => '100.000', '2025-08-10' => '200.000', '2026-03-10' => '300.000'] as $date => $amount) {
            $this->books->bill('BILL/'.$date, $date, ['untaxed' => $amount, 'account' => $account]);
        }

        $this->finish($this->history('2024-01-01'));
        $finding = $this->of('unclassified_expenses')->sole();

        self::assertSame(['300.000000', ['2024-02', '2025-08', '2026-03']], [$finding->amount, $finding->affected_periods]);
        self::assertSame(['From' => '2026-01-01', 'To' => '2026-07-15'], self::daysOf($finding));

        // Whoever opens an earlier year finds it there too.
        foreach (['2024' => 1, '2025' => 1, '2026' => 1, '2023' => 0] as $year => $times) {
            self::assertSame($times, $this->of('unclassified_expenses')->concerning($year.'-01-01', $year.'-12-31')->count(), (string) $year);
        }

        // The daily run says how things stand over its own months, and somebody answers for that.
        $this->travel(1)->days();
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));
        self::assertSame('500.000000', $finding->refresh()->amount);
        $finding->forceFill([
            'explanation' => 'Small things.', 'explained_at' => now(), 'explained_amount' => $finding->amount,
            'explained_by' => $this->userWith([], [(int) $this->home->id])->id,
        ])->save();

        $this->travel(1)->hours();
        $this->finish($this->history('2024-01-01'));
        self::assertTrue($finding->refresh()->isExplained(), 'Looking back over the years did not put another amount in its place.');
        self::assertSame(['2024-02', '2025-08', '2026-03'], $finding->affected_periods);
    }

    /** The window begins a month later on the first of the month, and what was put right that day is still seen to be. */
    #[Test]
    public function what_is_put_right_on_the_day_the_window_moves_is_closed(): void
    {
        $account = $this->books->account('expense', 'Fixture sundries', '690000');
        $this->books->bill('BILL/1', '2025-07-10', ['untaxed' => '100.000', 'account' => $account]);
        $this->books->bill('BILL/2', '2026-07-10', ['untaxed' => '100.000', 'account' => $account]);
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));
        self::assertSame('2025-07-01', $this->of('unclassified_expenses')->sole()->starts_on->toDateString());

        $this->travelTo(CarbonImmutable::parse('2026-08-01 09:00:00'));
        $this->classify($account, ExpenseCategory::OTHER);
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        self::assertNotNull($this->of('unclassified_expenses')->sole()->gone_at);
    }

    /** Whatever left the window since yesterday leaves the amount too, though nothing newer was posted. */
    #[Test]
    public function the_amount_of_the_daily_run_is_always_of_its_own_months(): void
    {
        $account = $this->books->account('expense', 'Fixture sundries', '690000');
        $this->books->bill('BILL/1', '2025-07-10', ['untaxed' => '100.000', 'account' => $account]);
        $this->books->bill('BILL/2', '2026-03-10', ['untaxed' => '300.000', 'account' => $account]);
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));
        self::assertSame('400.000000', $this->of('unclassified_expenses')->sole()->amount);

        $this->travelTo(CarbonImmutable::parse('2026-08-01 09:00:00'));
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));
        $finding = $this->of('unclassified_expenses')->sole();

        self::assertSame('300.000000', $finding->amount);
        self::assertSame(['From' => '2025-08-01', 'To' => '2026-08-01'], self::daysOf($finding));
    }

    /**
     * Put right in the months the daily run looks at and not in those before them. The run looks at
     * those too before it says anything, once, and what it reports is still the run it was opened as.
     */
    #[Test]
    public function what_is_put_right_lately_and_stands_in_an_earlier_year_is_not_called_gone(): void
    {
        $account = $this->books->account('expense', 'Fixture sundries', '690000');
        $this->books->bill('BILL/OLD', '2024-02-10', ['untaxed' => '100.000', 'account' => $account]);
        $this->books->bill('BILL/NEW', '2026-03-10', ['untaxed' => '300.000', 'account' => $account]);
        $this->finish($this->history('2024-01-01'));

        $this->travel(1)->days();
        $this->postedElsewhere('2026-03-10', '300.000');
        // Entered since, in a month no run has been asked to look at.
        $this->books->bill('BILL/LATE', '2024-05-10', ['untaxed' => '70.000', 'account' => $this->books->account('expense', 'Fixture postage', '690100')]);
        $daily = $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        $finding = $this->of('unclassified_expenses')->sole();
        self::assertSame([null, '100.000000', ['2024-02']], [$finding->gone_at, $finding->amount, $finding->affected_periods]);
        self::assertSame(BooksAuditSweep::COMPLETE, $daily->state);

        $granted = [(int) $this->home->id];
        $outcomes = (new BooksReading(app(BooksAudit::class), $this->userWith($this->everyPermission(), $granted), $granted))->outcomes($daily);
        self::assertSame(['2025-07-01'], array_column($outcomes, 'from'), 'A second look is no part of what the run covers.');
        self::assertCount($daily->units_total, $outcomes[0]['checks']);
        self::assertSame($daily->units_total, BooksReading::describe($daily)['checks_settled']);

        // And classified, it is gone from every year at once.
        $this->travel(1)->days();
        $this->classify($account, ExpenseCategory::OTHER);
        $this->finish($this->history('2024-01-01'));
        self::assertNotNull($finding->refresh()->gone_at);
    }

    #[Test]
    public function an_account_somebody_classifies_is_gone_the_next_morning_whichever_years_it_was_found_in(): void
    {
        $account = $this->books->account('expense', 'Fixture sundries', '690000');
        $this->books->bill('BILL/OLD', '2024-02-10', ['untaxed' => '100.000', 'account' => $account]);
        $this->books->bill('BILL/NEW', '2026-03-10', ['untaxed' => '300.000', 'account' => $account]);
        $this->finish($this->history('2024-01-01'));

        $this->travel(1)->days();
        $this->classify($account, ExpenseCategory::OTHER);
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        self::assertNotNull($this->of('unclassified_expenses')->sole()->gone_at);
    }

    /** Nobody knows what stands in the earlier months then, and "no longer there" would say somebody does. */
    #[Test]
    public function a_second_look_that_stops_leaves_the_finding_open_and_the_run_ends(): void
    {
        $account = $this->books->account('expense', 'Fixture sundries', '690000');
        $this->books->bill('BILL/OLD', '2024-02-10', ['untaxed' => '100.000', 'account' => $account]);
        $this->books->bill('BILL/NEW', '2026-03-10', ['untaxed' => '300.000', 'account' => $account]);
        $this->finish($this->history('2024-01-01'));

        $this->travel(1)->days();
        $this->classify($account, ExpenseCategory::OTHER);
        $daily = $this->sweeps()->openRecent((int) $this->home->id);
        $this->sweeps()->advance($daily, (int) $daily->units_total);
        self::assertSame(1, $this->units($daily)->where('state', BooksAuditUnit::NOT_ATTEMPTED)->count());

        $this->breaks(UnclassifiedExpenses::class, static fn () => throw new RuntimeException('cut off'));
        $daily = $this->finish($daily);

        self::assertSame(BooksAuditSweep::COMPLETE, $daily->state);
        self::assertSame(['not_checked' => 1], $this->units($daily)->where('ends_on', '<', '2025-07-01')->pluck('state')->countBy()->all());
        self::assertNull($this->of('unclassified_expenses')->sole()->gone_at);
    }

    /** How things stood on a day is about that day. The latest one answers for it. */
    #[Test]
    public function a_position_put_right_now_is_gone_though_every_earlier_year_ended_with_it(): void
    {
        $asset = $this->books->account('asset_fixed', 'Fixture vans', '150000');
        $wear = $this->books->account('expense_depreciation', 'Fixture depreciation', '680000');
        $this->books->entry('MISC/1', '2023-02-01', [[$asset, '9000.000', '0'], [$this->bank(), '0', '9000.000']]);
        $this->finish($this->history('2023-01-01'));
        $finding = $this->of('fixed_assets')->where('condition', 'carried_without_depreciation')->sole();
        self::assertNull($finding->gone_at);

        $this->travel(1)->days();
        $this->books->entry('MISC/2', '2026-07-10', [[$wear, '3000.000', '0'], [$asset, '0', '3000.000']]);
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        self::assertNotNull($finding->refresh()->gone_at);
    }

    /** Closed by what the last months say, and still so in a year long ago, it is about that year alone. */
    #[Test]
    public function what_had_gone_and_is_found_only_in_an_old_year_is_about_that_year(): void
    {
        $account = $this->books->account('expense', 'Fixture sundries', '690000');
        $this->books->bill('BILL/OLD', '2024-02-10', ['untaxed' => '100.000', 'account' => $account]);
        $this->books->bill('BILL/NEW', '2026-03-10', ['untaxed' => '300.000', 'account' => $account]);
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        $this->travel(1)->days();
        $this->postedElsewhere('2026-03-10', '300.000');
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));
        self::assertNotNull($this->of('unclassified_expenses')->sole()->gone_at);

        $this->travel(1)->days();
        $this->finish($this->history('2024-01-01'));
        $finding = $this->of('unclassified_expenses')->sole();
        self::assertSame([null, '100.000000', ['2024-02']], [$finding->gone_at, $finding->amount, $finding->affected_periods]);

        $this->travel(1)->days();
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));
        self::assertNull($finding->refresh()->gone_at, 'The daily run did not look at 2024.');
    }

    // ─── Whose books ───

    #[Test]
    public function a_run_is_about_one_company_and_keeps_nothing_of_another(): void
    {
        foreach ([[$this->sister, 50000], [$this->other, 1000]] as [$company, $first]) {
            (new MirroredBooks($company, $first))->readEverything()->invoice('INV/THEIRS', '2026-03-10', ['payment_state' => 'paid']);
        }

        $this->books->invoice('INV/OURS', '2026-03-10', ['payment_state' => 'paid']);
        $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        self::assertSame([(int) $this->home->id], $this->findings()->distinct()->pluck('company_id')->all());
        self::assertStringNotContainsString('INV/THEIRS', self::written($this->findings()->get()->makeVisible('evidence')->toArray()));

        $this->finish($this->sweeps()->openRecent((int) $this->other->id));
        self::assertSame(['INV/THEIRS'], $this->findings()->where('company_id', $this->other->id)->where('check_key', 'payment_status_agreement')->pluck('reference')->all());
        self::assertNull($this->findings()->where('company_id', $this->home->id)->where('check_key', 'payment_status_agreement')->sole()->gone_at);
    }

    /** What is found between two companies names the second, so it can be kept from who may not open it. */
    #[Test]
    public function a_finding_between_two_companies_names_both(): void
    {
        $this->home->forceFill(['vat' => 'KW-500'])->save();
        $this->sister->forceFill(['vat' => 'AE-700'])->save();
        $this->ofOneEntity(LegalEntity::query()->withoutGlobalScopes()->create(['name' => 'Fixture entity', 'country_code' => 'KW']), $this->home, $this->sister);
        (new MirroredBooks($this->sister, 50000))->readEverything()->partner('Fixture Home', ['vat' => 'KW-500']);
        $sale = $this->books->partner('Fixture Sister', ['vat' => 'AE-700']);
        $this->books->invoice('INV/1', '2026-03-10', ['partner' => $sale]);

        $this->finish($this->sweeps()->openRecent((int) $this->home->id));
        $between = $this->of('intercompany_mirrors')->get();

        self::assertNotSame([], $between->all(), 'The sister has booked nothing.');
        self::assertSame([(int) $this->sister->id], $between->pluck('other_company_id')->unique()->all());
        self::assertSame(0, $this->findings()->where('check_key', '<>', 'intercompany_mirrors')->whereNotNull('other_company_id')->count());
    }

    /** Every check that can find something finds it here too, and every row it writes can be kept. */
    #[Test]
    public function every_kind_of_finding_can_be_kept(): void
    {
        $this->books->watched('2026-01-01', '2026-07-15');

        foreach (DefectiveBooks::defects() as $defect) {
            $defect($this->books);
        }

        $sweep = $this->finish($this->sweeps()->openRecent((int) $this->home->id));
        $found = $this->units($sweep)->where('state', BooksAuditUnit::FOUND)->pluck('check_key')->all();
        $kept = $this->findings()->distinct()->pluck('check_key')->all();
        $waiting = ['related_party_transactions', 'deduction_candidates', 'intercompany_mirrors', 'bank_statement_agreement', 'evidence_coverage'];

        self::assertEqualsCanonicalizing($found, $kept);
        self::assertSame([], array_values(array_diff(
            array_map(static fn (LedgerCheck $check): string => $check->key(), app(BooksAudit::class)->checks()),
            $waiting,
            $found,
        )));

        foreach ($this->units($sweep)->where('state', BooksAuditUnit::FOUND)->where('evidence_capped', false)->get() as $unit) {
            self::assertSame($unit->affected, $this->of($unit->check_key)->count(), $unit->check_key.' names every record it counted.');
        }
    }

    // ─── Nothing is touched ───

    #[Test]
    public function a_run_writes_to_its_own_tables_and_to_no_other(): void
    {
        foreach (DefectiveBooks::defects() as $defect) {
            $defect($this->books);
        }

        $written = [];
        DB::listen(static function ($query) use (&$written): void {
            if (preg_match('/^\s*(insert into|update|delete from|truncate|alter|create|drop)\s+"?(\w+)/i', $query->sql, $match) === 1) {
                $written[strtolower($match[2])] = true;
            }
        });

        $this->finish($this->sweeps()->openRecent((int) $this->home->id));

        self::assertEqualsCanonicalizing(
            ['books_audit_sweeps', 'books_audit_units', 'books_audit_methods', 'books_audit_findings'],
            array_keys($written),
        );
    }

    #[Test]
    public function an_old_run_is_deleted_and_what_it_found_is_not(): void
    {
        $this->books->invoice('INV/1', '2026-03-10', ['payment_state' => 'paid']);
        $first = $this->finish($this->sweeps()->openRecent((int) $this->home->id));
        self::assertSame(0, $this->sweeps()->prune());

        $this->travel(91)->days();
        self::assertSame(0, $this->sweeps()->prune(), 'The last run a company finished is kept however old it is.');

        $this->finish($this->sweeps()->openRecent((int) $this->home->id));
        self::assertSame(1, $this->sweeps()->prune());
        self::assertNull($this->fresh($first));
        self::assertSame('INV/1', $this->of('payment_status_agreement')->sole()->reference);
    }

    // ─── Helpers ───

    /** What was posted on a day, posted to an account somebody has classified in its place. */
    private function postedElsewhere(string $date, string $amount): void
    {
        DB::table('accounting_entry_lines')->whereDate('date', $date)->update(['removed_at' => now()]);
        $rent = $this->books->account('expense', 'Fixture rent', '620000');
        $this->classify($rent, ExpenseCategory::RENT);
        $this->books->bill('BILL/AGAIN', $date, ['untaxed' => $amount, 'account' => $rent]);
    }

    private function sweeps(): BooksSweep
    {
        // Made anew each time, because a test may have replaced one of the checks.
        return app(BooksSweep::class);
    }

    private function history(string $from): BooksAuditSweep
    {
        [$sweep, $problems] = $this->sweeps()->openHistory((int) $this->home->id, $from);
        self::assertSame([], $problems);

        return $sweep;
    }

    /** Carry a run to its end. `$before` happens with one check left to ask. */
    private function finish(BooksAuditSweep $sweep, ?Closure $before = null): BooksAuditSweep
    {
        $left = $this->units($sweep)->whereNull('settled_at')->count();

        if ($before !== null) {
            $this->sweeps()->advance($sweep, $left - 1);
            $before();
            $left = 1;
        }

        // More than is written down, for a second look comes after the last of it.
        return $this->sweeps()->advance($sweep, $left + (int) $sweep->units_total);
    }

    /** @param  class-string<LedgerCheck>  $class */
    private function breaks(string $class, Closure $how): void
    {
        $real = app($class);
        $this->app->bind($class, static fn (): LedgerCheck => new InterruptedCheck($real, $how));
    }

    /** @return Builder<BooksAuditUnit> */
    private function units(BooksAuditSweep $sweep): Builder
    {
        return BooksAuditUnit::query()->withoutCompanyScope()->where('books_audit_sweep_id', $sweep->id)->orderBy('position');
    }

    /** @return array<string, int> */
    private function states(BooksAuditSweep $sweep): array
    {
        return $this->units($sweep)->reorder()->groupBy('state')->selectRaw('state, count(*) as units')->pluck('units', 'state')->all();
    }

    /** @return Builder<BooksAuditFinding> */
    private function findings(): Builder
    {
        return BooksAuditFinding::query()->withoutCompanyScope();
    }

    /** @return Builder<BooksAuditFinding> */
    private function of(string $check): Builder
    {
        return $this->findings()->where('check_key', $check);
    }

    /** @return list<string> the references of what a run found that the one before had not */
    private function newIn(BooksAuditSweep $sweep): array
    {
        return $this->findings()->newIn($this->fresh($sweep))->where('check_key', 'payment_status_agreement')->orderBy('reference')->pluck('reference')->all();
    }

    /**
     * The days the amount of a finding was added up over.
     *
     * @return array<string, string>
     */
    private static function daysOf(BooksAuditFinding $finding): array
    {
        return array_intersect_key(array_column($finding->evidence['values'], 'value', 'label'), ['From' => 0, 'To' => 0]);
    }

    private function fresh(BooksAuditSweep $sweep): ?BooksAuditSweep
    {
        return BooksAuditSweep::query()->withoutCompanyScope()->find($sweep->id);
    }

    private function bank(): object
    {
        return $this->books->account('asset_cash', 'Fixture bank');
    }

    private function accrual(): object
    {
        return $this->books->account('liability_current', 'Fixture accrual');
    }
}
