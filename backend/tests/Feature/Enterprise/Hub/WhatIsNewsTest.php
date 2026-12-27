<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Hub;

use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Events\EventType;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\FabricEvent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KnocksWithMessages;
use Tests\TestCase;

/** What a changed fact is news of: each time it happens, when it happened, and never what only came to be known. */
final class WhatIsNewsTest extends TestCase
{
    use KnocksWithMessages;
    use RefreshDatabase;

    private const MONEY = ['amount' => '25.000', 'currency' => 'KWD'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHub();
        $this->travelTo('2026-12-26 09:00:00');
    }

    /** @return array<string, array{0: string, 1: list<string>, 2: string, 3: array<string, mixed>}> dataset, its states in turn, what is told, the rest of it */
    public static function whatComesBack(): array
    {
        $begun = '2026-12-26T08:00:00Z';

        return [
            'a service that goes down again' => ['incidents', ['open', 'closed', 'open'], EventType::SERVICE_DOWN, ['kind' => 'outage', 'severity' => 'critical', 'opened_at' => $begun]],
            'a dispute that is opened again' => ['disputes', ['open', 'won', 'open'], EventType::CHARGEBACK_OPENED, self::MONEY + ['opened_at' => $begun]],
            'a charge that fails again' => ['charges', ['failed', 'captured', 'failed'], EventType::PAYMENT_FAILED, self::MONEY + ['made_at' => $begun]],
            'a parcel nobody took twice' => ['parcels', ['failed', 'out_for_delivery', 'failed'], EventType::PARCEL_FAILED, ['direction' => 'out', 'made_at' => $begun]],
            'a subscription that ends again' => ['subscriptions', ['ended', 'active', 'ended'], EventType::SUBSCRIPTION_ENDED, ['started_at' => $begun]],
            'an order that is cancelled again' => ['orders', ['cancelled', 'confirmed', 'cancelled'], EventType::ORDER_CANCELLED, ['number' => '7', 'placed_at' => '2020-01-01T00:00:00Z', 'currency' => 'KWD', 'total' => '5.000']],
        ];
    }

    /**
     * @param  list<string>  $states
     * @param  array<string, mixed>  $rest
     */
    #[Test]
    #[DataProvider('whatComesBack')]
    public function what_comes_back_is_told_each_time_and_a_state_that_lasts_once(string $dataset, array $states, string $type, array $rest): void
    {
        $source = $this->thatTells($dataset);

        foreach ($states as $state) {
            $this->travel(1)->hours();
            $row = ['key' => 'x-7', 'seen_at' => now()->toIso8601String(), 'state' => $state] + $rest;
            $this->takeIn($source, $dataset, [$row]);
            $this->takeIn($source, $dataset, [$row], new Taking(Taking::MESSAGE, 'invented', 1));
            $this->takeIn($source, $dataset, [['seen_at' => now()->addMinute()->toIso8601String()] + $row]);
        }

        $events = $this->eventsOf($this->ours, $type)->sortBy('id')->values();
        self::assertCount(2, $events);
        self::assertSame('2026-12-26T12:00:00Z', $events[1]->occurred_at->utc()->toIso8601ZuluString());
        self::assertCount(2, $this->eventsOf($this->ours));
    }

    #[Test]
    public function the_moment_of_the_source_is_told_where_it_belongs_to_this_time(): void
    {
        $source = $this->thatTells('incidents');
        $row = ['key' => 'x-7', 'kind' => 'outage', 'severity' => 'critical'];

        foreach ([['open', '10:00', '09:50'], ['closed', '11:00', '09:50'], ['open', '12:00', '11:40']] as [$state, $seen, $opened]) {
            $this->travelTo("2026-12-26 {$seen}:00");
            $this->takeIn($source, 'incidents', [$row + ['state' => $state, 'seen_at' => "2026-12-26T{$seen}:00Z", 'opened_at' => "2026-12-26T{$opened}:00Z"]]);
        }

        self::assertSame(['09:50', '11:40'], $this->eventsOf($this->ours)->sortBy('id')->map(static fn (FabricEvent $one): string => $one->occurred_at->utc()->format('H:i'))->values()->all());
    }

