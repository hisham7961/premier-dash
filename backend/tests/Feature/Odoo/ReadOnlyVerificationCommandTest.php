<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\DTO\OdooPage;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\ProviderFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\FakeFieldsGet;
use Tests\Support\FixedProviderFactory;
use Tests\TestCase;

/**
 * The fourth check: the operator verification, held to what it claims.
 *
 * `checkAccessRights()` is called from nothing in the request path — only from
 * `premier:odoo-verify-readonly` — so it is a verification, not a layer, and
 * `ReadOnlyGuaranteeTest`'s docblock now says so. What it IS is the only thing that would catch
 * a write-capable API key, and it had no test at all: nothing asserted that a provider
 * reporting `write: true` makes the command fail, and nothing asserted that a provider that
 * cannot answer is not counted as a pass.
 *
 * Both matter because the command's verdict column prints "read-only" from the absence of a
 * `true`, and `false` is what every unanswerable question used to resolve to.
 */
final class ReadOnlyVerificationCommandTest extends TestCase
{
    use RefreshDatabase;

    private function useProvider(OdooProvider $provider): void
    {
        $this->app->instance(ProviderFactory::class, new FixedProviderFactory($provider));
    }

    #[Test]
    public function odoo_verify_readonly_fails_when_odoo_reports_write(): void
    {
        [$connection] = $this->seedCompanies();
        $this->useProvider(new AccessAnsweringProvider(write: ['sale.order']));

        $this->artisan('odoo:verify-readonly', ['--connection' => (string) $connection->id])
            ->expectsOutputToContain('sale.order')
            ->assertExitCode(1);
    }

    #[Test]
    public function a_model_that_could_not_be_asked_is_not_counted_as_a_pass(): void
    {
        // `null` is "we could not check", and an unverified model is not a verified one. This
        // is the half the chain used to destroy by answering `false` for every refusal it could
        // not interpret — which the command prints as the verdict "read-only".
        [$connection] = $this->seedCompanies();
        $this->useProvider(new AccessAnsweringProvider(unknown: ['sale.order']));

        $this->artisan('odoo:verify-readonly', ['--connection' => (string) $connection->id])
            ->expectsOutputToContain('could not be verified')
            ->assertExitCode(1);
    }

    #[Test]
    public function a_genuinely_read_only_key_passes(): void
    {
        [$connection] = $this->seedCompanies();
        $this->useProvider(new AccessAnsweringProvider);

        $this->artisan('odoo:verify-readonly', ['--connection' => (string) $connection->id])
            ->expectsOutputToContain('PASSED')
            ->assertExitCode(0);
    }

    /** Odoo gives every internal user this one, so a check that failed on it could never be passed. */
    #[Test]
    public function the_right_to_keep_files_is_shown_and_does_not_decide(): void
    {
        [$connection] = $this->seedCompanies();
        $this->useProvider(new AccessAnsweringProvider(write: ['ir.attachment'], unknown: ['account.bank.statement']));

        $this->artisan('odoo:verify-readonly', ['--connection' => (string) $connection->id])
            ->expectsOutputToContain('open to every Odoo user')
            ->expectsOutputToContain('not offered, and not needed')
            ->expectsOutputToContain('PASSED')
            ->assertExitCode(0);
    }

    /** That an account may do without a dataset does not make a right to change it harmless. */
    #[Test]
    public function a_right_to_write_on_bank_statements_still_fails(): void
    {
        [$connection] = $this->seedCompanies();
        $this->useProvider(new AccessAnsweringProvider(write: ['ir.attachment', 'account.bank.statement.line']));

        $this->artisan('odoo:verify-readonly', ['--connection' => (string) $connection->id])->assertExitCode(1);
    }

    /** Most Odoo databases have no subscriptions, and there is nothing in that to correct. */
    #[Test]
    public function a_database_without_the_subscription_models_passes(): void
    {
        [$connection] = $this->seedCompanies();
        $this->useProvider(new AccessAnsweringProvider(unknown: [
            'sale.subscription.plan', 'sale.subscription', 'sale.subscription.template', 'contract.contract', 'contract.line',
        ]));

        $this->artisan('odoo:verify-readonly', ['--connection' => (string) $connection->id])
            ->expectsOutputToContain('not offered, and not needed')
            ->expectsOutputToContain('PASSED')
            ->assertExitCode(0);
    }

