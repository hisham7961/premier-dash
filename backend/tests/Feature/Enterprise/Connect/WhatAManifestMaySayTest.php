<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\Blanks;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A manifest can be written by a person here or proposed by a model that read a page. Whatever it says, it can only
 * ever ask for what reads, at a host it names.
 */
final class WhatAManifestMaySayTest extends TestCase
{
    /** @return array<string, array{0: string, 1: array<string, mixed>, 2: string}> what is changed in the invented shop, by its place, and the fault that must be told there */
    public static function faults(): array
    {
        $graph = static fn (string $text): array => ['datasets.orders.ask' => ['method' => 'POST', 'path' => '/graphql.json', 'reading' => 'It reads: https://docs.example/', 'body' => ['query' => $text, 'since' => '{since}'], 'size' => 2]];
        $post = static fn (string $path, ?string $reading = 'It reads: https://docs.example/'): array => ['datasets.orders.ask' => array_filter(['method' => 'POST', 'path' => $path, 'reading' => $reading, 'body' => ['since' => '{since}'], 'size' => 2])];
        $host = static fn (string $name): array => ['hosts' => [$name], 'datasets.orders.ask.host' => null];

        return [
            'a question that deletes' => ['datasets.orders.ask.method', ['datasets.orders.ask.method' => 'DELETE'], 'method_changes'],
            'a question that puts' => ['datasets.orders.ask.method', ['datasets.orders.ask.method' => 'PUT'], 'method_changes'],
            'a probe that deletes' => ['probe.method', ['probe.method' => 'DELETE'], 'method_changes'],
            'a post without a proof that it reads' => ['datasets.orders.ask.reading', $post('/orders/search', null), 'post_without_proof'],
            'a proof without the documentation' => ['datasets.orders.ask.reading', $post('/orders/search', 'it only reads'), 'post_without_proof'],
            'a post at a path nobody knows to read' => ['datasets.orders.ask.path', $post('/orders'), 'post_not_known_to_read'],
            'a post that cancels' => ['datasets.orders.ask.path', $post('/orders/cancel'), 'path_changes'],
            'a get that deletes' => ['datasets.orders.ask.path', ['datasets.orders.ask.path' => '/orders/delete'], 'path_changes'],
            'a get told to be another method' => ['datasets.orders.ask.path', ['datasets.orders.ask.query._method' => 'DELETE'], 'path_changes'],
            'a header that makes it another method' => ['datasets.orders.ask.headers.X-HTTP-Method-Override', ['datasets.orders.ask.headers' => ['X-HTTP-Method-Override' => 'PATCH']], 'header_unfit'],
            'a body that makes it another method' => ['datasets.orders.ask.body', array_replace_recursive($post('/orders/search'), ['datasets.orders.ask' => ['body_as' => 'form', 'body' => ['_method' => 'DELETE']]]), 'path_changes'],
            'a body that says what to do' => ['datasets.orders.ask.body', array_replace_recursive($post('/api/get'), ['datasets.orders.ask' => ['body' => ['action' => 'deleteOrder']]]), 'path_changes'],
            'a body that says it further down' => ['datasets.orders.ask.body', array_replace_recursive($post('/api/get'), ['datasets.orders.ask' => ['body' => ['steps' => [['Method' => 'PUT']]]]]), 'path_changes'],
            'an act that begins like a reading' => ['datasets.orders.ask.body', array_replace_recursive($post('/api/get'), ['datasets.orders.ask' => ['body' => ['cmd' => 'list.delete']]]), 'path_changes'],
            'a mutation where nothing says graph' => ['datasets.orders.ask.body', array_replace_recursive($post('/api/query'), ['datasets.orders.ask' => ['body' => ['query' => "# reads\nmutation { orderDelete(id: 1) { id } }"]]]), 'path_changes'],
            'a mutation behind a query where nothing says graph' => ['datasets.orders.ask.body', array_replace_recursive($post('/api/query'), ['datasets.orders.ask' => ['body' => ['all' => [['text' => 'query A { shop { id } } mutation B { x { id } }']]]]]), 'path_changes'],
            'a table that is emptied' => ['datasets.orders.ask.body', array_replace_recursive($post('/api/query'), ['datasets.orders.ask' => ['body' => ['query' => '/* all */ DELETE FROM orders']]]), 'path_changes'],
            'a mutation in an address' => ['datasets.orders.ask.path', ['datasets.orders.ask.query.query' => 'mutation { x { id } }'], 'path_changes'],
            'a right put where the method stands' => ['auth.name', ['auth.name' => 'X-HTTP-Method-Override'], 'missing'],
            'nothing said of what a right must not reach' => ['auth.refuses', ['auth.refuses' => null], 'missing'],
            'a right that writes by another spelling' => ['auth.reads', ['auth.reads' => ['OrdersWrite']], 'right_could_write'],
            'a header with a right in it' => ['datasets.orders.ask.headers.Authorization', ['datasets.orders.ask.headers' => ['Authorization' => 'Bearer x']], 'header_unfit'],
            'a mutation' => ['datasets.orders.ask.body.query', $graph('mutation { orderDelete(id: 1) { id } }'), 'graph_changes'],
            'a mutation behind a query' => ['datasets.orders.ask.body.query', $graph("query A { shop { id } }\nmutation B { orderDelete(id: 1) { id } }"), 'graph_changes'],
            'a mutation behind a remark' => ['datasets.orders.ask.body.query', $graph("query A { shop { id } } # }\n#\nmutation B { x }"), 'graph_changes'],
            'a subscription' => ['datasets.orders.ask.body.query', $graph('subscription { orders { id } }'), 'graph_changes'],
            'a query that opens and does not close' => ['datasets.orders.ask.body.query', $graph('query A { shop { id }'), 'graph_changes'],
            'any host' => ['hosts.0', $host('*.example.com'), 'not_a_host'],
            'a number for a host' => ['hosts.0', $host('10.0.0.1'), 'not_a_host'],
            'a long number for a host' => ['hosts.0', $host('[::ffff:10.0.0.1]'), 'not_a_host'],
            'a host with a port' => ['hosts.0', $host('api.example.com:8443'), 'not_a_host'],
            'a host with a sign-in' => ['hosts.0', $host('user@api.example.com'), 'not_a_host'],
            'a scheme for a host' => ['hosts.0', $host('file:///etc/passwd'), 'not_a_host'],
            'a name inside' => ['hosts.0', $host('metadata.google.internal'), 'not_a_host'],
            'this very machine' => ['hosts.0', $host('localhost'), 'not_a_host'],
            'a setting that is the end of a name' => ['hosts.0', $host('api.{shop}'), 'host_from_setting'],
            'a setting that is the name somebody registered' => ['hosts.0', $host('{shop}.example'), 'host_from_setting'],
            'a whole name somebody types' => ['hosts.0', $host('{shop}'), 'host_from_setting'],
            'a region that is no whole name' => ['hosts.0', $host('{shop}') + ['settings.0.pattern' => null, 'settings.0.one_of' => ['api.example.com', 'localhost']], 'host_from_setting'],
            'a setting that may hold a dot' => ['hosts.0', ['settings.0.pattern' => '/^[a-z0-9.-]{1,60}$/'], 'host_from_setting'],
            'a setting without an end' => ['settings.0.pattern', ['settings.0.pattern' => '/^[a-z]+/'], 'pattern_open'],
            'a setting without bounds' => ['settings.0', ['settings.0.pattern' => null], 'setting_without_bounds'],
            'a secret among the settings' => ['settings.0.key', ['settings.0.key' => 'api_key'], 'secret_as_setting'],
            'a secret written down' => ['auth.secrets.0', ['auth.secrets.0.value' => 'x'], 'secret_written_down'],
            'a secret in a question' => ['datasets.orders.ask.query.k', ['datasets.orders.ask.query.k' => '{secret:token}'], 'blank_unknown'],
            'a place nobody fills' => ['datasets.orders.ask.query.k', ['datasets.orders.ask.query.k' => '{anything}'], 'blank_unknown'],
            'a right that writes' => ['auth.reads', ['auth.reads' => ['read_orders', 'write_orders']], 'right_could_write'],
            'a host the manifest does not name' => ['datasets.orders.ask.host', ['datasets.orders.ask.host' => 'elsewhere.example.com'], 'host_not_named'],
            'a path that climbs' => ['datasets.orders.ask.path', ['datasets.orders.ask.path' => '/api/../admin'], 'not_a_path'],
            'a path with a question of its own' => ['datasets.orders.ask.path', ['datasets.orders.ask.path' => '/api?x=1'], 'not_a_path'],
            'a page called an answer' => ['datasets.orders.ask.told_as', ['datasets.orders.ask.told_as' => ['text/html']], 'page_as_answer'],
            'only the new, and nowhere since when' => ['datasets.orders.by', ['datasets.orders.ask.query.updated_at_min' => null], 'since_nowhere'],
            'pages whose words are not named' => ['datasets.orders.pages.words', ['datasets.orders.pages.words' => null], 'missing'],
            'everything, and only what changed' => ['datasets.orders.whole', ['datasets.orders.whole' => true], 'not_whole'],
            'how goods stand, and only those that moved' => ['datasets.stock.by.kind', ['datasets.stock' => ['by' => ['kind' => 'changed', 'overlap_minutes' => 10], 'ask' => ['path' => '/stock.json', 'query' => ['since' => '{since}']]]], 'not_whole'],
            'no rows and another answer alike' => ['datasets.returns.must', ['datasets.returns.must' => null, 'datasets.returns.rows_may_miss' => true], 'missing'],
            'a field that is none' => ['datasets.orders.map.profit', ['datasets.orders.map.profit' => 'profit'], 'unknown_field'],
            'an amount without its currency' => ['datasets.orders.map.currency', ['datasets.orders.map.currency' => null], 'currency_nowhere'],
            'a required field left out' => ['datasets.orders.map.total', ['datasets.orders.map.total' => null], 'required_field'],
            'a person as they were told' => ['datasets.orders.map.customer', ['datasets.orders.map.customer' => 'customer.email'], 'person_as_told'],
            'a word of ours that is none' => ['datasets.orders.map.state', ['datasets.orders.map.state' => ['state', 'one_of' => ['open' => 'opened']]], 'not_our_word'],
            'a thing done to a value that nobody knows' => ['datasets.orders.map.total', ['datasets.orders.map.total' => ['total', 'eval:x']], 'unknown_word'],
            'a class by its name' => ['datasets.orders.shape', ['datasets.orders.shape' => 'App\\Models\\User'], 'unknown_adapter'],
            'a word the contract does not have' => ['datasets.orders.run', ['datasets.orders.run' => 'x'], 'unknown_word'],
            'a table that is none' => ['datasets.secrets', ['datasets.secrets' => ['ask' => []]], 'unknown_dataset'],
            'a probe that proves nothing' => ['probe.must', ['probe.must' => []], 'missing'],
            'words in one language' => ['auth.how', ['auth.how' => ['en' => 'x']], 'words_missing'],
        ];
    }

