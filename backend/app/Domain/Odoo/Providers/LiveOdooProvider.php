<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Providers;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\DTO\OdooPage;
use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Odoo\Exceptions\OdooRequestException;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\OdooClient;
use App\Domain\Odoo\ReleaseNames;
use App\Domain\Odoo\ServerIdentity;
use App\Domain\Odoo\Support\OdooErrorDiagnostics;
use App\Domain\Odoo\Wire\OdooWire;
use App\Domain\Support\Redactor;
use App\Models\OdooCapability;
use App\Models\OdooConnection;

/**
 * The provider for a real Odoo server, over whichever protocol that server speaks.
 *
 * It was `Json2OdooProvider` and spoke one protocol, because the URL and the Bearer header were
 * written into the transport. P2 moved those into {@see OdooWire}, and
 * what is left here — which models to ask, which fields, how to page, how to scope a read to the
 * right companies — turned out to be the same for all three. So one provider, three wires, and a
 * name that no longer claims a protocol it does not pick.
 *
 * Reads only. Every call goes through OdooClient, which enforces the method allowlist, the
 * SSRF guard and the circuit breaker before anything leaves the process.
 *
 * Multi-company: Odoo resolves company-dependent fields (notably product cost and account
 * configuration) from the request context. We therefore pass `allowed_company_ids` AND an
 * explicit company domain — the context alone is not a security boundary, and the explicit
 * domain alone would still read company-dependent fields in the wrong company's context.
 *
 * A model is asked for by the name this account's Odoo has it under ({@see ReleaseNames}), and is known
 * by its present name everywhere outside this class.
 */
final class LiveOdooProvider implements OdooProvider
{
    /** @var array{server_version: ?string, server_version_info: list<int|string>|null, server_serie: ?string}|null */
    private ?array $version = null;

    public function __construct(
        private readonly OdooClient $client,
        private readonly OdooConnection $connection,
    ) {}

