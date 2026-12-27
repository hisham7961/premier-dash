<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Builder;

use App\Domain\Access\Permissions as P;
use App\Domain\Connect\Build\Builder;
use App\Domain\Connect\Build\Lines;
use App\Domain\Connect\Build\NotBuilt;
use App\Domain\Connect\Build\Preview;
use App\Domain\Connect\Build\Steps;
use App\Domain\Fabric\Contracts\Taking;
use App\Http\Middleware\EnsureRecentAuthentication;
use App\Models\ConnectAccount;
use App\Models\ConnectHost;
use App\Models\ConnectProposal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\Support\WritesConnectors;
use Tests\TestCase;

/** What a connector does is seen before it is approved: over an example, over one question, and over what is here already. Nothing of it is kept. */
final class BeforeAnybodyIsAskedTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;
    use WritesConnectors;

    /** What a preview could have left behind. */
    private const KEPT_IN = ['connect_accounts', 'connect_sources', 'connect_secrets', 'connect_hosts', 'connect_asks', 'connect_runs', 'connect_pages', 'fabric_records', 'fabric_orders', 'fabric_order_lines', 'fabric_persons'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-06 12:00:00'));
        $this->openTheBuilder();
    }

    #[Test]
    public function an_example_shows_the_rows_as_they_would_be_and_keeps_none(): void
    {
        $one = $this->written();
        $before = $this->counted();
        $body = self::answer([], ['state' => 'on_the_moon'], ['total' => 'twelve'], ['note' => 'Nobody described this']);
        $seen = $this->actingAs($this->insider)->postJson($this->at("proposals/{$one->id}/example"), ['dataset' => 'orders', 'body' => $body, 'kind' => 'json', 'currency' => 'KWD', 'zone' => 'Asia/Kuwait']);
        $this->assertSame(200, $seen->status(), (string) $seen->getContent());
        $seen = $seen->json('data');

        $this->assertSame([4, false], [$seen['came'], $seen['asked']]);
        $values = array_column($seen['rows'][0]['fields'], 'value', 'field');
        $this->assertSame(['placed', '12.5', 'KWD'], [$values['state'], $values['total'], $values['currency']]);
        $why = array_column($seen['refused'], null, 'key');
        $this->assertSame(['not_an_amount', 'total'], [$why['o-3']['why'], $why['o-3']['field']]);
        $this->assertNotSame('', $why['o-3']['says']['text_ar']);
        $this->assertStringContainsString('on_the_moon', $seen['unknown_words'][0]['word']);
        $this->assertContains('note', array_column($seen['undescribed'], 'place'));
        $this->assertSame($before, $this->counted());
        // What stays is that it was tried, on exactly these words.
        $this->assertSame([4], [$one->refresh()->proven['orders']['came']]);
        $this->assertStringNotContainsString('Nobody described', json_encode($one->getAttributes()));
    }

    #[Test]
    public function an_example_with_something_like_a_key_is_refused_and_kept_nowhere(): void
    {
        $one = $this->written();
        $key = 'shpat_'.str_repeat('0a1b2c3d', 4);

        foreach (['example' => ['body' => self::answer(['access_token' => $key]), 'kind' => 'json'], 'matches' => ['example' => self::answer(['number' => $key]), 'lock_version' => $one->lock_version]] as $door => $sent) {
            $answer = $this->actingAs($this->insider)->postJson($this->at("proposals/{$one->id}/{$door}"), ['dataset' => 'orders'] + $sent)->assertStatus(422);
            $this->assertStringStartsWith('key_in_example', $answer->json('problems.0'));
            $this->assertStringNotContainsString($key, $answer->getContent());
        }

        // Nor may one be written into the connector itself.
        $part = ['datasets' => ['orders' => ['ask' => ['path' => '/v1/orders', 'headers' => ['X-Way' => $key]], 'rows' => 'orders']]];
        $this->putJson($this->at("proposals/{$one->id}/steps/questions"), ['part' => json_encode($part), 'lock_version' => $one->lock_version])->assertStatus(422);
        $kept = json_encode([ConnectProposal::query()->withoutLegalEntityScope()->get()->toArray(), DB::table('audit_logs')->orderByDesc('id')->limit(50)->get()]);
        $this->assertStringNotContainsString($key, $kept);
    }

    #[Test]
    public function a_system_is_asked_once_with_a_right_that_is_forgotten_and_only_at_a_server_somebody_else_approved(): void
    {
        $this->withoutMiddleware(EnsureRecentAuthentication::class);
        $one = $this->written();
        Http::fake(fn (Request $sent) => Http::response(json_decode(self::answer([], []), true) + ['next' => 'more']));
        $sent = ['dataset' => 'orders', 'secrets' => ['token' => 'an-invented-right-of-a-test'], 'currency' => 'KWD', 'zone' => 'Asia/Kuwait'];
        $this->actingAs($this->insider)->postJson($this->at("proposals/{$one->id}/question"), $sent)->assertStatus(422)->assertJsonPath('problems.0', 'host_not_approved');
        Http::assertNothingSent();

        ConnectHost::query()->create(['legal_entity_id' => $this->ours->id, 'host' => 'api.desk.example', 'why' => 'Invented', 'state' => ConnectHost::APPROVED, 'asked_by' => $this->insider->id, 'decided_by' => $this->approver->id, 'decided_at' => now()]);
        $before = $this->counted();
        $answer = $this->postJson($this->at("proposals/{$one->id}/question"), $sent)->assertOk();
        $this->assertSame([2, true], [$answer->json('data.came'), $answer->json('data.asked')]);
        // One question, although more would follow.
        Http::assertSentCount(1);
        Http::assertSent(static fn (Request $asked): bool => $asked->hasHeader('Authorization', 'Bearer an-invented-right-of-a-test') && $asked->method() === 'GET');
        $this->assertSame($before, $this->counted());
        $trail = DB::table('audit_logs')->where('action', 'enterprise.connector.asked_once')->get();
        $this->assertCount(2, $trail);
        $this->assertStringNotContainsString('an-invented-right', json_encode($trail).$answer->getContent());
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function notAllowed(): array
    {
        $at = static fn (array $as): array => array_replace_recursive(self::small(), $as);

        return [
            'one that writes' => [$at(['datasets' => ['orders' => ['ask' => ['method' => 'DELETE']]]]), 'method_changes'],
            'a server inside' => [['hosts' => ['desk.internal']] + self::small(), 'not_a_host'],
            'a number' => [['hosts' => ['127.0.0.1']] + self::small(), 'not_a_host'],
            'a right that could write' => [$at(['auth' => ['reads' => ['orders.write']]]), 'right_could_write'],
        ];
    }

    /** @param  array<string, mixed>  $told */
    #[Test]
    #[DataProvider('notAllowed')]
    public function what_the_contract_refuses_is_neither_asked_nor_handed_in(array $told, string $why): void
    {
        $this->withoutMiddleware(EnsureRecentAuthentication::class);
        Http::fake();
        $one = $this->written('desk', $told);
        $answer = $this->actingAs($this->insider)->postJson($this->at("proposals/{$one->id}/question"), ['dataset' => 'orders', 'secrets' => ['token' => 'an-invented-right-of-a-test']])->assertStatus(422);
        $this->assertStringContainsString($why, $answer->getContent());
        $this->postJson($this->at("proposals/{$one->id}/version"), ['because' => 'For the test', 'lock_version' => $one->lock_version])->assertStatus(422);
        Http::assertNothingSent();
    }

    #[Test]
    public function which_field_is_which_is_proposed_with_its_reason_and_money_waits_for_a_person(): void
    {
        $told = self::small();
        $told['datasets']['orders']['map'] = [];
        $one = $this->written('desk', $told);
        $example = json_encode(['orders' => [['id' => 'o-1', 'order_number' => '1001', 'updated_at' => '2027-01-05T10:00:00Z', 'created_at' => '2027-01-05T09:00:00Z', 'status' => 'open', 'currency' => 'KWD', 'total_amount' => '12.500', 'shipping_city' => 'Salmiya']]]);
        $answer = $this->actingAs($this->insider)->postJson($this->at("proposals/{$one->id}/matches"), ['dataset' => 'orders', 'example' => $example, 'lock_version' => $one->lock_version])->assertOk();
        $lines = array_column($answer->json('data.lines'), null, 'at');

        foreach (['total', 'currency', 'placed_at', 'state', 'number', 'key'] as $field) {
            $this->assertArrayHasKey("datasets.orders.map.{$field}", $lines, $field);
            $this->assertSame('waiting', $lines["datasets.orders.map.{$field}"]['state'], $field);
        }

        $this->assertNotSame('', $lines['datasets.orders.map.total']['because']['text']);
        $this->assertArrayNotHasKey('total', (array) $one->refresh()->told['datasets']['orders']['map']);
    }

    #[Test]
    public function what_was_approved_before_is_a_reason_for_the_next(): void
    {
        $told = self::small();
        $told['datasets']['orders']['map']['total'] = ['zxq_sum', 'money'];
        $this->inForce('first', $told);
        $told['datasets']['orders']['map'] = [];
        $one = $this->written('second', $told);
        $lines = $this->inCompany($this->ours, $this->insider, fn () => app(Builder::class)->match($one, 'orders', (string) json_encode(['orders' => [['id' => 'o-1', 'zxq_sum' => '12.500', 'currency' => 'KWD']]]), $one->lock_version, $this->insider))->lines;
        $total = array_values(array_filter($lines, static fn (array $line): bool => $line['at'] === 'datasets.orders.map.total'))[0];
        $this->assertSame(['approved_before', Lines::WAITING], [$total['because'], $total['state']]);
    }

    #[Test]
    public function a_mapping_that_would_change_three_months_of_money_changes_nothing_without_a_person(): void
    {
        $version = $this->inForce();
        $account = $this->accountOf($this->ours, $version->key, ['origin' => ConnectAccount::WRITTEN]);
        $source = $this->giveSource($account, $this->ours);
        $rows = array_map(static fn (int $nth, string $day): array => ['key' => "o-{$nth}", 'seen_at' => "{$day}T10:00:00Z", 'number' => (string) $nth, 'placed_at' => "{$day}T09:00:00Z", 'state' => 'placed', 'said_state' => 'open', 'currency' => 'KWD', 'total' => '10.000', 'goods' => '8.000'], range(1, 3), ['2026-11-03', '2026-12-03', '2027-01-03']);
        $this->takeIn($source, 'orders', $rows, new Taking(Taking::INCREMENTAL, $version->key, 1));
        $kept = static fn (): array => DB::table('fabric_orders')->where('connect_source_id', $source->id)->orderBy('id')->get(['total', 'state'])->toArray();
        $before = $kept();

        // By mistake the total is taken for the value of the goods.
        $told = $version->told;
        $told['datasets']['orders']['map'] = ['goods' => ['total', 'money']] + $told['datasets']['orders']['map'];
        $seer = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_BUILD_CONNECTORS, P::FINANCE_VIEW_PROFIT], [$this->books['ours']->id]);
        $next = $this->inCompany($this->ours, $this->insider, fn () => app(Builder::class)->goOnFrom($version, $this->insider));
        $next->update(['told' => $told]);
        $sent = ['dataset' => 'orders', 'source' => $source->id];
        $seen = $this->actingAs($seer)->postJson($this->at("proposals/{$next->id}/changes"), $sent)->assertOk()->json('data');
        $this->assertSame([3, 3, ['2026-11', '2026-12', '2027-01']], [$seen['looked_at'], $seen['changed'], array_column($seen['months'], 'month')]);
        $this->assertSame([['goods', 'KWD', '24', '30']], array_map(static fn (array $its): array => [$its['field'], $its['currency'], $its['before'], $its['after']], $seen['money']));
        // Whoever may not see amounts learns that there are some, and none of them.
        $hidden = $this->actingAs($this->insider)->postJson($this->at("proposals/{$next->id}/changes"), $sent)->assertOk()->json('data');
        $this->assertSame([[], true], [$hidden['money'], $hidden['money_is_hidden']]);

        // Approved, it reads what comes. What stands is read again only when somebody asks for that.
        $this->approved($this->handedIn($next->refresh()));
        $this->assertEquals($before, $kept());
        $this->assertSame(1, $account->refresh()->manifest_version);
    }

    #[Test]
    public function every_word_of_the_contract_has_its_place_in_a_step_or_is_left_to_a_file(): void
    {
        $known = array_unique(array_merge(...array_map(array_keys(...), array_values(Steps::WORDS))));
        $left = [];

        foreach (glob(app_path('Domain/Connect/Manifest/*.php')) ?: [] as $file) {
            preg_match_all('/onlyThese\([^\[]*\[([^\]]*)\]/', (string) file_get_contents($file), $lists);

            foreach ($lists[1] as $list) {
                preg_match_all("/'([a-z_0-9]+)'/", $list, $words);
                $left = [...$left, ...array_diff($words[1], $known)];
            }
        }

        $this->assertSame([], array_values(array_unique($left)));
        // Each word of a manifest and of a dataset stands in exactly one step, or is given, or is left to a file.
        foreach (['' => 'own', 'dataset' => 'of_a_dataset'] as $where => $list) {
            $placed = array_merge(...array_column(Steps::ALL, $list));
            $this->assertSame(array_unique($placed), $placed);
            $this->assertEqualsCanonicalizing(array_keys(array_filter(array_diff_key(Steps::WORDS[$where], ['datasets' => 1]), static fn (string $as): bool => ! in_array($as, [Steps::FILE, Steps::GIVEN], true))), $placed);
        }
    }

    #[Test]
    public function a_part_of_the_program_and_a_pattern_that_can_be_slow_are_not_written_here(): void
    {
        $told = self::small();

        foreach ([['datasets' => ['orders' => ['shape' => 'x'] + $told['datasets']['orders']]] + $told, ['settings' => [['key' => 'shop', 'names' => $told['names'], 'pattern' => '/^(a+)+$/']]] + $told, ['settings' => [['key' => 'shop', 'names' => $told['names'], 'pattern' => '/.*/e']]] + $told] as $bad) {
            try {
                Steps::hold($bad);
                $this->fail('It was kept.');
            } catch (NotBuilt $not) {
                $this->assertMatchesRegularExpression('/^(left_to_a_file|pattern_not_plain):/', $not->problems[0]);
            }
        }
    }

    #[Test]
    public function a_right_that_is_exchanged_for_another_is_not_used_up_by_a_preview(): void
    {
        $told = self::small();
        $told['auth'] = ['kind' => 'client', 'secrets' => [['key' => 'client_id', 'names' => $told['names']], ['key' => 'client_secret', 'names' => $told['names']]], 'reads' => ['orders.read'], 'how' => $told['auth']['how'], 'ask' => ['host' => 'api.desk.example', 'path' => '/oauth/token', 'body' => ['grant_type' => 'client_credentials', 'client_id' => '{secret:client_id}', 'client_secret' => '{secret:client_secret}']], 'gives' => ['token' => 'access_token', 'lasts' => 'expires_in']];
        $one = $this->written('desk', $told);
        Http::fake();
        $this->expectExceptionObject(NotBuilt::because('right_is_exchanged'));
        $this->inCompany($this->ours, $this->insider, fn () => app(Preview::class)->asked($this->ours, $one->told, 'orders', [], ['client_id' => 'a-long-number', 'client_secret' => 'a-long-secret'], ['currency' => 'KWD', 'zone' => 'UTC'], $this->insider));
    }

    /** @return array<string, int> */
    private function counted(): array
    {
        $tables = array_filter(self::KEPT_IN, static fn (string $table): bool => DB::getSchemaBuilder()->hasTable($table));
        self::assertGreaterThan(6, count($tables));

        return array_combine($tables, array_map(static fn (string $table): int => DB::table($table)->count(), $tables));
    }
}