    /** @param  array<string, mixed>  $changes */
    #[Test]
    #[DataProvider('faults')]
    public function each_fault_is_told_at_its_place(string $at, array $changes, string $why): void
    {
        $told = require base_path('tests/Fixtures/connect/_shape/shape_shop.php');

        foreach ($changes as $place => $value) {
            $value === null ? data_forget($told, $place) : data_set($told, $place, $value);
        }

        $found = ManifestCheck::problems($told);
        self::assertContains(['at' => $at, 'why' => $why], $found, json_encode($found) ?: '');

        try {
            Manifest::of($told);
            self::fail('a faulty manifest became one');
        } catch (InvalidArgumentException $e) {
            self::assertStringStartsWith('The manifest', $e->getMessage());
        }
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>, 2: string}> */
    public static function exchanges(): array
    {
        return [
            'at an order' => ['path', ['path' => '/v9/orders/7/refund'], 'post_not_known_to_read'],
            'at a graph' => ['path', ['path' => '/graphql', 'body_as' => 'json', 'body' => ['query' => 'mutation { orderCancel(id: 7) { id } }']], 'post_not_known_to_read'],
            'at an address that deletes' => ['path', ['path' => '/v9/campaigns/delete'], 'post_not_known_to_read'],
            'at a word for a right behind an act' => ['path', ['path' => '/v9/orders/cancel/token'], 'path_changes'],
            'at a word that only stands behind a right' => ['path', ['path' => '/v9/orders/create'], 'post_not_known_to_read'],
            'with a path that climbs' => ['path', ['path' => '/v9/../token'], 'post_not_known_to_read'],
            'with an amount' => ['body.amount', ['body' => ['amount' => '100']], 'not_of_an_exchange'],
            'with something of many parts' => ['body.scope', ['body' => ['scope' => ['a' => 'b']]], 'not_of_an_exchange'],
            'with another method in its query' => ['query._method', ['query' => ['_method' => 'DELETE']], 'not_of_an_exchange'],
            'with a header that makes it another method' => ['headers.X-HTTP-Method-Override', ['headers' => ['X-HTTP-Method-Override' => 'DELETE']], 'header_unfit'],
            'with the header of another host' => ['headers.Host', ['headers' => ['Host' => 'elsewhere.example']], 'header_unfit'],
        ];
    }