    /**
     * The protocol this account is actually speaking.
     *
     * Not the constant `'json2'` it used to be. `full_import_provider` compares against this, and
     * a full import taken over XML-RPC is different provenance from one taken over JSON-2 — the
     * comparison treating them as different is the point, not a side effect. `ServerIdentity`
     * keys its verified series by this too, so a series tested over one protocol is not claimed
     * as tested over another.
     */
    public function name(): string
    {
        return $this->client->protocol();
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

    /**
     * What the server says it is. A provider asks once, although a test of an account needs it twice.
     *
     * Asked where Odoo says it to everybody. The list of installed modules says it as well, and only to a
     * user of the Settings group, who may change records and is not what an account should be read by. It
     * is asked last, for a server that something in front of it lets answer nothing else, and only once
     * the account has been let in: a refused key would be refused again.
     */
    public function version(): array
    {
        if ($this->version !== null) {
            return $this->version;
        }

        try {
            $said = $this->client->serverVersion();

            if ($said === null && $this->client->letIn()) {
                $base = $this->client->call('ir.module.module', 'search_read', [
                    'domain' => [['name', '=', 'base'], ['state', '=', 'installed']],
                    'fields' => ['latest_version'],
                    'limit' => 1,
                ]);
                $raw = is_array($base) ? ($base[0]['latest_version'] ?? null) : null;

                $said = [
                    'server_version' => $raw,
                    'server_version_info' => null,
                    'server_serie' => ServerIdentity::readSeries(['server_version' => $raw])['series'],
                ];
            }

        } catch (OdooException) {
            $said = null;
        }

        return $this->version = $said ?? ['server_version' => null, 'server_version_info' => null, 'server_serie' => null];
    }

    public function fieldsGet(string $model, array $attributes = ['string', 'type', 'required', 'store', 'relation']): array
    {
        ModelRegistry::assertRegistered($model);

        $result = $this->client->call($model, 'fields_get', [
            'attributes' => $attributes,
        ]);

        /*
         * An answer that is not a field map is not an empty field map.
         *
         * This used to read `is_array($result) ? $result : []`, and the `[]` was a fabricated
         * answer: `CapabilityDiscovery` turns it into *"Odoo returned no field definitions for
         * account.move"*, which says Odoo answered and said nothing. What actually happened on the
         * owner's second account was that Odoo never answered — the client read a login redirect as
         * null — and the sentence sent them looking at a model that was fine.
         *
         * The client refuses a redirect now, so nothing should reach this. It is kept because
         * *"do not fabricate field definitions"* is the owner's own instruction and because the
         * next unhandled shape should arrive as a refusal rather than as a silence.
         */
        if (! is_array($result)) {
            throw new OdooRequestException(
                "Odoo answered {$model}.fields_get with something that is not a field map. Nothing "
                .'about the model is known from it, and nothing is assumed.',
                'not_a_field_map',
                ['model' => $model, 'method' => 'fields_get', 'retry' => OdooErrorDiagnostics::DETERMINISTIC],
            );
        }

        return $result;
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

        $result = $this->client->call($this->nameOf($model), 'search_read', $payload);

        // An empty list is Odoo saying *no records*; anything that is not a list and carries no
        // `records` is Odoo not having said anything, and an empty page in its place is a page of
        // records this platform invented.
        $records = match (true) {
            is_array($result) && array_is_list($result) => $result,
            // Some JSON-2 deployments wrap the list in {records: [...], length: n}
            is_array($result) && isset($result['records']) => $result['records'],
            default => throw new OdooRequestException(
                "Odoo answered {$model}.search_read with something that is neither a list of "
                .'records nor a page of them, so what it holds is not known. It is not nothing.',
                'not_a_page',
                ['model' => $model, 'method' => 'search_read', 'retry' => OdooErrorDiagnostics::DETERMINISTIC],
            ),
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

        $result = $this->client->call($this->nameOf($model), 'search_count', [
            'domain' => $this->applyCompanyDomain($model, $domain, $options),
            'context' => $this->context($options),
        ]);

        // Nought is a real answer and an answer that is not a number is not nought. Reading one as
        // the other is how a connection test reported *"Connected. 0 company(ies) visible"* against
        // a server that had answered with a login page, and marked the account healthy.
        if (! is_numeric($result)) {
            throw new OdooRequestException(
                "Odoo answered {$model}.search_count with something that is not a number, so how "
                .'many records there are is not known. It is not nought.',
                'not_a_count',
                ['model' => $model, 'method' => 'search_count', 'retry' => OdooErrorDiagnostics::DETERMINISTIC],
            );
        }

        return (int) $result;
    }

    public function read(string $model, array $ids, array $fields, array $options = []): array
    {
        ModelRegistry::assertRegistered($model);

        if ($ids === []) {
            return [];
        }

        $result = $this->client->call($this->nameOf($model), 'read', [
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

        $asked = [
            'domain' => $this->applyCompanyDomain($model, $domain, $options),
            'groupby' => $groupBy,
            'context' => $this->context($options),
        ];
        // `amount` is asked for as `amount:sum`, and comes back under that name.
        $sums = array_combine($fields, array_map(static fn (string $field): string => $field.':sum', $fields));

        $ways = [
            ['read_group', [...$asked, 'fields' => $fields, 'lazy' => $options['lazy'] ?? false]],
            ['formatted_read_group', [...$asked, 'aggregates' => ['__count', ...array_values($sums)]]],
        ];
        $refusal = null;

        // The one this release is known to have comes first, and the other where that is refused: which
        // release it is may not have been read yet, or may have changed since.
        foreach ($this->isAtLeast(20) ? array_reverse($ways) : $ways as [$method, $payload]) {
            try {
                $result = $this->client->call($this->nameOf($model), $method, $payload);
            } catch (OdooException $e) {
                if (! self::doesNotKnowTheQuestion($e)) {
                    throw $e;
                }

                $refusal ??= $e;

                continue;
            }

            return array_map(static function (array $group) use ($sums): array {
                foreach ($sums as $field => $sum) {
                    if (array_key_exists($sum, $group)) {
                        $group[$field] = $group[$sum];
                    }
                }

                return array_diff_key($group, array_flip($sums));
            }, is_array($result) ? array_values($result) : []);
        }

        throw $refusal;
    }

    /** Whether this account's release is that one or a later one, as far as anybody has read or said. */
    private function isAtLeast(int $major): bool
    {
        return (int) ($this->connection->server_series ?? $this->connection->configured_series) >= $major;
    }

    /** The name this account's Odoo has a model under. Present names are the rule. */
    private function nameOf(string $model): string
    {
        return count(ReleaseNames::namesOf($model)) === 1
            ? $model
            : ($this->capability($model)?->odoo_name ?? $model);
    }

    private function capability(string $model): ?OdooCapability
    {
        return OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('model', $model)
            ->first();
    }

    /** Whether Odoo said that it has no such method or takes other arguments, and nothing about the records. */
    private static function doesNotKnowTheQuestion(OdooException $e): bool
    {
        return $e instanceof OdooRequestException
            || $e->errorCode === 'odoo_error'
            || ($e instanceof OdooPermissionException && self::couldNotBeAsked($e));
    }

    public function modelIsAvailable(string $model): bool
    {
        if (! ModelRegistry::isKnown($model)) {
            return false;
        }

        $capability = $this->capability($model);

        if ($capability !== null) {
            return $capability->available && $capability->readable;
        }

        // Not probed yet — ask Odoo directly, cheaply.
        foreach (ReleaseNames::namesOf($model) as $name) {
            try {
                $this->client->call($name, 'search_count', ['domain' => [['id', '=', 0]]]);

                return true;
            } catch (OdooException) {
                continue;
            }
        }

        return false;
    }

    /**
     * Ask Odoo itself whether the integration user may perform an operation on a model.
     *
     * This is an OPERATOR VERIFICATION, not a layer of the read-only guarantee. Nothing in the
     * request path calls it: `premier:odoo-verify-readonly` does, and nobody is obliged to run
     * that. The guarantee itself is three enforced layers, all of them in this application —
     * the method allowlist, the model registry and the request-body scan — and this method is
     * the advisory fourth check that confirms the server agrees. It was described here, and in
     * two documents, as "the fourth and last layer ... the only one Odoo enforces", which told
     * a reader that Odoo itself would refuse a write from this platform. It would not; the
     * three layers mean nothing ever asks it to.
     *
     * Two method names are tried, newest first, because Odoo renamed them in 18.0:
     * `check_access_rights` and `check_access_rule` were replaced by `has_access`,
     * `check_access` and `_filtered_access`. The old name no longer exists on 19, so calling
     * it returned an error for every model and the verification command reported all 23 as
     * "not reachable" — telling the owner their integration user could not read, when in
     * fact reads worked and nothing had been verified at all.
     *
     * `check_access` is NOT one of the two. On 18 and 19 it is `@api.private`, so a remote
     * call to it is refused whatever the access rights are, and the refusal arrives as the
     * same OdooPermissionException as a real "no". That rung therefore answered `false` for
     * write, create and unlink on every model that reached it — which
     * `OdooVerifyReadonly` prints as the verdict "read-only" and counts towards PASSED. A
     * false reassurance about the one thing the command exists to check.
     *
     * So: `null` where the question could not be put — a missing method, a private-method
     * refusal, a refusal about companies rather than about the model, a transport failure —
     * and a boolean only where Odoo actually answered. The command already prints `null` as
     * "unknown" and keeps it out of its PASSED count.
     */
    public function checkAccessRights(string $model, string $operation): ?bool
    {
        if (! in_array($operation, ['read', 'write', 'create', 'unlink'], true)) {
            throw new \InvalidArgumentException("Unknown access right '{$operation}'.");
        }

        $capability = $this->capability($model);

        foreach ($capability?->available ? [$capability->odoo_name ?? $model] : ReleaseNames::namesOf($model) as $name) {
            $answer = $this->accessOf($name, $operation);

            if ($answer !== null) {
                return $answer;
            }
        }

        return null;
    }

    private function accessOf(string $model, string $operation): ?bool
    {
        try {
            $result = $this->client->call($model, 'has_access', ['operation' => $operation]);

            if (is_bool($result)) {
                return $result;
            }
        } catch (OdooPermissionException $e) {
            if (! self::couldNotBeAsked($e)) {
                // The server answered, and the answer was no.
                return false;
            }
        } catch (OdooException) {
            // Either the method does not exist on this version, or the server could not
            // answer. Fall through and try the pre-18 name before giving up.
        }

        try {
            $result = $this->client->call($model, 'check_access_rights', [
                'operation' => $operation,
                'raise_exception' => false,
            ]);
        } catch (OdooPermissionException $e) {
            return self::couldNotBeAsked($e) ? null : false;
        } catch (OdooException) {
            // Odoo could not answer — report "unknown" rather than a reassuring false.
            return null;
        }

        return is_bool($result) ? $result : null;
    }

    /**
     * Whether this refusal is Odoo declining to answer the QUESTION rather than answering it.
     *
     * A missing method, a private-method refusal and a refusal about which companies the user
     * may see are all 403s and 404s that say nothing about the access rights asked for. Reading
     * any of them as "not allowed" turns "we could not check" into "checked, and it is fine",
     * on the one check whose whole purpose is reassurance.
     */
    private static function couldNotBeAsked(OdooPermissionException $e): bool
    {
        $category = $e->context['category'] ?? null;

        if ($category === 'not_found' || $category === 'endpoint_missing' || $category === 'company_scope') {
            return true;
        }

        if ((int) ($e->context['http_status'] ?? 0) === 404) {
            return true;
        }

        // The message is classified and discarded — never stored, returned or logged. It is
        // matched against the four phrases below to tell "this method does not exist remotely"
        // from a real refusal, and the local goes out of scope two lines down.
        // @redaction-exempt — classified and discarded, see above.
        $message = (string) ($e->context['odoo_message'] ?? $e->getMessage());

        return preg_match('/private method|cannot be called remotely|is not a valid|no attribute/i', $message) === 1;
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
        $capability = $this->capability($model);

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
        $capability = $this->capability($model);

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
            // `allowed_company_ids[0]` is what drives a company-dependent field on Odoo 17-19:
            // `Environment.company` returns the FIRST of allowed_company_ids, and that is the
            // company `standard_price` and the account configuration resolve in. The comment
            // here used to name `company_id` as the mechanism, which is why
            // `SyncRunner::companyOdooIds()` orders the list and reads the dependent fields one
            // company at a time; both are saying the same thing, and this was the one saying it
            // wrong. Acting on it — sending `company_id` alone for a single-company read —
            // would resolve every company-dependent value in the integration user's own default
            // company with nothing to say so.
            $context['allowed_company_ids'] = $ids;
            // Sent as well, because Odoo reads it for record defaults and for view resolution,
            // and some addons still consult it. It does not decide the context company.
            $context['company_id'] = $ids[0];
        }

        // Keep payloads small and predictable.
        $context['bin_size'] = true;      // return image sizes, not base64 blobs
        $context['active_test'] = false;  // archived records must still be mirrored

        return $context;
    }
}