    #[Test]
    public function history_that_does_not_say_when_it_ended_is_told_as_nothing(): void
    {
        $old = '2016-03-01T09:00:00Z';
        $past = new Taking(Taking::BACKFILL, 'invented', 1);
        $source = $this->thatTells('subscriptions');
        $this->takeIn($source, 'subscriptions', array_map(static fn (int $nth): array => ['key' => "s-{$nth}", 'state' => 'ended', 'started_at' => $old], range(1, 40)), $past);
        $this->takeIn($source, 'orders', [['key' => 'o-1', 'number' => 'o-1', 'state' => 'cancelled', 'placed_at' => $old, 'currency' => 'KWD', 'total' => '5.000']], $past);
        $this->takeIn($source, 'parcels', [['key' => 'p-1', 'direction' => 'out', 'state' => 'lost', 'made_at' => $old], ['key' => 'p-2', 'direction' => 'out', 'state' => 'failed', 'made_at' => $old]], $past);
        self::assertSame([], $this->eventsOf($this->ours)->all());

        // The source says since when it is so, or it is seen to change here.
        $this->takeIn($source, 'subscriptions', [['key' => 'said', 'state' => 'ended', 'started_at' => $old, 'seen_at' => '2026-12-25T10:00:00Z'], ['key' => 'dated', 'state' => 'ended', 'started_at' => $old, 'ended_at' => '2026-12-24T10:00:00Z'], ['key' => 'seen', 'state' => 'active', 'started_at' => $old]]);
        $this->travel(1)->hours();
        $this->takeIn($source, 'subscriptions', [['key' => 'seen', 'state' => 'ended', 'started_at' => $old]]);
        self::assertEquals(['dated' => '12-24 10:00', 'said' => '12-25 10:00', 'seen' => '12-26 10:00'], $this->eventsOf($this->ours)->mapWithKeys(static fn (FabricEvent $one): array => [$one->about_key => $one->occurred_at->utc()->format('m-d H:i')])->all());
    }

    #[Test]
    public function what_was_missing_and_is_there_again_as_it_was_is_no_news(): void
    {
        $source = $this->thatTells('subscriptions');
        $row = ['key' => 's-1', 'started_at' => '2016-03-01T09:00:00Z'];
        $this->takeIn($source, 'subscriptions', [$row + ['state' => 'ended', 'seen_at' => '2026-12-26T08:00:00Z']]);

        $this->travel(1)->hours();
        $this->takeIn($source, 'subscriptions', [['key' => 's-1', 'is_gone' => true]]);
        $this->travel(1)->hours();
        $this->takeIn($source, 'subscriptions', [$row + ['state' => 'ended']], new Taking(Taking::RECONCILE, 'invented', 1));
        self::assertSame(3, DB::table('fabric_records')->count());
        self::assertCount(1, $this->eventsOf($this->ours));
    }

    #[Test]
    public function what_is_only_read_in_another_way_did_not_happen_now(): void
    {
        $source = $this->thatTells('subscriptions');
        $this->takeIn($source, 'subscriptions', [['key' => 's-1', 'state' => 'active', 'started_at' => '2016-03-01T09:00:00Z']]);
        $this->takeIn($source, 'campaigns', [['key' => 'c-1', 'name' => 'Invented', 'level' => 'campaign', 'state' => 'on', 'currency' => 'KWD', 'budget_day' => '5000']]);
        $again = fn (string $dataset, array $values): Row => new Row((string) $values['key'], null, array_diff_key($values, ['key' => 1]), workedOutFrom: (int) DB::table('fabric_records')->where('dataset', $dataset)->value('id'));
        $this->travel(1)->hours();
        $replay = new Taking(Taking::REPLAY, 'invented', 2);
        $this->takeIn($source, 'subscriptions', [$again('subscriptions', ['key' => 's-1', 'state' => 'ended', 'started_at' => '2016-03-01T09:00:00Z'])], $replay);
        $this->takeIn($source, 'campaigns', [$again('campaigns', ['key' => 'c-1', 'name' => 'Invented', 'level' => 'campaign', 'state' => 'on', 'currency' => 'KWD', 'budget_day' => '5.000'])], $replay);

        self::assertSame(4, DB::table('fabric_records')->count());
        self::assertSame([], $this->eventsOf($this->ours)->all());
    }

