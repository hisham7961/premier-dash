<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Hub;

use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\ReadsASource;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Hooks\Door;
use App\Domain\Connect\Hooks\MessageWork;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\ShippedManifests;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Events\Heard;
use App\Domain\Fabric\Events\Hearers;
use App\Domain\Fabric\Events\Hears;
use App\Domain\Fabric\Events\Turns;
use App\Models\ConnectSource;
use App\Models\FabricEvent;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KnocksWithMessages;
use Tests\Support\WorkersOfTheirOwn;
use Tests\TestCase;

/** Messages that arrive, are worked off and are heard by several at the very same moment, in programs of their own. */
final class TwoWorkersTest extends TestCase
{
    use KnocksWithMessages;
    use WorkersOfTheirOwn;

    #[Test]
    public function the_same_messages_at_the_same_moment_are_one_each_and_each_is_heard_once(): void
    {
        $this->openTheHub();
        [, $made, $secret] = $this->doorOf($this->ours);
        $door = basename((string) $made->address);

        $came = $this->atOnce(self::class, array_fill(0, 3, ['knock', $door, $secret]));
        self::assertSame([20, 20, 20], array_column($came, 'taken'));
        self::assertSame([20, 60], [DB::table('connect_deliveries')->count(), (int) DB::table('connect_deliveries')->sum('times')]);

        $this->atOnce(self::class, array_fill(0, 3, ['work', (string) $this->ours->id, '']));
        self::assertSame(20, DB::table('connect_deliveries')->where('state', 'done')->count());
        self::assertSame([20, 20, 20], [DB::table('fabric_records')->count(), DB::table('fabric_events')->count(), DB::table('fabric_event_turns')->count()]);

        $heard = $this->atOnce(self::class, array_fill(0, 3, ['hear', (string) $this->ours->id, '']));
        self::assertSame(20, array_sum(array_column($heard, 'heard')));
        self::assertSame(20, DB::table('fabric_event_turns')->where('state', 'done')->count());
    }

    /** @return array<string, int> */
    public static function work(string ...$with): array
    {
        [$what, $one, $two] = $with;
        Queue::fake();
        $heard = new \ArrayObject;
        app()->instance(Manifests::class, new Manifests([new ShippedManifests(base_path('tests/Fixtures/connect/_shape'))]));
        app()->instance(Hearers::class, new Hearers([new class($heard) implements Hears
        {
            public function __construct(private readonly \ArrayObject $heard) {}

            public function key(): string
            {
                return 'only';
            }

            public function kinds(): array
            {
                return ['order.placed'];
            }

            public function hear(FabricEvent $event): Heard
            {
                $this->heard->append($event->id);
                usleep(5_000);

                return Heard::done('guardians_look');
            }
        }]));
        app()->instance(ReadsASource::class, new class implements ReadsASource
        {
            public function pages(ConnectSource $source, string $dataset, Wanted $wanted): Generator
            {
                usleep(5_000);
                $now = CarbonImmutable::now()->addMinute()->startOfMinute();

                yield new Page([new Row((string) $wanted->key, $now, ['number' => '#'.$wanted->key, 'placed_at' => $now, 'state' => 'placed', 'said_state' => 'open', 'payment_state' => 'paid', 'currency' => 'KWD', 'total' => '10.500'])], [], null, true);
            }
        });

        if ($what === 'knock') {
            $taken = 0;

            for ($nth = 1; $nth <= 20; $nth++) {
                $body = '{"id":'.$nth.'}';
                $taken += app(Door::class)->knock($one, ['x-shop-signature' => base64_encode(hash_hmac('sha256', $body, $two, true)), 'x-shop-message' => "m-{$nth}", 'x-shop-topic' => 'orders/updated'], $body) ? 1 : 0;
            }

            return ['taken' => $taken];
        }

        $slice = $what === 'work' ? app(MessageWork::class)->slice(...) : app(Turns::class)->slice(...);

        while ($slice((int) $one));

        return ['heard' => count($heard)];
    }
}