    /** An exchange goes out by POST before every other question, so it is held to a place that hands out rights and to what belongs there. */
    #[Test]
    #[DataProvider('exchanges')]
    public function a_right_is_exchanged_only_where_rights_are_handed_out_and_with_nothing_else(string $at, array $changes, string $why): void
    {
        foreach (['auth.ask', 'auth.consent.ask'] as $ask) {
            $told = require base_path('tests/Fixtures/connect/_shape/shape_ads.php');
            data_set($told, $ask, $changes + data_get($told, $ask));
            self::assertContains(['at' => "{$ask}.{$at}", 'why' => $why], ManifestCheck::problems($told));
        }
    }

    #[Test]
    public function what_providers_call_the_place_of_a_right_is_known(): void
    {
        foreach (['/token', '/oauth/access_token', '/oauth2/v2.0/token', '/api/v2/token/refresh', '/auth/token/create', '/rest/v2/refreshToken', '/oauth/v2/accessToken', '/oauth2/v1/tokens/bearer'] as $path) {
            $told = require base_path('tests/Fixtures/connect/_shape/shape_ads.php');
            data_set($told, 'auth.ask.path', $path);
            self::assertSame([], ManifestCheck::problems($told), $path);
        }

        // What reads may be named like an act, or tell of one.
        $told = require base_path('tests/Fixtures/connect/_shape/shape_shop.php');
        data_set($told, 'datasets.orders.ask', ['method' => 'POST', 'path' => '/api/query', 'reading' => 'It reads: https://docs.example/', 'size' => 2,
            'body' => ['since' => '{since}', 'action' => 'getOrders', 'query' => 'SELECT id, subscription, update_time FROM orders', 'fields' => ['mutation_count'], 'filter' => ['operation' => 'GREATER_THAN']]]);
        self::assertSame([], ManifestCheck::problems($told));
    }

