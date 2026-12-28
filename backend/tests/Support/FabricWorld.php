<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Fabric\Contracts\Contradiction;
use App\Domain\Fabric\Contracts\FactChange;
use App\Domain\Fabric\Contracts\NotesAConflict;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Contracts\Taken;
use App\Domain\Fabric\Contracts\TakesFactsIn;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Contracts\TellsWhatHappened;
use App\Domain\Fabric\Intake\Persons;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Providers\Enterprise\FactsProvider;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Invented sources of the companies of `StrategyWorld`, and rows for them: `$shop` of ours, `$other` a second one of ours,
 * `$strange` of the owner of another. Whatever the facts tell others of is kept in `$heard` and `$clashes`.
 */
trait FabricWorld
{
    use StrategyWorld;

    private ConnectSource $shop;

    private ConnectSource $other;

    private ConnectSource $strange;

    /** @var \ArrayObject<int, FactChange> */
    private \ArrayObject $heard;

    /** @var \ArrayObject<int, Contradiction> */
    private \ArrayObject $clashes;

    /** @param  list<string>  $permissions */
    private function openTheFabric(array $permissions = []): void
    {
        $this->openTheStrategy($permissions);
        $this->app->register(FactsProvider::class);
        [$this->heard, $this->clashes] = [new \ArrayObject, new \ArrayObject];
        $listens = new class($this->heard, $this->clashes) implements NotesAConflict, TellsWhatHappened
        {
            public function __construct(private \ArrayObject $heard, private \ArrayObject $clashes) {}

            public function tell(array $changes): void
            {
                foreach ($changes as $change) {
                    $this->heard->append($change);
                }
            }

            public function note(Contradiction $contradiction): void
            {
                $this->clashes->append($contradiction);
            }
        };
        $this->app->instance(TellsWhatHappened::class, $listens);
        $this->app->instance(NotesAConflict::class, $listens);
        $this->shop = $this->sourceOf($this->ours, 'shop');
        $this->other = $this->sourceOf($this->ours, 'other');
        $this->strange = $this->sourceOf($this->theirs, 'shop');
    }

    /** @param  array<string, mixed>  $as */
    private function sourceOf(LegalEntity $company, string $key, array $as = []): ConnectSource
    {
        $account = ConnectAccount::query()->create(['legal_entity_id' => $company->id, 'provider' => 'invented', 'name' => 'Invented account']);

        return ConnectSource::query()->create([
            'legal_entity_id' => $company->id, 'connect_account_id' => $account->id, 'held_by' => $company->id, 'kind' => 'store', 'name' => 'Invented shop',
            'key' => $key, 'currency' => 'KWD', 'state' => ConnectSource::GIVEN, 'given_at' => now(), ...$as,
        ]);
    }

    /** @param  Row|list<Row>  $rows */
    private function takeIn(ConnectSource $source, string $dataset, Row|array $rows, string $mode = Taking::INCREMENTAL, ?Span $whole = null): Taken
    {
        return $this->app->make(TakesFactsIn::class)->take($source->asScope('invented'), $dataset, is_array($rows) ? $rows : [$rows], new Taking($mode, 'invented', 1, whole: $whole));
    }

    /**
     * An order over 12.500, of which 10.000 are goods and 2.500 the way.
     *
     * @param  array<string, mixed>  $values
     * @param  ?array<string, list<array<string, mixed>>>  $children
     */
    private function order(string $key = '1001', ?string $seen = '2026-03-02T10:00:00Z', array $values = [], ?array $children = null): Row
    {
        return new Row($key, $seen === null ? null : CarbonImmutable::parse($seen), [
            'number' => '1001', 'placed_at' => '2026-03-02T09:00:00Z', 'state' => 'placed', 'currency' => 'KWD', 'goods' => '10', 'shipping' => '2.500', 'total' => '12.500', ...$values,
        ], $children ?? ['order_lines' => [['key' => 'a', 'sku' => 'ABC', 'quantity' => 2, 'unit_price' => '5', 'total' => '10']]]);
    }

    private function gone(string $key, ?string $seen = null): Row
    {
        return new Row($key, $seen === null ? null : CarbonImmutable::parse($seen), [], isGone: true);
    }

    private function days(string $from, string $to): Span
    {
        return new Span(CarbonImmutable::parse($from), CarbonImmutable::parse($to));
    }

    private function customer(string $value, ?LegalEntity $of = null): string
    {
        return $this->app->make(Persons::class)->digest((int) ($of ?? $this->ours)->id, 'customer', $value);
    }

    private function fact(ConnectSource $source, string $dataset, string $key): ?object
    {
        return DB::table('fabric_'.$dataset)->where('legal_entity_id', $source->legal_entity_id)->where('connect_source_id', $source->id)->where('key', $key)->first();
    }

    /** @return list<array{int, bool}> each state of a thing: its revision and whether it holds */
    private function states(ConnectSource $source, string $dataset, string $key): array
    {
        return DB::table('fabric_records')->where('legal_entity_id', $source->legal_entity_id)->where('connect_source_id', $source->id)->where('dataset', $dataset)->where('key', $key)
            ->orderBy('revision')->get()->map(static fn (object $record): array => [$record->revision, $record->is_last])->all();
    }

    /** @param  array<string, int>  $counts */
    private function assertTaken(array $counts, Taken $taken): void
    {
        self::assertEquals($counts + ['fresh' => 0, 'changed' => 0, 'same' => 0, 'older' => 0, 'gone' => 0], array_intersect_key(get_object_vars($taken), ['fresh' => 1, 'changed' => 1, 'same' => 1, 'older' => 1, 'gone' => 1]), json_encode($taken->refused));
    }
}
