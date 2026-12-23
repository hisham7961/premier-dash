<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Odoo\CircuitBreaker;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Sync\AccountHealth;
use App\Domain\Sync\SyncRunner;
use App\Models\OdooConnection;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FakeFieldsGet;
use Tests\Support\RecordingProvider;
use Tests\TestCase;

/**
 * The owner: never call a connection healthy before an authenticated read has worked.
 *
 * And never after one has been refused. What is said of an account is written by every reading, for
 * the account that was read and for no other.
 */
final class AccountHealthTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $first;

    private OdooConnection $second;

    /** @var ?Closure(HttpRequest): mixed */
    private ?Closure $odoo = null;

    protected function setUp(): void
    {
        parent::setUp();

        config(['odoo.resolve_dns' => false, 'odoo.circuit.failure_threshold' => 2]);
        Http::preventStrayRequests();
        Http::fake(fn (HttpRequest $request): mixed => ($this->odoo ?? self::inOrder(...))($request));

        [$first, , , $second] = $this->seedTwoConnections();

        foreach ([$first, $second] as $account) {
            $account->setApiKey('an-invented-key-0000000000000000000000');
            $account->forceFill(['max_retries' => 0, 'api_key_expires_at' => now()->addMonth()])->save();
        }

        $this->first = $this->readyToSynchronise($first);
        $this->second = $this->readyToSynchronise($second);
    }

    #[Test]
    public function a_refused_key_is_said_of_its_account_until_a_reading_works(): void
    {
        self::assertSame('unknown', AccountHealth::of($this->first)['state'], 'nothing has been read yet');

        $this->read($this->first);
        self::assertSame('healthy', AccountHealth::of($this->first->fresh())['state']);

        $this->odoo = static fn (): mixed => Http::response(['message' => 'Access Denied'], 401);
        $this->read($this->first);

        $health = AccountHealth::of($this->first->fresh());
        self::assertSame(['failing', 1, 'auth', 'credential'], [$health['state'], $health['consecutive_failures'], $health['reason']['category'], $health['reason']['setup_step']]);
        self::assertNotNull($health['checked_at']);
        self::assertSame('unknown', AccountHealth::of($this->second->fresh())['state'], 'nobody has asked the other one');

        $this->odoo = null;
        $this->read($this->first);
        self::assertSame(['healthy', 0, null, null], array_values(array_intersect_key(AccountHealth::of($this->first->fresh()), ['state' => 1, 'consecutive_failures' => 1, 'last_error' => 1, 'reason' => 1])));
    }

    #[Test]
    public function a_server_that_is_down_is_read_as_failing_once_it_is_left_alone_for_a_while(): void
    {
        $this->odoo = static fn (): mixed => Http::response('Bad Gateway', 502);

        $this->read($this->first);
        self::assertSame([AccountHealth::DEGRADED, CircuitBreaker::STATE_CLOSED, null], $this->saidOfThePause());

        $this->read($this->first);
        $this->read($this->first);
        [$state, $pause, $until] = $this->saidOfThePause();
        self::assertSame([AccountHealth::FAILING, CircuitBreaker::STATE_OPEN], [$state, $pause]);
        self::assertNotNull($until);
        // The third reading was held back by the pause. What is worth reading is why there is one.
        self::assertNotSame('circuit_open', AccountHealth::of($this->first->fresh())['reason']['category']);
        self::assertSame(CircuitBreaker::STATE_CLOSED, AccountHealth::of($this->second)['circuit_state']);

        $this->odoo = null;
        $this->travel(20)->minutes();
        $this->read($this->first);
        self::assertSame([AccountHealth::HEALTHY, CircuitBreaker::STATE_CLOSED, null], $this->saidOfThePause());
    }

    #[Test]
    public function a_record_its_user_may_not_read_makes_no_account_ill(): void
    {
        $this->read($this->first);
        $this->odoo = static fn (HttpRequest $request): mixed => str_contains($request->url(), 'res.partner')
            ? Http::response(['name' => 'odoo.exceptions.AccessError', 'message' => 'You are not allowed to access this record.'], 403)
            : self::inOrder($request);

        $this->read($this->first, 'partners');
        self::assertSame('healthy', AccountHealth::of($this->first->fresh())['state']);
    }

    #[Test]
    public function demonstration_data_makes_no_account_healthy(): void
    {
        self::assertSame('succeeded', (new SyncRunner($this->second, new RecordingProvider(pages: [[]])))->run('currencies')->status);
        self::assertSame(['unknown', null], array_values(array_intersect_key(AccountHealth::of($this->second->fresh()), ['state' => 1, 'checked_at' => 1])));
    }

    /** A reading takes up to half an hour, and what it found out is about the key it went in with. */
    #[Test]
    public function what_a_reading_found_out_is_not_said_of_a_key_that_was_installed_meanwhile(): void
    {
        $since = OdooConnection::query()->findOrFail($this->first->id);
        $since->setApiKey('another-invented-key-000000000000000000');
        $since->save();

        $this->odoo = static fn (): mixed => Http::response(['message' => 'Access Denied'], 401);
        $this->read($this->first);

        self::assertSame('unknown', AccountHealth::of($since->fresh())['state']);
    }

    private function read(OdooConnection $account, string $dataset = 'currencies'): string
    {
        return (string) (new SyncRunner($account, app(ProviderFactory::class)->for($account)))->run($dataset)->status;
    }

    /** @return array{string, string, ?string} */
    private function saidOfThePause(): array
    {
        $health = AccountHealth::of($this->first->fresh());

        return [$health['state'], $health['circuit_state'], $health['retry_at']];
    }

    /** An invented Odoo 19 that has nothing new. */
    private static function inOrder(HttpRequest $request): mixed
    {
        [$model, $method] = array_slice(explode('/', (string) parse_url($request->url(), PHP_URL_PATH)), -2);

        return Http::response(match ($method) {
            'fields_get' => FakeFieldsGet::for($model),
            'search_count' => '0',
            'has_access' => 'true',
            default => [],
        });
    }
}
