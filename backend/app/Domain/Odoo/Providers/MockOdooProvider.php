<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Providers;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\DTO\OdooPage;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\Support\DomainEvaluator;
use App\Domain\Odoo\Support\FixtureStore;
use Brick\Math\BigDecimal;

/**
 * Serves the demo dataset in Odoo's own record shape.
 *
 * This is NOT a stub that returns canned KPI numbers. It answers search_read, search_count,
 * read, read_group and fields_get against fixture records using the real Odoo domain
 * semantics, so demo mode drives the SAME sync pipeline, the same mappers and the same
 * analytics code as a live connection. A bug in paging, domain handling or mapping shows
 * up in demo mode exactly as it would in production.
 *
 * It never reaches the network and needs no credentials.
 */
final class MockOdooProvider implements OdooProvider
{
    public function __construct(
        private readonly FixtureStore $fixtures,
    ) {}

    public function name(): string
    {
        return 'mock';
    }

    public function isDemo(): bool
    {
        return true;
    }

    public function testConnection(): array
    {
        return [
            'ok' => true,
            'version' => $this->version(),
            'database' => 'demo',
            'user' => ['id' => 2, 'name' => 'Demo integration user'],
            'message' => 'Mock provider active — serving the bundled demo dataset. No Odoo server was contacted.',
            'companies' => $this->fixtures->records('res.company'),
        ];
    }

    public function version(): array
    {
        return [
            'server_version' => '19.0+e (simulated)',
            'server_version_info' => [19, 0, 0, 'final', 0, 'e'],
            'server_serie' => '19.0',
        ];
    }

    public function fieldsGet(string $model, array $attributes = ['string', 'type', 'required', 'store', 'relation']): array
    {
        ModelRegistry::assertRegistered($model);

        // Answer the way JSON-2 does for a model whose module is not installed: a 404.
        if (! $this->fixtures->has($model)) {
            throw new OdooPermissionException(
                "Odoo has no endpoint for {$model}.fields_get (404). The model may not be installed.",
                ['model' => $model, 'method' => 'fields_get', 'http_status' => 404, 'category' => 'not_found'],
            );
        }

        return $this->fixtures->fields($model);
    }

    public function searchRead(
        string $model,
        array $domain,
        array $fields,
        int $offset = 0,
        int $limit = 200,
        array $options = [],
    ): OdooPage {
        ModelRegistry::assertRegistered($model);

        $matched = $this->matching($model, $domain, $options);
        $order = $options['order'] ?? (ModelRegistry::get($model)['order'] ?? 'id asc');
        $matched = DomainEvaluator::sort($matched, $order);

        $page = array_slice($matched, $offset, $limit);
        $page = array_map(fn (array $r) => $this->project($r, $fields), $page);

        return new OdooPage(
            records: array_values($page),
            offset: $offset,
            limit: $limit,
            totalCount: count($matched),
            apiCalls: 1,
        );
    }

    public function searchCount(string $model, array $domain, array $options = []): int
    {
        ModelRegistry::assertRegistered($model);

        return count($this->matching($model, $domain, $options));
    }

    public function read(string $model, array $ids, array $fields, array $options = []): array
    {
        ModelRegistry::assertRegistered($model);

        $ids = array_map('intval', $ids);

        $records = array_values(array_filter(
            $this->fixtures->records($model),
            fn (array $r) => in_array((int) ($r['id'] ?? 0), $ids, true),
        ));

        return array_map(fn (array $r) => $this->project($r, $fields), $records);
    }

    public function readGroup(
        string $model,
        array $domain,
        array $fields,
        array $groupBy,
        array $options = [],
    ): array {
        ModelRegistry::assertRegistered($model);

        $records = $this->matching($model, $domain, $options);
        $groups = [];

        foreach ($records as $record) {
            $keyParts = [];

            foreach ($groupBy as $field) {
                $value = $record[explode(':', $field)[0]] ?? false;
                $keyParts[] = is_array($value) ? ($value[0] ?? 'null') : (string) $value;
            }

            $key = implode('|', $keyParts);

            if (! isset($groups[$key])) {
                $groups[$key] = ['__count' => 0];

                foreach ($groupBy as $field) {
                    $plain = explode(':', $field)[0];
                    $groups[$key][$plain] = $record[$plain] ?? false;
                }

                foreach ($fields as $field) {
                    $plain = explode(':', $field)[0];

                    if (! in_array($plain, $groupBy, true)) {
                        $groups[$key][$plain] = '0';
                    }
                }
            }

            $groups[$key]['__count']++;

            foreach ($fields as $field) {
                $plain = explode(':', $field)[0];

                if (in_array($plain, $groupBy, true) || ! isset($record[$plain])) {
                    continue;
                }

                if (is_numeric($record[$plain])) {
                    $groups[$key][$plain] = (string) BigDecimal::of((string) $groups[$key][$plain])
                        ->plus(BigDecimal::of((string) $record[$plain]));
                }
            }
        }

        return array_values($groups);
    }

    public function modelIsAvailable(string $model): bool
    {
        return ModelRegistry::isKnown($model) && $this->fixtures->has($model);
    }

    /**
     * The fixture store has no write path at all, so every mutating right is genuinely
     * absent here. This is a statement about the mock, not a prediction about production:
     * the owner still has to run `odoo:verify-readonly` against the real database.
     */
    public function checkAccessRights(string $model, string $operation): ?bool
    {
        if (! in_array($operation, ['read', 'write', 'create', 'unlink'], true)) {
            throw new \InvalidArgumentException("Unknown access right '{$operation}'.");
        }

        if (! $this->modelIsAvailable($model)) {
            return null;
        }

        return $operation === 'read';
    }

    /**
     * @param  list<mixed>  $domain
     * @return list<array<string, mixed>>
     */
    private function matching(string $model, array $domain, array $options): array
    {
        $domain = $this->applyCompanyDomain($model, $domain, $options);
        $records = $this->fixtures->records($model);

        return array_values(array_filter(
            $records,
            fn (array $record) => DomainEvaluator::matches($domain, $record),
        ));
    }

    /**
     * Mirrors the real provider's company filtering, so a company-isolation bug cannot hide
     * in demo mode.
     *
     * @param  list<mixed>  $domain
     * @return list<mixed>
     */
    private function applyCompanyDomain(string $model, array $domain, array $options): array
    {
        $companyIds = $options['company_ids'] ?? null;

        if (empty($companyIds)) {
            return $domain;
        }

        $field = ModelRegistry::get($model)['company_field'] ?? null;

        if ($field === null) {
            return $domain;
        }

        $ids = array_values(array_map('intval', $companyIds));

        if ($field === 'id') {
            return [...$domain, ['id', 'in', $ids]];
        }

        return [...$domain, '|', [$field, 'in', $ids], [$field, '=', false]];
    }

    /**
     * Return only the requested fields, as Odoo does. `id` is always included.
     *
     * @param  array<string, mixed>  $record
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function project(array $record, array $fields): array
    {
        if ($fields === []) {
            return $record;
        }

        $out = ['id' => $record['id'] ?? null];

        foreach ($fields as $field) {
            if ($field === 'id') {
                continue;
            }

            // A field the fixture does not define is returned as false, exactly as Odoo
            // returns an unset value — so mappers get the same shape in both providers.
            $out[$field] = $record[$field] ?? false;
        }

        return $out;
    }
}
