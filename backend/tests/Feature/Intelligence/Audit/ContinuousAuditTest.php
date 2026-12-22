<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\Audit\BooksSweep;
use App\Domain\Intelligence\Audit\Checks\EntriesBalance;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\BooksAuditDetector;
use App\Domain\Notifications\NotificationTypes;
use App\Jobs\RunBooksAudit;
use App\Models\BooksAuditFinding;
use App\Models\BooksAuditSweep;
use App\Models\BooksAuditUnit;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use App\Models\Task;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InterruptedCheck;
use Tests\Support\MirroredBooks;

/**
 * What happens to the books every day when nobody asks: a run is opened, carried to its end, and
 * somebody is told of what was not there the day before.
 */
final class ContinuousAuditTest extends AuditTestCase
{
    // ─── The run of the day ───

    #[Test]
    public function every_company_an_entity_answers_for_gets_one_run_a_day(): void
    {
        Queue::fake();
        $this->link($this->home);
        $this->link($this->other);
        $this->link($this->sister, 'proposed');

        $this->artisan('premier:audit-books')->assertSuccessful();
        self::assertEqualsCanonicalizing([(int) $this->home->id, (int) $this->other->id], $this->sweeps()->pluck('company_id')->all());
        Queue::assertPushed(RunBooksAudit::class, 2);

        $this->artisan('premier:audit-books')->assertSuccessful();
        self::assertSame(2, $this->sweeps()->count(), 'And no second one on the same day.');

        $this->travel(1)->days();
        $this->artisan('premier:audit-books')->assertSuccessful();
        self::assertSame(4, $this->sweeps()->count());
    }

    /** What a half-read account holds would be the measure every later run is compared with. */
    #[Test]
    public function an_account_that_is_not_read_or_not_yet_read_through_is_left_alone(): void
    {
        Queue::fake();
        $this->link($this->home);
        $this->link($this->other);

        OdooConnection::query()->whereKey($this->other->odoo_connection_id)->update(['is_active' => false]);
        $step = SyncCheckpoint::query()->create(['odoo_connection_id' => $this->home->odoo_connection_id, 'model' => 'fixture', 'step_key' => 'fixture', 'backfill_complete' => false]);

        $this->artisan('premier:audit-books')->assertSuccessful();
        self::assertSame(0, $this->sweeps()->count());

        $step->update(['backfill_complete' => true]);
        $this->artisan('premier:audit-books')->assertSuccessful();
        self::assertSame([(int) $this->home->id], $this->sweeps()->pluck('company_id')->all());
    }

    #[Test]
    public function one_company_can_be_named_and_a_dry_run_opens_nothing(): void
    {
        Queue::fake();
        $this->link($this->home);
        $this->link($this->other);

        $this->artisan('premier:audit-books --dry-run')->assertSuccessful()->expectsOutputToContain((string) $this->home->displayName());
        self::assertSame(0, $this->sweeps()->count());

        $this->artisan('premier:audit-books --company='.$this->other->id)->assertSuccessful();
        self::assertSame([(int) $this->other->id], $this->sweeps()->pluck('company_id')->all());

        $this->artisan('premier:audit-books --company='.$this->sister->id)->assertFailed();
    }

    #[Test]
    public function a_run_over_the_years_that_stopped_is_taken_up_again(): void
    {
        Queue::fake();
        $this->link($this->home);
        $this->books->invoice('INV/1', '2024-03-10');
        [$years] = app(BooksSweep::class)->openHistory((int) $this->home->id, null);

        $this->artisan('premier:audit-books')->assertSuccessful();

        Queue::assertPushed(RunBooksAudit::class, static fn (RunBooksAudit $job): bool => $job->sweepId === (int) $years->id);
    }

    /** After the books have been read again in the night, and before the morning's notices. */
    #[Test]
    public function the_run_has_its_place_in_the_night(): void
    {
        $at = collect(app(Schedule::class)->events())->mapWithKeys(static fn ($event): array => [(string) $event->description => [$event->expression, (string) $event->timezone]]);

        self::assertSame(['17 3 * * *', 'Asia/Kuwait'], $at['Full re-read of every model to correct anything the incremental window missed']);
        self::assertSame(['10 5 * * *', 'Asia/Kuwait'], $at['Run every check on the books of each company a legal entity answers for']);
        self::assertSame(['15 7 * * *', 'Asia/Kuwait'], $at['Say what the last checks on the books found that the ones before had not']);
    }

    // ─── Carrying it to its end ───

