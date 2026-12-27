<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\World;

use App\Domain\Connect\Contracts\GivesManifests;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\TakesFactsIn;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Intake\Persons;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\TestCase;
use World\Business;
use World\ByCopy;
use World\Calendar;
use World\Catalogue;
use World\InventedProviders;
use World\Money;
use World\Plan;

require_once __DIR__.'/../../../../../tools/v7/world/Business.php';
require_once __DIR__.'/../../../../../tools/v7/world/ByCopy.php';
require_once __DIR__.'/../../../../../tools/v7/world/InventedProviders.php';

/** The invented business as a connector would bring it, and as it is written where a million orders are wanted for the clock. */
final class WhatWasInventedPassesTheIntakeTest extends TestCase
{
    use EnterpriseWorld;
    use RefreshDatabase;

    private const EVERY_DATASET_ONCE = 60;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheEnterprise();
    }

    private static function plan(bool $trades = true): Plan
    {
        $until = Calendar::of('2026-03-20');

        return new Plan($trades ? 'Trades' : 'Serves', 'the intake', $trades ? 'KWD' : 'USD', $trades ? 'KW' : 'US', 10_800, Calendar::month($until - 14, -1), $until, $trades ? 12 : 4, $trades ? 0 : 1.5, Catalogue::of($trades ? 'KWD' : 'USD', $trades ? 1.0 : 3.25), [], $trades);
    }

    /** @return array<string, array<string, list<array{0: string, 1: int, 2: array<string, mixed>, 3: array<string, mixed>}>>> source and dataset => its rows */
    private function told(bool $trades): array
    {
        $told = [];

        foreach ((new Business(self::plan($trades)))->told() as [$source, $dataset, $key, $at, $fields, $below]) {
            if (isset($fields['customer'])) {
                $fields['customer'] = app(Persons::class)->digest((int) $this->ours->id, 'customer', str_replace(':', '', $fields['customer']).'@people.example');
            }

            $told[$source][$dataset][] = [$key, $at, array_filter($fields, static fn (mixed $one): bool => $one !== null), $below];
        }

        return $told;
    }

    private function sourceOf(string $name, bool $trades): ConnectSource
    {
        $as = self::plan($trades)->sources()[$name];

        return $this->giveSource($this->accountOf($this->ours, $as['provider']), $this->ours, $as['kind'], $name.'-1', ['currency' => $as['currency']]);
    }

    /** @param  list<array{0: string, 1: int, 2: array<string, mixed>, 3: array<string, mixed>}>  $rows  @return list<list<Row>> with no key twice on a page */
    private static function pages(array $rows): array
    {
        $pages = [[]];

        foreach ($rows as [$key, $at, $fields, $below]) {
            if (isset($pages[count($pages) - 1][$key]) || count($pages[count($pages) - 1]) === 500) {
                $pages[] = [];
            }

            $pages[count($pages) - 1][$key] = new Row($key, CarbonImmutable::createFromTimestampUTC($at), $fields, $below);
        }

        return array_map(array_values(...), $pages);
    }

    #[Test]
    public function each_invented_provider_is_described_as_a_real_one_has_to_be(): void
    {
        $provider = new InventedProviders;
        self::assertInstanceOf(GivesManifests::class, $provider);
        $all = array_column($provider->all(), null, 'key');

        foreach ($all as $key => $manifest) {
            self::assertSame([], ManifestCheck::problems($manifest), $key);
            self::assertStringEndsWith('.example', InventedProviders::host($key));
        }

        foreach ([true, false] as $trades) {
            foreach (self::plan($trades)->sources() as $name => $source) {
                if ($source['provider'] !== 'file') {
                    self::assertSame([], array_diff($source['tells'], array_keys($all[$source['provider']]['datasets'])), $name);
                    self::assertSame($source['kind'], $all[$source['provider']]['sources']['kind'], $name);
                }
            }
        }
    }

    #[Test]
    public function not_one_row_is_turned_down_and_a_second_time_there_is_nothing_new(): void
    {
        $seen = [];

        foreach ([true, false] as $trades) {
            foreach ($this->told($trades) as $name => $datasets) {
                $scope = $this->sourceOf($name, $trades)->asScope('invented');

                foreach ($datasets as $dataset => $rows) {
                    // Enough of each to meet every shape it has; that all of them add up is held without a database.
                    $some = array_slice($rows, 0, self::EVERY_DATASET_ONCE);
                    $some = [...$some, ...array_slice(array_slice($rows, count($some)), -self::EVERY_DATASET_ONCE)];
                    $taking = new Taking(Taking::FULL, 'invented', 1);
                    $taken = [];

                    foreach ([1, 2] as $time) {
                        foreach (self::pages($some) as $page) {
                            $one = app(TakesFactsIn::class)->take($scope, $dataset, $page, $taking);
                            $taken[$time] = isset($taken[$time]) ? $taken[$time]->and($one) : $one;
                        }
                    }

                    self::assertSame([[], []], [$taken[1]->refused, $taken[2]->refused], "{$name} {$dataset}");
                    self::assertGreaterThan(0, $taken[1]->fresh, "{$name} {$dataset}");
                    self::assertSame([count($some), 0, 0], [$taken[1]->fresh + $taken[1]->changed + $taken[1]->older + $taken[1]->same, $taken[2]->fresh, $taken[2]->changed], "{$name} {$dataset}");
                    $seen[$dataset] = true;
                }
            }
        }

        // What the invented business does not tell is what only a file brings.
        self::assertEqualsCanonicalizing(['ledger_balances', 'ledger_entries'], array_values(array_diff(array_keys(Datasets::all()), array_keys($seen))));
    }

    #[Test]
    public function written_past_the_intake_it_is_what_the_intake_would_have_left(): void
    {
        $told = $this->told(true);

        foreach ([['shop', 'orders'], ['pay', 'charges'], ['pay', 'payouts'], ['bank', 'movements'], ['carrier', 'parcels'], ['social', 'ad_days'], ['social', 'campaigns'], ['purchasing', 'supplies']] as [$name, $dataset]) {
            $rows = $name === 'social' ? $told[$name][$dataset] : array_slice($told[$name][$dataset], 0, 300);
            [$through, $past] = [$this->sourceOf($name, true), $this->sourceOf($name, true)];

            foreach (self::pages($rows) as $page) {
                app(TakesFactsIn::class)->take($through->asScope('invented'), $dataset, $page, new Taking(Taking::FULL, 'invented_copy', 1));
            }

            $copy = new ByCopy;
            $states = [];

            foreach ($rows as [$key, $at, $fields, $below]) {
                $states[$key][] = [$dataset, $key, $at, $fields, $below];
            }

            foreach ($states as $of) {
                $copy->take($past->refresh(), null, $of);
            }

            $copy->end();
            $set = Datasets::get($dataset);
            self::assertSame(self::asItStands('fabric_records', $through, "dataset = '{$dataset}'"), self::asItStands('fabric_records', $past, "dataset = '{$dataset}'"), "{$name} {$dataset}");
            self::assertSame(self::asItStands($set->table(), $through), self::asItStands($set->table(), $past), "{$name} {$dataset}");
            self::assertGreaterThan(0, DB::table($set->table())->where('connect_source_id', $past->id)->count());

            foreach ($set->children as $part) {
                self::assertSame(self::asItStands($part->table(), $through), self::asItStands($part->table(), $past), $part->key);
            }

            // Whoever writes next is not given a number that was used.
            self::assertGreaterThan((int) DB::table('fabric_records')->max('id'), (int) DB::selectOne("select nextval('fabric_records_id_seq') as next")->next);
        }
    }

    #[Test]
    public function what_stands_in_the_database_is_the_money_the_business_told(): void
    {
        $orders = $this->told(true)['shop']['orders'];
        $source = $this->sourceOf('shop', true);

        foreach (self::pages($orders) as $page) {
            app(TakesFactsIn::class)->take($source->asScope('invented'), 'orders', $page, new Taking(Taking::FULL, 'invented', 1));
        }

        $total = array_sum(array_map(static fn (array $one): int => Money::read($one[2]['total'], 'KWD'), $orders));
        $stands = DB::table('fabric_orders')->where('connect_source_id', $source->id)->selectRaw('count(*) as orders, sum(total) as total, count(distinct customer) as people')->first();
        self::assertSame([count($orders), Money::told($total, 'KWD')], [(int) $stands->orders, number_format((float) $stands->total, 3, '.', '')]);
        self::assertGreaterThan(count($orders) / 4, (int) $stands->people);
        self::assertSame(0, DB::table('fabric_orders')->whereRaw("customer !~ '^e[0-9a-f]{64}$'")->count());
    }

    /** @return list<string> the rows of a source without what is only a number of the database or the moment it was written */
    private static function asItStands(string $table, ConnectSource $source, string $only = 'true'): array
    {
        // What is sealed is another text each time it is closed.
        $isFilled = Schema::hasColumn($table, 'about') ? ', about is null as closed' : '';

        return array_map(json_encode(...), DB::select("select (to_jsonb(t) - 'about' - 'id' - 'connect_source_id' - 'fabric_record_id' - 'parent_id' - 'taken_at' - 'created_at' - 'updated_at')::text as it{$isFilled} from {$table} t where connect_source_id = ? and {$only} order by 1", [$source->id]));
    }
}
