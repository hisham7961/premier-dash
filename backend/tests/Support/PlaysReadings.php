<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\ReadsASource;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Runs\Runner;
use App\Domain\Fabric\Contracts\Row;
use App\Jobs\Enterprise\ReadASource;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Closure;
use Generator;
use Illuminate\Support\Facades\Queue;

/**
 * Readings whose provider is a script: which pages come, and what goes wrong between them. The manifests are the
 * invented ones, everything behind the reader is the real thing. Over {@see EnterpriseWorld} and {@see PlaysAProvider}.
 */
trait PlaysReadings
{
    /** @var list<Wanted> what the provider was asked, in turn */
    private array $wanted = [];

    /** @param  list<string>  $permissions */
    private function openTheReadings(array $permissions = []): void
    {
        $this->openTheEnterprise($permissions);
        $this->openTheWire();
        Queue::fake([ReadASource::class]);
    }

    /**
     * A source of a shop that is read, with its stream. Nothing was read yet, and what is new begins now.
     *
     * @param  array<string, mixed>  $as  columns of the stream
     * @return array{0: ConnectSource, 1: ConnectStream}
     */
    private function readFrom(LegalEntity $company, string $shape = 'shape_shop', string $dataset = 'orders', array $as = [], string $key = 'store-1'): array
    {
        [, $source] = $this->connected($this->shape($shape), $company, key: $key);
        $stream = ConnectStream::query()->create($as + [
            'legal_entity_id' => $company->id, 'connect_source_id' => $source->id, 'dataset' => $dataset, 'is_on' => true, 'every_minutes' => 60, 'on_since' => now(), 'mark_at' => now()->subHour(), 'next_at' => now()->addHour(),
        ]);

        return [$source, $stream->refresh()];
    }

    /**
     * What the provider gives, asked by any reading from now on.
     *
     * @param  Closure(Wanted, ConnectSource): iterable<Page>  $script
     */
    private function theProviderGives(Closure $script): void
    {
        $this->wanted = [];
        $this->app->instance(ReadsASource::class, new class(function (Wanted $wanted, ConnectSource $source) use ($script): iterable {
            $this->wanted[] = $wanted;

            return $script($wanted, $source);
        }) implements ReadsASource
        {

            public function __construct(private readonly Closure $script) {}

            public function pages(ConnectSource $source, string $dataset, Wanted $wanted): Generator
            {
                yield from ($this->script)($wanted, $source);
            }
        });
    }

    /** An order of an invented shop. */
    private static function order(string $key, string $seenAt, string $total = '10.500', string $placedAt = '2026-12-20T09:00:00Z'): Row
    {
        return new Row($key, CarbonImmutable::parse($seenAt), ['number' => '#'.$key, 'placed_at' => CarbonImmutable::parse($placedAt), 'state' => 'placed', 'currency' => 'KWD', 'total' => $total]);
    }

    /**
     * @param  list<Row>  $rows
     * @param  array<string, mixed>|null  $cursor
     */
    private static function page(array $rows, bool $isLast = true, ?array $cursor = null, array $refused = []): Page
    {
        return new Page($rows, $refused, $cursor, $isLast);
    }

    /** One slice of it. */
    private function slice(ConnectRun $run): ?int
    {
        return app(Runner::class)->take((int) $run->legal_entity_id, (int) $run->id);
    }

    /** Slice after slice until nobody has to come again, the clock going on as long as each waits. */
    private function carry(ConnectRun $run, int $most = 60): ConnectRun
    {
        while ($most-- > 0 && ($seconds = $this->slice($run)) !== null) {
            $seconds === 0 || $this->travel($seconds + 1)->seconds();
        }

        return $this->now($run);
    }

    /**
     * @template T of ConnectRun|ConnectStream
     *
     * @param  T  $one
     * @return T
     */
    private function now(ConnectRun|ConnectStream $one): ConnectRun|ConnectStream
    {
        return $one::query()->withoutLegalEntityScope()->findOrFail($one->id);
    }

    private static function refused(string $why, ?string $detail = null, ?int $after = null): Refused
    {
        return new Refused($why, $detail, againAfter: $after);
    }
}
