<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Figures;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Models\LegalEntity;
use App\Models\StrategyProfileVersion;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/**
 * May 2026, worked out by hand.
 *
 * ours, KWD:   invoices 1,000.500 and 250.250, a credit note of 50.000     1,200.750
 *              June: one invoice of                                           300.000
 * gulf, AED:   one invoice of 100.00     riyadh, SAR: one of 200.00       never 300 of anything
 * theirs, USD: 9,999.00, under the numbers gulf has in the other account
 */
final class CompanyFiguresTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    private const SALES = 'net_invoiced_sales';

    private DateRange $may;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy([P::STRATEGY_VIEW_FINANCE, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT]);
        $this->may = DateRange::of('2026-05-01', '2026-05-31');

        $this->mirror('ours')->invoice('S/1', '2026-05-04', ['untaxed' => '1000.500']);
        $this->mirror('ours')->invoice('S/2', '2026-05-20', ['untaxed' => '250.250']);
        $this->mirror('ours')->creditNote('R/1', '2026-05-21', ['untaxed' => '50.000']);
        $this->mirror('ours')->invoice('S/3', '2026-06-02', ['untaxed' => '300.000']);
        $this->mirror('gulf')->invoice('S/1', '2026-05-04', ['untaxed' => '100.000']);
        $this->mirror('riyadh')->invoice('S/1', '2026-05-04', ['untaxed' => '200.000']);
        $this->mirror('theirs')->invoice('S/1', '2026-05-04', ['untaxed' => '9999.000']);
    }

    #[Test]
    public function a_figure_is_of_this_company_alone_and_the_same_for_a_reader_and_for_nobody(): void
    {
        $read = $this->readingAs($this->insider, fn (): Figure => $this->figures()->metric($this->ours, self::SALES, $this->may));
        $kept = $this->unattended($this->ours, fn (): Figure => $this->figures()->metric($this->ours, self::SALES, $this->may));

        $this->assertSame(['1200.750', 'KWD'], [$read->metric->decimal(), $read->metric->money()->currency]);
        $this->assertSame([(int) $this->books['ours']->id], $read->companyIds);
        $this->assertSame([], $read->parts);
        $this->assertSame($read->digest(), $kept->digest());
        $this->assertEqualsCanonicalizing([P::STRATEGY_VIEW_FINANCE, P::FINANCE_VIEW], $kept->needs);
    }

    #[Test]
    public function a_figure_asked_again_is_told_without_the_books_until_one_record_a_right_or_an_answer_of_the_account_is_another(): void
    {
        $asked = 0;
        DB::listen(static function (QueryExecuted $one) use (&$asked): void {
            $asked += preg_match('/invoices|accounting_/', $one->sql);
        });
        $of = function (User $reader) use (&$asked): array {
            $asked = 0;
            [$figure, $line] = $this->readingAs($reader, fn (): array => [
                $this->figures()->metric($this->ours, self::SALES, $this->may), $this->figures()->series($this->ours, 'invoiced_revenue', 'month', $this->may),
            ]);

            return [$figure->metric->decimal(), $line[0]->metric->decimal(), $asked > 0];
        };
        $this->assertSame(['1200.750', '1200.750', true], $of($this->insider));
        $this->assertSame(['1200.750', '1200.750', false], $of($this->insider));

        // Somebody with other rights is never told out of what was kept for the first.
        $this->assertTrue($of($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE, P::FINANCE_VIEW], [$this->books['ours']->id]))[2]);

        $this->mirror('ours')->invoice('S/4', '2026-05-25', ['untaxed' => '1.000']);
        KpiCacheVersion::raise((int) $this->books['ours']->odoo_connection_id);
        $this->assertSame(['1201.750', '1201.750', true], $of($this->insider));
        $this->assertFalse($of($this->insider)[2]);

        // What unattended work was told is kept for nobody.
        Event::fake([KeyWritten::class]);
        $this->unattended($this->ours, fn (): Figure => $this->figures()->metric($this->ours, self::SALES, DateRange::of('2026-05-02', '2026-05-30')));
        Event::assertNotDispatched(KeyWritten::class, static fn (KeyWritten $one): bool => str_contains($one->key, 'figure-of-a-company'));

        SyncCheckpoint::query()->where('odoo_connection_id', $this->books['ours']->odoo_connection_id)->update(['backfill_oldest_date' => '2026-05-10', 'backfill_complete' => false]);
        $this->assertTrue($of($this->insider)[2]);
    }

    #[Test]
    public function what_else_was_in_view_changes_nothing_and_is_in_view_again_afterwards(): void
    {
        $this->readingAs($this->insider, function (): void {
            $before = app(CompanyContext::class)->ids();
            $this->assertCount(3, $before);

            foreach (['invoiced_revenue', self::SALES] as $id) {
                $this->assertSame('1200.750', $this->figures()->metric($this->ours, $id, $this->may)->metric->decimal(), $id);
            }

            $this->assertSame($before, app(CompanyContext::class)->ids());
        });
    }

    #[Test]
    public function a_company_in_two_accounts_has_one_figure_for_each_and_no_total(): void
    {
        $figure = $this->readingAs($this->insider, fn (): Figure => $this->figures()->metric($this->twoBooks, self::SALES, $this->may));

        $this->assertSame([false, Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS], [$figure->metric->isAvailable(), $figure->metric->reason]);
        $this->assertSame(
            [[$this->books['gulf']->name, 'AED', '100.00'], [$this->books['riyadh']->name, 'SAR', '200.00']],
            array_map(static fn (array $one): array => [$one['name'], $one['metric']->money()->currency, $one['metric']->decimal()], $figure->parts),
        );

        $query = ['metrics' => ['invoiced_revenue'], 'grain' => 'month'];
        [$whole, $each] = $this->readingAs($this->insider, fn (): array => [
            $this->figures()->ask($this->twoBooks, $query, $this->may), $this->figures()->askEach($this->twoBooks, $query, $this->may),
        ]);

        $this->assertSame([[], Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS], [$whole->rows, $whole->totals['invoiced_revenue']->reason]);
        $this->assertSame(['100.00', '200.00'], array_map(static fn (array $one): ?string => $one['result']->totals['invoiced_revenue']->decimal(), $each));
    }

    #[Test]
    public function whoever_lacks_a_permission_or_one_of_the_books_is_told_that_and_no_amount(): void
    {
        $all = array_map(static fn ($one): int => (int) $one->id, $this->books);
        $readers = [
            'not the finance of the center' => [$this->userWith([P::STRATEGY_VIEW, P::FINANCE_VIEW], [$all['ours']]), $this->ours, self::SALES],
            'not the figure' => [$this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE], [$all['ours']]), $this->ours, self::SALES],
            'not the profit in it' => [$this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE, P::FINANCE_VIEW], [$all['ours']]), $this->ours, 'net_profit'],
            'one of two books' => [$this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE, P::FINANCE_VIEW], [$all['gulf']]), $this->twoBooks, self::SALES],
            'a strangers company' => [$this->insider, $this->theirs, self::SALES],
        ];

        foreach ($readers as $who => [$reader, $company, $id]) {
            [$figure, $line, $asked] = $this->readingAs($reader, fn (): array => [
                $this->figures()->metric($company, $id, $this->may),
                $this->figures()->series($company, $id, 'month', $this->may),
                $this->figures()->ask($company, ['metrics' => ['invoiced_revenue']], $this->may)->totals['invoiced_revenue'],
            ]);

            $this->assertSame([Unavailable::NOT_PERMITTED, null, [], []], [$figure->metric->reason, $figure->metric->decimal(), $figure->parts, $line], $who);
            $this->assertNotNull($figure->metric->explained()['ar'], $who);
            $this->assertSame($who === 'not the profit in it', $asked->isAvailable(), $who);
        }
    }

    #[Test]
    public function without_a_reader_nothing_is_read_unless_the_work_holds_itself_to_the_company(): void
    {
        app(CompanyContext::class)->resolve(null);
        app(LegalEntityContext::class)->resolve(null);
        $this->assertSame(Unavailable::NOT_PERMITTED, $this->figures()->metric($this->ours, self::SALES, $this->may)->metric->reason);

        $other = $this->unattended($this->theirs, fn (): Figure => $this->figures()->metric($this->ours, self::SALES, $this->may));
        $this->assertSame(Unavailable::NOT_PERMITTED, $other->metric->reason);
    }

    #[Test]
    public function a_period_that_begins_before_the_books_were_read_back_to_has_no_figure(): void
    {
        DB::table('sync_checkpoints')->where('odoo_connection_id', $this->books['ours']->odoo_connection_id)->where('step_key', 'invoices')
            ->update(['backfill_complete' => false, 'backfill_oldest_date' => '2026-05-10']);

        $read = fn (string $id): array => $this->unattended($this->ours, fn (): array => $this->figures()->series($this->ours, $id, 'month', DateRange::of('2026-05-01', '2026-06-30')));

        foreach ([self::SALES, 'invoiced_revenue'] as $id) {
            [$may, $june] = $read($id);
            $this->assertSame([Unavailable::BEFORE_COVERAGE, '2026-05-10'], [$may->metric->reason, $may->metric->meta['held_from']], $id);
            $this->assertSame('300.000', $june->metric->decimal(), $id);
        }
    }

    #[Test]
    public function a_line_in_time_has_a_nought_where_nothing_was_sold_and_says_which_days_each_point_is_of(): void
    {
        $line = $this->unattended($this->ours, fn (): array => $this->figures()->series($this->ours, 'invoiced_revenue', 'month', DateRange::of('2026-04-10', '2026-06-01')));

        $this->assertSame([
            ['2026-04-10', '2026-04-30', '0.000'], ['2026-05-01', '2026-05-31', '1200.750'], ['2026-06-01', '2026-06-01', '0.000'],
        ], array_map(static fn (Figure $one): array => [$one->days->startDate(), $one->days->endDate(), $one->metric->decimal()], $line));

        $both = $this->unattended($this->twoBooks, fn (): array => $this->figures()->series($this->twoBooks, 'invoiced_revenue', 'month', $this->may));
        $this->assertSame([null, '100.00', '200.00'], [$both[0]->metric->decimal(), $both[0]->parts[0]['metric']->decimal(), $both[0]->parts[1]['metric']->decimal()]);
    }

    #[Test]
    public function what_is_known_only_as_it_stands_is_not_told_of_days_that_have_passed(): void
    {
        $past = $this->unattended($this->ours, fn (): Figure => $this->figures()->metric($this->ours, 'stock_quantity', $this->may));

        $this->assertSame(Unavailable::DATA_NOT_AVAILABLE, $past->metric->reason);
        $this->assertSame([], $this->unattended($this->ours, fn (): array => $this->figures()->series($this->ours, 'stock_quantity', 'month', $this->may)));
    }

    #[Test]
    public function a_figure_becomes_evidence_that_carries_what_its_reader_has_to_hold(): void
    {
        $kept = $this->unattended($this->ours, function () {
            $draft = EvidenceDraft::ofFigure($this->figures()->metric($this->ours, self::SALES, $this->may));

            return [app(EvidenceDesk::class)->keep($this->ours, $draft), app(EvidenceDesk::class)->keep($this->ours, $draft)];
        });

        $this->assertTrue($kept[0]->is($kept[1]));
        $this->assertSame(['1200.750', 'KWD', Standing::VERIFIED_INTERNAL, '2026-05-01', '2026-05-31'], [
            $kept[0]->value, $kept[0]->currency, $kept[0]->standing, $kept[0]->happened_from->toDateString(), $kept[0]->happened_to->toDateString(),
        ]);
        $this->assertEqualsCanonicalizing([P::STRATEGY_VIEW_FINANCE, P::FINANCE_VIEW], $kept[0]->needs);

        $unknown = $this->unattended($this->ours, fn () => EvidenceDraft::ofFigure($this->figures()->metric($this->ours, 'net_margin_of_the_moon', $this->may)));
        $this->assertSame([Standing::UNKNOWN, null], [$unknown->standing, $unknown->value]);
    }

    #[Test]
    public function a_figure_that_is_known_is_evidence_without_a_doubt_and_one_that_is_doubted_says_why(): void
    {
        $sure = $this->evidenceOf($this->ours, self::SALES);
        $this->assertSame([Standing::VERIFIED_INTERNAL, []], [$sure->standing, $sure->limitations]);

        // What is open on a day is of that day, and not of the month before it.
        $open = $this->evidenceOf($this->ours, 'receivables');
        $this->assertSame([[], '2026-05-31', '2026-05-31'], [$open->limitations, $open->happenedFrom, $open->happenedTo]);

        DB::table('sync_checkpoints')->where('odoo_connection_id', $this->books['ours']->odoo_connection_id)->update(['backfill_complete' => false, 'backfill_oldest_date' => '2026-05-02']);
        $doubted = $this->evidenceOf($this->ours, 'receivables');
        $this->assertSame(Standing::ESTIMATED, $doubted->standing);
        $this->assertSame(['The books have been read back to 2 May 2026 only. What was open before then is missing here.'], array_map(static fn (Said $one): string => $one->in('en'), $doubted->limitations));
        $this->assertStringContainsString('2026', $doubted->limitations[0]->in('ar'));

        $missing = $this->evidenceOf($this->ours, self::SALES);
        $this->assertSame([Standing::UNKNOWN, 1], [$missing->standing, count($missing->limitations)]);
    }

    #[Test]
    public function a_company_is_verified_only_as_far_as_every_one_of_its_books_is_known(): void
    {
        $all = $this->evidenceOf($this->twoBooks, self::SALES);
        $this->assertSame([Standing::VERIFIED_INTERNAL, 1], [$all->standing, count($all->limitations)]);

        DB::table('sync_checkpoints')->where('odoo_connection_id', $this->books['riyadh']->odoo_connection_id)->where('step_key', 'invoices')->update(['backfill_complete' => false, 'backfill_oldest_date' => '2026-05-10']);
        $half = $this->evidenceOf($this->twoBooks, self::SALES);

        $this->assertSame([Standing::UNKNOWN, null, 2], [$half->standing, $half->value, count($half->limitations)]);
        $this->assertStringStartsWith($this->books['riyadh']->name.': ', $half->limitations[1]->in('en'));
        $this->assertStringContainsString('10 May 2026', $half->limitations[1]->in('en'));

        $row = $this->unattended($this->twoBooks, function () use ($half): array {
            $record = StrategyProfileVersion::make($this->twoBooks, [], $this->owner);
            app(EvidenceDesk::class)->attach($record, app(EvidenceDesk::class)->keep($this->twoBooks, $half), EvidenceKind::SUPPORTS);

            return EvidenceAnswer::of(app(EvidenceDesk::class)->of($record, $this->owner))['rows'][0];
        });
        $parts = array_column($row['parts'], null, 'name');
        $this->assertNotNull($parts[$this->books['gulf']->name]['value']);
        $this->assertSame([null, true], [$parts[$this->books['riyadh']->name]['value'], $parts[$this->books['riyadh']->name]['why'] instanceof Said]);
    }

    private function evidenceOf(LegalEntity $company, string $figure): EvidenceDraft
    {
        return $this->unattended($company, fn () => EvidenceDraft::ofFigure($this->figures()->metric($company, $figure, $this->may)));
    }

    private function figures(): CompanyFigures
    {
        return app(CompanyFigures::class);
    }
}
