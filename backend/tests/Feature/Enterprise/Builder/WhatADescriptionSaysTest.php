<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Builder;

use App\Domain\Connect\Build\Builder;
use App\Domain\Connect\Build\FromOpenApi;
use App\Domain\Connect\Build\Lines;
use App\Domain\Connect\Build\Mappings;
use App\Domain\Connect\Build\NotBuilt;
use App\Domain\Connect\Build\PlainYaml;
use App\Domain\Connect\Build\Proposing;
use App\Models\ConnectProposal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\Support\WritesConnectors;
use Tests\TestCase;

/** Published descriptions of interfaces, all of them invented: what is taken from one, and what never is. */
final class WhatADescriptionSaysTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;
    use WritesConnectors;

    /** @param  array<string, mixed>  $as  @return array<string, mixed> */
    private static function openApi(array $as = []): array
    {
        $order = ['type' => 'object', 'properties' => [
            'id' => ['type' => 'string'], 'order_number' => ['type' => 'string'], 'updated_at' => ['type' => 'string', 'format' => 'date-time'], 'created_at' => ['type' => 'string', 'format' => 'date-time'],
            'status' => ['type' => 'string', 'enum' => ['pending', 'shipped', 'delivered']], 'currency' => ['type' => 'string', 'example' => 'KWD'], 'total' => ['type' => 'string', 'example' => '12.500'], 'parent' => ['$ref' => '#/components/schemas/Order'],
        ]];

        return $as + [
            'openapi' => '3.0.3', 'info' => ['title' => 'Invented desk', 'version' => '4'], 'servers' => [['url' => 'https://api.desk.example/v4']],
            'components' => ['schemas' => ['Order' => $order], 'securitySchemes' => ['key' => ['type' => 'http', 'scheme' => 'bearer']]], 'security' => [['key' => ['orders.read', 'orders.write']]],
            'paths' => [
                '/orders' => [
                    'get' => ['operationId' => 'listOrders', 'tags' => ['Orders'], 'summary' => 'All orders', 'parameters' => [['name' => 'cursor', 'in' => 'query', 'schema' => ['type' => 'string']], ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer', 'maximum' => 200]], ['name' => 'updated_since', 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'date-time']]],
                        'responses' => ['200' => ['content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Order']], 'next_cursor' => ['type' => 'string']]]]]]]],
                    'post' => ['operationId' => 'createOrder'], 'delete' => ['operationId' => 'dropOrders'],
                ],
                '/orders/{id}/cancel' => ['get' => ['operationId' => 'cancelOrder'], 'put' => []],
                '/invoices/search' => ['post' => ['operationId' => 'searchInvoices', 'requestBody' => ['content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['page' => ['type' => 'integer']]]]]]]],
            ],
        ];
    }

    #[Test]
    public function questions_that_read_become_lines_and_what_changes_something_is_counted(): void
    {
        $read = FromOpenApi::read((string) json_encode(self::openApi()));
        $this->assertSame(['GET /orders', 'POST /invoices/search'], array_map(static fn ($one): string => "{$one->method} {$one->path}", $read->questions));
        $this->assertEquals(['changes_something' => 3, 'says_it_changes' => 1], $read->leftOut);
        $this->assertSame([['host' => 'api.desk.example', 'base' => '/v4']], array_map(static fn (array $one): array => array_slice($one, 0, 2), $read->hosts));

        $lines = array_column((new Proposing(Mappings::after([])))->from($read, 'description')['lines'], null, 'at');
        $this->assertSame('/v4/orders', $lines['datasets.orders.ask']['value']['path']);
        $this->assertSame('#/paths/~1orders/get', $lines['datasets.orders.ask']['source']);
        $this->assertSame('data', $lines['datasets.orders.rows']['value']);
        $this->assertSame('cursor', $lines['datasets.orders.pages']['value']['kind']);
        // A right that could write is told and never proposed.
        $this->assertSame(['orders.read'], $lines['auth']['value']['reads']);

        foreach (['hosts', 'auth', 'datasets.orders.map.total', 'datasets.orders.map.currency', 'datasets.orders.map.state', 'datasets.orders.map.key', 'datasets.orders.map.placed_at'] as $place) {
            $this->assertSame(Lines::WAITING, $lines[$place]['state'], $place);
        }
    }

    #[Test]
    public function five_hundred_paths_are_read_in_a_moment_and_the_ones_that_write_stay_out(): void
    {
        $told = self::openApi();

        for ($nth = 0; $nth < 500; $nth++) {
            $told['paths']["/things{$nth}/{id}"] = ['get' => ['responses' => ['200' => ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Order']]]]]], 'patch' => [], 'delete' => []];
        }

        $from = hrtime(true);
        $read = FromOpenApi::read((string) json_encode($told));
        $this->assertLessThan(5_000, (hrtime(true) - $from) / 1e6);
        $this->assertCount(502, $read->questions);
        $this->assertSame(1003, $read->leftOut['changes_something']);
        $this->assertSame([], array_filter($read->questions, static fn ($one): bool => ! in_array($one->method, ['GET', 'POST'], true)));
    }

    /** @return array<string, array{string}> */
    public static function servers(): array
    {
        return [
            'inside' => ['https://10.0.0.8/v1'], 'its own machine' => ['https://localhost/v1'], 'a name inside' => ['https://desk.internal/v1'], 'the machine of the cloud' => ['http://169.254.169.254/latest'], 'a file' => ['file:///etc/passwd'], 'open' => ['http://api.desk.example/v1'],
            'with a right in it' => ['https://user:word@api.desk.example/v1'], 'another door' => ['https://api.desk.example:8443/v1'], 'a way out' => ['https://api.desk.example/v1/../../admin'], 'a number' => ['https://2130706433/v1'],
        ];
    }

    #[Test]
    #[DataProvider('servers')]
    public function a_server_that_is_not_on_the_open_internet_is_left_out(string $server): void
    {
        $read = FromOpenApi::read((string) json_encode(self::openApi(['servers' => [['url' => $server]]])));
        $this->assertSame([[], 1], [$read->hosts, $read->leftOut['host_not_public']]);
    }

    #[Test]
    public function nothing_that_stands_elsewhere_is_fetched(): void
    {
        Http::fake();
        $told = self::openApi();
        $told['paths']['/refunds'] = ['get' => ['responses' => ['200' => ['$ref' => 'https://desk.example/parts.json#/refunds']]]];
        $told['paths']['/payouts'] = ['$ref' => 'file:///etc/passwd'];
        $this->assertSame(2, FromOpenApi::read((string) json_encode($told))->leftOut['stands_elsewhere']);
        Http::assertNothingSent();
    }

    #[Test]
    public function swagger_two_and_yaml_say_the_same(): void
    {
        $yaml = <<<'YAML'
            swagger: "2.0"
            info: {title: Invented desk, version: '4'}
            host: api.desk.example
            basePath: /v4
            schemes: [https]
            securityDefinitions:
              key:
                type: apiKey
                in: header
                name: X-Desk-Key   # typed at the desk
            paths:
              /orders:
                get:
                  description: >
                    All orders,
                    the newest first.
                  parameters:
                  - name: page
                    in: query
                    type: integer
                  - {name: per_page, in: query, type: integer, maximum: 50}
                  responses:
                    '200':
                      schema:
                        type: array
                        items:
                          $ref: '#/definitions/Order'
                delete: {}
            definitions:
              Order:
                type: object
                properties:
                  id: {type: integer}
                  total: {type: number}
            YAML;
        $read = FromOpenApi::read($yaml);
        $this->assertSame(['api.desk.example', '/v4'], array_slice(array_values($read->hosts[0]), 0, 2));
        $this->assertSame(['kind' => 'header', 'name' => 'X-Desk-Key'], array_slice($read->signsIn[0]['auth'], 0, 2));
        $this->assertSame(['', ['id', 'total'], 'All orders, the newest first.'], [$read->questions[0]->rows, array_keys($read->questions[0]->fields), $read->questions[0]->says]);
        $this->assertSame(['changes_something' => 1], $read->leftOut);
    }

    /** @return array<string, array{string}> */
    public static function tricks(): array
    {
        return ['a part used again' => ["a: &x {b: 1}\nc: *x"], 'one put into another' => ["a:\n  <<: *x"], 'an object of the program' => ['a: !!php/object "O:8:\"stdClass\":0:{}"'], 'twice the same' => ["a: 1\na: 2"], 'out of line' => ["a: 1\n   b: 2"], 'without an end' => ['a: [1, 2']];
    }

    #[Test]
    #[DataProvider('tricks')]
    public function yaml_that_can_do_more_than_say_something_is_refused(string $text): void
    {
        $this->expectException(NotBuilt::class);
        $this->expectExceptionMessageMatches('/yaml_line:\d+/');
        PlainYaml::read($text);
    }

    #[Test]
    public function what_it_says_waits_beside_what_a_person_wrote_and_a_key_in_it_is_kept_nowhere(): void
    {
        $this->openTheBuilder();
        $one = $this->written();
        $key = 'sk_live_'.str_repeat('a1B2c3', 5);
        $told = self::openApi();
        $told['paths']['/orders']['get']['summary'] = "All orders. Try it with {$key}";
        $answer = $this->actingAs($this->insider)->postJson($this->at("proposals/{$one->id}/description"), ['text' => json_encode($told), 'lock_version' => $one->lock_version])->assertOk();
        $this->assertStringNotContainsString($key, $answer->getContent().json_encode($one->refresh()->getAttributes()));
        $this->assertContains('looks_like_a_key', array_column($answer->json('data.left_out'), 'why'));
        // The question a person wrote stands. The other one waits for a word.
        $this->assertSame('/v1/orders', $one->told['datasets']['orders']['ask']['path']);
        $waiting = array_values(array_filter($answer->json('data.lines'), static fn (array $line): bool => $line['state'] === 'waiting'));
        $this->assertNotEmpty($waiting);
        $this->postJson($this->at("proposals/{$one->id}/version"), ['because' => 'For the test', 'lock_version' => $one->lock_version])->assertStatus(422)->assertJsonPath('problems', ['lines_wait']);

        $rows = array_values(array_filter($waiting, static fn (array $line): bool => $line['at'] === 'datasets.orders.rows'))[0];
        $done = $this->postJson($this->at("proposals/{$one->id}/lines"), ['take' => [$rows['id']], 'leave' => array_values(array_diff(array_column($waiting, 'id'), [$rows['id']])), 'lock_version' => $one->lock_version])->assertOk()->assertJsonPath('data.waiting', 0);
        $this->assertSame('data', $one->refresh()->told['datasets']['orders']['rows']);
        $this->assertSame(ConnectProposal::OPEN, $done->json('data.state'));
        $this->assertSame([$this->insider->id], $one->authors);
    }

    #[Test]
    public function a_whole_connector_comes_out_of_a_description_with_a_few_words_of_a_person(): void
    {
        $this->openTheBuilder();
        $told = self::small();
        $this->actingAs($this->insider);
        $one = $this->inCompany($this->ours, $this->insider, fn () => app(Builder::class)->begin($this->ours, 'desk', $told['names'], $this->insider));
        $lines = $this->postJson($this->at("proposals/{$one->id}/description"), ['text' => json_encode(self::openApi()), 'lock_version' => $one->lock_version])->assertOk()->json('data');
        $seen = $this->postJson($this->at("proposals/{$one->id}/lines"), ['take' => array_column(array_filter($lines['lines'], static fn (array $line): bool => $line['state'] === 'waiting'), 'id'), 'leave' => [], 'lock_version' => $lines['lock_version']])->assertOk()->json('data.lock_version');

        foreach (['system' => array_intersect_key($told, ['names' => 1, 'area' => 1, 'api' => 1]), 'account' => array_intersect_key($told, ['probe' => 1, 'sources' => 1]), 'rhythm' => ['limits' => $told['limits'], 'datasets' => (object) ['orders' => ['every_minutes' => ['least' => 15, 'usual' => 60]]]]] as $step => $part) {
            $answer = $this->putJson($this->at("proposals/{$one->id}/steps/{$step}"), ['part' => json_encode($part), 'lock_version' => $seen])->assertOk();
            $seen = $answer->json('data.lock_version');
        }

        $left = array_merge(...array_map(static fn (array $step): array => array_map(static fn (array $its): string => "{$its['at']}: {$its['why']}", $step['problems']), $answer->json('data.steps')));
        $this->assertSame([], array_values(array_filter($left, static fn (string $its): bool => ! str_starts_with($its, 'datasets.bills'))));
    }
}