    #[Test]
    public function a_source_that_is_connected_again_goes_on_where_it_was(): void
    {
        $opened = '2026-12-26T08:30:00Z';
        $dispute = static fn (string $key, string $state, string $opened): array => ['key' => $key, 'state' => $state, 'opened_at' => $opened] + self::MONEY;
        $order = static fn (string $key, string $placed): array => ['key' => $key, 'number' => $key, 'state' => 'placed', 'placed_at' => $placed, 'currency' => 'KWD', 'total' => '5.000'];
        $first = $this->tillOf('till');
        $this->takeIn($first, 'disputes', [$dispute('stands', 'open', $opened), $dispute('back', 'won', '2026-12-01T10:00:00Z')]);
        $this->takeIn($first, 'orders', [$order('1001', '2026-12-26T09:00:00Z')]);
        self::assertCount(2, $this->eventsOf($this->ours));
        ConnectSource::query()->withoutLegalEntityScope()->whereKey($first->id)->update(['state' => ConnectSource::ENDED, 'ended_at' => now(), 'ended_why' => 'given_back', 'ended_by' => $this->owner->id]);
        ConnectAccount::query()->withoutLegalEntityScope()->whereKey($first->connect_account_id)->update(['state' => ConnectAccount::DISCONNECTED]);

        $this->travel(1)->days();
        $second = $this->tillOf('till');
        $this->takeIn($second, 'disputes', [$dispute('stands', 'open', $opened), $dispute('back', 'open', '2026-12-01T10:00:00Z'), $dispute('new', 'open', '2026-12-27T08:00:00Z')]);
        $this->takeIn($second, 'orders', [$order('1001', '2026-12-26T09:00:00Z')]);
        self::assertSame(['1001', 'back', 'new', 'stands'], $this->eventsOf($this->ours)->pluck('about_key')->sort()->values()->all());

        // The same number that began at another moment is another order, and so is one of another provider or company.
        $this->takeIn($second, 'orders', [$order('1002', '2026-12-27T09:00:00Z')]);
        $this->takeIn($this->tillOf('another_till'), 'disputes', [$dispute('stands', 'open', $opened)]);
        self::assertCount(6, $this->eventsOf($this->ours));
    }

    #[Test]
    public function an_older_connection_whose_number_began_at_another_moment_is_another_thing(): void
    {
        $order = static fn (string $placed): array => ['key' => '1001', 'number' => '1001', 'state' => 'placed', 'placed_at' => $placed, 'currency' => 'KWD', 'total' => '5.000'];
        $first = $this->tillOf('till');
        $this->takeIn($first, 'orders', [$order('2026-12-26T09:00:00Z')]);
        ConnectAccount::query()->withoutLegalEntityScope()->whereKey($first->connect_account_id)->update(['state' => ConnectAccount::RETIRED]);
        $this->travel(1)->days();
        $this->takeIn($this->tillOf('till'), 'orders', [$order('2026-12-27T09:00:00Z')]);
        self::assertCount(2, $this->eventsOf($this->ours, EventType::ORDER_PLACED));
    }

    private function thatTells(string $dataset): ConnectSource
    {
        [$source] = $this->readFrom($this->ours);
        $dataset === 'orders' || $this->isReadSince($source, $dataset);

        return $source;
    }

    private function tillOf(string $provider): ConnectSource
    {
        $source = $this->giveSource($this->accountOf($this->ours, $provider, ['name' => 'Till '.CarbonImmutable::now()->format('U').$provider]), $this->ours, 'payment_account', 'acct-1');
        $this->isReadSince($source, 'orders');

        return $source;
    }

    private function isReadSince(ConnectSource $source, string $dataset): void
    {
        ConnectStream::query()->create(['legal_entity_id' => $this->ours->id, 'connect_source_id' => $source->id, 'dataset' => $dataset, 'is_on' => true, 'every_minutes' => 60, 'on_since' => now(), 'mark_at' => null, 'next_at' => now()]);
    }
}
