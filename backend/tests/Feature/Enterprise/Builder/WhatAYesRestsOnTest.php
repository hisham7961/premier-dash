<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Builder;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Connect\Build\Builder;
use App\Domain\Connect\Build\Difference;
use App\Domain\Connect\Build\WrittenManifests;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Registry\Connectors;
use App\Domain\Fabric\Contracts\Taking;
use App\Http\Middleware\EnsureRecentAuthentication;
use App\Models\ConnectAccount;
use App\Models\ConnectManifest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\Support\WritesConnectors;
use Tests\TestCase;

/** What somebody sees before they say yes, who may say it, and what it opens to whom. */
final class WhatAYesRestsOnTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;
    use WritesConnectors;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-06 08:00:00');
        $this->openTheBuilder();
    }

    #[Test]
    public function every_word_that_differs_is_shown_however_long_the_text_around_it_is(): void
    {
        $told = self::small();
        $graph = 'query q { orders { '.str_repeat('field_of_the_order ', 60).' total } }';
        $told['datasets']['orders']['ask'] = ['method' => 'POST', 'path' => '/graphql', 'reading' => 'https://desk.example/docs', 'body' => ['query' => $graph, 'variables' => ['cursor' => '{cursor}', 'since' => '{since}', 'limit' => '{size}']], 'size' => 50];
        $words = array_fill_keys(array_map(static fn (int $nth): string => "their_word_number_{$nth}", range(1, 40)), 'placed');
        $told['datasets']['orders']['map']['state'] = ['state', 'one_of' => $words + ['zz_sent' => 'shipped']];
        $first = $this->inForce('desk', $told);
        $next = $this->inCompany($this->ours, $this->insider, fn () => app(Builder::class)->goOnFrom($first, $this->insider));
        $now = $first->told;
        $now['datasets']['orders']['ask']['body']['query'] = str_replace(' total }', ' total customers { phone address } }', $graph);
        $now['datasets']['orders']['map']['state']['one_of']['zz_sent'] = 'cancelled';
        $next->update(['told' => $now]);
        $second = $this->handedIn($next);

        $seen = $this->actingAs($this->approver)->getJson($this->at("versions/{$second->id}"))->assertOk()->json('data');
        $lines = array_column($seen['difference'], null, 'at');
        $this->assertSame(['datasets.orders.ask.body.query', 'datasets.orders.map.state.one_of.zz_sent', 'version'], array_keys($lines));
        $this->assertStringContainsString('customers { phone address }', $lines['datasets.orders.ask.body.query']['now']);
        $this->assertStringNotContainsString('phone', $lines['datasets.orders.ask.body.query']['before']);
        $this->assertTrue($lines['datasets.orders.ask.body.query']['is_part']);
        $this->assertSame(['shipped', 'cancelled', false], [$lines['datasets.orders.map.state.one_of.zz_sent']['before'], $lines['datasets.orders.map.state.one_of.zz_sent']['now'], $lines['datasets.orders.map.state.one_of.zz_sent']['is_part']]);
        $this->assertEquals(['question' => 1, 'meaning' => 1], $second->approval->payload['new']);
        $this->assertSame(0, $seen['not_shown']);
    }

    #[Test]
    public function two_places_never_go_by_one_name(): void
    {
        $told = static fn (string $deep): array => ['datasets' => ['orders' => ['then' => ['more' => ['query' => ['a' => ['b' => $deep], 'a.b' => 'same']]]]]];
        $this->assertCount(1, Difference::of($told('one'), $told('other')));
    }

    #[Test]
    public function a_question_a_right_or_a_meaning_is_announced_whatever_the_writer_calls_it(): void
    {
        $before = self::small();
        $now = $before;
        $now['datasets']['orders']['then'] = ['about' => ['path' => '/v1/orders/{key}/customer-file'], 'title' => ['host' => 'files.desk.example', 'path' => '/v1/names']];
        $now['datasets']['orders'] = ['whole' => true, 'rows' => 'returned_orders', 'keeps' => 'changed'] + $now['datasets']['orders'];
        $now['datasets']['orders']['with'] = ['order_lines' => ['rows' => 'lines', 'map' => ['name' => 'title']]];
        $now['datasets']['orders']['says'] = ['en' => 'x', 'ar' => 'x'];
        $kinds = array_column(Difference::of($before, $now), 'what', 'at');
        $this->assertEquals([
            'datasets.orders.then.title.host' => 'host', 'datasets.orders.then.about.path' => 'question', 'datasets.orders.then.title.path' => 'question', 'datasets.orders.whole' => 'meaning', 'datasets.orders.rows' => 'meaning', 'datasets.orders.keeps' => 'meaning',
            'datasets.orders.with.order_lines.rows' => 'meaning', 'datasets.orders.with.order_lines.map.name' => 'field', 'datasets.orders.says.en' => 'rest', 'datasets.orders.says.ar' => 'rest',
        ], $kinds);
    }

    #[Test]
    public function whoever_wrote_words_nobody_approved_does_not_approve_them_in_the_next_version_either(): void
    {
        $refuse = fn (ConnectManifest $one) => $this->inCompany($this->ours, $this->approver, fn () => app(ApprovalGate::class)->reject((int) $one->approval_id, $this->approver, (string) $one->approval->payload_digest, 'No'));
        $withdraw = fn (ConnectManifest $one) => $this->inCompany($this->ours, $this->secondWriter, fn () => app(Builder::class)->withdraw($one, $this->secondWriter));

        foreach (['refused' => $refuse, 'withdrawn' => $withdraw] as $state => $end) {
            $first = $this->handedIn($this->written($state, by: $this->secondWriter), $this->secondWriter);
            $end($first);
            $this->assertSame($state, $first->refresh()->state);
            $next = $this->actingAs($this->insider)->postJson($this->at('proposals'), ['from' => $first->id])->assertCreated();
            $made = $this->postJson($this->at("proposals/{$next->json('data.id')}/version"), ['because' => 'Again', 'lock_version' => $next->json('data.lock_version')])->assertCreated();
            $second = ConnectManifest::query()->withoutGlobalScopes()->findOrFail($made->json('data.id'));
            $this->assertEqualsCanonicalizing([$this->secondWriter->id, $this->insider->id], $second->authors);
            $this->inCompany($this->ours, $this->secondWriter, fn () => app(ApprovalGate::class)->approve((int) $second->approval_id, $this->secondWriter, (string) $second->approval->payload_digest));
            $this->assertSame(ConnectManifest::WAITING, $second->refresh()->state);
            $this->assertSame(ConnectManifest::IN_FORCE, $this->approved($second)->state);
        }

        // Words that were approved belong to nobody any more: only what is written now counts.
        $approved = ConnectManifest::query()->withoutGlobalScopes()->where('state', ConnectManifest::IN_FORCE)->firstOrFail();
        $third = $this->inCompany($this->ours, $this->insider, fn () => app(Builder::class)->goOnFrom($approved, $this->insider));
        $this->assertSame([$this->insider->id], $third->authors);
    }

    #[Test]
    public function another_company_begins_only_with_a_version_in_force_and_an_account_keeps_its_own(): void
    {
        $this->withoutMiddleware(EnsureRecentAuthentication::class);
        $first = $this->inForce();
        $next = $this->inCompany($this->ours, $this->insider, fn () => app(Builder::class)->goOnFrom($first, $this->insider));
        $told = $next->told;
        $told['datasets']['orders']['map']['total'] = ['total', 'money:minor'];
        $next->update(['told' => $told]);
        $second = $this->approved($this->handedIn($next->refresh()));
        $this->actingAs($this->approver)->putJson($this->at("versions/{$second->id}/share"))->assertOk();
        $newest = fn (): ?int => app(Manifests::class)->newest('written', $first->key, (int) $this->theirs->id)?->version;
        $this->assertSame(2, $newest());

        $this->postJson($this->at("versions/{$second->id}/back"))->assertOk();
        $this->assertNull($newest());
        $this->assertSame([], app(WrittenManifests::class)->all((int) $this->theirs->id));
        $this->assertSame(2, app(WrittenManifests::class)->find($first->key, 2, (int) $this->theirs->id)['version']);
        $this->assertNotNull($this->getJson($this->at("versions/{$second->id}"))->assertOk()->json('data.shared_says'));

        $this->putJson($this->at("versions/{$first->id}/share"))->assertOk();
        $this->assertSame(1, $newest());
        $this->postJson($this->at("versions/{$first->id}/stop"))->assertOk();
        $this->assertNull($newest());
    }

    #[Test]
    public function an_amount_that_moves_into_another_currency_is_told_on_both_sides_with_the_rows_inside_it(): void
    {
        $told = self::small();
        $told['datasets']['orders']['with'] = ['order_lines' => ['rows' => 'lines', 'map' => ['key' => 'id', 'name' => 'name', 'quantity' => 'quantity', 'total' => ['total', 'money']]]];
        $version = $this->inForce('desk', $told);
        $source = $this->giveSource($this->accountOf($this->ours, $version->key, ['origin' => ConnectAccount::WRITTEN]), $this->ours);
        $rows = array_map(static fn (int $nth, string $day): array => ['key' => "o-{$nth}", 'seen_at' => "{$day}T10:00:00Z", 'number' => (string) $nth, 'placed_at' => "{$day}T09:00:00Z", 'state' => 'placed', 'currency' => 'KWD', 'total' => '10.000', 'children' => ['order_lines' => [['key' => '1', 'name' => 'Lamp', 'quantity' => '2', 'total' => '9.000']]]], range(1, 3), ['2026-11-03', '2026-12-03', '2027-01-03']);
        $this->takeIn($source, 'orders', $rows, new Taking(Taking::INCREMENTAL, $version->key, 1));
        $next = $this->inCompany($this->ours, $this->insider, fn () => app(Builder::class)->goOnFrom($version, $this->insider));
        $now = $next->told;
        $now['datasets']['orders']['map']['currency'] = ['is' => 'USD'];
        $next->update(['told' => $now]);
        $changes = fn (array $rights) => $this->actingAs($this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_BUILD_CONNECTORS, ...$rights], [$this->books['ours']->id]))->postJson($this->at("proposals/{$next->id}/changes"), ['dataset' => 'orders', 'source' => $source->id])->assertOk()->json('data');

        $seen = $changes([P::FINANCE_VIEW_PROFIT]);
        $this->assertSame(3, $seen['changed']);
        // Three orders of 10.000 each with one line of 9.000.
        $this->assertSame([['order_lines.total', 'KWD', '27', '0'], ['order_lines.total', 'USD', '0', '27'], ['total', 'KWD', '30', '0'], ['total', 'USD', '0', '30']], array_map(static fn (array $one): array => [$one['field'], $one['currency'], (string) (float) $one['before'], (string) (float) $one['after']], $seen['money']));
        $hidden = $changes([]);
        $this->assertSame([[], true], [$hidden['money'], $hidden['money_is_hidden']]);
    }

    #[Test]
    public function a_connector_is_called_tried_only_where_nothing_it_asks_was_left_out(): void
    {
        $told = self::small();
        $told['datasets']['orders']['parts'] = ['old' => ['ask' => ['path' => '/v1/old-orders', 'query' => ['since' => '{since}', 'cursor' => '{cursor}', 'limit' => '{size}'], 'size' => 50]]];
        $tried = function (string $name, array $told): array {
            $one = $this->written($name, $told);
            $seen = $this->actingAs($this->insider)->postJson($this->at("proposals/{$one->id}/example"), ['dataset' => 'orders', 'body' => self::answer([]), 'kind' => 'json', 'currency' => 'KWD', 'zone' => 'Asia/Kuwait'])->assertOk()->json('data.without');
            $version = $this->approved($this->handedIn($one));
            $proven = $this->getJson($this->at("versions/{$version->id}"))->assertOk()->json('data.proven.0.without');
            $manifest = app(Manifests::class)->newest('written', $version->key, (int) $this->ours->id);

            return [array_column($seen, 'key'), array_column($proven, 'key'), app(Connectors::class)->triedOn((int) $this->ours->id, 'written', $manifest) !== null];
        };
        $this->assertSame([['parts'], ['parts'], false], $tried('desk', $told));
        $this->assertSame([[], [], true], $tried('desk2', self::small()));
    }
}
