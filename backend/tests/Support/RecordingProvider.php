<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\DTO\OdooPage;
use App\Domain\Odoo\Exceptions\OdooPermissionException;

/**
 * A provider that answers from a script and records what it was asked.
 *
 * Not a mock library: the assertions are about the *shape of the request* — the domain,
 * the order — and a fake that keeps them is clearer to read than an expectation chain.
 *
 * It lives here rather than beside the sync tests because more than one suite needs it, and
 * a class declared inside a test file only exists once PHPUnit has loaded that file: a test
 * that reached for it passed in a whole-suite run and failed on its own.
 */
final class RecordingProvider implements OdooProvider
{
    /** @var list<list<mixed>> */
    public array $domains = [];

    /** @var list<array<string, mixed>> */
    public array $options = [];

    private int $call = 0;

    /**
     * @param  list<list<array<string, mixed>>>  $pages
     */
    public function __construct(
        private readonly array $pages = [],
        private readonly ?\Throwable $throw = null,
        private readonly bool $available = true,
        private readonly ?\Closure $onRead = null,
    ) {}

    public function name(): string
    {
        return 'recording';
    }

    public function isDemo(): bool
    {
        return true;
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
        if (! $this->available) {
            // What JSON-2 answers for a model whose module is not installed.
            throw new OdooPermissionException("Odoo has no endpoint for {$model}.fields_get (404).", ['category' => 'not_found', 'http_status' => 404]);
        }

        return FakeFieldsGet::for($model);
    }

    public function searchRead(
        string $model,
        array $domain,
        array $fields,
        int $offset = 0,
        int $limit = 200,
        array $options = [],
    ): OdooPage {
        if ($this->throw !== null) {
            throw $this->throw;
        }

        $this->domains[] = $domain;
        $this->options[] = $options;

        ($this->onRead)?->__invoke();

        $records = $this->pages[$this->call] ?? [];
        $this->call++;

        // A short page tells the runner it has reached the end.
        return new OdooPage(records: $records, offset: $offset, limit: $limit, totalCount: count($records));
    }

    public function searchCount(string $model, array $domain, array $options = []): int
    {
        return 0;
    }

    public function read(string $model, array $ids, array $fields, array $options = []): array
    {
        return [];
    }

    public function readGroup(
        string $model,
        array $domain,
        array $fields,
        array $groupBy,
        array $options = [],
    ): array {
        return [];
    }

    public function modelIsAvailable(string $model): bool
    {
        return $this->available;
    }

    public function checkAccessRights(string $model, string $operation): ?bool
    {
        return $operation === 'read';
    }
}
