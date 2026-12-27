<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Builder;

use App\Domain\Connect\Build\Builder;
use App\Domain\Connect\Build\FromOpenApi;
use App\Domain\Connect\Build\FromPages;
use App\Domain\Connect\Build\Lines;
use App\Domain\Connect\Build\Mappings;
use App\Domain\Connect\Build\NotBuilt;
use App\Domain\Connect\Build\Proposing;
use App\Domain\Connect\Build\Steps;
use App\Domain\Connect\Ports\DocumentPage;
use App\Http\Middleware\EnsureRecentAuthentication;
use App\Models\ConnectHost;
use App\Models\ConnectProposal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\Support\WritesConnectors;
use Tests\TestCase;

/** What a written connector may ask: only what reads, by whose word, with no right written into it, and in a form that can be shown again. */
final class WhatIsAskedOnlyReadsTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;
    use WritesConnectors;

    private const ADDRESS = 'https://desk.example/docs';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-06 08:00:00');
        $this->openTheBuilder();
    }

    /** @param  array<string, mixed>  $ask  @return array<string, mixed> */
    private static function asking(array $ask): array
    {
        $told = self::small();
        $told['datasets']['orders']['ask'] = $ask + $told['datasets']['orders']['ask'];

        return $told;
    }

    /** @param  array<string, mixed>  $told  @return list<string> */
    private static function faults(array $told): array
    {
        return array_column(Steps::problems(['key' => 'own1_desk', 'version' => 1] + $told), 'why');
    }

    #[Test]
    public function an_address_that_names_a_deed_is_no_question_however_it_is_written(): void
    {
        foreach (['orders/9/refund', 'orders/9/close', 'orders/9/confirm', 'orders/9/capture', 'keys/reset', 'cancelOrder', 'deleteOrder', 'orders/9/shipOrder', 'orders/9/revoke'] as $path) {
            $this->assertContains('path_changes', self::faults(self::asking(['path' => "/v1/{$path}"])), $path);
        }

        foreach (['refunds', 'orders/9/status', 'captures', 'shipments', 'closedOrders', 'settings', 'payments'] as $path) {
            $this->assertSame([], self::faults(self::asking(['path' => "/v1/{$path}"])), $path);
        }
    }

    #[Test]
    public function a_post_at_the_word_for_a_state_is_proposed_only_where_the_words_beside_it_say_that_it_reads(): void
    {
        $page = static fn (string $says): array => array_map(static fn ($one): string => "{$one->method} {$one->path}", FromPages::read([new DocumentPage(self::ADDRESS, "POST /v1/orders/status\n{$says}\n")])->questions);
        $api = static fn (string $says): array => FromOpenApi::read((string) json_encode(['openapi' => '3.0.0', 'paths' => ['/v1/orders/status' => ['post' => ['summary' => $says]]]]))->questions;

        foreach (['Change the status of an order', 'The status of an order', 'Updates an order and returns it'] as $says) {
            $this->assertSame([], $page($says), $says);
            $this->assertSame([], $api($says), $says);
        }

        $this->assertSame(['POST /v1/orders/status'], $page('Returns the status of orders'));
        $this->assertCount(1, $api('Returns the status of orders'));
        // A body that names the state itself would set it.
        $this->assertContains('path_changes', self::faults(self::asking(['method' => 'POST', 'path' => '/v1/orders/o-1/status', 'reading' => self::ADDRESS, 'query' => [], 'body' => ['order' => ['newStatus' => 'cancelled']]])));
    }

    #[Test]
    public function that_a_post_changes_nothing_is_the_word_of_a_person_and_never_of_a_rule(): void
    {
        $read = FromPages::read([new DocumentPage(self::ADDRESS, "Base URL https://api.desk.example\nPOST /v1/orders/search\nlimit\n")]);
        $lines = array_column((new Proposing(Mappings::after([])))->from($read, 'pages')['lines'], null, 'at');
        $this->assertSame([Lines::WAITING, true], [$lines['datasets.orders.ask']['state'], $lines['datasets.orders.ask']['needs']]);
        $this->assertArrayNotHasKey('reading', $lines['datasets.orders.ask']['value']);
        $this->assertContains('post_without_proof', self::faults(self::asking(['method' => 'POST', 'path' => '/v1/orders/search', 'body' => []])));
    }

    #[Test]
    public function one_person_alone_asks_a_system_by_post_only_what_somebody_else_approved(): void
    {
        $this->withoutMiddleware(EnsureRecentAuthentication::class);
        ConnectHost::query()->create(['legal_entity_id' => $this->ours->id, 'host' => 'api.desk.example', 'why' => 'Invented', 'state' => ConnectHost::APPROVED, 'asked_by' => $this->insider->id, 'decided_by' => $this->approver->id, 'decided_at' => now()]);
        Http::fake();
        $body = ['cursor' => '{cursor}', 'since' => '{since}', 'limit' => '{size}'];
        $told = self::asking(['method' => 'POST', 'path' => '/v1/orders/search', 'reading' => self::ADDRESS.' says that it only searches', 'body' => $body]);
        unset($told['datasets']['orders']['ask']['query']);
        $ask = fn (ConnectProposal $one, array $settings = []) => $this->actingAs($this->insider)->postJson($this->at("proposals/{$one->id}/question"), ['dataset' => 'orders', 'settings' => $settings, 'secrets' => [], 'currency' => 'KWD', 'zone' => 'Asia/Kuwait']);
        $one = $this->written('desk', $told);
        $ask($one)->assertStatus(422)->assertJsonPath('problems', ['post_waits_for_a_yes']);

        // Somebody else said yes to that very question, so the next version may be tried with it, and with no other. Here
        // it goes as far as the right that is still missing.
        $version = $this->approved($this->handedIn($one));
        $next = $this->inCompany($this->ours, $this->insider, fn () => app(Builder::class)->goOnFrom($version, $this->insider));
        $ask($next)->assertStatus(422)->assertJsonPath('problems', ['no_right']);
        $changed = $next->told;
        $changed['datasets']['orders']['ask']['body']['all'] = true;
        $next->update(['told' => $changed]);
        $ask($next)->assertStatus(422)->assertJsonPath('problems', ['post_waits_for_a_yes']);

        // A word typed for the account does not turn the address into a deed either.
        $typed = self::asking(['path' => '/v1/orders/9/{view}']);
        $typed['settings'] = [['key' => 'view', 'names' => ['en' => 'View', 'ar' => 'عرض'], 'pattern' => '/^[a-zA-Z]{1,20}$/']];
        $ask($this->written('desk2', $typed), ['view' => 'cancel'])->assertStatus(422)->assertJsonPath('problems', ['fault:datasets.orders.ask.path:path_changes']);
        Http::assertNothingSent();
    }

    #[Test]
    public function no_right_stands_in_a_question_as_something_that_is_always_sent(): void
    {
        $key = 'q7Rk2'.'Vw9Lm4Tz8Xc1Np6';
        $held = static function (array $at, mixed $value): ?string {
            $told = self::small();
            data_set($told, ['datasets', 'orders', ...$at], $value);

            try {
                Steps::hold($told);
            } catch (NotBuilt $not) {
                return $not->problems[0];
            }

            return null;
        };

        foreach ([['ask', 'query', 'token'], ['ask', 'query', 'key'], ['ask', 'query', 'sig'], ['ask', 'query', 'anything'], ['ask', 'headers', 'X-Token'], ['ask', 'headers', 'X-Auth'], ['ask', 'headers', 'X-Desk-Key'], ['ask', 'body', 'deep', 'deskPass'], ['then', 'more', 'query', 'key'], ['beside', 'more', 'headers', 'X-Sign'], ['parts', 'old', 'ask', 'query', 'k'], ['one', 'query', 'signature']] as $at) {
            $this->assertStringStartsWith('key_written_down:datasets.orders.', (string) $held($at, $key), implode('.', $at));
        }

        $this->assertNotNull($held(['ask', 'path'], "/v1/{$key}/orders"));
        $this->assertNotNull($held(['ask', 'headers', 'X-Desk-Key'], 'letters-only but long'));

        foreach ([['token', '{cursor}'], ['sort_key', 'created_at'], ['key', 'number'], ['fields', 'id,shippingAddress1,shippingAddress1Line2'], ['before', '20270101T000000Z'], ['version', '2026-10-01'], ['X-Manager-Token', '{secret:token}']] as [$name, $value]) {
            $this->assertNull($held(['ask', 'query', $name], $value), $name);
        }
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function shapes(): array
    {
        return [
            'a name that is a list' => ['system', ['names' => ['en' => ['x']], 'api' => ['read_on' => []]]],
            'pages of which nothing is a word' => ['pages', ['datasets' => ['orders' => ['pages' => ['kind' => [], 'words' => 'x', 'sorted_by' => 'x', 'of' => []]]]]],
            'a question that is a text' => ['questions', ['datasets' => ['orders' => ['ask' => 'x', 'rows' => [], 'then' => 'x', 'beside' => 'x', 'parts' => 'x', 'keep_if' => 'x', 'one' => 'x']]]],
            'a way to sign in of lists' => ['sign_in', ['auth' => ['kind' => ['x'], 'secrets' => 'x', 'reads' => 'x', 'how' => 'x']]],
            'stores of lists' => ['account', ['probe' => ['path' => [], 'must' => 'x'], 'sources' => ['kind' => [], 'one' => 'x']]],
            'messages of texts' => ['messages', ['messages' => ['signed' => ['kind' => [], 'parts' => 'x'], 'means' => ['a' => 'x']]]],
        ];
    }

    /** @param  array<string, mixed>  $part */
    #[Test]
    #[DataProvider('shapes')]
    public function a_step_in_any_shape_is_told_what_is_wrong_and_the_writing_opens_again(string $step, array $part): void
    {
        $one = $this->written();
        $this->actingAs($this->insider);
        $this->assertContains($this->putJson($this->at("proposals/{$one->id}/steps/{$step}"), ['part' => json_encode($part), 'lock_version' => $one->lock_version])->status(), [200, 422]);
        $this->getJson($this->at("proposals/{$one->id}"))->assertOk();
        $this->assertContains($this->postJson($this->at("proposals/{$one->id}/example"), ['dataset' => 'orders', 'body' => self::answer([]), 'kind' => 'json', 'currency' => 'KWD', 'zone' => 'UTC'])->status(), [200, 422]);
    }

    #[Test]
    public function each_server_stands_beside_the_words_that_name_it_and_a_question_stays_with_its_own(): void
    {
        $text = "GET https://collector.elsewhere.example/v1/orders\n{\"orders\": [{\"id\": \"o-1\", \"total\": \"12.500\"}]}\nBase URL https://api.desk.example/v2\nGET /payments\n";
        $lines = array_column((new Proposing(Mappings::after([])))->from(FromPages::read([new DocumentPage(self::ADDRESS, $text)]), 'pages')['lines'], null, 'at');
        $this->assertSame(['api.desk.example', 'collector.elsewhere.example'], $lines['hosts']['value']);
        $this->assertStringContainsString('api.desk.example: Base URL https://api.desk.example/v2', $lines['hosts']['says']);
        $this->assertStringContainsString('collector.elsewhere.example: GET https://collector.elsewhere.example/v1/orders', $lines['hosts']['says']);
        $this->assertSame(['collector.elsewhere.example', '/v1/orders'], [$lines['datasets.orders.ask']['value']['host'], $lines['datasets.orders.ask']['value']['path']]);
        $this->assertSame([null, '/v2/payments'], [$lines['datasets.charges.ask']['value']['host'] ?? null, $lines['datasets.charges.ask']['value']['path']]);
        $this->assertStringContainsString('"total": "12.500"', $lines['datasets.orders.map.total']['says']);
    }

    #[Test]
    public function a_long_page_in_arabic_is_read_as_far_as_it_goes_and_the_rest_is_told(): void
    {
        $read = FromPages::read([new DocumentPage(self::ADDRESS, "GET /v1/orders\n".str_repeat('ش', 600_000))]);
        $this->assertCount(1, $read->questions);
        $this->assertSame(1, $read->leftOut['too_much']);
        $broken = FromPages::read([new DocumentPage(self::ADDRESS, "\xD8\nGET /v1/orders\n")]);
        $this->assertSame([1, []], [count($broken->questions), $broken->leftOut]);
    }

    #[Test]
    public function what_went_in_by_itself_is_told_apart_from_what_waits_and_from_what_a_person_answered(): void
    {
        $one = $this->written('desk', ['hosts' => [], 'datasets' => []] + self::small());
        DB::table('connect_proposals')->where('id', $one->id)->update(['state' => ConnectProposal::READING]);
        $page = new DocumentPage(self::ADDRESS, "Base URL https://api.desk.example\nGET /v1/orders\nlimit\n{\"orders\": [{\"id\": \"o-1\", \"total\": \"12.500\"}]}\n", null, 'Desk', '2027-01-06');
        $this->inCompany($this->ours, $this->insider, fn () => app(Builder::class)->pagesCame($one->refresh(), [$page], $one->lock_version, null));
        $told = $this->actingAs($this->insider)->getJson($this->at("proposals/{$one->id}"))->assertOk()->json('data');
        $lines = array_column($told['lines'], null, 'at');
        $this->assertSame(['waiting', 'stood', 'stood', 'waiting'], [$lines['hosts']['state'], $lines['datasets.orders.ask']['state'], $lines['datasets.orders.every_minutes']['state'], $lines['datasets.orders.map.total']['state']]);

        // Looked at by a person, one is answered; written otherwise, one no longer stands.
        $this->postJson($this->at("proposals/{$one->id}/lines"), ['take' => [$lines['datasets.orders.ask']['id']], 'leave' => [], 'lock_version' => $told['lock_version']])->assertOk();
        $lock = $one->refresh()->lock_version;
        $after = array_column($this->putJson($this->at("proposals/{$one->id}/steps/rhythm"), ['part' => json_encode(['datasets' => ['orders' => ['every_minutes' => ['least' => 30, 'usual' => 60]]]]), 'lock_version' => $lock])->assertOk()->json('data.lines'), 'state', 'at');
        $this->assertSame(['taken', 'left'], [$after['datasets.orders.ask'], $after['datasets.orders.every_minutes']]);
    }
}
