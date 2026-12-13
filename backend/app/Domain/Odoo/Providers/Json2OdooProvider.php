<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Providers;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\DTO\OdooPage;
use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\OdooClient;
use App\Domain\Support\Redactor;
use App\Models\OdooCapability;
use App\Models\OdooConnection;

/**
 * The real Odoo 19 JSON-2 External API provider.
 *
 * Reads only. Every call goes through OdooClient, which enforces the method allowlist, the
 * SSRF guard and the circuit breaker before anything leaves the process.
 *
 * Multi-company: Odoo resolves company-dependent fields (notably product cost and account
 * configuration) from the request context. We therefore pass `allowed_company_ids` AND an
 * explicit company domain — the context alone is not a security boundary, and the explicit
 * domain alone would still read company-dependent fields in the wrong company's context.
 */
final class Json2OdooProvider implements OdooProvider
{
    public function __construct(
        private readonly OdooClient $client,
        private readonly OdooConnection $connection,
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
        try {
            // The lightest possible authenticated read: count the companies we can see.
            $count = $this->searchCount('res.company', []);
            $version = $this->version();
            $companies = $this->searchRead('res.company', [], ['id', 'name', 'currency_id'], 0, 20);

            return [
                'ok' => true,
                'version' => $version,
                'database' => $this->connection->database_name,
                'user' => null,
                'message' => "Connected. {$count} company(ies) visible to the integration user.",
                'companies' => $companies->records,
            ];
        } catch (OdooException $e) {
            return [
                'ok' => false,
                'version' => null,
                'database' => $this->connection->database_name,
                'user' => null,
                'message' => Redactor::string($e->getMessage()),
                'error_code' => $e->errorCode,
            ];
        }
    }

    public function version(): array
    {
        try {
            // Not all deployments expose a version endpoint to an API key. Probe, and fall
            // back to reporting what we could determine rather than failing the whole test.
            $result = $this->client->call('ir.module.module', 'search_read', [
                'domain' => [['name', '=', 'base'], ['state', '=', 'installed']],
                'fields' => ['latest_version'],
                'limit' => 1,
            ]);

            $raw = is_array($result) ? ($result[0]['latest_version'] ?? null) : null;

            return [
                'server_version' => $raw,
                'server_version_info' => null,
                'server_serie' => $raw ? substr((string) $raw, 0, 4) : null,
            ];
        } catch (OdooException) {
            return ['server_version' => null, 'server_version_info' => null, 'server_serie' => null];
        }
    }

    public function fieldsGet(string $model, array $attributes = ['string', 'type', 'required', 'store', 'relation']): array
    {
        ModelRegistry::assertRegistered($model);

        $result = $this->client->call($model, 'fields_get', [
            'attributes' => $attributes,
        ]);

        return is_array($result) ? $result : [];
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

        $payload = [
            'domain' => $this->applyCompanyDomain($model, $domain, $options),
            'fields' => $this->narrowFields($model, $fields),
            'offset' => $offset,
            'limit' => $limit,
            'order' => $options['order'] ?? (ModelRegistry::get($model)['order'] ?? 'id asc'),
            'context' => $this->context($options),
        ];

        $result = $this->client->call($model, 'search_read', $payload);

        $records = match (true) {
            is_array($result) && array_is_list($result) => $result,
            // Some JSON-2 deployments wrap the list in {records: [...], length: n}
            is_array($result) && isset($result['records']) => $result['records'],
            default => [],
        };

        $total = is_array($result) ? ($result['length'] ?? null) : null;

        return new OdooPage(
            records: array_values($records),
            offset: $offset,
            limit: $limit,
            totalCount: $total !== null ? (int) $total : null,
            apiCalls: 1,
        );
    }

    public function searchCount(string $model, array $domain, array $options = []): int
    {
        ModelRegistry::assertRegistered($model);

        $result = $this->client->call($model, 'search_count', [
            'domain' => $this->applyCompanyDomain($model, $domain, $options),
            'context' => $this->context($options),
        ]);

        return is_numeric($result) ? (int) $result : 0;
    }

    public function read(string $model, array $ids, array $fields, array $options = []): array
    {
        ModelRegistry::assertRegistered($model);

        if ($ids === []) {
            return [];
        }

        $result = $this->client->call($model, 'read', [
            'ids' => array_values(array_map('intval', $ids)),
            'fields' => $this->narrowFields($model, $fields),
            'context' => $this->context($options),
        ]);

        return is_array($result) ? array_values($result) : [];
    }

    public function readGroup(
        string $model,
        array $domain,
        array $fields,
        array $groupBy,
        array $options = [],
    ): array {
        ModelRegistry::assertRegistered($model);

        $result = $this->client->call($model, 'read_group', [
            'domain' => $this->applyCompanyDomain($model, $domain, $options),
            'fields' => $fields,
            'groupby' => $groupBy,
            'lazy' => $options['lazy'] ?? false,
            'context' => $this->context($options),
        ]);

        return is_array($result) ? array_values($result) : [];
    }

    public function modelIsAvailable(string $model): bool
    {
        if (! ModelRegistry::isKnown($model)) {
            return false;
        }

        $capability = OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('model', $model)
            ->first();

        if ($capability !== null) {
            return $capability->available && $capability->readable;
        }

        // Not probed yet — ask Odoo directly, cheaply.
        try {
            $this->client->call($model, 'search_count', ['domain' => [['id', '=', 0]]]);

            return true;
        } catch (OdooPermissionException) {
            return false;
        } catch (OdooException) {
            return false;
        }
    }

