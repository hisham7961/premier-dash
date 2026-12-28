<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Contracts\AsksAProvider;
use App\Domain\Connect\Contracts\Call;
use App\Domain\Connect\Contracts\GivesManifests;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Reply;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\ShippedManifests;
use App\Domain\Connect\Way\Gate;
use App\Domain\Connect\Way\Pace;
use App\Domain\Support\Breaker;
use App\Models\ConnectAccount;
use App\Models\ConnectHost;
use App\Models\ConnectSecret;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\TestCase;

/** What leaves this server for a provider, and everything that does not. */
final class TheOneWayOutTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;

    private Manifest $shop;

    private ConnectAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
        $this->openTheEnterprise();
        $this->openTheWire();
        $this->shop = $this->shape('shape_shop');
        [$this->account] = $this->connected($this->shop, $this->ours);
        $this->provider($this->shop);
    }

    #[Test]
    public function a_question_the_manifest_names_is_asked_with_the_right_and_answered(): void
    {
        $reply = $this->ask($this->orders());

        self::assertCount(2, $reply->body['orders']);
        self::assertSame('https://my-shop.shape-shop.example/api/v2/orders.json?status=any&limit=2&updated_at_min=2026-12-20T00%3A00%3A00Z', $this->sent[0]->url());
        self::assertSame(['invented-token-of-'.$this->account->id], $this->sent[0]->header('X-Shop-Token'));
        self::assertSame(['PremierDash/1.0'], $this->sent[0]->header('User-Agent'));
        $now = $this->now();
        self::assertNotNull($now->answered_at);
        self::assertNull($now->ails());
        self::assertSame($this->account->lock_version, $now->lock_version);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function questions(): array
    {
        return [
            'another host' => [['host' => 'elsewhere.example'], 'host_not_named'],
            'another host of the same manifest' => [['host' => 'files.shape-shop.example'], 'host_not_named'],
            'the shop of somebody else' => [['host' => 'other-shop.shape-shop.example'], 'host_not_named'],
            'the host with a port' => [['host' => 'my-shop.shape-shop.example:8443'], 'host_not_named'],
            'an address inside' => [['host' => '169.254.169.254'], 'host_not_named'],
            'a long address inside' => [['host' => '[::1]'], 'host_not_named'],
            'another method' => [['method' => 'DELETE'], 'method_not_named'],
            'a post in place of a get' => [['method' => 'POST'], 'method_not_named'],
            'another path' => [['path' => '/api/v2/customers.json'], 'path_not_named'],
            'a path one folder up' => [['path' => '/api/v2/orders/../customers.json'], 'path_not_named'],
            'a path with a question in it' => [['path' => '/api/v2/orders.json?status=any'], 'path_not_named'],
            'a word of the query nobody named' => [['query' => ['fields' => 'everything']], 'query_not_named'],
            'another value for a word that stands' => [['query' => ['status' => 'open']], 'query_not_named'],
            'a body with a question that has none' => [['body' => ['x' => 1]], 'body_not_named'],
            'a question of no manifest' => [['of' => 'customers'], 'question_not_named'],
        ];
    }

    /** @param  array<string, mixed>  $other */
    #[Test]
    #[DataProvider('questions')]
    public function a_question_the_manifest_does_not_name_never_leaves(array $other, string $why): void
    {
        $call = $this->orders();
        $query = isset($other['query']) ? [...$call->query, ...$other['query']] : $call->query;
        $call = new Call($other['of'] ?? $call->of, $other['method'] ?? $call->method, $other['host'] ?? $call->host, $other['path'] ?? $call->path, $query, $other['body'] ?? null);

        $this->assertRefused(Refused::NOT_ASKED, $why, fn (): Reply => $this->ask($call));
        self::assertSame([], $this->sent);
        self::assertNull($this->now()->ails(), 'what was not asked did not fail');
    }

    /** @return array<string, array{0: string}> */
    public static function inside(): array
    {
        return array_map(static fn (string $one): array => [$one], array_combine($all = ['10.20.30.5', '127.0.0.1', '169.254.169.254', '192.168.1.1', '100.64.0.1', '::1', 'fd00::1', 'fe80::1', '::ffff:10.0.0.1', '64:ff9b::a00:1', '2002:a00:1::1'], $all));
    }

    #[Test]
    #[DataProvider('inside')]
    public function a_name_that_leads_inside_between_two_questions_is_not_followed(string $address): void
    {
        $this->ask($this->orders());
        self::assertCount(1, $this->sent);

        // One good address beside it saves nothing.
        foreach ([[$address], ['93.184.216.34', $address]] as $leadsTo) {
            $this->leadsTo['my-shop.shape-shop.example'] = $leadsTo;
            $this->assertRefused(Refused::NOT_ASKED, 'address_is_not_public', fn (): Reply => $this->ask($this->orders()));
        }

        self::assertCount(1, $this->sent);
        $this->leadsTo['my-shop.shape-shop.example'] = [];
        $this->assertRefused(Refused::THEIR_FAULT, 'name_unknown', fn (): Reply => $this->ask($this->orders()));
        self::assertCount(1, $this->sent);
    }

    #[Test]
    public function the_request_is_tied_to_the_address_that_was_judged_and_follows_no_redirect(): void
    {
        $seen = [];
        Http::swap($fresh = new Factory);
        $fresh->fake(function ($request, array $options) use (&$seen) {
            $seen[] = [$request->url(), $options];

            return Http::response('', 302, ['Location' => 'https://elsewhere.example/?token=x']);
        });

        $this->assertRefused(Refused::NOT_AN_ANSWER, 'redirect', fn (): Reply => $this->ask($this->orders()));
        self::assertCount(1, $seen);
        self::assertFalse($seen[0][1]['allow_redirects']);
        self::assertSame(['my-shop.shape-shop.example:443:93.184.216.34'], $seen[0][1]['curl'][CURLOPT_RESOLVE]);
        self::assertSame(Refused::NOT_AN_ANSWER, $this->now()->ails());
        self::assertNull($this->now()->answered_at);
    }

    #[Test]
    public function an_account_is_asked_only_while_somebody_let_it_and_that_is_looked_up_each_time(): void
    {
        foreach (ConnectAccount::STATES as $state) {
            // The account in the hand of whoever asks is an old one. What it is now decides.
            ConnectAccount::query()->withoutLegalEntityScope()->whereKey($this->account->id)->update(['state' => $state]);
            $may = in_array($state, ['authorised', 'tested', 'active'], true);
            $before = count($this->sent);

            if ($may) {
                $this->ask($this->orders());
            } else {
                $this->assertRefused(Refused::NOT_ASKED, "state_{$state}", fn (): Reply => $this->ask($this->orders()));
            }

            self::assertCount($before + ($may ? 1 : 0), $this->sent, $state);
        }
    }

    #[Test]
    public function nothing_is_asked_for_a_company_that_is_off(): void
    {
        $this->turnTheEnterprise(false, $this->ours);
        $this->assertRefused(Refused::NOT_ASKED, 'off', fn (): Reply => $this->ask($this->orders()));
        $this->turnTheEnterprise(true, $this->ours);
        $this->turnTheEnterprise(false);
        $this->assertRefused(Refused::NOT_ASKED, 'off', fn (): Reply => $this->ask($this->orders()));
        self::assertSame([], $this->sent);
    }

    #[Test]
    public function a_host_somebody_typed_waits_for_a_second_person_and_only_in_that_company(): void
    {
        $prices = $this->shape('shape_prices');
        [$account] = $this->connected($prices, $this->ours);
        $this->provider($prices);
        $call = new Call('listings', 'GET', 'prices.my-company.example', '/prices.csv');
        self::assertIsString($this->ask($call, $account)->body);
        self::assertSame(['Basic '.base64_encode("invented-user-of-{$account->id}:invented-password-of-{$account->id}")], $this->sent[0]->header('Authorization'));

        foreach (['asked', 'refused', 'taken_back'] as $state) {
            DB::table('connect_hosts')->update(['state' => $state, 'decided_at' => $state === 'asked' ? null : now()]);
            $this->assertRefused(Refused::NOT_ASKED, 'host_not_approved', fn (): Reply => $this->ask($call, $account));
        }

        // Approved in another company it is not approved here.
        DB::table('connect_hosts')->update(['state' => ConnectHost::APPROVED, 'legal_entity_id' => $this->theirs->id, 'decided_at' => now()]);
        $this->assertRefused(Refused::NOT_ASKED, 'host_not_approved', fn (): Reply => $this->ask($call, $account));
        self::assertCount(1, $this->sent);
    }

    /** A connector written here names its hosts itself, so each of them waits for a second person too. */
    #[Test]
    public function every_host_of_a_manifest_written_here_waits_for_a_second_person(): void
    {
        $told = require base_path('tests/Fixtures/connect/_shape/shape_shop.php');
        $this->app->instance(Manifests::class, new Manifests([new class($told) implements GivesManifests
        {
            /** @param  array<string, mixed>  $told */
            public function __construct(private array $told) {}

            public function origin(): string
            {
                return ConnectAccount::WRITTEN;
            }

            public function all(?int $company = null): array
            {
                return [$this->told];
            }

            public function find(string $provider, ?int $version, int $company): ?array
            {
                return $this->told;
            }
        }]));
        $this->assertRefused(Refused::NOT_ASKED, 'manifest_gone', fn (): Reply => $this->ask($this->orders()));
        ConnectAccount::query()->withoutLegalEntityScope()->update(['origin' => ConnectAccount::WRITTEN]);
        $this->assertRefused(Refused::NOT_ASKED, 'host_not_approved', fn (): Reply => $this->ask($this->orders()));
        self::assertSame([], $this->sent);
    }

    #[Test]
    public function what_costs_is_not_asked_without_a_budget(): void
    {
        $told = require base_path('tests/Fixtures/connect/_shape/shape_shop.php');
        $folder = sys_get_temp_dir().'/wire-'.bin2hex(random_bytes(4));
        mkdir($folder);
        file_put_contents("{$folder}/shape_shop.php", '<?php return '.var_export(['costs' => ['en' => 'A little each time.', 'ar' => 'قليل في كل مرة.']] + $told, true).';');

        try {
            $this->app->instance(Manifests::class, new Manifests([new ShippedManifests($folder)]));
            $this->assertRefused(Refused::NOT_ASKED, 'costs_without_a_budget', fn (): Reply => $this->ask($this->orders()));
            self::assertSame([], $this->sent);
        } finally {
            unlink("{$folder}/shape_shop.php");
            rmdir($folder);
        }
    }

    #[Test]
    public function an_account_that_keeps_failing_is_left_alone_and_the_other_of_the_same_provider_is_not(): void
    {
        [$other] = $this->connected($this->shop, $this->theirs);
        $this->provider($this->shop, ['orders' => [Http::response('oops', 500)]]);

        for ($nth = 0; $nth < 5; $nth++) {
            $this->assertRefused(Refused::THEIR_FAULT, null, fn (): Reply => $this->ask($this->orders()));
        }

        self::assertCount(5, $this->sent);
        $this->assertRefused(Refused::THEIR_FAULT, 'resting', fn (): Reply => $this->ask($this->orders()));
        self::assertCount(5, $this->sent);
        self::assertSame(Breaker::OPEN, Gate::breakerOf($this->account)->state());
        self::assertSame(Breaker::CLOSED, Gate::breakerOf($other)->state());

        $this->provider($this->shop);
        self::assertCount(2, $this->ask($this->orders(), $other)->body['orders']);

        // After a while one question is let through, and well it goes on.
        $this->travel(61)->seconds();
        $this->ask($this->orders());
        self::assertSame(Breaker::CLOSED, Gate::breakerOf($this->account)->state());
        self::assertNull($this->now()->ails());
    }

    /** An answer that is none counts like a fault, or a sign-in page would be asked for ever. */
    #[Test]
    public function a_page_in_place_of_an_answer_leads_to_a_rest_too(): void
    {
        $this->provider($this->shop, ['orders' => [Http::response('<html><body>Please log in</body></html>', 200, ['Content-Type' => 'text/html'])]]);

        for ($nth = 0; $nth < 5; $nth++) {
            $this->assertRefused(Refused::NOT_AN_ANSWER, 'sign_in_page', fn (): Reply => $this->ask($this->orders()));
        }

        self::assertSame(Breaker::OPEN, Gate::breakerOf($this->account)->state());
        self::assertNull($this->now()->answered_at);
    }

    #[Test]
    public function the_wait_a_provider_asks_for_is_kept_by_every_worker_and_not_taken_for_a_failure(): void
    {
        $this->provider($this->shop, ['orders' => [Http::response([], 429, ['Retry-After' => '40']), Http::response(['orders' => []])]]);
        $refused = $this->assertRefused(Refused::TOO_FAST, null, fn (): Reply => $this->ask($this->orders()));
        self::assertSame(40, $refused->againAfter);
        self::assertTrue($refused->mayPass());
        self::assertNull($this->now()->ails());

        $this->assertRefused(Refused::TOO_FAST, 'waits_for_the_provider', fn (): Reply => $this->ask($this->orders()));
        self::assertCount(1, $this->sent);
        $this->travel(41)->seconds();
        $this->ask($this->orders());
        self::assertCount(2, $this->sent);
    }

    #[Test]
    public function what_the_provider_says_is_left_is_heard_before_it_refuses(): void
    {
        $this->provider($this->shop, ['orders' => [Http::response(['orders' => []], 200, ['X-Shop-Calls' => '40/40']), Http::response(['orders' => []], 200, ['X-Shop-Calls' => '1/40'])]]);
        $this->ask($this->orders());
        Sleep::assertNeverSlept();
        $this->ask($this->orders());
        Sleep::assertSleptTimes(1);
        $this->travel(5)->seconds();
        $this->ask($this->orders());
        Sleep::assertSleptTimes(1);
    }

    #[Test]
    public function a_quota_of_a_day_is_for_one_account_and_begins_again_the_next_day(): void
    {
        $ads = $this->shape('shape_ads');
        [$account] = $this->connected($ads, $this->ours);
        [$other] = $this->connected($ads, $this->theirs);
        $this->provider($ads);
        $probe = new Call('probe', 'GET', 'api.shape-ads.example', '/v9/me');
        Cache::put("connect:day:{$account->id}:2026-12-23", 999, 3_600);
        $this->ask($probe, $account);
        $refused = $this->assertRefused(Refused::TOO_FAST, 'day_used_up', fn (): Reply => $this->ask($probe, $account));
        self::assertSame(12 * 3_600, $refused->againAfter);
        $this->ask($probe, $other);
        $this->travelTo('2026-12-24 00:00:01');
        $this->ask($probe, $account);
    }

    /** Whatever goes wrong, neither the right nor an address with its words stands in what is written down or thrown. */
    #[Test]
    public function a_right_is_in_no_error_no_log_and_no_record(): void
    {
        $secret = "invented-token-of-{$this->account->id}";
        $lines = [];
        Log::listen(static function ($line) use (&$lines): void {
            $lines[] = $line->message.json_encode($line->context);
        });
        $answers = [
            static fn () => throw new ConnectionException("cURL error 28: Operation timed out for https://my-shop.shape-shop.example/api/v2/orders.json?token={$secret}"),
            Http::response(['errors' => ['code' => "bad key {$secret}"]]),
            Http::response(['message' => $secret], 401),
            Http::response("<html>{$secret}</html>", 200, ['Content-Type' => 'text/html']),
        ];

        foreach ($answers as $answer) {
            $this->provider($this->shop, ['orders' => [$answer]]);

            try {
                $this->ask($this->orders());
                self::fail('it went well');
            } catch (Refused $refused) {
                self::assertStringNotContainsString($secret, (string) $refused.print_r($refused->getTrace(), true));
                self::assertStringNotContainsString('updated_at_min', $refused->getMessage());
                self::assertNull($refused->getPrevious(), 'the error of the client says the whole address');
            }
        }

        self::assertCount(4, $lines);
        self::assertStringNotContainsString($secret, implode('', $lines));
        self::assertStringNotContainsString('2026-12-20', implode('', $lines), 'a value of the query in the log');
        self::assertStringContainsString('updated_at_min', $lines[0]);
        $dump = json_encode(DB::table('connect_accounts')->get()).json_encode(DB::table('connect_secrets')->get()).json_encode(ConnectSecret::query()->withoutLegalEntityScope()->get());
        self::assertStringNotContainsString($secret, $dump);
        self::assertStringNotContainsString('sealed', (string) json_encode(ConnectSecret::query()->withoutLegalEntityScope()->first()));
    }

    /** Some providers repeat the right they were asked with, in the place where the word of an error stands. */
    #[Test]
    public function a_word_of_an_error_goes_on_only_where_the_manifest_has_it(): void
    {
        $secret = 'shp_4f1c9b7ae2d05c';
        ConnectSecret::query()->withoutLegalEntityScope()->where('connect_account_id', $this->account->id)->sole()->update(['sealed' => $secret]);
        $lines = [];
        Log::listen(static function ($line) use (&$lines): void {
            $lines[] = json_encode($line->context);
        });

        foreach ([$secret => 'other', strtoupper($secret) => 'other', '4f1c9b7a' => 'other', 'TOKEN_REVOKED' => 'token_revoked'] as $code => $detail) {
            foreach ([200, 400] as $status) {
                $this->provider($this->shop, ['orders' => [Http::response(['errors' => ['code' => $code]], $status)]]);
                $this->assertRefused($detail === 'token_revoked' ? Refused::AUTHORITY_ENDED : ($status === 200 ? Refused::ERROR_INSIDE : Refused::BAD_QUESTION), $status === 400 && $detail === 'other' ? null : $detail, fn (): Reply => $this->ask($this->orders()));
            }
        }

        self::assertStringNotContainsStringIgnoringCase('4f1c9b7a', implode('', $lines));
    }

    /** Twenty workers that come back when they were told to ask as often as one would, and a day counts what was asked. */
    #[Test]
    public function a_turn_nobody_waits_for_is_not_taken(): void
    {
        // They wait beside each other: what one of them sleeps does not move the clock of the others.
        Sleep::fake();
        $pace = app(Pace::class);
        $due = array_fill(0, 20, 0);
        $asked = 0;

        for ($second = 0; $second < 120; $second++) {
            foreach ($due as $worker => $at) {
                try {
                    if ($at <= $second) {
                        $pace->take(77, ['every_ms' => 1_000, 'a_day' => 1_000]);
                        $asked++;
                    }
                } catch (Refused $refused) {
                    self::assertSame('too_many_at_once', $refused->detail);
                    $due[$worker] = $second + (int) $refused->againAfter;
                }
            }

            $this->travel(1)->seconds();
        }

        // One each second, and those who still wait for the next five.
        self::assertGreaterThanOrEqual(120, $asked);
        self::assertLessThanOrEqual(126, $asked);
        self::assertSame($asked, (int) Cache::get('connect:day:77:2026-12-23'));
    }

    /** An error inside a success says by its own word what it is. */
    #[Test]
    public function an_error_inside_a_success_is_an_error(): void
    {
        foreach (['token_revoked' => [Refused::AUTHORITY_ENDED, 'token_revoked'], 'limit_of_plan' => [Refused::ERROR_INSIDE, 'other']] as $code => [$why, $said]) {
            $this->provider($this->shop, ['orders' => [Http::response(['errors' => ['code' => $code], 'orders' => []])]]);
            $this->assertRefused($why, $said, fn (): Reply => $this->ask($this->orders()));
        }

        // Their word for it counts under another number as well, and an empty list of errors is none.
        $this->provider($this->shop, ['orders' => [Http::response(['errors' => ['code' => 'token_revoked']], 400), Http::response(['errors' => [], 'orders' => []])]]);
        $this->assertRefused(Refused::AUTHORITY_ENDED, 'token_revoked', fn (): Reply => $this->ask($this->orders()));
        self::assertSame([], $this->ask($this->orders())->body['orders']);
    }

    #[Test]
    public function an_answer_over_its_ceiling_is_no_answer(): void
    {
        $this->provider($this->shop, ['orders' => [Http::response(['orders' => [], 'more' => str_repeat('x', 2_000)])]]);
        $call = $this->orders();
        $this->assertRefused(Refused::NOT_AN_ANSWER, 'too_large', fn (): Reply => $this->ask(new Call($call->of, $call->method, $call->host, $call->path, $call->query, null, 1_000)));
    }

    /** The account of one company, asked for while another stands in scope, is asked as its own company or not at all. */
    #[Test]
    public function an_account_is_read_inside_its_own_company_whoever_stands_in_scope(): void
    {
        [$theirs] = $this->connected($this->shop, $this->theirs, ['shop' => 'their-shop']);
        $call = $this->orders();
        $this->assertRefused(Refused::NOT_ASKED, 'host_not_named', fn (): Reply => $this->ask($call, $theirs));
        $this->unattended($this->ours, fn (): Reply => $this->ask(new Call($call->of, 'GET', 'their-shop.shape-shop.example', $call->path, $call->query), $theirs));
        self::assertSame(["invented-token-of-{$theirs->id}"], $this->sent[0]->header('X-Shop-Token'));

        // Said to be of another company, it is not found there.
        $theirs->legal_entity_id = $this->ours->id;
        $this->assertRefused(Refused::NOT_ASKED, 'account_gone', fn (): Reply => $this->ask($call, $theirs));
    }

    private function orders(): Call
    {
        return new Call('orders', 'GET', 'my-shop.shape-shop.example', '/api/v2/orders.json', ['status' => 'any', 'limit' => 2, 'updated_at_min' => '2026-12-20T00:00:00Z']);
    }

    private function ask(Call $call, ?ConnectAccount $account = null): Reply
    {
        return app(AsksAProvider::class)->ask($account ?? $this->account, $call);
    }

    private function now(): ConnectAccount
    {
        return ConnectAccount::query()->withoutLegalEntityScope()->findOrFail($this->account->id);
    }

    private function assertRefused(string $why, ?string $detail, Closure $does): Refused
    {
        try {
            $does();
        } catch (Refused $refused) {
            self::assertSame($why, $refused->why, $refused->getMessage());
            $detail === null || self::assertSame($detail, $refused->detail);

            return $refused;
        }

        self::fail("Nothing was refused, though {$why} was expected.");
    }
}
