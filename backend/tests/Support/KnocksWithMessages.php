<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Connect\Hooks\MessageWork;
use App\Domain\Connect\Life\HookDesk;
use App\Domain\Connect\Life\ShownOnce;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Fabric\Events\Turns;
use App\Jobs\Enterprise\HearWhatHappened;
use App\Jobs\Enterprise\ReadASource;
use App\Jobs\Enterprise\WorkOffMessages;
use App\Models\ConnectDelivery;
use App\Models\ConnectHook;
use App\Models\ConnectSource;
use App\Models\FabricEvent;
use App\Models\FabricEventTurn;
use App\Models\LegalEntity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

/** An invented provider that knocks at the doors of `PlaysReadings`: well signed, or in whatever way a test wants it to go wrong. */
trait KnocksWithMessages
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use PlaysReadings;

    /** @param  list<string>  $permissions */
    private function openTheHub(array $permissions = []): void
    {
        $this->openTheReadings($permissions);
        $this->openTheWire([base_path('tests/Fixtures/connect/_messages')]);
        Queue::fake([ReadASource::class, WorkOffMessages::class, HearWhatHappened::class]);
    }

    /** @return array{0: ConnectSource, 1: ShownOnce, 2: string} a source that is read, its door and the secret of it */
    private function doorOf(LegalEntity $company, string $shape = 'shape_shop', string $key = 'store-1'): array
    {
        [$source] = $this->readFrom($company, $shape, key: $key);
        $made = app(HookDesk::class)->make($source, $this->owner);
        $secret = $made->secret;

        if ($secret === null) {
            $secret = 'invented-secret-of-the-till-'.$source->id;
            app(HookDesk::class)->changeSecret($made->hook, $secret, false, 1, $this->owner);
        }

        return [$source, $made, $secret];
    }

    /**
     * @param  array<string, string>  $headers  in place of those a good message has
     */
    private function knock(ShownOnce|string $door, string $secret, string $body, array $headers = []): TestResponse
    {
        $headers += ['X-Shop-Signature' => base64_encode(hash_hmac('sha256', $body, $secret, true)), 'X-Shop-Message' => 'm-1', 'X-Shop-Topic' => 'orders/updated', 'Content-Type' => 'application/json'];

        return $this->send($door, $body, array_filter($headers, static fn (string $one): bool => $one !== ''));
    }

    /** A message of the till, with the whole order in it. */
    private function ring(ShownOnce|string $door, string $secret, array $order, string $id = 'e-1', ?int $at = null, array $as = []): TestResponse
    {
        $body = (string) json_encode($as + ['id' => $id, 'type' => 'order.changed', 'store' => 'store-1', 'data' => ['order' => $order]], JSON_THROW_ON_ERROR);
        $at ??= now()->getTimestamp();

        return $this->send($door, $body, ['Till-Signature' => "t={$at},v1=".hash_hmac('sha256', "{$at}.{$body}", $secret), 'Content-Type' => 'application/json']);
    }

    /** @param  array<string, string>  $headers */
    private function send(ShownOnce|string $door, string $body, array $headers): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $door = $door instanceof ShownOnce ? basename((string) $door->address) : $door;

        return $this->call('POST', "/api/v1/hooks/{$door}", [], [], [], $this->transformHeadersToServerVars($headers), $body);
    }

    private function shape(string $key): Manifest
    {
        return Manifest::of(require base_path('tests/Fixtures/connect/'.($key === 'shape_till' ? '_messages' : '_shape')."/{$key}.php"));
    }

    /** Every message of a company that is due is worked off. */
    private function workOff(LegalEntity $company): void
    {
        for ($nth = 0; $nth < 60 && app(MessageWork::class)->slice((int) $company->id); $nth++);
    }

    private function letThemHear(LegalEntity $company): void
    {
        for ($nth = 0; $nth < 60 && app(Turns::class)->slice((int) $company->id); $nth++);
    }

    /** @return Collection<int, ConnectDelivery> */
    private function messagesOf(LegalEntity $company): Collection
    {
        return ConnectDelivery::query()->withoutLegalEntityScope()->where('legal_entity_id', $company->id)->orderBy('id')->get();
    }

    /** @return Collection<int, FabricEvent> */
    private function eventsOf(LegalEntity $company, ?string $type = null): Collection
    {
        return FabricEvent::query()->withoutLegalEntityScope()->where('legal_entity_id', $company->id)->when($type !== null, static fn ($all) => $all->where('type', $type))->orderBy('id')->get();
    }

    /** @return Collection<int, FabricEventTurn> */
    private function turnsOf(FabricEvent $event): Collection
    {
        return FabricEventTurn::query()->withoutLegalEntityScope()->where('fabric_event_id', $event->id)->orderBy('hearer')->get();
    }

    private function hookNow(ShownOnce $made): ConnectHook
    {
        return ConnectHook::query()->withoutLegalEntityScope()->findOrFail($made->hook->id);
    }

    /** @return array<string, mixed> an order as the invented shops write it */
    private static function told(string $id, string $changed, string $total = '10.500', string $state = 'open', string $placed = '2026-12-20T09:00:00Z'): array
    {
        return ['id' => $id, 'name' => '#'.$id, 'created_at' => $placed, 'updated_at' => $changed, 'state' => $state, 'paid' => 'paid', 'currency' => 'KWD', 'total' => $total, 'tax' => '0.500', 'test' => false,
            'goods' => ['food' => '4.000', 'other' => '6.000'], 'reduction' => '0.000', 'customer' => ['email' => 'nobody@customers.example'], 'ship_to' => ['country' => 'KW', 'city' => 'Hawalli'], 'refs' => [], 'lines' => []];
    }
}