    #[Test]
    public function a_long_run_gives_way_and_queues_the_rest_of_itself(): void
    {
        Queue::fake();
        $this->books->invoice('INV/1', '2026-03-10');
        $sweep = app(BooksSweep::class)->openRecent((int) $this->home->id);

        // The first check takes longer than a turn lasts.
        $real = app(EntriesBalance::class);
        $this->app->bind(EntriesBalance::class, fn (): InterruptedCheck => new InterruptedCheck($real, fn () => $this->travel(5)->minutes()));
        $this->carry($sweep);

        self::assertSame(1, $this->settled($sweep));
        self::assertTrue($sweep->refresh()->isOpen());
        Queue::assertPushed(RunBooksAudit::class, 1);

        $this->carry($sweep);
        self::assertSame(BooksAuditSweep::COMPLETE, $sweep->refresh()->state);
        Queue::assertPushed(RunBooksAudit::class, 1);

        // Whatever was queued twice finds nothing to do.
        $finished = $sweep->finished_at;
        $this->travel(1)->minutes();
        $this->carry($sweep);
        self::assertEquals($finished, $sweep->refresh()->finished_at);
    }

    /** Behind a real queue the job puts itself back while it is still running. */
    #[Test]
    public function a_run_queued_again_by_itself_is_not_dropped_as_a_duplicate(): void
    {
        config(['queue.default' => 'database']);
        $this->books->invoice('INV/1', '2026-03-10');
        $sweep = app(BooksSweep::class)->openRecent((int) $this->home->id);
        $real = app(EntriesBalance::class);
        $this->app->bind(EntriesBalance::class, fn (): InterruptedCheck => new InterruptedCheck($real, fn () => $this->travel(5)->minutes()));

        RunBooksAudit::dispatch((int) $sweep->id);
        RunBooksAudit::dispatch((int) $sweep->id);
        self::assertSame(1, DB::table('jobs')->count(), 'One is enough while it waits.');

        $this->artisan('queue:work database --once --queue=default')->assertSuccessful();
        self::assertSame(1, $this->settled($sweep));
        self::assertSame(1, DB::table('jobs')->count(), 'It queued the rest of itself.');

        $this->artisan('queue:work database --once --queue=default')->assertSuccessful();
        self::assertSame(BooksAuditSweep::COMPLETE, $sweep->refresh()->state);
        self::assertSame(0, DB::table('jobs')->count());
        self::assertSame(0, DB::table('failed_jobs')->count());
    }

    #[Test]
    public function a_run_whose_worker_was_killed_goes_on_after_a_pause_and_not_for_ever(): void
    {
        $this->travelTo(BusinessTime::today()->setTime(9, 0));
        Queue::fake();
        $this->books->invoice('INV/1', '2026-03-10');
        $sweep = app(BooksSweep::class)->openRecent((int) $this->home->id);
        $job = new RunBooksAudit((int) $sweep->id);

        $job->failed(null);
        Queue::assertPushed(RunBooksAudit::class, 1);
        Queue::assertPushed(RunBooksAudit::class, fn (RunBooksAudit $next): bool => $next->sweepId === (int) $sweep->id && $next->delay > now());

        // Everything in it is settled and only the last stroke is missing: nothing would stop that
        // one from failing every few minutes, so it is left for the morning.
        DB::table('books_audit_units')->update(['state' => BooksAuditUnit::CLEAN, 'settled_at' => now()]);
        $job->failed(null);
        Queue::assertPushed(RunBooksAudit::class, 1);

        // The job that was queued above and never started stands in the way of another for a while.
        $this->travel($job->uniqueFor() + 1)->seconds();
        $this->link($this->home);
        $this->artisan('premier:audit-books')->assertSuccessful();
        Queue::assertPushed(RunBooksAudit::class, 2);

        $this->carry($sweep);
        self::assertSame(BooksAuditSweep::COMPLETE, $sweep->refresh()->state);
        $job->failed(null);
        Queue::assertPushed(RunBooksAudit::class, 2);
    }

    // ─── The work it asks for ───

    #[Test]
    public function something_urgent_and_new_opens_one_task_for_the_company(): void
    {
        $this->offBalance('OFF/1');
        $this->carry(app(BooksSweep::class)->openRecent((int) $this->home->id));

        $task = Task::query()->withoutGlobalScopes()->sole();
        self::assertSame(
            [Task::AUDIT_REVIEW, Task::SCOPE_COMPANY, (int) $this->home->id, Task::OPEN],
            [$task->kind, $task->scope_kind, $task->company_id, $task->state],
        );
        self::assertStringNotContainsString('OFF/1', $task->title.$task->detail);

        $this->travel(1)->days();
        $this->offBalance('OFF/2', '2026-07-16');
        $this->carry(app(BooksSweep::class)->openRecent((int) $this->home->id));
        self::assertSame(1, Task::query()->withoutGlobalScopes()->count(), 'The one that is open covers it.');

        app(TaskBoard::class)->move($task, Task::DONE, $this->userWith([], [(int) $this->home->id]));
        $this->travel(1)->days();
        $this->carry(app(BooksSweep::class)->openRecent((int) $this->home->id));
        self::assertSame(1, Task::query()->withoutGlobalScopes()->count(), 'Nothing new, so nothing more to do.');

        $this->travel(1)->days();
        $this->offBalance('OFF/3', '2026-07-18');
        $this->carry(app(BooksSweep::class)->openRecent((int) $this->home->id));
        self::assertSame(2, Task::query()->withoutGlobalScopes()->count());
    }

