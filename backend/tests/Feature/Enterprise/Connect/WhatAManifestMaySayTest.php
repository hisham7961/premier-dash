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

    /** Every fault has its words in both languages. */
    #[Test]
    public function each_fault_has_its_words(): void
    {
        $source = (string) file_get_contents(app_path('Domain/Connect/Manifest/ManifestCheck.php')).(string) file_get_contents(app_path('Domain/Connect/Manifest/FieldTold.php'));
        preg_match_all("/(?:->no\([^;]*?, |return |\? null : )'([a-z_]+)'/", $source, $met);

        foreach (array_unique([...$met[1], ...array_column(self::faults(), 2)]) as $why) {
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
}
