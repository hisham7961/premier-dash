<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Odoo\Exceptions\OdooRequestException;
use App\Domain\Odoo\Support\OdooErrorDiagnostics;
use App\Domain\Support\Redactor;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;

/**
 * What the connected Odoo database actually exposes, asked of Odoo itself.
 *
 * The registry lists the fields this platform wants, including the alternatives different
 * Odoo versions use for the same fact (`product_uom` / `product_uom_id`, `ref` / `memo`,
 * `company_id` / `company_ids`). Sending that list unfiltered to an Odoo 19 database asks for
 * fields it does not have, and the ORM answers every such call with a 500. Until this class
 * existed the map was built only by the `odoo:discover` command, by hand; a sync that ran
 * without it requested the whole static list.
 *
 * Now every sync step asks for a capability first. `fields_get` returns only the fields the
 * integration user may read — Odoo drops the ones behind a group the user is not in — so the
 * same call also handles field-level access. A minimal `search_count` on an impossible id then
 * proves the model itself is readable without reading a single record.
 *
 * If discovery fails the step fails. It never falls back to the static list.
 */
final class CapabilityDiscovery
{
    /** @var list<string> */
    private const ATTRIBUTES = ['string', 'type', 'required', 'store', 'relation'];

    public function __construct(
        private readonly OdooProvider $provider,
        private readonly OdooConnection $connection,
    ) {}

    /**
     * A capability fresh enough to build a request from, probing Odoo if there is none.
     */
    public function ensure(string $model): OdooCapability
    {
        $capability = $this->stored($model);

        if ($capability !== null && ! $this->isStale($capability)) {
            return $capability;
        }

        return $this->discover($model);
    }

    /**
     * Probe one model now and store what Odoo said.
     *
     * @throws Exceptions\OdooException when Odoo could not be asked; nothing is stored then, so
     *                                  a half-known map never replaces a known one
     */
    public function discover(string $model): OdooCapability
    {
        $spec = ModelRegistry::get($model) ?? throw new \InvalidArgumentException("Unknown model {$model}.");

        try {
            $fields = $this->provider->fieldsGet($model, self::ATTRIBUTES);
        } catch (OdooPermissionException $e) {
            if (($e->context['category'] ?? null) === 'not_found') {
                return $this->store($model, false, false, [], $spec['required'], 'This model is not installed on the Odoo database.');
            }

            return $this->store($model, true, false, [], $spec['required'], Redactor::string($e->getMessage()));
        }

        if ($fields === []) {
            throw new OdooRequestException(
                "Odoo returned no field definitions for {$model}. The field map cannot be built, so nothing is requested.",
                'capability_empty',
                ['model' => $model, 'method' => 'fields_get', 'retry' => OdooErrorDiagnostics::TRANSIENT],
            );
        }

        // fields_get is metadata and does not prove the user may read the rows. A count of a
        // record that cannot exist reads nothing and is refused exactly when reads are.
        try {
            $this->provider->searchCount($model, [['id', '=', 0]]);
            $readable = true;
            $note = null;
        } catch (OdooPermissionException $e) {
            $readable = false;
            $note = Redactor::string($e->getMessage());
        }

        $missingRequired = array_values(array_diff($spec['required'], array_keys($fields)));
        $missingOptional = array_values(array_diff($spec['optional'], array_keys($fields)));

        if ($missingRequired !== []) {
            $note = trim(($note ?? '').' Missing required fields: '.implode(', ', $missingRequired).'.');
        }

        return $this->store($model, true, $readable, $fields, [...$missingRequired, ...$missingOptional], $note);
    }

    public function isStale(OdooCapability $capability): bool
    {
        if ($capability->probed_at === null || (blank($capability->fields) && $capability->available)) {
            return true;
        }

        $ttlHours = max(1, (int) config('odoo.capability_ttl_hours', 24));

        return $capability->probed_at->lt(CarbonImmutable::now()->subHours($ttlHours));
    }

    /**
     * The fields to request: every registered field the database has, nothing else.
     *
     * @return list<string>
     */
    public static function fieldsFor(string $model, OdooCapability $capability): array
    {
        $present = $capability->presentFields(ModelRegistry::allFields($model));

        return array_values(array_unique(['id', ...$present]));
    }

    /**
     * Refuse to build a request the database cannot answer.
     *
     * A required field missing is a hard stop with the field named — mirroring the model
     * without it would show a figure computed from nothing. A domain leaf or a sort key on a
     * field the model lacks would be a 500 from Odoo, so it is caught here instead.
     *
     * @param  list<mixed>  $domain
     */
    public static function assertQueryable(string $model, OdooCapability $capability, array $domain, string $order): void
    {
        $spec = ModelRegistry::get($model);
        $fields = $capability->fields ?? [];

        $missing = array_values(array_filter($spec['required'] ?? [], fn (string $f) => ! isset($fields[$f])));

        if ($missing !== []) {
            throw new OdooRequestException(
                "Odoo's {$model} has no ".implode(', ', $missing).'. These fields are required to mirror it, so the model is not synchronised rather than synchronised without them.',
                'missing_required_fields',
                ['model' => $model, 'field' => $missing[0], 'missing' => $missing, 'retry' => OdooErrorDiagnostics::DETERMINISTIC],
            );
        }

        foreach ($domain as $leaf) {
            if (! is_array($leaf) || ! is_string($leaf[0] ?? null)) {
                continue;
            }

            $root = explode('.', $leaf[0])[0];

            if ($root !== 'id' && ! isset($fields[$root])) {
                throw new OdooRequestException(
                    "The sync domain for {$model} filters on '{$root}', which this Odoo database does not have.",
                    'invalid_domain_field',
                    ['model' => $model, 'field' => $root, 'retry' => OdooErrorDiagnostics::DETERMINISTIC],
                );
            }
        }

        foreach (explode(',', $order) as $part) {
            $name = trim(explode(' ', trim($part))[0] ?? '');

            if ($name !== '' && $name !== 'id' && ! isset($fields[$name])) {
                throw new OdooRequestException(
                    "The sync sort for {$model} uses '{$name}', which this Odoo database does not have.",
                    'invalid_order_field',
                    ['model' => $model, 'field' => $name, 'retry' => OdooErrorDiagnostics::DETERMINISTIC],
                );
            }
        }
    }

    /**
     * Forget everything concluded about a connection, so the next sync asks again.
     *
     * Called when the server, the database or the key changes: the old map describes a
     * different database, or a different user's view of it.
     */
    public static function invalidate(OdooConnection $connection): int
    {
        return OdooCapability::query()
            ->where('odoo_connection_id', $connection->id)
            ->update(['probed_at' => null]);
    }

    private function stored(string $model): ?OdooCapability
    {
        return OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('model', $model)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  list<string>  $missing
     */
    private function store(string $model, bool $available, bool $readable, array $fields, array $missing, ?string $notes): OdooCapability
    {
        return OdooCapability::updateOrCreate(
            ['odoo_connection_id' => $this->connection->id, 'model' => $model],
            [
                'available' => $available,
                'readable' => $readable,
                'fields' => $fields,
                'missing_fields' => array_values($missing),
                'notes' => $notes,
                'probed_at' => CarbonImmutable::now(),
            ],
        );
    }
}
