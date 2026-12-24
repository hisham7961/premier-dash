<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Console\Commands\DeliverScheduledReports;
use App\Models\ReportExport;
use App\Models\ReportSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

/** A delivery whose moment passed with nobody there to make it, and one that was begun and stopped. */
final class ReportsThatWereMissedTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->seedPermissions();
        $this->seedCompanies();
        $this->owner = $this->userWith([], [], isOwner: true);
        // A Monday.
        $this->at('2026-12-14 06:30');
    }

    /** The machine was off all Monday. The report is of the week, and the week has only begun. */
    #[Test]
    public function a_weekly_report_whose_day_was_missed_comes_a_day_late_once_and_says_so(): void
    {
        $schedule = $this->schedule(ReportSchedule::WEEKLY, ['weekday' => 1]);

        foreach (range(15, 20) as $day) {
            $this->hourAt("2026-12-{$day} 08:00");
        }

        self::assertSame(['delivered', '2026-W51', 1], [$schedule->refresh()->last_status, $schedule->last_slot, ReportExport::query()->count()]);
        self::assertSame(['2026-12-15', '2026-12-14'], [$schedule->last_run_at->timezone('Asia/Kuwait')->toDateString(), $this->shown()['last_late_since']]);

        // The week after it comes on its day, and nothing is said of being late.
        $this->hourAt('2026-12-21 07:00');
        self::assertSame(['2026-W52', 2, null], [$schedule->refresh()->last_slot, ReportExport::query()->count(), $this->shown()['last_late_since']]);
    }

    /**
     * The machine was off from Monday the 14th before seven until Tuesday at two in the morning. The report of
     * Monday is of Sunday, and the one that comes on its day a few hours later is of Monday. No day is left out.
     */
    #[Test]
    public function a_report_made_late_covers_the_days_it_would_have_covered_on_its_day(): void
    {
        $this->schedule(ReportSchedule::DAILY, ['definition' => ['report' => 'sales_over_time', 'range' => 'yesterday']]);
        $this->hourAt('2026-12-15 02:00');
        $this->hourAt('2026-12-15 07:00');

        self::assertSame([['2026-12-13', '2026-12-13'], ['2026-12-14', '2026-12-14']], ReportExport::query()->orderBy('id')->get()
            ->map(static fn (ReportExport $made): array => [$made->filters['from'], $made->filters['to']])->all());
    }

    /** Due on 28 December and made on 3 January: of November, like the one that would have come on its day. */
    #[Test]
    public function a_monthly_report_made_in_the_month_after_is_still_of_the_month_it_was_due_for(): void
    {
        $this->schedule(ReportSchedule::MONTHLY, ['day_of_month' => 28, 'definition' => ['report' => 'sales_over_time', 'range' => 'last_month']]);
        $this->hourAt('2027-01-03 08:00');

        $made = ReportExport::query()->sole();
        self::assertSame(['2026-11-01', '2026-11-30'], [$made->filters['from'], $made->filters['to']]);
    }

    /** Wednesday, and it was set for Mondays. It begins with the next one. */
    #[Test]
    public function a_report_set_for_a_day_that_has_passed_or_switched_on_after_it_waits_for_the_next(): void
    {
        $this->at('2026-11-01 10:00');
        $moved = $this->schedule(ReportSchedule::WEEKLY, ['name' => 'Moved', 'weekday' => 5]);
        $paused = $this->schedule(ReportSchedule::WEEKLY, ['name' => 'Paused', 'weekday' => 1, 'enabled' => false]);
        $this->at('2026-12-16 10:00');
        $new = $this->schedule(ReportSchedule::WEEKLY, ['weekday' => 1]);
        $moved->update(['weekday' => 2]);
        $paused->update(['enabled' => true]);
        $this->hourAt('2026-12-16 11:00');

        self::assertSame([null, null, null], [$new->refresh()->last_slot, $moved->refresh()->last_slot, $paused->refresh()->last_slot]);
    }

    /** Another name is no reason to forget what was missed. */
    #[Test]
    public function a_report_that_is_only_renamed_is_still_made_up_for(): void
    {
        $schedule = $this->schedule(ReportSchedule::WEEKLY, ['weekday' => 1]);
        $this->at('2026-12-15 08:00');
        $schedule->update(['name' => 'Sales of the week']);
        $this->hourAt('2026-12-15 09:00');

        self::assertSame('2026-W51', $schedule->refresh()->last_slot);
    }

    /** Yesterday's arrived. Today's was begun, and the process was stopped before it was made. */
    #[Test]
    public function a_report_that_was_cut_off_is_said_to_be_and_made_after_all_once(): void
    {
        $schedule = $this->schedule(ReportSchedule::DAILY);
        $this->hourAt('2026-12-14 07:00');
        self::assertSame('delivered', $schedule->refresh()->last_status);

        $this->at('2026-12-15 07:00');
        self::assertTrue($this->begin($schedule));
        self::assertSame(['running', null], [$this->shown()['last_status'], $this->shown()['last_reason']]);

        // Somebody else may still be at it: half an hour is what one is given.
        $this->hourAt('2026-12-15 07:30');
        self::assertSame(['running', 1], [$this->shown()['last_status'], ReportExport::query()->count()]);

        $this->at('2026-12-15 07:31');
        self::assertSame(['failed', 'It stopped before it was finished.', 'توقّف قبل أن يكتمل.'], [
            $this->shown()['last_status'], $this->shown()['last_reason'], $this->shown()['last_reason_ar'],
        ]);

        foreach (range(8, 23) as $hour) {
            $this->hourAt("2026-12-15 {$hour}:00");
        }

        self::assertSame(['delivered', null, 2], [$this->shown()['last_status'], $this->shown()['last_reason'], ReportExport::query()->count()]);
    }

    /** One that takes the whole run down each time would keep everybody else's from being made. */
    #[Test]
    public function a_report_that_was_cut_off_twice_is_left_for_that_turn_and_says_that_it_failed(): void
    {
        $schedule = $this->schedule(ReportSchedule::DAILY);
        $this->at('2026-12-14 07:00');
        self::assertTrue($this->begin($schedule));
        $this->at('2026-12-14 08:00');
        self::assertTrue($this->begin($schedule->refresh()));

        $this->hourAt('2026-12-14 09:00');
        self::assertSame(['failed', 2, 0], [$schedule->refresh()->last_status, $schedule->last_attempts, ReportExport::query()->count()]);

        // The next day is another turn, with its own two.
        $this->hourAt('2026-12-15 07:00');
        self::assertSame(['delivered', 1, 1], [$schedule->refresh()->last_status, $schedule->last_attempts, ReportExport::query()->count()]);
    }

    /** What the command writes first. Nothing after it runs: a deployment, a full memory, a power cut. */
    private function begin(ReportSchedule $schedule): bool
    {
        $turn = $schedule->turn();

        return (new ReflectionMethod(DeliverScheduledReports::class, 'claim'))->invoke(app(DeliverScheduledReports::class), $schedule, $turn?->slot, $turn?->dueOn());
    }

    private function hourAt(string $when): void
    {
        $this->at($when);
        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();
    }

    private function at(string $when): void
    {
        $this->travelTo(CarbonImmutable::parse($when, 'Asia/Kuwait'));
    }

    /** @return array<string, mixed> */
    private function shown(): array
    {
        return $this->actingAs($this->owner)->getJson('/api/v1/reports/schedules')->assertOk()->json('data.0');
    }

    /** @param  array<string, mixed>  $with */
    private function schedule(string $cadence, array $with = []): ReportSchedule
    {
        return ReportSchedule::query()->create([
            'user_id' => $this->owner->id, 'name' => 'Sales', 'definition' => ['report' => 'sales_over_time', 'range' => 'last_30_days'],
            'definition_version' => 1, 'format' => 'csv', 'cadence' => $cadence, 'hour' => 7, 'enabled' => true, ...$with,
        ]);
    }
}