    #[Test]
    public function what_can_wait_opens_no_task_and_neither_does_a_run_over_the_years(): void
    {
        $this->books->bill('BILL/1', '2026-03-10', ['ref' => null]);
        $this->carry(app(BooksSweep::class)->openRecent((int) $this->home->id));
        self::assertGreaterThan(0, BooksAuditFinding::query()->withoutCompanyScope()->count());
        self::assertSame(0, Task::query()->withoutGlobalScopes()->count());

        $this->offBalance('OFF/1');
        [$years] = app(BooksSweep::class)->openHistory((int) $this->home->id, '2026-01-01');
        $this->carry($years);
        self::assertSame(0, Task::query()->withoutGlobalScopes()->count(), 'Somebody asked for that one and is reading it.');
    }

    // ─── Who is told ───

    #[Test]
    public function each_reader_is_told_only_of_what_they_may_read(): void
    {
        $home = [(int) $this->home->id];
        $all = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::SALES_VIEW], $home);
        $sales = $this->userWith([Permissions::LEGAL_VIEW, Permissions::SALES_VIEW], $home);
        $law = $this->userWith([Permissions::LEGAL_VIEW], $home);
        $elsewhere = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], [(int) $this->sister->id]);
        $outside = $this->userWith([Permissions::FINANCE_VIEW, Permissions::SALES_VIEW], $home);
        $entity = $this->link($this->home);

        $this->offBalance('OFF/1');
        $this->books->order('SO/1', '2026-03-10', [['ordered' => '1', 'moved' => '2', 'invoiced' => '2']]);
        $this->carry(app(BooksSweep::class)->openRecent($home[0]));
        $this->tell();

        $told = Notification::query()->get()->keyBy('user_id');
        self::assertEqualsCanonicalizing([$all->id, $sales->id], $told->keys()->all());
        self::assertGreaterThan($told[$sales->id]->data['found'], $told[$all->id]->data['found']);
        self::assertSame('danger', $told[$all->id]->severity, 'The entry that does not balance.');
        self::assertNotSame('danger', $told[$sales->id]->severity, 'And nothing in it says there is one.');
        self::assertSame(0, $told[$sales->id]->data['urgent']);
        self::assertSame("/legal/audit?entity={$entity->id}&company={$this->home->id}", $told[$all->id]->deep_link);

        foreach ([$law, $elsewhere, $outside] as $nobody) {
            self::assertFalse($told->has($nobody->id));
        }

        // Counted from the checks each of them may read, and nothing else about a record is said.
        $said = self::written($told->values()->toArray());
        foreach (['OFF/1', 'SO/1', 'KWD', '10.000', '9.000'] as $detail) {
            self::assertStringNotContainsString($detail, $said);
        }

        // Nor is a notice made out to anybody else for something further on to throw away.
        $made = iterator_to_array(app(BooksAuditDetector::class)->detect(DetectionWindow::firstRun()), false);
        self::assertEqualsCanonicalizing([$all->id, $sales->id], array_map(static fn (Candidate $one): ?int => $one->onlyForUserId, $made));
    }

    /** Its findings are read on the page of the entity that answers for it, and there is none. */
    #[Test]
    public function nobody_is_sent_to_the_books_of_a_company_no_entity_answers_for(): void
    {
        $this->reader();
        $entity = $this->link($this->home);
        $this->offBalance('OFF/1');
        $this->carry(app(BooksSweep::class)->openRecent((int) $this->home->id));

        DB::table('legal_entity_companies')->where('legal_entity_id', $entity->id)->update(['link_state' => 'unlinked', 'unlinked_at' => now()]);
        $this->tell();
        self::assertSame(0, Notification::query()->count());

        $again = $this->link($this->home);
        $this->tell();
        self::assertStringContainsString('entity='.$again->id.'&', Notification::query()->sole()->deep_link);
    }

    #[Test]
    public function only_what_is_new_is_announced_and_only_once(): void
    {
        $reader = $this->reader();
        $this->link($this->home);
        $this->offBalance('OFF/1');
        $this->carry(app(BooksSweep::class)->openRecent((int) $this->home->id));
        $this->tell();
        $this->tell();

        $first = Notification::query()->sole();
        self::assertSame($reader->id, $first->user_id);
        self::assertStringContainsString('first checks', $first->title);

        $this->travel(1)->days();
        $this->carry(app(BooksSweep::class)->openRecent((int) $this->home->id));
        $this->tell();
        self::assertSame(1, Notification::query()->count(), 'The same entry is still wrong, and that is not news.');

        $this->travel(1)->days();
        $this->offBalance('OFF/2', '2026-07-17');
        $this->carry(app(BooksSweep::class)->openRecent((int) $this->home->id));
        $this->tell();

        $second = Notification::query()->latest('id')->first();
        self::assertSame(1, $second->data['found']);
        self::assertStringContainsString('New findings', $second->title);
        self::assertStringContainsString('1', $second->body_ar);
        self::assertDoesNotMatchRegularExpression('/[٠-٩]/u', $second->title_ar.$second->body_ar);
    }

    /** A morning on which nothing was evaluated does not lose what that day's run found. */
    #[Test]
    public function a_run_nobody_was_told_of_is_told_the_next_morning_and_not_a_week_later(): void
    {
        $this->reader();
        $this->link($this->home);
        $this->offBalance('OFF/1');
        $this->carry(app(BooksSweep::class)->openRecent((int) $this->home->id));

        $this->travel(26)->hours();
        $this->tell();
        self::assertSame(1, Notification::query()->count());

        Notification::query()->delete();
        $this->travel(7)->days();
        $this->tell();
        self::assertSame(0, Notification::query()->count());
    }

    /** That a second company has not booked something is news for who may open it, and for nobody else. */
    #[Test]
    public function what_is_found_between_two_companies_is_told_to_who_may_open_both(): void
    {
        $this->home->forceFill(['vat' => 'KW-500'])->save();
        $this->sister->forceFill(['vat' => 'AE-700'])->save();
        $theirs = (new MirroredBooks($this->sister, 50000))->readEverything();
        $theirs->partner('Fixture Home', ['vat' => 'KW-500']);
        $this->ofOneEntity($this->link($this->home), $this->sister);

        // A sale their books do not know, and nothing else wrong with it.
        $this->books->invoice('INV/1', '2026-03-10', ['partner' => $this->books->partner('Fixture Sister', ['vat' => 'AE-700'])]);
        $this->carry(app(BooksSweep::class)->openRecent((int) $this->home->id));
        BooksAuditFinding::query()->withoutCompanyScope()->whereNull('other_company_id')->delete();

        $permissions = [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW];
        $one = $this->userWith($permissions, [(int) $this->home->id]);
        $both = $this->userWith($permissions, [(int) $this->home->id, (int) $this->sister->id]);
        $this->tell();

        self::assertSame([$both->id], Notification::query()->pluck('user_id')->all());
        self::assertFalse($one->canAccessCompany((int) $this->sister->id));

        // Once the two may not be set side by side, there is nothing to tell anybody.
        Notification::query()->delete();
        DB::table('legal_entity_companies')->where('company_id', $this->sister->id)
            ->update(['link_state' => 'unlinked', 'unlinked_by' => $both->id, 'unlinked_at' => now()]);
        $this->tell();
        self::assertSame(0, Notification::query()->count());
    }

    // ─── Helpers ───

    private function link(Company $company, string $state = 'verified'): LegalEntity
    {
        $entity = LegalEntity::query()->withoutGlobalScopes()->create(['name' => 'Fixture '.$company->id, 'country_code' => $company->country_code]);
        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => $state,
            ...($state === 'verified' ? ['verified_by' => $this->userWith([])->id, 'verified_at' => now()] : []),
        ]);

        return $entity;
    }

    private function carry(BooksAuditSweep $sweep): void
    {
        $this->app->call([new RunBooksAudit((int) $sweep->id), 'handle']);
    }

    /** The morning's notices, for these two companies. */
    private function tell(): void
    {
        $this->artisan('notifications:evaluate --type='.NotificationTypes::AUDIT_FINDINGS)->assertSuccessful();
    }

    private function reader(): User
    {
        return $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], [(int) $this->home->id]);
    }

    private function offBalance(string $name, string $on = '2026-03-10'): void
    {
        $this->books->entry($name, $on, [
            [$this->books->account('asset_cash', 'Fixture bank'), '10.000', '0'],
            [$this->books->account('liability_current', 'Fixture accrual'), '0', '9.000'],
        ]);
    }

    /** @return Builder<BooksAuditSweep> */
    private function sweeps(): Builder
    {
        return BooksAuditSweep::query()->withoutCompanyScope()->orderBy('id');
    }

    private function settled(BooksAuditSweep $sweep): int
    {
        return DB::table('books_audit_units')->where('books_audit_sweep_id', $sweep->id)->whereNotNull('settled_at')->count();
    }
}
