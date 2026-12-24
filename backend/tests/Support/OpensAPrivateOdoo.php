<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Odoo\PrivateNetwork\NeverReached;
use App\Domain\Odoo\PrivateNetwork\PrivateDestinations;
use App\Domain\Support\HostNames;
use App\Models\OdooConnection;
use App\Models\OdooPrivateDestination;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

/** An invented company network: 10.20.30.0/28, with an Odoo at 10.20.30.5, and a server that allows it. */
trait OpensAPrivateOdoo
{
    use RecoversAccounts;

    private const INSIDE = 'erp.company.example';

    private const AT = '10.20.30.5';

    private const SECRET = 'odoo-key-that-stays-here';

    /** @var array<string, list<string>> what each name leads to */
    private array $names = [];

    /** @var list<string> */
    private array $ownServices = [];

    /** @var list<array{address: string, bits: int}> */
    private array $ownAddresses = [['address' => '172.18.0.4', 'bits' => 16]];

    private function theServerAllowsIt(string ...$ranges): void
    {
        config(['odoo.private_network' => ['enabled' => true, 'ranges' => $ranges === [] ? ['10.20.30.0/28'] : $ranges], 'odoo.allowed_hosts' => []]);
        $this->names += [self::INSIDE => [self::AT]];

        $names = new class(fn (string $host): array => $this->names[$host] ?? []) extends HostNames
        {
            /** @param \Closure(string): list<string> $answers */
            public function __construct(private readonly \Closure $answers) {}

            public function resolve(string $host): array
            {
                return ($this->answers)($host);
            }
        };
        $this->app->instance(HostNames::class, $names);
        $this->app->forgetInstance(PrivateDestinations::class);
        $this->app->instance(NeverReached::class, new NeverReached($names, fn (): array => $this->ownServices, fn (): array => $this->ownAddresses));
    }

    private function account(string $url = 'https://'.self::INSIDE, string $name = 'Inside'): OdooConnection
    {
        $account = new OdooConnection(['name' => $name, 'base_url' => $url, 'database_name' => 'db_that_stays_here']);
        $account->forceFill(['provider' => 'json2', 'protocol' => 'json2', 'is_active' => true, 'health_state' => 'unknown', 'circuit_state' => 'closed',
            'consecutive_failures' => 0, 'max_retries' => 0, 'timeout_seconds' => 5]);
        $account->setApiKey(self::SECRET);
        $account->save();

        return $account->fresh();
    }

    /** @param array<string, mixed> $with */
    private function opened(OdooConnection $account, User $by, array $with = []): OdooPrivateDestination
    {
        $desk = app(PrivateDestinations::class);
        [$one, $problems] = $desk->request($account, $with + ['addresses' => [self::AT], 'certificate' => null, 'reason' => 'Our own server', 'expires_at' => null], $by);
        self::assertSame([], $problems);
        self::assertNotNull($one);
        self::assertSame([], $desk->approve($account, $one->id, $by));
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['server_version' => '19.0', 'server_version_info' => [19, 0, 0, 'final', 0, ''], 'server_serie' => '19.0']])]);
        self::assertSame([], $desk->test($account, $one->id, $by)[1]);
        self::assertSame([], $desk->activate($account, $one->id, $by));
        Http::swap(new Factory);

        return $one->refresh();
    }
}
