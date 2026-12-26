<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Contracts\AsksAProvider;
use App\Domain\Connect\Contracts\Call;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Reply;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Way\Rights;
use App\Domain\Connect\Way\Signers\Hmac;
use App\Domain\Connect\Way\Signers\Jwt;
use App\Domain\Connect\Way\Signers\SigV4;
use App\Domain\Connect\Way\Signing;
use App\Models\ConnectAccount;
use App\Models\ConnectSecret;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\TestCase;

/** Lasting rights exchanged for short ones, rights that end or reach too far, and what signs a question. */
final class TheRightToReadTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;

    private Manifest $ads;

    private ConnectAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
        $this->openTheEnterprise();
        $this->openTheWire();
        $this->ads = $this->shape('shape_ads');
        [$this->account] = $this->connected($this->ads, $this->ours);
        $this->provider($this->ads);
    }

    #[Test]
    public function a_lasting_right_is_exchanged_once_and_the_new_one_takes_its_place(): void
    {
        $this->ask();
        $this->ask();
        self::assertSame(['POST /token', 'GET /v9/me', 'GET /v9/me'], $this->asked());
        self::assertSame(['grant_type' => 'refresh_token', 'refresh_token' => 'invented-lasting-of-'.$this->account->id, 'client_id' => 'invented-client_id-of-'.$this->account->id, 'client_secret' => 'invented-client_secret-of-'.$this->account->id], $this->sent[0]->data());
        self::assertSame(['Bearer invented-short-1'], $this->sent[1]->header('Authorization'));
        self::assertSame('invented-lasting-1', $this->kept('lasting')->sealed);
        self::assertSame(['ads.read'], $this->kept(ConnectSecret::SHORT)->scopes);

        // Shortly before it ends it is exchanged again, with the one that came back.
        $this->travel(59)->minutes();
        $this->ask();
        self::assertSame('invented-lasting-1', $this->sent[3]->data()['refresh_token']);
        self::assertSame(['Bearer invented-short-2'], $this->sent[4]->header('Authorization'));
    }

    /** The provider says no to a short right that has not run out: it is exchanged once, and a second no is the end. */
    #[Test]
    public function a_short_right_that_is_refused_is_exchanged_once_more_and_not_for_ever(): void
    {
        $this->provider($this->ads, ['probe' => [Http::response([], 401), Http::response(['id' => 1])]]);
        $this->ask();
        self::assertSame(['POST /token', 'GET /v9/me', 'POST /token', 'GET /v9/me'], $this->asked());
        self::assertNull($this->account->fresh()->ails());

        $this->provider($this->ads, ['probe' => [Http::response([], 401)]]);
        $this->assertRefused(Refused::AUTHORITY_ENDED, null, $this->ask(...));
        self::assertSame(['GET /v9/me', 'POST /token', 'GET /v9/me'], $this->asked());
        $now = ConnectAccount::query()->withoutLegalEntityScope()->find($this->account->id);
        self::assertSame(Refused::AUTHORITY_ENDED, $now->ails());
        self::assertSame(ConnectAccount::ACTIVE, $now->state, 'only a person ends a right');
    }

    /** Two workers at once: whoever waited for the row finds the right the first one got, and exchanges nothing. */
    #[Test]
    public function whoever_comes_second_takes_what_the_first_has_got(): void
    {
        $locks = [];
        DB::listen(static function ($query) use (&$locks): void {
            str_contains($query->sql, 'for update') && $locks[] = $query->sql;
        });
        $this->ask();
        self::assertStringContainsString('connect_secrets', $locks[0]);
        // The second was refused with an old one, while a new one lies there already.
        $signing = app(Signing::class);
        $put = $this->inside(fn (): array => $signing->on($this->account, $this->ads, $this->ads->ask('probe'), $this->probe(), 'invented-short-0'));
        self::assertSame('invented-short-1', $put['short']);
        self::assertCount(1, array_filter($this->asked(), static fn (string $one): bool => $one === 'POST /token'));
    }

    #[Test]
    public function nothing_is_exchanged_inside_the_transaction_of_somebody_else(): void
    {
        DB::beginTransaction();

        try {
            $this->ask();
            self::fail('a right that was replaced would be lost with the transaction');
        } catch (LogicException) {
            self::assertSame([], $this->sent);
        } finally {
            DB::rollBack();
        }
    }

    #[Test]
    public function an_exchange_that_fails_says_why_and_changes_nothing(): void
    {
        foreach ([[Http::response(['error' => 'invalid_grant'], 400), Refused::AUTHORITY_ENDED], [Http::response(['error' => 'invalid_grant']), Refused::AUTHORITY_ENDED], [Http::response('', 503), Refused::THEIR_FAULT], [Http::response('<html>'), Refused::NOT_AN_ANSWER], [Http::response(['expires_in' => 3_600]), Refused::NOT_AN_ANSWER], [Http::response(['access_token' => 'x', 'scope' => 'ads.read ads.manage']), Refused::NOT_ALLOWED]] as [$answer, $why]) {
            $this->provider($this->ads, ['auth' => [$answer]]);
            $this->assertRefused($why, null, $this->ask(...));
            self::assertSame(['POST /token'], $this->asked());
            self::assertSame('invented-lasting-of-'.$this->account->id, $this->kept('lasting')->sealed);
            self::assertNull($this->kept(ConnectSecret::SHORT));
        }
    }

    #[Test]
    public function a_right_that_is_missing_over_or_taken_back_is_not_used(): void
    {
        $lasting = $this->kept('lasting');
        $lasting->update(['ends_at' => now()->subSecond()]);
        $this->assertRefused(Refused::AUTHORITY_ENDED, 'right_over', $this->ask(...));
        $lasting->update(['ends_at' => null, 'ended_at' => now(), 'sealed' => null]);
        $this->assertRefused(Refused::AUTHORITY_ENDED, 'no_right', $this->ask(...));
        self::assertSame([], $this->sent);
        self::assertSame(Refused::AUTHORITY_ENDED, ConnectAccount::query()->withoutLegalEntityScope()->find($this->account->id)->ails());
    }

    #[Test]
    public function what_a_right_reaches_is_held_against_what_was_asked_for(): void
    {
        self::assertSame(['a', 'b', 'c'], Rights::told('a b,c'));
        self::assertNull(Rights::told(null));
        self::assertSame(['ads.manage', 'pages.write'], Rights::tooWide($this->ads, ['ads.read', 'ads.manage', 'pages.write', 'profile']));
        // Nobody can list every word of a provider: what says by its own name that it changes something counts too.
        self::assertSame(['admin', '*', 'full_access', 'orders.write', 'manage_orders', 'Orders.ReadWrite', 'create_ads'], Rights::tooWide($this->ads, ['ads.read', 'admin', '*', 'full_access', 'orders.write', 'manage_orders', 'Orders.ReadWrite', 'create_ads', 'openid', 'orders.read', 'admin.reports.readonly', 'creative_library']));
        $told = require base_path('tests/Fixtures/connect/_shape/shape_ads.php');
        $wide = Manifest::of(['auth' => ['reads' => ['ads.manage'], 'refuses' => ['*.write'], 'wide' => ['en' => 'It has no narrower one.', 'ar' => 'لا توجد صلاحية أضيق.']] + $told['auth']] + $told);
        self::assertSame(['pages.write'], Rights::tooWide($wide, ['ads.manage', 'manage_pages', 'pages.write']));
        self::assertSame(['ads.manage', 'profile'], Rights::beyond($this->ads, ['ads.read', 'ads.manage', 'profile']));
        self::assertSame(['ads.read'], Rights::missing($this->ads, ['profile']));
    }

    /** The example key of the documentation of Amazon; the digest was worked out by another program. */
    #[Test]
    public function the_signature_of_amazon(): void
    {
        $this->travelTo('2015-08-30 12:36:00');
        $call = new Call('x', 'POST', 'service.us-east-1.amazonaws.example', '/a%20b/x', ['prefix' => 'a/b', 'list-type' => 2], ['a' => 1]);
        $signed = (new SigV4)->headers($call, ['access_key' => 'AKIDEXAMPLE', 'secret_key' => 'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY', 'session' => 'invented'], ['region' => 'us-east-1', 'service' => 'iam']);

        self::assertSame('20150830T123600Z', $signed['x-amz-date']);
        self::assertSame('AWS4-HMAC-SHA256 Credential=AKIDEXAMPLE/20150830/us-east-1/iam/aws4_request, SignedHeaders=host;x-amz-content-sha256;x-amz-date;x-amz-security-token, Signature=5d7e73ebfcf4cacdec877dcba6fd6a580887fb79a67df0d9fa55593675d1dcab', $signed['Authorization']);
    }

    #[Test]
    public function a_claim_signed_with_a_curve_and_with_two_primes(): void
    {
        $curve = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $primes = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2_048]);
        openssl_pkey_export($curve, $curveKey);
        openssl_pkey_export($primes, $primesKey);

        for ($nth = 0; $nth < 40; $nth++) {
            [$head, $claims, $signature] = explode('.', Jwt::make('ES256', ['iss' => "n-{$nth}", 'aud' => 'store', 'lasts' => 99_999], $curveKey, ['kid' => 'K1']));
            $raw = self::opened($signature);
            self::assertSame(64, strlen($raw));
            self::assertSame(1, openssl_verify("{$head}.{$claims}", self::wrapped($raw), openssl_pkey_get_details($curve)['key'], OPENSSL_ALGO_SHA256));
        }

        self::assertSame(['alg' => 'ES256', 'typ' => 'JWT', 'kid' => 'K1'], json_decode(self::opened($head), true));
        self::assertSame(['iss' => 'n-39', 'aud' => 'store', 'iat' => now()->getTimestamp(), 'exp' => now()->getTimestamp() + 3_600], json_decode(self::opened($claims), true));
        [$head, $claims, $signature] = explode('.', Jwt::make('RS256', ['iss' => 'x'], str_replace("\n", '\n', $primesKey)));
        self::assertSame(1, openssl_verify("{$head}.{$claims}", self::opened($signature), openssl_pkey_get_details($primes)['key'], OPENSSL_ALGO_SHA256));

        foreach ([['ES256', $primesKey], ['RS256', $curveKey], ['RS256', 'no key'], ['ES256', '']] as [$kind, $key]) {
            $this->assertRefused(Refused::NOT_ASKED, 'key_unusable', static fn (): string => Jwt::make($kind, [], $key));
        }
    }

    #[Test]
    public function a_digest_goes_where_the_manifest_says(): void
    {
        $call = new Call('x', 'GET', 'a.example', '/orders', ['b' => 2, 'a' => 'x y']);
        $moment = (string) now()->getTimestamp();
        self::assertSame(['X-S' => base64_encode(hash_hmac('sha256', "GET/ordersb=2&a=x%20y{$moment}", 'k', true)), '?t' => $moment], (new Hmac)->headers($call, ['secret' => 'k'], ['over' => '{method}{path}{query}{moment}', 'as' => 'base64', 'to' => 'X-S', 'moment_to' => '?t']));
    }

    /** What stands in a question of the reader and in the signature is the very same text. */
    #[Test]
    public function what_is_signed_is_what_is_sent(): void
    {
        $carrier = $this->shape('shape_carrier');
        [, $source] = $this->connected($carrier, $this->ours);
        $this->provider($carrier);
        self::assertNull($this->readOut($source, 'parcels')['refused']);

        foreach ($this->sent as $request) {
            $secret = "invented-secret-of-{$source->connect_account_id}";
            self::assertSame([hash_hmac('sha256', 'GET'.parse_url($request->url(), PHP_URL_PATH).$request->header('X-Moment')[0], $secret)], $request->header('X-Sign'));
            self::assertSame(["invented-number-of-{$source->connect_account_id}"], $request->header('X-Client'));
        }

        // A form is signed as the form it is sent as.
        $call = new Call('x', 'POST', 'api.shape-carrier.example', '/list', [], ['q' => 'a b'], bodyAs: 'form');
        self::assertSame(hash_hmac('sha256', 'q=a%20b', 'k'), (new Hmac)->headers($call, ['key' => 'k'], ['over' => '{body}', 'key' => 'key', 'to' => 'X-Sig'])['X-Sig']);
    }

    private function probe(): Call
    {
        return new Call('probe', 'GET', 'api.shape-ads.example', '/v9/me');
    }

    private function ask(): Reply
    {
        return app(AsksAProvider::class)->ask($this->account, $this->probe());
    }

    /** @return list<string> */
    private function asked(): array
    {
        return array_map(static fn (Request $one): string => $one->method().' '.parse_url($one->url(), PHP_URL_PATH), $this->sent);
    }

    private function kept(string $key): ?ConnectSecret
    {
        return ConnectSecret::query()->withoutLegalEntityScope()->where('connect_account_id', $this->account->id)->where('key', $key)->first();
    }

    private function inside(Closure $does): mixed
    {
        return $this->unattended($this->ours, $does);
    }

    private static function opened(string $plain): string
    {
        return (string) base64_decode(strtr($plain, '-_', '+/'), true);
    }

    /** The two numbers in the wrapping openssl reads. */
    private static function wrapped(string $raw): string
    {
        $numbers = implode('', array_map(static function (string $one): string {
            $one = ltrim($one, "\0");
            $one = ord($one[0]) > 0x7F ? "\0".$one : $one;

            return "\x02".chr(strlen($one)).$one;
        }, str_split($raw, 32)));

        return "\x30".chr(strlen($numbers)).$numbers;
    }

    private function assertRefused(string $why, ?string $detail, Closure $does): void
    {
        try {
            $does();
            self::fail("Nothing was refused, though {$why} was expected.");
        } catch (Refused $refused) {
            self::assertSame($why, $refused->why, $refused->getMessage());
            $detail === null || self::assertSame($detail, $refused->detail);
        }
    }

    /** Some providers hand out no word but the cookies of a session, for a claim with a number that is taken once. */
    #[Test]
    public function a_session_is_carried_by_its_cookies_and_by_nothing_else_that_was_set_with_them(): void
    {
        $noon = Manifest::of(require resource_path('connect/noon.php'));
        [$account] = $this->connected($noon, $this->ours, ['project' => 'PRJ12345']);
        $this->provider($noon);
        $ask = fn () => app(AsksAProvider::class)->ask($account, new Call('probe', 'GET', 'noon-api-gateway.noon.partners', '/identity/v1/whoami'));
        $ask();
        $ask();
        self::assertSame(['POST /identity/public/v1/api/login', 'GET /identity/v1/whoami', 'GET /identity/v1/whoami'], $this->asked());
        self::assertSame(['session=invented-1; seen=1'], $this->sent[1]->header('Cookie'));
        self::assertSame([], $this->sent[1]->header('Authorization'));
        self::assertSame('PRJ12345', $this->sent[0]->data()['default_project_code']);
        $claims = json_decode((string) base64_decode(strtr(explode('.', $this->sent[0]->data()['token'])[1], '-_', '+/')), true);
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $claims['jti']);
        self::assertSame(now()->getTimestamp(), $claims['iat']);

        // An answer that sets none is no right.
        $this->travel(2)->hours();
        $this->provider($noon, ['auth' => [Http::response([])]]);
        $this->assertRefused(Refused::NOT_AN_ANSWER, 'exchange', $ask);
    }
}