    /** They cannot change anything, and calling them read-only would vouch for an account nobody can read. */
    #[Test]
    public function a_user_who_may_read_nothing_is_not_called_read_only(): void
    {
        [$connection] = $this->seedCompanies();
        $this->useProvider(new AccessAnsweringProvider(unreadable: array_keys(ModelRegistry::all())));
        $before = $connection->only(['verified_at', 'health_state']);

        $this->artisan('odoo:verify-readonly', ['--connection' => (string) $connection->id, '--mark' => true])
            ->expectsOutputToContain('may not be read by the integration user')
            ->doesntExpectOutputToContain('PASSED')
            ->assertExitCode(1);

        self::assertSame($before, $connection->refresh()->only(['verified_at', 'health_state']));
    }

    /** A plan that is there and withheld costs the recurring figures, so it is not passed over. */
    #[Test]
    #[TestWith([['ir.module.module', 'account.bank.statement', 'sale.subscription'], 0])]
    #[TestWith([['sale.subscription.plan'], 1])]
    #[TestWith([['stock.quant'], 1])]
    public function a_refusal_counts_only_where_something_would_have_been_copied(array $unreadable, int $exit): void
    {
        [$connection] = $this->seedCompanies();
        $this->useProvider(new AccessAnsweringProvider(unreadable: $unreadable));

        $this->artisan('odoo:verify-readonly', ['--connection' => (string) $connection->id])->assertExitCode($exit);
    }

    /** To change what one may not read is stranger than to read it, and no less a right to change it. */
    #[Test]
    public function a_right_to_write_is_found_where_nothing_may_be_read(): void
    {
        [$connection] = $this->seedCompanies();
        $this->useProvider(new AccessAnsweringProvider(write: ['ir.module.module'], unreadable: ['ir.module.module']));

        $this->artisan('odoo:verify-readonly', ['--connection' => (string) $connection->id])
            ->expectsOutputToContain('can modify Odoo data')
            ->assertExitCode(1);
    }

    #[Test]
    public function the_command_never_asks_odoo_to_do_anything(): void
    {
        [$connection] = $this->seedCompanies();
        $provider = new AccessAnsweringProvider;
        $this->useProvider($provider);

        $this->artisan('odoo:verify-readonly', ['--connection' => (string) $connection->id])->run();

        self::assertSame([], $provider->dataCalls, 'the verification read records from Odoo');
        self::assertNotSame([], $provider->accessCalls);

        foreach ($provider->accessCalls as [, $operation]) {
            self::assertContains($operation, ['read', 'write', 'create', 'unlink']);
        }
    }
}

/**
 * A provider that answers access questions from a script and records what it was asked.
 *
 * Named models report the operation as granted or as unanswerable; everything else is
 * read-only, which is the state a correctly configured integration user is in.
 */
final class AccessAnsweringProvider implements OdooProvider
{
    /** @var list<array{0:string, 1:string}> */
    public array $accessCalls = [];

    /** @var list<string> */
    public array $dataCalls = [];

    /**
     * @param  list<string>  $write  models whose integration user may write
     * @param  list<string>  $unknown  models whose rights Odoo would not say
     * @param  list<string>  $unreadable  models whose integration user may not read them
     */
    public function __construct(
        private readonly array $write = [],
        private readonly array $unknown = [],
        private readonly array $unreadable = [],
    ) {}

    public function name(): string
    {
        return 'recording';
    }

    public function isDemo(): bool
    {
        return false;
    }

    public function testConnection(): array
    {
        return ['ok' => true];
    }

    public function version(): array
    {
        return ['server_version' => '19.0+e'];
    }

    public function fieldsGet(string $model, array $attributes = ['string', 'type', 'required', 'store', 'relation']): array
    {
        return FakeFieldsGet::for($model);
    }

    public function searchRead(string $model, array $domain, array $fields, int $offset = 0, int $limit = 200, array $options = []): OdooPage
    {
        $this->dataCalls[] = $model.'.search_read';

        return OdooPage::empty();
    }

    public function searchCount(string $model, array $domain, array $options = []): int
    {
        $this->dataCalls[] = $model.'.search_count';

        return 0;
    }

    public function read(string $model, array $ids, array $fields, array $options = []): array
    {
        $this->dataCalls[] = $model.'.read';

        return [];
    }

    public function readGroup(string $model, array $domain, array $fields, array $groupBy, array $options = []): array
    {
        $this->dataCalls[] = $model.'.read_group';

        return [];
    }

    public function modelIsAvailable(string $model): bool
    {
        return ModelRegistry::isKnown($model);
    }

    public function checkAccessRights(string $model, string $operation): ?bool
    {
        $this->accessCalls[] = [$model, $operation];

        if (in_array($model, $this->unknown, true)) {
            return null;
        }

        if ($operation === 'read') {
            return ! in_array($model, $this->unreadable, true);
        }

        return in_array($model, $this->write, true);
    }
}
