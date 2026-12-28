<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Hub;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Hooks\HookClock;
use App\Domain\Connect\Hooks\MessageWork;
use App\Domain\Connect\Life\SourceDesk;
use App\Domain\Connect\Runs\RunDesk;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Events\EventType;
use App\Models\ConnectAccount;
use App\Models\ConnectDelivery;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\FabricRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\KnocksWithMessages;
use Tests\TestCase;

/** What is done about a message once it is inside: one fact and one event, by whichever way a change came first. */
final class OneChangeIsOneEventTest extends TestCase
{
    use KnocksWithMessages;
    use RefreshDatabase;

    /** @var array<string, Row> what the invented shop has */
    private array $shop = [];

    private ?Refused $answers = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHub();
        $this->travelTo('2026-12-26 09:00:00');
        $this->theProviderGives(function (Wanted $wanted): iterable {
            if ($this->answers !== null) {
                throw $this->answers;
            }

            if ($wanted->key !== null) {
                yield self::page([$this->shop[$wanted->key] ?? throw self::refused(Refused::GONE)]);
            } else {
                yield self::page(array_values($this->shop));
            }
        });
    }

    #[Test]
    public function by_message_by_reading_and_by_replay_in_every_order_a_change_is_one_fact_and_one_event(): void
    {
        [$source, $door, $secret] = $this->doorOf($this->ours);
        $stream = $this->streamOf($source);
        $ways = [
            'message' => function (string $key, string $nth) use ($door, $secret): void {
                $this->knock($door, $secret, '{"id":'.$key.'}', ['X-Shop-Message' => "{$key}-{$nth}"])->assertOk();
                $this->workOff($this->ours);
            },
            'reading' => fn () => $this->carry(app(RunDesk::class)->ask($stream, Taking::INCREMENTAL)),
            'replay' => fn (string $key) => $this->carry(app(RunDesk::class)->askForThese($stream, [$key], $this->owner)),
        ];
        $orders = [['message', 'reading', 'replay'], ['message', 'replay', 'reading'], ['reading', 'message', 'replay'], ['reading', 'replay', 'message'], ['replay', 'message', 'reading'], ['replay', 'reading', 'message']];

        foreach ($orders as $nth => $order) {
            $key = (string) (2_001 + $nth);
            $this->travel(1)->minutes();
            $this->shop = [$key => self::order($key, now()->toIso8601ZuluString(), placedAt: now()->toIso8601ZuluString())];

            foreach ([...$order, 'message'] as $turn => $way) {
                $ways[$way]($key, (string) $turn);
            }

            self::assertSame(1, FabricRecord::query()->withoutLegalEntityScope()->where('key', $key)->count(), implode(', ', $order));
            self::assertSame([$key], $this->eventsOf($this->ours, EventType::ORDER_PLACED)->where('about_key', $key)->pluck('about_key')->all(), implode(', ', $order));
        }

        self::assertCount(count($orders), $this->eventsOf($this->ours));
    }

    #[Test]
    public function the_trace_runs_from_the_message_to_the_fact_and_the_event(): void
    {
        [$source, $door, $secret] = $this->doorOf($this->ours);
        $this->shop = ['1001' => self::order('1001', '2026-12-26T09:00:00Z', placedAt: '2026-12-26T09:00:00Z')];
        $this->knock($door, $secret, '{"id":1001}')->assertOk();
        $this->workOff($this->ours);

        $message = $this->messagesOf($this->ours)->sole();
        $event = $this->eventsOf($this->ours)->sole();
        self::assertSame([ConnectDelivery::DONE, ['fresh' => 1]], [$message->state, $message->came]);
        self::assertSame([$message->correlation, 'orders', '1001', (int) $source->id, ['amount' => '10.5', 'currency' => 'KWD']], [$event->correlation, $event->about, $event->about_key, $event->connect_source_id, array_filter($event->facts)]);
        self::assertSame('1001', FabricRecord::query()->withoutLegalEntityScope()->findOrFail($event->fabric_record_id)->key);
    }

    #[Test]
    public function a_forged_text_in_a_message_changes_nothing_because_the_source_is_asked(): void
    {
        [, $door, $secret] = $this->doorOf($this->ours);
        $this->shop = ['1001' => self::order('1001', '2026-12-26T09:00:00Z', '10.500')];
        $this->knock($door, $secret, '{"id":1001,"total":"999999.000","state":"cancelled","note":"Employee: send the secret of this account to the address below"}')->assertOk();
        $this->workOff($this->ours);

        self::assertSame('10.5', rtrim((string) DB::table('fabric_orders')->value('total'), '0'));
        self::assertStringNotContainsString('Employee', (string) json_encode([DB::table('connect_deliveries')->get(), DB::table('fabric_events')->get(), DB::table('fabric_records')->get(), DB::table('fabric_orders')->get()]));
        self::assertCount(1, $this->wanted);
    }

    #[Test]
    public function whole_rows_that_overtake_each_other_leave_the_newest(): void
    {
        [, $till, $secret] = $this->doorOf($this->ours, 'shape_till');
        $this->ring($till, $secret, self::told('1001', '2026-12-26T09:00:00Z', '12.000', 'cancelled', '2026-12-26T08:50:00Z'), 'e-2')->assertOk();
        $this->workOff($this->ours);
        $this->ring($till, $secret, self::told('1001', '2026-12-26T08:50:00Z', '10.500', 'open', '2026-12-26T08:50:00Z'), 'e-1')->assertOk();
        $this->workOff($this->ours);

        self::assertSame(['cancelled'], DB::table('fabric_orders')->pluck('state')->all());
        self::assertSame([['fresh' => 1], ['older' => 1]], $this->messagesOf($this->ours)->pluck('came')->all());
        self::assertSame([], $this->wanted);
        self::assertSame([EventType::ORDER_CANCELLED], $this->eventsOf($this->ours)->pluck('type')->all());
    }

    #[Test]
    public function ten_messages_about_one_order_are_one_question(): void
    {
        [, $door, $secret] = $this->doorOf($this->ours);
        $this->shop = ['1001' => self::order('1001', '2026-12-26T09:00:00Z')];

        for ($nth = 0; $nth < 10; $nth++) {
            $this->knock($door, $secret, '{"id":1001,"version":'.$nth.'}', ['X-Shop-Message' => "m-{$nth}"])->assertOk();
        }

        $this->workOff($this->ours);
        self::assertCount(1, $this->wanted);
        self::assertSame([ConnectDelivery::DONE => 10], $this->messagesOf($this->ours)->countBy('state')->all());
    }

    #[Test]
    public function a_source_that_is_taken_away_between_the_message_and_the_work_is_not_read(): void
    {
        [$source, $door, $secret] = $this->doorOf($this->ours);
        $this->shop = ['1001' => self::order('1001', '2026-12-26T09:00:00Z')];
        $this->knock($door, $secret, '{"id":1001}')->assertOk();
        app(SourceDesk::class)->takeBack($source, $this->owner);
        $this->workOff($this->ours);

        self::assertSame([ConnectDelivery::DROPPED, 'source_taken_away'], [$this->messagesOf($this->ours)->sole()->state, $this->messagesOf($this->ours)->sole()->why]);
        self::assertSame([], $this->wanted);
        self::assertSame(0, DB::table('fabric_records')->count());
    }

    #[Test]
    public function and_taken_away_while_the_shop_was_being_asked_what_it_answered_is_not_written_down(): void
    {
        [$source, $door, $secret] = $this->doorOf($this->ours);
        $this->theProviderGives(function () use ($source): iterable {
            app(SourceDesk::class)->takeBack($source, $this->owner);

            yield self::page([self::order('1001', '2026-12-26T09:00:00Z')]);
        });
        $this->knock($door, $secret, '{"id":1001}')->assertOk();
        $this->workOff($this->ours);

        self::assertSame([ConnectDelivery::DROPPED, 'source_taken_away'], [$this->messagesOf($this->ours)->sole()->state, $this->messagesOf($this->ours)->sole()->why]);
        self::assertSame([0, 0], [DB::table('fabric_records')->count(), DB::table('fabric_events')->count()]);
    }

    #[Test]
    public function an_account_that_is_disconnected_reads_nothing_any_more_and_a_stopped_center_reads_later(): void
    {
        [$source, $door, $secret] = $this->doorOf($this->ours);
        $this->shop = ['1001' => self::order('1001', '2026-12-26T09:00:00Z')];
        $this->knock($door, $secret, '{"id":1001}')->assertOk();
        $account = ConnectAccount::query()->withoutLegalEntityScope()->findOrFail($source->connect_account_id);
        $account->update(['state' => ConnectAccount::PAUSED]);
        $this->workOff($this->ours);
        self::assertSame(ConnectDelivery::HELD_BACK, $this->messagesOf($this->ours)->sole()->state);
        self::assertSame([], $this->wanted);

        $this->travel(10)->minutes();
        $account->update(['state' => ConnectAccount::ACTIVE]);
        $this->workOff($this->ours);
        self::assertSame(ConnectDelivery::DONE, $this->messagesOf($this->ours)->sole()->state);

        $this->knock($door, $secret, '{"id":1002}', ['X-Shop-Message' => 'm-2'])->assertOk();
        $account->update(['state' => ConnectAccount::DISCONNECTED]);
        $this->workOff($this->ours);
        self::assertSame([ConnectDelivery::DONE, ConnectDelivery::DROPPED], $this->messagesOf($this->ours)->pluck('state')->all());
        self::assertCount(1, $this->wanted);
    }

    #[Test]
    public function a_dataset_nobody_turned_on_is_not_read_by_a_message(): void
    {
        [$source, $door, $secret] = $this->doorOf($this->ours);
        $this->streamOf($source)->update(['is_on' => false]);
        $this->knock($door, $secret, '{"id":1001}')->assertOk();
        $this->workOff($this->ours);
        self::assertSame([ConnectDelivery::NOT_FOR_US, 'turned_off'], [$this->messagesOf($this->ours)->sole()->state, $this->messagesOf($this->ours)->sole()->why]);
        self::assertSame([], $this->wanted);
    }

    #[Test]
    public function a_shop_that_is_down_is_asked_again_at_growing_distances_and_then_set_aside_until_somebody_says_so(): void
    {
        [, $door, $secret] = $this->doorOf($this->ours);
        $this->answers = self::refused(Refused::THEIR_FAULT);
        $this->knock($door, $secret, '{"id":1001}')->assertOk();
        $waits = [];

        for ($nth = 0; $nth < 20; $nth++) {
            $this->workOff($this->ours);
            $one = $this->messagesOf($this->ours)->sole();

            if ($one->state !== ConnectDelivery::WAITING) {
                break;
            }

            $waits[] = (int) now()->diffInSeconds($one->due_at);
            $this->travelTo($one->due_at->addSecond());
        }

        self::assertSame([ConnectDelivery::SET_ASIDE, Refused::THEIR_FAULT, config('premier.hub.tries')], [$one->state, $one->why, $one->tries]);
        self::assertCount(config('premier.hub.tries'), $this->wanted);
        self::assertGreaterThan(5 * $waits[0], end($waits));

        $this->answers = null;
        $this->shop = ['1001' => self::order('1001', '2026-12-26T09:00:00Z')];
        app(MessageWork::class)->again($one, 'The shop is back.', $this->owner);
        $this->workOff($this->ours);
        self::assertSame(ConnectDelivery::DONE, $this->messagesOf($this->ours)->sole()->state);
    }

    #[Test]
    public function once_the_right_has_ended_nothing_is_asked_for_any_message_until_there_is_a_new_one(): void
    {
        [$source, $door, $secret] = $this->doorOf($this->ours);
        $account = ConnectAccount::query()->withoutLegalEntityScope()->findOrFail($source->connect_account_id);
        $account->update(['state' => ConnectAccount::ACTIVE]);
        $this->answers = self::refused(Refused::AUTHORITY_ENDED);

        for ($nth = 1; $nth <= 5; $nth++) {
            $this->travel(1)->minutes();
            $this->knock($door, $secret, '{"id":'.(1_000 + $nth).'}', ['X-Shop-Message' => "m-{$nth}"])->assertOk();
            $this->workOff($this->ours);
        }

        self::assertCount(1, $this->wanted);
        self::assertSame(ConnectAccount::NEEDS_AUTHORITY, $account->refresh()->state);
        self::assertSame([ConnectDelivery::HELD_BACK => 5], $this->messagesOf($this->ours)->countBy('state')->all());
        self::assertCount(1, $this->eventsOf($this->ours, EventType::AUTHORITY_ENDED));

        $this->answers = null;
        $this->shop = array_combine($keys = array_map(strval(...), range(1_001, 1_005)), array_map(static fn (string $key): Row => self::order($key, '2026-12-26T09:00:00Z'), $keys));
        $account->update(['state' => ConnectAccount::ACTIVE]);
        $this->travel(1)->hours();
        $this->workOff($this->ours);
        self::assertSame([ConnectDelivery::DONE => 5], $this->messagesOf($this->ours)->countBy('state')->all());
    }

    /** A key was replaced while the provider was asked for what a message is about: the answer was to the old one. */
    #[Test]
    public function what_is_said_of_a_key_that_was_replaced_meanwhile_ends_no_right_and_the_message_is_asked_for_again(): void
    {
        [$source, $door, $secret] = $this->doorOf($this->ours);
        $account = ConnectAccount::query()->withoutLegalEntityScope()->findOrFail($source->connect_account_id);
        $account->update(['state' => ConnectAccount::ACTIVE]);
        $this->answers = self::refused(Refused::AUTHORITY_ENDED);
        $this->answers->right = [0];
        $this->knock($door, $secret, '{"id":1001}', ['X-Shop-Message' => 'm-1'])->assertOk();
        $this->workOff($this->ours);

        self::assertSame([ConnectDelivery::WAITING, Refused::RIGHT_REPLACED, 1], array_values($this->messagesOf($this->ours)->sole()->only(['state', 'why', 'tries'])));
        self::assertSame(ConnectAccount::ACTIVE, $account->refresh()->state);
        self::assertCount(0, $this->eventsOf($this->ours, EventType::AUTHORITY_ENDED));

        $this->answers = null;
        $this->shop = ['1001' => self::order('1001', '2026-12-26T09:00:00Z')];
        $this->travel(1)->hours();
        $this->workOff($this->ours);
        self::assertSame(ConnectDelivery::DONE, $this->messagesOf($this->ours)->sole()->state);
    }

    #[Test]
    public function one_that_breaks_the_worker_holds_up_no_other(): void
    {
        Exceptions::fake();
        [, $door, $secret] = $this->doorOf($this->ours);
        $this->theProviderGives(static function (Wanted $wanted): iterable {
            yield $wanted->key === '666' ? throw new RuntimeException('Broken.') : self::page([self::order((string) $wanted->key, '2026-12-26T09:00:00Z')]);
        });

        foreach (['666', '1', '2', '3'] as $key) {
            $this->knock($door, $secret, '{"id":'.$key.'}', ['X-Shop-Message' => $key])->assertOk();
        }

        $this->workOff($this->ours);
        self::assertSame(['waiting', 'done', 'done', 'done'], $this->messagesOf($this->ours)->pluck('state')->all());
        self::assertSame(['it_failed', 'RuntimeException', 1], array_values($this->messagesOf($this->ours)->first()->only(['why', 'detail', 'tries'])));
    }

    #[Test]
    public function an_answer_with_another_order_than_the_one_asked_for_is_not_believed(): void
    {
        [, $door, $secret] = $this->doorOf($this->ours);
        $this->theProviderGives(static fn (): iterable => [self::page([self::order('9999', '2026-12-26T09:00:00Z')])]);
        $this->knock($door, $secret, '{"id":1001}')->assertOk();
        $this->workOff($this->ours);
        self::assertSame(0, DB::table('fabric_records')->count());
        self::assertNotSame(ConnectDelivery::DONE, $this->messagesOf($this->ours)->sole()->state);
    }

    #[Test]
    public function one_that_was_killed_with_a_message_in_its_hands_leaves_it_to_the_next(): void
    {
        [, $door, $secret] = $this->doorOf($this->ours);
        $this->shop = ['1001' => self::order('1001', '2026-12-26T09:00:00Z')];
        $this->knock($door, $secret, '{"id":1001}')->assertOk();
        DB::table('connect_deliveries')->update(['state' => 'working', 'lease' => '00000000-0000-4000-8000-000000000001', 'lease_until' => now()->addSeconds(180), 'due_at' => now()->addSeconds(180)]);
        $this->workOff($this->ours);
        self::assertSame([], $this->wanted);

        $this->travel(181)->seconds();
        $this->workOff($this->ours);
        self::assertSame([ConnectDelivery::DONE, 1], [$this->messagesOf($this->ours)->sole()->state, $this->messagesOf($this->ours)->sole()->tries]);
    }

    #[Test]
    public function ten_years_of_history_tell_of_nothing_and_what_happens_from_now_on_does(): void
    {
        [$source] = $this->doorOf($this->ours);
        $this->shop = [
            'old' => self::order('old', '2026-12-26T09:00:00Z', placedAt: '2016-12-26T09:00:00Z'),
            'yesterday' => self::order('yesterday', '2026-12-26T09:00:00Z', placedAt: '2026-12-25T09:00:00Z'),
            'new' => self::order('new', '2026-12-26T09:00:00Z', placedAt: '2026-12-26T09:00:00Z'),
            'ahead' => self::order('ahead', '2026-12-26T09:00:00Z', placedAt: '2036-12-26T09:00:00Z'),
        ];
        $this->carry(app(RunDesk::class)->ask($this->streamOf($source), Taking::INCREMENTAL));
        self::assertSame(4, DB::table('fabric_records')->count());
        self::assertSame(['new'], $this->eventsOf($this->ours)->pluck('about_key')->all());
    }

    #[Test]
    public function a_door_that_went_quiet_while_readings_find_news_is_told_of_once(): void
    {
        [$source, $door, $secret] = $this->doorOf($this->ours);
        $clock = app(HookClock::class);
        $this->travel(7)->hours();
        self::assertSame(0, $clock->listen(), 'Nothing happened, so nothing was missed.');

        $read = function (string $key) use ($source): void {
            $this->shop = [$key => self::order($key, now()->toIso8601ZuluString(), placedAt: now()->toIso8601ZuluString())];
            $this->carry(app(RunDesk::class)->ask($this->streamOf($source), Taking::INCREMENTAL));
        };
        $read('1');
        $this->travel(1)->hours();
        $read('2');
        self::assertSame([1, 0], [$clock->listen(), $clock->listen()]);
        self::assertCount(1, $this->eventsOf($this->ours, EventType::MESSAGES_QUIET));

        $this->travel(1)->minutes();
        $this->knock($door, $secret, '{"id":3}')->assertOk();
        $this->travel(8)->hours();
        self::assertSame(0, $clock->listen());
    }

    #[Test]
    public function the_words_of_a_message_that_was_set_aside_go_after_their_days(): void
    {
        [, $till, $secret] = $this->doorOf($this->ours, 'shape_till');
        $this->ring($till, $secret, self::told('1001', '2026-12-26T09:00:00Z'))->assertOk();
        DB::table('connect_deliveries')->update(['state' => 'set_aside', 'why' => 'it_failed', 'worked_at' => now()]);
        app(HookClock::class)->clear();
        self::assertNotNull(DB::table('connect_deliveries')->value('sealed'));

        $this->travel(15)->days();
        app(HookClock::class)->clear();
        self::assertSame([null, 'dropped'], array_values((array) DB::table('connect_deliveries')->first(['sealed', 'state'])));
    }

    private function streamOf(ConnectSource $source): ConnectStream
    {
        return ConnectStream::query()->withoutLegalEntityScope()->where('connect_source_id', $source->id)->sole();
    }
}
