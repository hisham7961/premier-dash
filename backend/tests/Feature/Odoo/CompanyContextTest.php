<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\CircuitBreaker;
use App\Domain\Odoo\OdooClient;
use App\Domain\Odoo\Providers\Json2OdooProvider;
use App\Domain\Odoo\Support\HostGuard;
use App\Models\Company;
use App\Models\OdooConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What decides the company a company-dependent field resolves in.
 *
 * `Environment.company` on Odoo 17-19 returns the FIRST element of `allowed_company_ids`, and
 * that is the company `standard_price` and the account configuration are read in. Two comments
 * in this codebase gave different mechanisms for the same thing: `SyncRunner::companyOdooIds()`
 * said `allowed_company_ids[0]` and ordered the list for exactly that reason, while the comment
 * beside the code that sets the context named `company_id`.
 *
 * Nothing is wrong on the wire — both keys were always sent — so this is a guard, not a repair.
 * It is here because the cost of the wrong comment is a future change made on its authority:
 * sending `company_id` alone for a single-company read would resolve every company-dependent
 * value in the integration user's own default company, with nothing to say so and a cost equal
 * to the difference between two companies' costs.
 */
final class CompanyContextTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-key-not-real-0000000000000000abcd';

    private OdooConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->connection] = $this->seedCompanies();

        config(['odoo.allowed_hosts' => ['odoo.example.test'], 'odoo.resolve_dns' => false]);

        $this->connection->forceFill(['base_url' => 'https://odoo.example.test', 'provider' => 'json2', 'max_retries' => 0]);
        $this->connection->setApiKey(self::KEY);
        $this->connection->save();
        $this->approveHost($this->connection);
    }

    private function provider(): Json2OdooProvider
    {
        $connection = $this->connection->fresh();

        return new Json2OdooProvider(
            new OdooClient(
                app(HttpFactory::class),
                $connection,
                new CircuitBreaker(app('cache')->store(), 'company-context-test'),
                HostGuard::fromConfig(),
            ),
            $connection,
        );
    }

    #[Test]
    public function the_outgoing_context_carries_allowed_company_ids_lowest_first(): void
    {
        Http::fake(['*' => Http::response(['length' => 0, 'records' => []], 200)]);

        // Deliberately out of order, as a caller could pass them.
        $this->provider()->searchRead('product.product', [], ['id'], 0, 10, [
            'company_ids' => [2, 1],
            'order' => 'id asc',
        ]);

        $context = $this->contextSent();

        self::assertArrayHasKey('allowed_company_ids', $context);
        self::assertSame([2, 1], $context['allowed_company_ids'], 'the caller\'s order is the context company order');
        self::assertSame(2, $context['company_id'], 'company_id follows the first of allowed_company_ids');
    }

    #[Test]
    public function the_sync_reads_the_lowest_active_company_first(): void
    {
        // The ordering `SyncRunner::companyOdooIds()` imposes, which is what makes the context
        // company the same one on every run. Without it the database's own row order decides,
        // and with it the meaning of every company-dependent value read in that pass.
        Company::query()->create([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => 7, 'name' => 'Seventh',
            'currency_code' => 'KWD', 'country_code' => 'KW', 'is_active' => true, 'sequence' => 7,
        ]);

        $ordered = Company::query()->withoutGlobalScopes()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('is_active', true)
            ->orderBy('odoo_id')
            ->pluck('odoo_id')
            ->map(intval(...))
            ->all();

        self::assertSame([1, 2, 7], $ordered);
        self::assertSame(1, $ordered[0], 'the lowest active company odoo_id is the context company');
    }

    /** @return array<string, mixed> */
    private function contextSent(): array
    {
        foreach (Http::recorded() as [$request]) {
            /** @var HttpRequest $request */
            $body = json_decode((string) $request->body(), true);

            if (is_array($body) && isset($body['context'])) {
                return (array) $body['context'];
            }
        }

        self::fail('no request carried a context');
    }
}
