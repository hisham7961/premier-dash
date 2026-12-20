<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\CircuitBreaker;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Odoo\OdooClient;
use App\Domain\Odoo\Support\HostGuard;
use App\Domain\Odoo\Support\OdooErrorDiagnostics;
use App\Models\OdooConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A 403 about COMPANIES, reported as being about companies.
 *
 * `OdooClient` composed one fixed sentence for every HTTP 403 — "The Odoo integration user is
 * not allowed to read {model}. Grant read access to that model, or disable the module in
 * Administration." — and `OdooErrorDiagnostics` had no pattern for Odoo's company-scope
 * `AccessError`, so it fell through to the generic ORM-error category.
 *
 * One company removed from the integration user in Odoo after the mirror was populated makes
 * every company-scoped read on that account fail, and the owner was told to grant read access
 * to `account.move` in Administration when the fix is in Settings → Users & Companies → Users →
 * Allowed Companies. The misdiagnosis was certain; only the trigger is a configuration change.
 */
final class CompanyScopeDiagnosisTest extends TestCase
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

    private function client(): OdooClient
    {
        return new OdooClient(
            app(HttpFactory::class),
            $this->connection->fresh(),
            new CircuitBreaker(app('cache')->store(), 'company-scope-test'),
            HostGuard::fromConfig(),
        );
    }

    #[Test]
    public function a_company_scope_refusal_names_the_company_not_the_model(): void
    {
        Http::fake(['*' => Http::response([
            'name' => 'odoo.exceptions.AccessError',
            'message' => 'Access to unauthorized or invalid companies.',
            'arguments' => [],
            'context' => [],
        ], 403)]);

        try {
            $this->client()->call('account.move', 'search_read', ['domain' => []]);
            self::fail('a 403 should have raised');
        } catch (OdooPermissionException $e) {
            self::assertSame('company_scope', $e->context['category']);
            self::assertStringContainsString('COMPANIES', $e->getMessage());
            self::assertStringContainsString('Allowed Companies', $e->getMessage());
            self::assertStringNotContainsString('Grant read access to that model', $e->getMessage());
        }
    }

    #[Test]
    public function a_model_permission_refusal_still_names_the_model(): void
    {
        // The arm the fix must not take away.
        Http::fake(['*' => Http::response([
            'name' => 'odoo.exceptions.AccessError',
            'message' => 'You are not allowed to access records of type Journal Entry.',
            'arguments' => [],
            'context' => [],
        ], 403)]);

        try {
            $this->client()->call('account.move', 'search_read', ['domain' => []]);
            self::fail('a 403 should have raised');
        } catch (OdooPermissionException $e) {
            self::assertNotSame('company_scope', $e->context['category']);
            self::assertStringContainsString('account.move', $e->getMessage());
            self::assertStringContainsString('Grant read access to that model', $e->getMessage());
        }
    }

    #[Test]
    public function the_diagnosis_recognises_both_phrasings_odoo_uses(): void
    {
        foreach ([
            'Access to unauthorized or invalid companies.',
            'The requested operation can not be completed due to security restrictions. allowed_company_ids',
        ] as $message) {
            $diagnosis = OdooErrorDiagnostics::diagnose(
                'account.move',
                'search_read',
                403,
                (string) json_encode(['name' => 'odoo.exceptions.AccessError', 'message' => $message]),
            );

            self::assertSame('company_scope', $diagnosis['category'], $message);
            self::assertSame(OdooErrorDiagnostics::DETERMINISTIC, $diagnosis['retry'], $message);
        }
    }
}
