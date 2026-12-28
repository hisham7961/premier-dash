<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Hub;

use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Events\EventDraft;
use App\Domain\Fabric\Events\EventType;
use App\Domain\Fabric\Events\Hub;
use App\Domain\Fabric\Events\WhatFollows;
use App\Models\ConnectDelivery;
use App\Models\ConnectHook;
use App\Models\ConnectHookRefusal;
use App\Models\FabricEvent;
use App\Models\FabricEventReplayed;
use App\Models\FabricEventTurn;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\Support\KnocksWithMessages;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/** The hub as the pages ask for it: by whoever may, about their own companies, in words of both languages. */
final class HubAddressesTest extends TestCase
{
    use KnocksWithMessages;
    use RefreshDatabase;
    use SignsInAfresh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHub([P::ENTERPRISE_CONNECT, P::ENTERPRISE_REPROCESS]);
        $this->travelTo('2026-12-26 09:00:00');
    }

    #[Test]
    public function a_door_is_made_changed_paused_and_closed_and_its_secret_stands_in_one_answer(): void
    {
        [$source] = $this->readFrom($this->ours);
        $this->callAs($this->insider, 'POST', $this->address("sources/{$source->id}/hook"), freshPassword: false)->assertForbidden();
        $made = $this->callAs($this->insider, 'POST', $this->address("sources/{$source->id}/hook"))->assertCreated()->assertHeader('Cache-Control', 'no-store, private');
        [$address, $secret, $hook] = [$made->json('data.address'), $made->json('data.secret'), $made->json('data.hook.id')];
        self::assertStringContainsString('/api/v1/hooks/', $address);
        $this->callAs($this->insider, 'POST', $this->address("sources/{$source->id}/hook"))->assertUnprocessable()->assertJsonPath('problems', ['has_a_door']);

        $this->knock(basename($address), 'wrong', '{"id":1}')->assertNotFound();
        $this->knock(basename($address), $secret, '{"id":1}')->assertOk();
        $list = $this->callAs($this->insider, 'GET', $this->address('hooks'))->assertOk()
            ->assertJsonPath('data.0.hook.state.code', 'open')->assertJsonPath('data.0.hook.refused.0.code', 'signed_wrongly')->assertJsonPath('data.0.hook.refused.0.times', 1)->assertJsonPath('data.0.hook.last_at', '2026-12-26T09:00:00Z')
            ->assertJsonPath('data.0.tells.0.en', 'Orders of a store')->assertJsonPath('data.0.hook.may', ['secret', 'pause', 'close']);
        self::assertStringNotContainsString($secret, $list->content());
        self::assertStringNotContainsString(basename($address), $list->content());

        $this->callAs($this->insider, 'PUT', $this->address("hooks/{$hook}/secret"), ['secret' => 'typed-by-hand-1234', 'is_known_to_others' => false, 'lock_version' => 1])->assertUnprocessable()->assertJsonPath('problems', ['secret_is_made_here']);
        $second = $this->callAs($this->insider, 'PUT', $this->address("hooks/{$hook}/secret"), ['is_known_to_others' => false, 'lock_version' => 1])->assertOk()->assertJsonPath('data.address', null)->json('data.secret');
        self::assertNotSame($secret, $second);
        $this->callAs($this->insider, 'PUT', $this->address("hooks/{$hook}/state"), ['state' => 'paused', 'lock_version' => 1])->assertConflict()->assertJsonPath('problems', ['changed_meanwhile']);
        $this->callAs($this->insider, 'PUT', $this->address("hooks/{$hook}/state"), ['state' => 'paused', 'lock_version' => 2])->assertOk()->assertJsonPath('data.may', ['secret', 'open', 'close']);
        $this->knock(basename($address), $second, '{"id":2}', ['X-Shop-Message' => 'm-2'])->assertNotFound();
        $this->callAs($this->insider, 'PUT', $this->address("hooks/{$hook}/state"), ['state' => 'closed', 'lock_version' => 3])->assertOk()->assertJsonPath('data.may', []);
        self::assertSame(['dropped'], $this->messagesOf($this->ours)->pluck('state')->all());
        $this->callAs($this->insider, 'GET', $this->address('hooks'))->assertJsonPath('data.0.hook', null)->assertJsonPath('data.0.may', ['make']);
    }

    #[Test]
    public function an_event_is_told_with_its_trace_and_what_it_says_only_to_those_who_may_read_it(): void
    {
        [, $door, $secret] = $this->doorOf($this->ours);
        $this->theProviderGives(static fn (): iterable => [self::page([self::order('1001', '2026-12-26T09:00:00Z', placedAt: '2026-12-26T09:00:00Z')])]);
        $this->knock($door, $secret, '{"id":1001}')->assertOk();
        $this->workOff($this->ours);
        $id = $this->eventsOf($this->ours)->sole()->id;

        $this->callAs($this->owner, 'GET', $this->address("events/{$id}"))->assertOk()
            ->assertJsonPath('data.type.en', 'Order placed')->assertJsonPath('data.message.state.code', 'done')->assertJsonPath('data.message.read.0.code', 'fresh')->assertJsonPath('data.about_key', '1001')
            ->assertJsonPath('data.facts.0.value', '10.5')->assertJsonPath('data.is_withheld', false)->assertJsonPath('data.message.key', '1001')->assertJsonPath('data.message.is_withheld', false);
        $this->callAs($this->owner, 'GET', $this->address('messages'))->assertOk()->assertJsonPath('data.0.key', '1001');
        // They may see that something happened, and not the orders.
        $this->callAs($this->insider, 'GET', $this->address("events/{$id}"))->assertOk()->assertJsonPath('data.is_withheld', true)->assertJsonPath('data.facts', [])->assertJsonPath('data.about_key', null)
            ->assertJsonPath('data.message.key', null)->assertJsonPath('data.message.is_withheld', true)->assertJsonPath('data.message.dataset.code', 'orders');
        $this->callAs($this->insider, 'GET', $this->address('messages'))->assertOk()->assertJsonPath('data.0.key', null)->assertJsonPath('data.0.is_withheld', true)->assertJsonPath('data.0.state.code', 'done');
    }

    #[Test]
    public function the_hub_does_well_only_where_something_came_in_and_nothing_is_turned_away_since(): void
    {
        $says = fn (): array => $this->callAs($this->owner, 'GET', $this->address('events'))->assertOk()->json('meta.health');
        self::assertSame('nothing_yet', $says()['state']);

        [, $door, $secret] = $this->doorOf($this->ours);
        $this->knock($door, $secret, '{"id":1}', ['X-Shop-Message' => 'm-1'])->assertOk();
        self::assertSame(['fine', 0], [$says()['state'], $says()['turned_away']]);

        $this->travel(1)->minutes();
        $this->knock($door, 'another-secret', '{"id":2}', ['X-Shop-Message' => 'm-2'])->assertNotFound();
        self::assertSame(['turned_away', 1], [$says()['state'], $says()['turned_away']]);
        $this->callAs($this->owner, 'GET', '/api/v1/enterprise/center/hub-health')->assertOk()->assertJsonPath('data.state', 'turned_away');

        $this->travel(1)->minutes();
        $this->knock($door, $secret, '{"id":2}', ['X-Shop-Message' => 'm-2'])->assertOk();
        self::assertSame(['fine', 0], [$says()['state'], $says()['turned_away']]);
    }

    #[Test]
    public function events_are_chosen_foreseen_and_played_again_and_what_came_of_it_is_told(): void
    {
        $event = $this->happens($this->ours, EventType::PAYOUT_SHORT, ['amount' => '90.000', 'currency' => 'KWD', 'expected' => '100.000', 'difference' => '10.000']);
        $this->happens($this->ours, EventType::ORDER_PLACED);
        self::assertSame(['employees', 'guardians'], $this->turnsOf($event)->pluck('hearer')->all());
        DB::table('fabric_event_turns')->where('fabric_event_id', $event->id)->where('hearer', 'guardians')->update(['state' => 'set_aside', 'why' => 'it_failed', 'detail' => 'RuntimeException', 'ended_at' => now()]);

        $this->callAs($this->insider, 'GET', $this->address('events'), [])->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('meta.health.state', 'aside')->assertJsonPath('meta.health.aside', 1)->assertJsonPath('meta.may', ['again', 'connect']);
        $this->callAs($this->insider, 'GET', $this->address('events?turn=set_aside&severity=warning&from=2026-12-26&to=2026-12-26'))->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', (int) $event->id)->assertJsonPath('data.0.turns.1.why.code', 'it_failed');
        $this->callAs($this->insider, 'GET', $this->address('events?to=2026-12-25'))->assertJsonPath('meta.total', 0);

        $body = ['events' => [$event->id], 'hearer' => 'guardians'];
        $this->callAs($this->insider, 'POST', $this->address('events/foresee'), $body)->assertOk()->assertJsonPath('data.happens', 1)->assertJsonPath('data.each.0.what.code', 'heard_again');
        self::assertSame(0, DB::table('fabric_event_replays')->count());
        $this->callAs($this->insider, 'POST', $this->address('events/again'), $body + ['why' => 'It was mended.'], false)->assertForbidden();
        $this->callAs($this->insider, 'POST', $this->address('events/again'), $body)->assertUnprocessable();
        $this->callAs($this->insider, 'POST', $this->address('events/again'), $body + ['why' => 'It was mended.'])->assertStatus(202)->assertJsonPath('data.under_way', 1);
        $this->letThemHear($this->ours);
        $this->callAs($this->insider, 'GET', $this->address("events/{$event->id}"))->assertJsonPath('data.again.0.each.0.came.code', 'done')->assertJsonPath('data.again.0.by.id', $this->insider->id);
        $this->callAs($this->insider, 'GET', $this->address('event-replays'))->assertJsonPath('data.0.why', 'It was mended.')->assertJsonPath('data.0.came.0.count', 1);
    }

    #[Test]
    public function a_message_that_was_set_aside_is_told_and_worked_off_once_more(): void
    {
        [, $door, $secret] = $this->doorOf($this->ours);
        $this->knock($door, $secret, '{"id":1001}')->assertOk();
        $this->knock($door, $secret, '{"id":1}', ['X-Shop-Message' => 'm-2', 'X-Shop-Topic' => 'shop/closed'])->assertOk();
        DB::table('connect_deliveries')->where('state', 'waiting')->update(['state' => 'set_aside', 'why' => 'their_fault', 'worked_at' => now(), 'tries' => 7]);

        $id = $this->callAs($this->insider, 'GET', $this->address('messages?state=set_aside'))->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.may', ['again'])->assertJsonPath('data.0.why.code', 'their_fault')->json('data.0.id');
        $this->callAs($this->insider, 'POST', $this->address("messages/{$id}/again"), ['why' => 'The shop is back.'])->assertStatus(202)->assertJsonPath('data.state.code', 'waiting');
        $this->callAs($this->insider, 'POST', $this->address("messages/{$id}/again"), ['why' => 'The shop is back.'])->assertUnprocessable()->assertJsonPath('problems', ['message_is_not_set_aside']);
        self::assertSame(1, DB::table('audit_logs')->where('action', 'enterprise.hub.message_again')->count());
    }

    #[Test]
    public function what_follows_is_chosen_by_whoever_administers(): void
    {
        $to = $this->address('event-follows/'.EventType::PAYOUT_SHORT);
        $this->callAs($this->insider, 'PUT', $to, ['follows' => []])->assertForbidden();
        $this->callAs($this->owner, 'PUT', $to, ['follows' => ['call_a_lawyer'], 'from' => 'info'])->assertUnprocessable();
        $this->callAs($this->owner, 'PUT', $to, ['follows' => [WhatFollows::BRIEF], 'from' => 'critical'])->assertOk()->assertJsonPath('data.follows', ['brief'])->assertJsonPath('data.is_chosen', true);
        $this->callAs($this->owner, 'PUT', $this->address('event-follows/nothing.like_this'), ['follows' => [], 'from' => 'info'])->assertNotFound();
        $this->callAs($this->insider, 'GET', $this->address('event-follows'))->assertOk()->assertJsonCount(count(EventType::all()), 'data')->assertJsonPath('may', []);
        $this->callAs($this->owner, 'PUT', $to, ['follows' => null])->assertOk()->assertJsonPath('data.is_chosen', false)->assertJsonPath('data.follows', ['finding', 'brief', 'work']);
    }

    #[Test]
    public function what_belongs_to_another_company_is_not_there(): void
    {
        [$source, $door, $secret] = $this->doorOf($this->theirs);
        $this->knock($door, $secret, '{"id":1001}')->assertOk();
        [$message, $event] = [$this->messagesOf($this->theirs)->sole()->id, $this->happens($this->theirs, EventType::ORDER_PLACED)->id];

        foreach (["GET events/{$event}", "POST messages/{$message}/again", "POST sources/{$source->id}/hook", "PUT hooks/{$door->hook->id}/secret", "PUT hooks/{$door->hook->id}/state"] as $one) {
            [$how, $where] = explode(' ', $one);
            $this->callAs($this->insider, $how, $this->address($where))->assertNotFound();
        }

        foreach (['events/foresee', 'events/again'] as $where) {
            $this->callAs($this->insider, 'POST', $this->address($where), ['events' => [$event], 'why' => 'Because.'])->assertNotFound();
        }

        $this->callAs($this->insider, 'GET', $this->address('events', $this->theirs))->assertNotFound();
        self::assertSame(0, $this->callAs($this->insider, 'GET', $this->address('events'))->json('meta.total') + $this->callAs($this->insider, 'GET', $this->address('messages'))->json('meta.total'));
        self::assertSame(ConnectHook::OPEN, $this->hookNow($door)->state);
        $this->callAs($this->insider, 'GET', '/api/v1/enterprise/center/hub-health')->assertForbidden();
        $this->callAs($this->owner, 'GET', '/api/v1/enterprise/center/hub-health')->assertOk()->assertJsonPath('data.due', 1 + $this->turnsOf(FabricEvent::query()->withoutLegalEntityScope()->findOrFail($event))->count());
    }

    #[Test]
    public function every_type_fact_and_state_has_its_words_in_both_languages(): void
    {
        $keys = [];

        foreach (EventType::all() as $type) {
            $keys[] = 'types.'.str_replace('.', '_', $type);
            array_push($keys, ...array_map(static fn (string $fact): string => "facts.{$fact}", array_keys(EventType::of($type)->facts)));
        }

        foreach (['message' => ConnectDelivery::STATES, 'turn' => FabricEventTurn::STATES, 'door' => ConnectHook::STATES, 'severity' => FabricEvent::SEVERITIES, 'follows' => WhatFollows::ALL, 'foreseen' => FabricEventReplayed::FORESEEN] as $list => $all) {
            array_push($keys, ...array_map(static fn (string $one): string => "{$list}.{$one}", $all));
        }

        $why = array_filter((new ReflectionClass(ConnectHookRefusal::class))->getConstants(), static fn (mixed $one, string $name): bool => is_string($one) && ! in_array($name, ['CREATED_AT', 'UPDATED_AT'], true), ARRAY_FILTER_USE_BOTH);
        array_push($keys, ...array_map(static fn (string $one): string => "why.{$one}", array_values($why)));

        foreach (array_unique($keys) as $key) {
            foreach (['en', 'ar'] as $locale) {
                self::assertTrue(trans()->has("enterprise_hub.{$key}", $locale, false), "{$locale} {$key}");
            }
        }
    }

    /** @param  array<string, scalar>  $facts */
    private function happens(LegalEntity $company, string $type, array $facts = []): FabricEvent
    {
        return app(Hub::class)->tell(new EventDraft((int) $company->id, $type, 'x', CarbonImmutable::now(), $facts));
    }

    private function address(string $of, ?LegalEntity $company = null): string
    {
        return '/api/v1/enterprise/companies/'.($company ?? $this->ours)->id.'/'.$of;
    }
}