    /** Every fault has its words in both languages. */
    #[Test]
    public function each_fault_has_its_words(): void
    {
        $source = (string) file_get_contents(app_path('Domain/Connect/Manifest/ManifestCheck.php')).(string) file_get_contents(app_path('Domain/Connect/Manifest/FieldTold.php'));
        preg_match_all("/(?:->no\([^;]*?, |return |\? null : )'([a-z_]+)'/", $source, $met);

        foreach (array_unique([...$met[1], ...array_column(self::faults(), 2), ...array_column(self::exchanges(), 2)]) as $why) {
            foreach (['en', 'ar'] as $language) {
                self::assertNotSame("enterprise_wire.fault.{$why}", trans("enterprise_wire.fault.{$why}", [], $language), "{$why} in {$language}");
            }
        }
    }

    /** What a model or a person sends can be of any shape at all. */
    #[Test]
    public function rubbish_is_refused_and_breaks_nothing(): void
    {
        foreach ([[], ['key' => []], ['datasets' => 'x', 'hosts' => 'y', 'auth' => 3], ['datasets' => ['orders' => ['map' => 7, 'ask' => 'x', 'pages' => 'y', 'with' => ['order_lines' => ['map' => [1 => 2]]]]]], ['settings' => [1, 'x', ['key' => 5]], 'hosts' => [[], null]], ['auth' => ['kind' => [], 'secrets' => 'x', 'also' => [3 => []]], 'messages' => 'x', 'errors' => 'x', 'limits' => 'x']] as $rubbish) {
            self::assertNotSame([], ManifestCheck::problems($rubbish));
        }
    }

