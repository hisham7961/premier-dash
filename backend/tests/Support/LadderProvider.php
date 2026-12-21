<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\DTO\OdooPage;
use Throwable;

/**
 * A provider that answers exactly the five calls the capability ladder makes, and can be told to
 * fail any one of them.
 *
 * `TableOdooProvider` is final and answers from a fixture, which is right for the sync tests and
 * wrong here: the ladder is about what a server refuses, so each rung needs its own refusal. The
 * other six methods are not reached and say so by returning nothing.
 */
final class LadderProvider implements OdooProvider
{
    /**
     * @param  list<array<string, mixed>>  $companies  what `res.company` returns
     * @param  array<string, mixed>  $fields  what `fields_get` returns
     * @param  array<string, mixed>  $version  what `version()` returns
     * @param  Throwable|null  $countFails  thrown by the first call the ladder makes
     * @param  Throwable|null  $readFails  thrown by the company read
     * @param  Throwable|null  $dataFails  thrown by the business-model count
     */
    public function __construct(
        private readonly array $companies = [['id' => 1, 'name' => 'Premier Trading']],
        private readonly array $fields = ['id' => ['type' => 'integer'], 'name' => ['type' => 'char']],
        private readonly array $version = ['server_version' => '19.0+e', 'server_version_info' => null, 'server_serie' => '19.0'],
        private readonly ?Throwable $countFails = null,
        private readonly ?Throwable $readFails = null,
        private readonly ?Throwable $dataFails = null,
    ) {}

    public function name(): string
    {
        return 'json2';
    }

    public function isDemo(): bool
    {
        return false;
    }

    public function testConnection(): array
    {
        return ['ok' => true, 'version' => $this->version, 'database' => null, 'user' => null, 'message' => 'Connected.'];
    }

    public function version(): array
    {
        return $this->version;
    }

    public function fieldsGet(string $model, array $attributes = ['string', 'type', 'required', 'store', 'relation']): array
    {
        return $this->fields;
    }

    public function searchRead(
        string $model,
        array $domain,
        array $fields,
        int $offset = 0,
        int $limit = 200,
        array $options = [],
    ): OdooPage {
        if ($this->readFails !== null) {
            throw $this->readFails;
        }

        return new OdooPage($this->companies, $offset, $limit, count($this->companies));
    }

    public function searchCount(string $model, array $domain, array $options = []): int
    {
        // The ladder's first call is a count of companies over an impossible id; its last is a
        // count of the business model. Told apart by the model, so one double serves both rungs.
        if ($model === 'res.company') {
            if ($this->countFails !== null) {
                throw $this->countFails;
            }

            return 0;
        }

        if ($this->dataFails !== null) {
            throw $this->dataFails;
        }

        return 7;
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
        return true;
    }

    public function checkAccessRights(string $model, string $operation): ?bool
    {
        return $operation === 'read';
    }
}
