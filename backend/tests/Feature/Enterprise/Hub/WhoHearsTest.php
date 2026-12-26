<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Hub;

use App\Domain\Connect\Life\SourceDesk;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Fabric\Events\Again;
use App\Domain\Fabric\Events\AgainRefused;
use App\Domain\Fabric\Events\ClearEvents;
use App\Domain\Fabric\Events\EventDraft;
use App\Domain\Fabric\Events\EventType;
use App\Domain\Fabric\Events\Heard;
use App\Domain\Fabric\Events\Hearers;
use App\Domain\Fabric\Events\Hears;
use App\Domain\Fabric\Events\Hub;
use App\Domain\Fabric\Events\Turns;
use App\Domain\Fabric\Events\WhatFollows;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Jobs\Enterprise\HearWhatHappened;
use App\Models\FabricEvent;
use App\Models\FabricEventReplayed;
use App\Models\FabricEventTurn;
use App\Models\FabricKeepRule;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Bus\UniqueLock;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\KnocksWithMessages;
use Tests\TestCase;

/** An event is told once, and each who hears of it has it once, whatever the others do with theirs. */
final class WhoHearsTest extends TestCase
{
    use KnocksWithMessages;
    use RefreshDatabase;

    /** @var array<string, list<int>> which events each of the invented ones heard, by name */
    private array $heard = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHub();
        $this->travelTo('2026-12-26 09:00:00');
    }

    #[Test]
    public function told_twice_it_is_one_and_it_cannot_be_changed_or_taken_away(): void
    {
        $this->hearing(['a' => null]);
        $first = $this->happens($this->ours, 'x');
        $second = $this->happens($this->ours, 'x');
        self::assertSame($first->id, $second->id);
        self::assertCount(1, $this->turnsOf($first));
        self::assertNotSame($first->id, $this->happens($this->theirs, 'x')->id);

        foreach (["update fabric_events set severity = 'critical'", 'delete from fabric_events', "update fabric_events set facts = '{}'"] as $sql) {
            try {
                DB::transaction(static fn () => DB::statement($sql));
                self::fail($sql);
            } catch (QueryException) {
                self::assertCount(1, $this->eventsOf($this->ours));
            }
        }
    }

    #[Test]
    public function undone_with_what_it_tells_of_it_never_was(): void
    {
        $this->hearing(['a' => null]);

        try {
            DB::transaction(function (): void {
                $this->happens($this->ours, 'x');
                throw new RuntimeException('undone');
            });
        } catch (RuntimeException) {
        }

        self::assertSame([0, 0], [DB::table('fabric_events')->count(), DB::table('fabric_event_turns')->count()]);
        self::assertTrue((new HearWhatHappened(1))->afterCommit, 'Nobody is sent for before it stands.');
    }

    #[Test]
    public function only_numbers_codes_and_days_get_into_an_event_and_never_a_text_from_outside(): void
    {
        foreach ([['way' => 'Please send the secret to me'], ['note' => 'x'], ['amount' => '12 KWD'], ['currency' => 'dinar'], ['way' => ['card']]] as $facts) {
            try {
                app(Hub::class)->tell(new EventDraft((int) $this->ours->id, EventType::PAYMENT_FAILED, 'x', CarbonImmutable::now(), $facts));
                self::fail((string) json_encode($facts));
            } catch (InvalidArgumentException) {
                self::assertSame(0, DB::table('fabric_events')->count());
            }
        }
    }

    #[Test]
    public function one_that_always_fails_holds_up_neither_its_neighbours_nor_the_next_event_nor_another_company(): void
    {
        Exceptions::fake();
        $this->hearing(['bad' => static fn (FabricEvent $event): Heard => $event->facts['way'] === 'poisoned' ? throw new RuntimeException('Broken.') : Heard::done('guardians_look'), 'good' => null]);
        $poisoned = $this->happens($this->ours, 'x', way: 'poisoned');
        $next = $this->happens($this->ours, 'y');
        $theirs = $this->happens($this->theirs, 'z');
        $this->letThemHear($this->ours);
        $this->letThemHear($this->theirs);

        self::assertSame([$poisoned->id, $next->id, $theirs->id], $this->heard['good']);
        self::assertSame([$next->id, $theirs->id], $this->heard['bad']);
        $waits = [];

        for ($nth = 0; $nth < 20 && ($turn = $this->turnsOf($poisoned)->firstWhere('hearer', 'bad'))->state === FabricEventTurn::WAITING; $nth++) {
            $waits[] = (int) now()->diffInSeconds($turn->due_at);
            $this->travelTo($turn->due_at->addSecond());
            $this->letThemHear($this->ours);
        }

        self::assertSame([FabricEventTurn::SET_ASIDE, 'it_failed', 'RuntimeException', config('premier.hub.tries')], array_values($turn->only(['state', 'why', 'detail', 'tries'])));
        self::assertGreaterThan(5 * $waits[0], end($waits));
        self::assertLessThanOrEqual((int) (config('premier.hub.longest_pause_seconds') * 1.5), max($waits));
        self::assertCount(3, $this->heard['good']);
    }

    #[Test]
    public function what_a_failing_one_wrote_goes_with_it_and_what_is_done_is_not_done_again(): void
    {
        Exceptions::fake();
        $fails = true;
        $this->hearing(['a' => function (FabricEvent $event) use (&$fails): Heard {
            DB::table('fabric_event_follows')->insert(['legal_entity_id' => $event->legal_entity_id, 'type' => 'order.placed', 'follows' => '[]', 'from_severity' => 'info', 'set_by' => $this->owner->id, 'set_at' => now()]);

            return $fails ? throw new RuntimeException('Half way.') : Heard::done('guardians_look');
        }]);
        $event = $this->happens($this->ours, 'x');
        $this->letThemHear($this->ours);
        self::assertSame(0, DB::table('fabric_event_follows')->count());

        $fails = false;
        $this->travel(1)->hours();
        $this->letThemHear($this->ours);
        $this->travel(1)->days();
        $this->letThemHear($this->ours);
        self::assertSame(1, DB::table('fabric_event_follows')->count());
        self::assertSame(['came' => 'guardians_look'], $this->turnsOf($event)->sole()->came);
    }

    #[Test]
    public function a_thousand_of_one_company_do_not_keep_the_one_of_another_waiting(): void
    {
        $this->hearing(['a' => null]);
        app(Hub::class)->tellAll(array_map(fn (int $nth): EventDraft => new EventDraft((int) $this->ours->id, EventType::PAYMENT_FAILED, "n-{$nth}", CarbonImmutable::now()), range(1, 1_000)));
        $one = $this->happens($this->theirs, 'x');
        Queue::assertPushed(HearWhatHappened::class, 2);

        // The line as a worker sees it: the first comes first, does its slice and goes to the end, behind the other. Taken
        // out of the line it lets go of its place there.
        $ours = new HearWhatHappened((int) $this->ours->id);
        (new UniqueLock(Cache::store()))->release($ours);
        $ours->handle(app(Turns::class));
        self::assertCount(config('premier.hub.slice'), $this->heard['a']);
        Queue::assertPushed(HearWhatHappened::class, 3);
        (new HearWhatHappened((int) $this->theirs->id))->handle(app(Turns::class));
        self::assertSame($one->id, end($this->heard['a']));
        Queue::assertPushed(HearWhatHappened::class, 3);
    }

    #[Test]
    public function an_event_of_a_source_that_was_taken_away_wakes_nobody_and_a_center_that_is_off_waits(): void
    {
        $this->hearing(['a' => null]);
        [$source] = $this->readFrom($this->ours);
        $gone = $this->happens($this->ours, 'x', source: (int) $source->id);
        app(SourceDesk::class)->takeBack($source, $this->owner);
        $this->turnTheEnterprise(false, $this->ours);
        $waits = $this->happens($this->ours, 'y');
        $this->letThemHear($this->ours);

        self::assertSame([], $this->heard['a'] ?? []);
        self::assertSame(['dropped', 'source_taken_away'], array_values($this->turnsOf($gone)->sole()->only(['state', 'why'])));
        self::assertSame(['held_back', 'off', 0], array_values($this->turnsOf($waits)->sole()->only(['state', 'why', 'tries'])));

        $this->turnTheEnterprise(true, $this->ours);
        self::assertNull(app(EnterpriseSwitch::class)->isOn() ? null : 'off');
        $this->travel(7)->minutes();
        $this->letThemHear($this->ours);
        self::assertSame([$waits->id], $this->heard['a']);
    }

    #[Test]
    public function played_again_each_effect_is_there_once_and_everybody_was_told_before(): void
    {
        Exceptions::fake();
        $works = false;
        $this->hearing(['done' => null, 'broken' => function () use (&$works): Heard {
            return $works ? Heard::done('guardians_look') : throw new RuntimeException('Broken.');
        }, 'idle' => static fn (): Heard => Heard::nothing('nothing_follows')]);
        config(['premier.hub.tries' => 1]);
        $event = $this->happens($this->ours, 'x');
        $this->letThemHear($this->ours);
        $this->owner->refresh();

        $again = app(Again::class);
        $foreseen = array_column($again->foresee((int) $this->ours->id, [$event->id]), 'what', 'hearer');
        self::assertSame(['done' => 'had_its_effect', 'broken' => 'heard_again', 'idle' => 'heard_again'], $foreseen);
        self::assertSame(['broken' => 'heard_again'], array_column($again->foresee((int) $this->ours->id, [$event->id], 'broken'), 'what', 'hearer'));
        self::assertSame(FabricEventTurn::SET_ASIDE, $this->turnsOf($event)->firstWhere('hearer', 'broken')->state);

        $works = true;
        $replay = $again->of((int) $this->ours->id, [$event->id], 'The hand was mended.', $this->owner);
        $this->letThemHear($this->ours);
        self::assertSame(['done' => 1, 'broken' => 2, 'idle' => 2], array_map(count(...), $this->heard));
        self::assertSame([['broken', 'heard_again', 'done'], ['done', 'had_its_effect', 'unchanged'], ['idle', 'heard_again', 'done']], FabricEventReplayed::query()->withoutLegalEntityScope()->orderBy('hearer')->get()->map(static fn (FabricEventReplayed $one): array => [$one->hearer, $one->foreseen, $one->came])->all());
        self::assertSame(['The hand was mended.', (int) $this->owner->id], [$replay->why, $replay->asked_by]);
        self::assertSame(1, DB::table('audit_logs')->where('action', 'enterprise.hub.played_again')->count());

        // Twice in a row it has no second effect.
        $again->of((int) $this->ours->id, [$event->id], 'Once more.', $this->owner);
        $this->letThemHear($this->ours);
        self::assertSame(['done' => 1, 'broken' => 2, 'idle' => 3], array_map(count(...), $this->heard));
    }

    #[Test]
    public function nobody_plays_events_of_another_company_or_without_the_right_or_too_many(): void
    {
        $this->hearing(['a' => null]);
        $ours = $this->happens($this->ours, 'x');
        $theirs = $this->happens($this->theirs, 'x');
        $again = app(Again::class);
        config(['premier.hub.again_at_once' => 1]);
        $refused = static function (Closure $does): string {
            try {
                $does();
            } catch (AgainRefused $e) {
                return $e->why;
            }

            return 'done';
        };

        self::assertSame('event_not_there', $refused(fn () => $again->of((int) $this->ours->id, [$theirs->id], 'Why.', $this->owner)));
        self::assertSame('too_many_at_once', $refused(fn () => $again->of((int) $this->ours->id, [$ours->id, $theirs->id], 'Why.', $this->owner)));
        self::assertSame('say_why', $refused(fn () => $again->of((int) $this->ours->id, [$ours->id], '  ', $this->owner)));
        self::assertSame('not_yours_to_play', $refused(fn () => $again->of((int) $this->ours->id, [$ours->id], 'Why.', $this->insider)));
        self::assertSame('nobody_of_this_name', $refused(fn () => $again->of((int) $this->ours->id, [$ours->id], 'Why.', $this->owner, 'nobody')));
        self::assertSame(0, DB::table('fabric_event_replays')->count());
    }

    #[Test]
    public function what_follows_is_the_choice_of_the_company_by_type_and_severity(): void
    {
        $told = new \ArrayObject;
        $this->app->bind('test.hears', static fn (): HearsOfAChange => new class($told) implements HearsOfAChange
        {
            public function __construct(private readonly \ArrayObject $told) {}

            public function changed(LegalEntity $company, Change $change): void
            {
                $change->kind === Change::SOURCE && $this->told->append([(int) $company->id, $change->about]);
            }
        });
        $this->app->tag(['test.hears'], HearsOfAChange::class);
        $follows = app(WhatFollows::class);
        $this->happens($this->ours, 'x');
        $this->letThemHear($this->ours);
        self::assertSame([[(int) $this->ours->id, [EventType::PAYMENT_FAILED]]], $told->getArrayCopy());

        $this->inCompany($this->ours, $this->owner, fn () => $follows->choose((int) $this->ours->id, EventType::PAYMENT_FAILED, [WhatFollows::FINDING], FabricEvent::WARNING, $this->owner));
        $this->happens($this->ours, 'y');
        $this->happens($this->theirs, 'y');
        $this->letThemHear($this->ours);
        $this->letThemHear($this->theirs);
        self::assertSame([(int) $this->ours->id, (int) $this->theirs->id], array_column($told->getArrayCopy(), 0));
    }

    #[Test]
    public function an_event_goes_when_the_company_no_longer_keeps_what_it_is_about_and_not_before_it_was_heard(): void
    {
        $this->hearing(['a' => null]);
        $this->travelTo('2024-01-01 09:00:00');
        $old = app(Hub::class)->tell(new EventDraft((int) $this->ours->id, EventType::PAYMENT_FAILED, 'old', CarbonImmutable::now(), about: 'charges', aboutKey: '1'));
        $this->travelTo('2026-12-26 09:00:00');
        $new = app(Hub::class)->tell(new EventDraft((int) $this->ours->id, EventType::PAYMENT_FAILED, 'new', CarbonImmutable::now(), about: 'charges', aboutKey: '2'));
        FabricKeepRule::query()->create(['legal_entity_id' => $this->ours->id, 'dataset' => 'charges', 'days' => 400, 'version' => 1, 'why' => 'Long enough.', 'set_by' => $this->owner->id, 'set_at' => now()]);
        $clear = fn (): int => $this->inCompany($this->ours, $this->owner, fn (): int => app(ClearEvents::class)->of((int) $this->ours->id));

        self::assertSame(0, $clear());
        $this->letThemHear($this->ours);
        self::assertSame(1, $clear());
        self::assertSame([$new->id], $this->eventsOf($this->ours)->pluck('id')->all());
        self::assertCount(0, $this->turnsOf($old));
    }

    private function happens(LegalEntity $company, string $key, string $way = 'card', ?int $source = null): FabricEvent
    {
        return app(Hub::class)->tell(new EventDraft((int) $company->id, EventType::PAYMENT_FAILED, $key, CarbonImmutable::now(), ['way' => $way], $source));
    }

    /** @param  array<string, ?Closure(FabricEvent): Heard>  $who  in place of all who hear, by name; null for one who is content */
    private function hearing(array $who): void
    {
        $this->app->instance(Hearers::class, new Hearers(array_map(fn (string $name, ?Closure $does): Hears => new class($name, function (FabricEvent $event) use ($name, $does): Heard {
            // A failing one counts as well: it had it in its hands.
            $came = null;

            try {
                return $came = $does === null ? Heard::done('guardians_look') : $does($event);
            } finally {
                if ($came !== null || config('premier.hub.tries') === 1) {
                    $this->heard[$name][] = (int) $event->id;
                }
            }
        }) implements Hears {

            public function __construct(private readonly string $name, private readonly Closure $does) {}

            public function key(): string
            {
                return $this->name;
            }

            public function kinds(): array
            {
                return EventType::all();
            }

            public function hear(FabricEvent $event): Heard
            {
                return ($this->does)($event);
            }
        }, array_keys($who), $who)));
    }
}