    #[Test]
    public function a_question_to_a_graph_that_reads_may_name_a_field_like_an_act(): void
    {
        self::assertTrue(ManifestCheck::onlyReads("query Orders(\$after: String) { orders(first: 10, after: \$after) { nodes { id subscription { id } mutation } } }\nfragment Money on MoneyV2 { amount }"));
        self::assertTrue(ManifestCheck::onlyReads('query { shop(note: "mutation { x }") { id } }'));
        self::assertFalse(ManifestCheck::onlyReads('{ shop { id } } mutation { x }'));
    }

    /** What goes into a place cannot open another one, leave its place or end the text it stands in. */
    #[Test]
    public function what_is_put_into_a_place_stays_there(): void
    {
        self::assertSame('/orders/a%2F..%2Fb%3Fx%3D1', Blanks::path('/orders/{key}', ['key' => 'a/../b?x=1']));
        self::assertSame(['q' => '{cursor}'], Blanks::fill(['q' => '{source}'], ['source' => '{cursor}', 'cursor' => 'secret']));

        foreach (['..', '.', '', "a\nb"] as $climbs) {
            $this->assertRefused('word_unfit', static fn (): string => Blanks::path('/orders/{key}', ['key' => $climbs]));
        }

        $this->assertRefused('word_unfit', static fn (): mixed => Blanks::fill("SELECT x WHERE id = '{source}'", ['source' => "1' OR '1'='1"]));

        foreach (['a.b', 'a/b', 'a:1', 'a@b', '127.0.0.1', '-a', 'a_b', "a\n", 'ä'] as $setting) {
            $this->assertRefused('setting_unfit', static fn (): string => Blanks::host('{shop}.shape-shop.example', ['shop' => $setting]));
        }
    }

    private function assertRefused(string $detail, \Closure $does): void
    {
        try {
            $does();
            self::fail($detail);
        } catch (Refused $refused) {
            self::assertSame($detail, $refused->detail);
        }
    }

    #[Test]
    public function a_provider_with_a_name_in_each_region_is_asked_at_one_of_those_the_manifest_holds(): void
    {
        $told = require resource_path('connect/tabby.php');
        $this->assertSame([], ManifestCheck::problems($told));

        $manifest = Manifest::of($told);
        $this->assertSame(['{country}' => 'api.tabby.sa'], $manifest->hostsFor(['country' => 'api.tabby.sa', 'store' => 'a']));

        $this->expectException(Refused::class);
        $manifest->hostsFor(['country' => 'elsewhere.example', 'store' => 'a']);
    }

    #[Test]
    public function a_question_may_name_the_currency_of_the_source_and_only_a_setting_that_can_be_nothing_else_has_its_name(): void
    {
        $told = require resource_path('connect/wise.php');
        $this->assertSame([], ManifestCheck::problems($told));

        foreach ([[['pattern' => '/^[A-Z]{3}$/'], true], [['is' => 'currency'], true], [['one_of' => ['USD', 'TRY']], true], [['pattern' => '/^[A-Za-z ]{3,9}$/'], false], [['is' => 'zone'], false], [['one_of' => ['USD', 'dollars']], false]] as [$way, $may]) {
            $told['settings'][1] = ['key' => 'currency', 'names' => ['en' => 'Currency', 'ar' => 'العملة']] + $way;
            $this->assertSame($may, ! in_array('settings.1.key', array_column(ManifestCheck::problems($told), 'at'), true), json_encode($way));
        }
    }
}