    /**
     * Ask Odoo itself whether the integration user may perform an operation on a model.
     *
     * This is the fourth and last layer of the read-only guarantee, and the only one Odoo
     * enforces rather than this application: the other three are the method allowlist, the
     * model registry and the request-body scan, all of which live here and could in principle
     * be edited away. This one asks the server.
     *
     * Three method names are tried, newest first, because Odoo renamed them in 18.0:
     * `check_access_rights` and `check_access_rule` were replaced by `has_access`,
     * `check_access` and `_filtered_access`. The old name no longer exists on 19, so calling
     * it returned an error for every model and the verification command reported all 23 as
     * "not reachable" — telling the owner their integration user could not read, when in
     * fact reads worked and nothing had been verified at all.
     *
     * `has_access` returns a boolean. `check_access` returns nothing and raises instead, so
     * a call that comes back without an exception means "allowed".
     */
    public function checkAccessRights(string $model, string $operation): ?bool
    {
        if (! in_array($operation, ['read', 'write', 'create', 'unlink'], true)) {
            throw new \InvalidArgumentException("Unknown access right '{$operation}'.");
        }

        try {
            $result = $this->client->call($model, 'has_access', ['operation' => $operation]);

            if (is_bool($result)) {
                return $result;
            }
        } catch (OdooPermissionException) {
            // The server answered, and the answer was no.
            return false;
        } catch (OdooException) {
            // Either the method does not exist on this version, or the server could not
            // answer. Fall through and try the other names before giving up.
        }

        try {
            // Returns null on success and raises AccessError otherwise, so reaching the
            // next line at all is the affirmative answer.
            $this->client->call($model, 'check_access', ['operation' => $operation]);

            return true;
        } catch (OdooPermissionException) {
            return false;
        } catch (OdooException) {
            // Not on this version either: try the pre-18 name.
        }

        try {
            $result = $this->client->call($model, 'check_access_rights', [
                'operation' => $operation,
                'raise_exception' => false,
            ]);
        } catch (OdooPermissionException) {
            return false;
        } catch (OdooException) {
            // Odoo could not answer — report "unknown" rather than a reassuring false.
            return null;
        }

        return is_bool($result) ? $result : null;
    }

    /**
     * Narrow a requested field list to what the connected database actually exposes,
     * so a field renamed or removed in this deployment does not fail the whole page.
     *
     * @param  list<string>  $fields
     * @return list<string>
     */
    private function narrowFields(string $model, array $fields): array
    {
        $capability = OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('model', $model)
            ->first();

        if ($capability === null || blank($capability->fields)) {
            return $fields;
        }

        $present = $capability->presentFields($fields);

        // Always keep id, even if a capability row is stale.
        return array_values(array_unique(['id', ...$present]));
    }

    /**
     * Add an explicit company filter to the domain.
     *
     * Belt and braces alongside allowed_company_ids: the context governs which company a
     * company-dependent field is READ IN, while the domain governs which records come back.
     * Relying on either alone has produced cross-company leakage in real deployments.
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
            return $domain; // model is not company-scoped (e.g. res.currency)
        }

        $ids = array_values(array_map('intval', $companyIds));

        if ($field === 'id') {
            return [...$domain, ['id', 'in', $ids]];
        }

        $field = $this->resolveCompanyField($model, $field);

        if ($field === null) {
            return $domain; // this deployment exposes no company field on the model
        }

        if (str_ends_with($field, '_ids')) {
            // A required many2many: there is no "shared" null to allow for, and `= false`
            // is not a meaningful test on a to-many field.
            return [...$domain, [$field, 'in', $ids]];
        }

        // A null company_id means "shared across companies" in Odoo and must stay visible.
        return [
            ...$domain,
            '|',
            [$field, 'in', $ids],
            [$field, '=', false],
        ];
    }

    /**
     * Which company field this deployment actually exposes on a model.
     *
     * Odoo 18 made the chart of accounts shareable: `account.account.company_id` became a
     * required many2many `company_ids`. A domain leaf naming a field the model no longer has
     * raises a ValueError for the whole call, and unlike the projection list the domain was
     * never narrowed by capability detection — so the `accounts` step failed on first
     * contact, and with it every figure that reads `internal_group` from the chart, which is
     * the entire profit and loss.
     *
     * The mapper already knew about both shapes. Only the domain did not.
     */
    private function resolveCompanyField(string $model, string $field): ?string
    {
        $capability = OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('model', $model)
            ->first();

        // Nothing probed yet: trust the registry rather than guess.
        if ($capability === null || blank($capability->fields)) {
            return $field;
        }

        if ($capability->hasField($field)) {
            return $field;
        }

        $plural = $field === 'company_id' ? 'company_ids' : null;

        if ($plural !== null && $capability->hasField($plural)) {
            return $plural;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function context(array $options): array
    {
        $context = $options['context'] ?? [];

        if (! empty($options['company_ids'])) {
            $ids = array_values(array_map('intval', $options['company_ids']));
            $context['allowed_company_ids'] = $ids;
            // company_id drives which company a company-dependent field resolves in.
            $context['company_id'] = $ids[0];
        }

        // Keep payloads small and predictable.
        $context['bin_size'] = true;      // return image sizes, not base64 blobs
        $context['active_test'] = false;  // archived records must still be mirrored

        return $context;
    }
}
