<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Events;

use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Models\WorkforceEvent;
use App\Models\WorkforceOffice;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** What happened has a number of its office, is written with the change and says no name and no sentence. */
final class OfficeEventsTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices();
    }

    #[Test]
    public function each_office_counts_its_own_and_nothing_of_one_is_told_in_another(): void
    {
        $here = $this->employ($this->oursOffice);
        $there = $this->employ($this->theirsOffice);
        $this->tell($this->oursOffice, new OfficeEvent(EventType::DeploymentStage, Actor::person($this->owner), deployment: $here->id, facts: ['from' => 'approved', 'to' => 'active']));
        $this->tell($this->theirsOffice, new OfficeEvent(EventType::DeploymentStage, Actor::person($this->owner), deployment: $there->id, facts: ['from' => 'approved', 'to' => 'active']));
        $this->tell($this->oursOffice, new OfficeEvent(EventType::DeploymentStage, Actor::platform(), deployment: $here->id, facts: ['from' => 'active', 'to' => 'suspended', 'why' => 'end_date']));

        $after = fn (int $seq): array => $this->inOffice($this->oursOffice, $this->insider, static fn (WorkforceOffice $office): array => app(OfficeEvents::class)->after($office, $seq));

        $this->assertSame([[1, 'active'], [2, 'suspended']], array_map(static fn (WorkforceEvent $one): array => [$one->seq, $one->facts['to']], $after(0)));
        $this->assertSame([2], array_column(array_map(static fn (WorkforceEvent $one): array => $one->toArray(), $after(1)), 'seq'));
        // Asked for the other office while standing in this one, there is nothing.
        $this->assertSame([], $this->inOffice($this->oursOffice, $this->insider, fn (): array => app(OfficeEvents::class)->after($this->theirsOffice, 0)));
    }

    #[Test]
    public function a_change_that_is_taken_back_takes_its_event_and_its_number_with_it(): void
    {
        $this->tell($this->oursOffice, $this->missed());

        try {
            DB::transaction(function (): void {
                app(OfficeEvents::class)->tell($this->oursOffice, $this->missed());

                throw new RuntimeException('Invented');
            });
        } catch (RuntimeException) {
        }

        $this->tell($this->oursOffice, $this->missed());
        $this->assertSame([1, 2], DB::table('workforce_events')->where('office_id', $this->oursOffice->id)->orderBy('seq')->pluck('seq')->all());
    }

    #[Test]
    public function an_event_is_never_changed_and_never_removed(): void
    {
        $event = $this->tell($this->oursOffice, $this->missed());

        foreach ([static fn () => DB::table('workforce_events')->where('id', $event->id)->update(['seq' => 9]), static fn () => DB::table('workforce_events')->where('id', $event->id)->delete(),
            fn () => DB::table('workforce_offices')->where('id', $this->oursOffice->id)->update(['last_seq' => 0])] as $change) {
            try {
                DB::transaction($change);
                $this->fail('It was changed.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function a_sentence_a_name_and_a_key_nobody_agreed_on_are_not_told(): void
    {
        foreach ([['why' => 'The customer Amber House has not paid'], ['why' => 'Amber'], ['title' => 'late'], ['why' => ['a', 'b']], ['schedule' => 1.5]] as $facts) {
            try {
                new OfficeEvent(EventType::ScheduleMissed, Actor::platform(), facts: $facts);
                $this->fail('It was told.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(['until' => '2027-07-01T09:00:00Z', 'to' => 'away'], (new OfficeEvent(EventType::PersonStanding, Actor::platform(), facts: ['until' => '2027-07-01T09:00:00Z', 'to' => 'away']))->facts);
    }

    #[Test]
    public function an_event_names_records_of_its_own_office_only(): void
    {
        $theirs = $this->employ($this->theirsOffice);

        $this->expectException(QueryException::class);
        $this->tell($this->oursOffice, new OfficeEvent(EventType::DeploymentStage, Actor::platform(), deployment: $theirs->id));
    }

    private function missed(): OfficeEvent
    {
        return new OfficeEvent(EventType::ScheduleMissed, Actor::platform(), facts: ['schedule' => 4, 'why' => 'office_is_paused']);
    }

    private function tell(WorkforceOffice $office, OfficeEvent $event): WorkforceEvent
    {
        return DB::transaction(static fn (): WorkforceEvent => app(OfficeEvents::class)->tell($office, $event));
    }
}
