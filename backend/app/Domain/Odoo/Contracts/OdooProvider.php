<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Contracts;

use App\Domain\Odoo\DTO\OdooPage;

/**
 * The only surface the rest of the application may use to reach Odoo data.
 *
 * Two implementations exist and are interchangeable:
 *   - MockOdooProvider    — serves the demo fixture set; no network, no credentials.
 *   - LiveOdooProvider   — the real Odoo 19 JSON-2 External API.
 *
 * Every method here is a read. There is deliberately no write method on this interface,
 * so no caller — now or later — can express a mutation.
 */
interface OdooProvider
{
    public function name(): string;

    public function isDemo(): bool;

    /**
     * Verify credentials and reachability. Never called implicitly: the owner must
     * authorise a connection test from the admin panel.
     *
     * @return array{ok:bool, version:?array, database:?string, user:?array, message:string}
     */
    public function testConnection(): array;

    /**
     * What the server says it is, or nulls where it does not say. Never throws.
     *
     * @return array{server_version:?string, server_version_info:?array, server_serie:?string}
     */
    public function version(): array;

    /**
     * Field metadata for a model — drives capability detection.
     *
     * @param  list<string>  $attributes
     * @return array<string, array<string, mixed>>
     */
    public function fieldsGet(string $model, array $attributes = ['string', 'type', 'required', 'store', 'relation']): array;

    /**
     * @param  list<mixed>  $domain
     * @param  list<string>  $fields
     * @param  array{company_ids?:list<int>, order?:string, context?:array<string,mixed>}  $options
     */
    public function searchRead(
        string $model,
        array $domain,
        array $fields,
        int $offset = 0,
        int $limit = 200,
        array $options = [],
    ): OdooPage;

    /**
     * @param  list<mixed>  $domain
     */
    public function searchCount(string $model, array $domain, array $options = []): int;

    /**
     * @param  list<int>  $ids
     * @param  list<string>  $fields
     * @return list<array<string, mixed>>
     */
    public function read(string $model, array $ids, array $fields, array $options = []): array;

    /**
     * Server-side aggregation. Used only for verified read-only aggregates. A group carries the fields it
     * was grouped by, each sum under the name of its field, and `__count`, whatever the release calls them.
     *
     * @param  list<mixed>  $domain
     * @param  list<string>  $fields
     * @param  list<string>  $groupBy
     * @return list<array<string, mixed>>
     */
    public function readGroup(
        string $model,
        array $domain,
        array $fields,
        array $groupBy,
        array $options = [],
    ): array;

    /**
     * True when the model exists and is readable by the integration user.
     */
    public function modelIsAvailable(string $model): bool;

    /**
     * Ask Odoo whether the integration user holds a given access right on a model.
     *
     * This is how the platform proves the Odoo-side user is genuinely read-only, rather than
     * assuming an API key is. It uses check_access_rights, which only *reports* rights — it
     * performs no operation — so asking about 'write' never writes anything.
     *
     * @param  'read'|'write'|'create'|'unlink'  $operation
     * @return bool|null null when Odoo cannot answer (method or model unavailable)
     */
    public function checkAccessRights(string $model, string $operation): ?bool;
}
