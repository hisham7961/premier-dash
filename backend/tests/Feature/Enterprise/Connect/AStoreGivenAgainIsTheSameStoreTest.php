<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Access\Permissions as P;
use App\Domain\Connect\Life\SourceDesk;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\LegalEntity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\ThingsOfTheWorld;
use Tests\TestCase;

/** What was read from a store stays with the company it was read for, and is counted once however often the store comes and goes. */
final class AStoreGivenAgainIsTheSameStoreTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use RefreshDatabase;
    use ThingsOfTheWorld;

    private ConnectSource $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-20 09:00:00');
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_COMMERCE, P::SALES_VIEW, P::SALES_VIEW_CUSTOMERS, P::ENTERPRISE_ASSIGN_SOURCES]);
        $this->everythingIsReadSince('2026-01-01');
        $this->store = $this->sources($this->ours)['store'];
        $this->store->update(['given_at' => $this->store->given_at ?? now()]);
    }

    #[Test]
    public function given_back_and_given_again_it_goes_on_where_it_ended_and_each_order_is_counted_once(): void
    {
        $stream = $this->read($this->store);
        $this->back($this->store);
        $again = $this->give($this->found(), $this->ours, $this->store->zone, $this->store->currency);

        $this->assertSame((int) $this->store->id, (int) $again->id);
        $this->assertSame([ConnectSource::GIVEN, null, null, null], [$again->state, $again->ended_at, $again->ended_by, $again->ended_why]);
        $this->assertSame([true, '2026-05-19'], [$stream->refresh()->is_on, $stream->mark_at?->toDateString()], 'it is read on from where it ended');
        $this->read($again);
        $this->assertOnce();
        $this->assertSame(1, ConnectSource::query()->withoutLegalEntityScope()->where('key', $this->store->key)->where('state', '<>', ConnectSource::ENDED)->count());
    }

    #[Test]
    public function by_way_of_another_company_each_has_what_was_read_for_it_and_no_order_twice(): void
    {
        $this->read($this->store);
        $there = $this->give($this->store, $this->ownBooks, 'Asia/Kuwait', 'KWD');
        $this->read($there);
        $again = $this->give($there, $this->ours, $this->store->zone, $this->store->currency);

        $this->assertNotSame((int) $this->store->id, (int) $there->id);
        $this->assertSame((int) $this->store->id, (int) $again->id);
        $this->assertSame(ConnectSource::ENDED, $there->refresh()->state);
        $this->read($again);
        $this->assertOnce();
        $this->assertSame(1, DB::table('fabric_orders')->where('legal_entity_id', $this->ownBooks->id)->count(), 'what the other one had stays there');
    }

    #[Test]
    public function given_again_with_days_told_in_another_zone_everything_is_read_once_more(): void
    {
        $stream = $this->read($this->store);
        $this->back($this->store);
        $again = $this->give($this->found(), $this->ours, 'Europe/London', $this->store->currency);

        $this->assertSame([(int) $this->store->id, 'Europe/London'], [(int) $again->id, $again->zone]);
        $stream->refresh();
        $this->assertSame([false, null, null, []], [$stream->is_on, $stream->mark_at, $stream->whole_at, $stream->covers], 'somebody chooses what is read, from its beginning');
        $this->read($again);
        $this->assertOnce();
    }

    private function read(ConnectSource $store): ConnectStream
    {
        $this->sells($store, '2001', ['total' => '10', 'placed_at' => '2026-05-10T10:00:00Z']);

        return $this->unattended((int) $store->legal_entity_id === (int) $this->ours->id ? $this->ours : $this->ownBooks, static fn (): ConnectStream => ConnectStream::query()->firstOrCreate(
            ['connect_source_id' => $store->id, 'dataset' => 'orders'],
            ['legal_entity_id' => $store->legal_entity_id, 'every_minutes' => 60, 'is_on' => true, 'mark_at' => '2026-05-19 00:00:00', 'whole_at' => now(), 'covers' => [['2026-01-01T00:00:00Z', '2026-05-19T00:00:00Z']]],
        ));
    }

    private function assertOnce(): void
    {
        $this->look($this->ours, 'order');
        $this->assertSame(['10.000', '1'], [$this->said('store_sales', $this->ours), $this->said('store_order_count', $this->ours)]);
        $this->assertCount(1, $this->hanging($this->ours, 'order'));
    }

    private function back(ConnectSource $store): void
    {
        $this->inCompany($this->ours, $this->owner, fn () => $this->app->make(SourceDesk::class)->takeBack($store, $this->owner));
    }

    private function found(): ConnectSource
    {
        return ConnectSource::query()->withoutLegalEntityScope()->where('state', ConnectSource::FOUND)->where('key', $this->store->key)->sole();
    }

    private function give(ConnectSource $source, LegalEntity $to, string $zone, ?string $currency): ConnectSource
    {
        return $this->inCompany($this->ours, $this->owner, fn (): ConnectSource => $this->app->make(SourceDesk::class)->give($source, $to, $zone, $currency, $this->owner));
    }
}
