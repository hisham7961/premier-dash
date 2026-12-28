<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Connect\Contracts\SaysWhetherItMayCost;
use App\Domain\Connect\Life\AccountDesk;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Runs\RunDesk;
use App\Domain\Connect\Runs\RunRefused;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Contracts\Taking;
use App\Domain\Intelligence\Metrics\OfServices;
use App\Jobs\Enterprise\ReadASource;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\Support\PlaysReadings;
use Tests\TestCase;

/** What clouds, models and repositories say, read again and again: the same money and the same thing stand once, and what was told stays only while it holds. */
final class WhatSystemsSaidStandsOnceTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use PlaysAProvider;
    use PlaysReadings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_TECHNOLOGY]);
        $this->openTheWire(clockGoesOn: true);
        Queue::fake([ReadASource::class]);
        $this->app->instance(SaysWhetherItMayCost::class, new class implements SaysWhetherItMayCost
        {
            public function mayAsk(ConnectAccount $account): bool
            {
                return true;
            }
        });
    }

    /** 100 US dollars, told first of no service and then of one, are 100; and an estimate until December is closed. */
    #[Test]
    public function a_cost_that_is_told_anew_under_another_service_stands_once_and_is_an_estimate_while_its_month_is_open(): void
    {
        $stream = $this->stream($azure = $this->shipped('azure'), 'cost_lines', '00000000-0000-4000-8000-000000000002');
        $columns = array_map(static fn (string $name): array => ['name' => $name, 'type' => 'String'], ['Cost', 'UsageDate', 'ServiceName', 'ChargeType', 'Currency']);
        $table = static fn (array ...$rows): mixed => Http::response(['properties' => ['nextLink' => null, 'columns' => $columns, 'rows' => $rows]]);
        $told = fn (string $service): string => $this->reads($stream, $azure, ['cost_lines' => [$table([100, 20261201, $service, 'Usage', 'USD']), $table()]]);

        self::assertSame(['whole', 'whole'], [$told(''), $told('Virtual Machines')]);
        self::assertSame([['Virtual Machines', '100.000000', true]], $this->stands($stream, ['service', 'amount', 'is_estimate']));
        $this->everythingIsReadSince('2026-01-01');
        self::assertSame('estimated 100.00', $this->said('service_cost', $this->ownBooks, from: '2026-12-01', to: '2026-12-23', in: 'USD'));

        // 39 days behind the first of December is the ninth of January.
        foreach (['2027-01-09 12:00:00' => true, '2027-01-10 12:00:00' => false] as $on => $isEstimate) {
            $this->travelTo($on);
            $this->reads($stream, $azure, ['cost_lines' => [$table([100, 20261201, 'Virtual Machines', 'Usage', 'USD']), $table()]]);
            self::assertSame([['Virtual Machines', '100.000000', $isEstimate]], $this->stands($stream, ['service', 'amount', 'is_estimate']), $on);
        }
    }

    /** 10 with 10 credited is nothing; once the credit is taken back it is 10. */
    #[Test]
    public function a_credit_that_was_taken_back_is_not_deducted_any_more(): void
    {
        $stream = $this->stream($ocean = $this->shipped('digitalocean'), 'cost_lines', 'team-1');
        $told = function (string $credit) use ($stream, $ocean): string {
            $day = ['periods' => [['period_start' => '2026-12-01', 'period_end' => '2026-12-01', 'items' => [['name' => 'Droplets', 'gross' => '10.00', 'discount' => '0.00', 'credit' => $credit, 'net' => '0']]]]];
            $this->reads($stream, $ocean, ['cost_lines' => [Http::response($day), Http::response(['periods' => []])]]);

            return implode(' ', array_column($this->stands($stream, ['amount']), 0));
        };

        self::assertSame(['10.000000 -10.000000', '10.000000'], [$told('-10.00'), $told('0.00')]);
    }

    /** What is metered and told anew stands once. A plan of a month that is over is no longer told and was charged all the same. */
    #[Test]
    public function a_plan_that_ended_was_charged_and_stays_beside_what_is_metered(): void
    {
        $stream = $this->stream($cloudflare = $this->shipped('cloudflare'), 'cost_lines', '0a1b2c3d4e5f60718293a4b5c6d7e8f9');
        $metered = static fn (string $what): array => ['ChargePeriodStart' => '2026-12-05T00:00:00Z', 'ServiceName' => $what, 'ServiceFamilyName' => 'Workers', 'ConsumedQuantity' => 1, 'ConsumedUnit' => 'x', 'ContractedCost' => 3, 'BillingCurrency' => 'USD'];
        $plan = static fn (string $from, string $to): array => ['id' => 'sub', 'state' => 'Paid', 'price' => 20, 'currency' => 'USD', 'current_period_start' => $from, 'current_period_end' => $to, 'rate_plan' => ['id' => 'pro', 'public_name' => 'Pro']];
        $told = function (string $what, array $plans, string $mode = Taking::INCREMENTAL, ?Span $days = null) use ($stream, $cloudflare, $metered): array {
            $of = static fn (array $rows): mixed => Http::response(['success' => true, 'errors' => [], 'result' => $rows]);
            self::assertSame('whole', $this->reads($stream, $cloudflare, ['cost_lines' => [$of([$metered($what)])], 'cost_lines.plans' => [$of($plans)]], $mode, $days));

            return array_column($this->stands($stream, ['service']), 0);
        };
        $december = $plan('2026-12-10T00:00:00Z', '2027-01-10T00:00:00Z');

        self::assertSame(['Requests', 'Pro'], $told('Requests', [$december]));
        self::assertSame(['Pro', 'Requests of workers'], $told('Requests of workers', []));
        self::assertSame(['Pro', 'Requests of workers'], $told('Requests of workers', [], Taking::RECONCILE, self::days('2026-11-20', '2026-12-23')));
    }

    /** A Prometheus forgets after some days. That it says nothing of one any more takes nothing back. */
    #[Test]
    public function a_day_a_prometheus_has_forgotten_stays_as_it_was_told(): void
    {
        $stream = $this->stream($own = $this->shipped('own_telemetry'), 'service_checks', 'metrics.my-company.example');
        $day = static fn (Request $asked, array $of): mixed => Http::response(['status' => 'success', 'data' => ['resultType' => 'vector', 'result' => in_array(gmdate('Y-m-d', (int) $asked->data()['time']), $of, true)
            ? array_map(static fn (string $what): array => ['metric' => ['job' => 'till', 'instance' => 'till.example', 'told' => $what], 'value' => [(int) $asked->data()['time'], '1440']], ['watched', 'up']) : []]]);
        $told = fn (array $of, string $from): string => $this->reads($stream, $own, ['service_checks' => array_fill(0, 40, static fn (Request $asked) => $day($asked, $of))], Taking::RECONCILE, self::days($from, '2026-12-22'));

        self::assertSame('whole', $told(['2026-12-01', '2026-12-21', '2026-12-22'], '2026-12-01'));
        self::assertSame('whole', $told(['2026-12-21', '2026-12-22'], '2026-12-01'));
        self::assertSame([['2026-12-01'], ['2026-12-21'], ['2026-12-22']], $this->stands($stream, ['on_day']));
    }

    /** Made on 10 November and changed on 1 December: a question about what was made since 18 November does not name it, and that says nothing. */
    #[Test]
    public function a_run_is_gone_only_where_the_day_it_was_made_was_asked_for(): void
    {
        $stream = $this->stream($github = $this->shipped('github'), 'work_items', 'till');
        $made = static fn (int $id, string $at): array => ['id' => $id, 'node_id' => "RUN_{$id}", 'name' => 'Build', 'run_number' => $id, 'status' => 'completed', 'conclusion' => 'success', 'created_at' => $at, 'updated_at' => '2026-12-01T08:00:00Z', 'url' => "https://api.github.com/repos/invented-company/till/actions/runs/{$id}"];
        $told = function (array $runs, string $mode, string $from, string $to) use ($stream, $github): string {
            return $this->reads($stream, $github, ['work_items' => [Http::response([])], 'work_items.milestones' => [Http::response([])], 'work_items.releases' => [Http::response([])], 'work_items.runs' => [static function (Request $asked) use ($runs): mixed {
                [$from, $to] = explode('..', $asked->data()['created']);
                $these = array_values(array_filter($runs, static fn (array $one): bool => $one['created_at'] >= $from && $one['created_at'] <= $to));

                return Http::response(['total_count' => count($these), 'workflow_runs' => $these]);
            }]], $mode, self::days($from, $to));
        };
        $all = [$made(7, '2026-11-10T08:00:00Z'), $made(8, '2026-11-20T08:00:00Z'), $made(9, '2026-11-21T08:00:00Z'), $made(10, '2026-11-22T08:00:00Z')];

        self::assertSame('whole', $told($all, Taking::BACKFILL, '2026-11-08', '2026-11-23'));
        self::assertSame('whole', $told([$all[0], $all[2], $all[3]], Taking::RECONCILE, '2026-11-18', '2026-12-23'));
        self::assertSame([['RUN_7'], ['RUN_9'], ['RUN_10']], $this->stands($stream, ['key']));

        // Days that one of the questions does not reach are not begun with at all.
        $this->expectException(RunRefused::class);
        $told($all, Taking::BACKFILL, '2025-06-01', '2025-06-02');
    }

    #[Test]
    public function a_repository_of_another_owner_waits_until_a_person_gives_it_to_a_company(): void
    {
        [$account, $source] = $this->connected($github = $this->shipped('github'), $this->ours, ['owner' => 'invented-company'], to: $this->ownBooks, key: 'till');
        $desk = app(AccountDesk::class);
        $now = static fn (): ConnectAccount => ConnectAccount::query()->withoutLegalEntityScope()->findOrFail($account->id);
        $desk->change($now(), null, ['owner' => 'other-owner'], $now()->lock_version, $this->owner);
        $desk->giveSecrets($now(), ['token' => 'github_pat_invented_of_another'], null, $now()->lock_version, $this->owner);
        $this->provider($github, ['sources' => [Http::response(['total_count' => 1, 'incomplete_results' => false, 'items' => [['name' => 'till', 'full_name' => 'other-owner/till']]])]]);
        $desk->findSources($now(), $this->owner);

        self::assertSame(ConnectSource::WHOSE_NOT_TOLD, DB::table('connect_sources')->where('id', $source->id)->value('held_back_why'));
        $this->provider($github);
        self::assertSame(['source_held_back', []], [$this->readOut($source, 'resources')['refused']?->detail, $this->sent]);
    }

    /** What a connector counts has a word the figure adds up or takes as it stands, or nobody could ask for a month of it. */
    #[Test]
    public function every_measure_of_the_connectors_has_a_figure(): void
    {
        $words = [];

        foreach (glob(base_path('tests/Fixtures/connect/*/expected.json')) as $expected) {
            $words = [...$words, ...array_column(array_column(json_decode((string) file_get_contents($expected), true)['usage_days'] ?? [], 'values'), 'measure')];
        }

        self::assertContains('tokens_in', $words);
        self::assertSame([], array_values(array_diff(array_unique($words), OfServices::COUNTED_ANEW, OfServices::STANDS)));

        $rows = array_map(static fn (string $day): array => ['key' => $day, 'on_day' => $day, 'measure' => 'downloads', 'value' => '50', 'unit' => 'units'], ['2026-12-01', '2026-12-02']);
        $this->takeIn($this->sources($this->ours)['store'], 'usage_days', $rows);
        $this->everythingIsReadSince('2026-01-01');
        self::assertSame('100', $this->said('service_use', $this->ours, from: '2026-12-01', to: '2026-12-23'));
    }

    private function shipped(string $key): Manifest
    {
        return Manifest::of(require resource_path("connect/{$key}.php"));
    }

    private function stream(Manifest $manifest, string $dataset, string $key): ConnectStream
    {
        [, $source] = $this->connected($manifest, $this->ours, to: $this->ownBooks, key: $key, currency: 'USD');

        return ConnectStream::query()->create(['legal_entity_id' => $source->legal_entity_id, 'connect_source_id' => $source->id, 'dataset' => $dataset, 'is_on' => true, 'every_minutes' => 60, 'on_since' => now(), 'mark_at' => now()->subHours(2), 'next_at' => now()->addHour()])->refresh();
    }

    /** One whole reading of these answers, and an hour later: how it ended. */
    private function reads(ConnectStream $stream, Manifest $manifest, array $answers, string $mode = Taking::INCREMENTAL, ?Span $days = null): string
    {
        $this->provider($manifest, $answers);
        $run = $this->carry(app(LegalEntityContext::class)->runOnly((int) $stream->legal_entity_id, fn () => app(RunDesk::class)->ask($this->now($stream), $mode, $days)), 300);
        $this->travel(1)->hours();

        return $run->state;
    }

    /** @return list<list<mixed>> what stands of a stream, in the order it came */
    private function stands(ConnectStream $stream, array $fields): array
    {
        return DB::table("fabric_{$stream->dataset}")->where('connect_source_id', $stream->connect_source_id)->whereNull('gone_at')->orderBy('id')->get($fields)->map(static fn (object $one): array => array_values((array) $one))->all();
    }

    private static function days(string $from, string $to): Span
    {
        return new Span(CarbonImmutable::parse($from, 'UTC'), CarbonImmutable::parse($to, 'UTC'));
    }
}
