<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Exceptions\OdooException;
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
 * Odoo versions use for the same fact ({@see ReleaseNames}). Sending that list unfiltered to an Odoo 19 database asks for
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
     * An older release may have the model under another name. That one is asked for only once Odoo has
     * said there is none of the present name: a model somebody may not read is not one to look for
     * elsewhere.
     *
     * @throws OdooException when Odoo could not be asked; nothing is stored then, so
     *                       a half-known map never replaces a known one
     */
    public function discover(string $model): OdooCapability
    {
        $spec = ModelRegistry::get($model) ?? throw new \InvalidArgumentException("Unknown model {$model}.");
        $fields = null;
        $name = $model;

        foreach (ReleaseNames::namesOf($model) as $name) {
            try {
                $fields = $this->provider->fieldsGet($name, self::ATTRIBUTES);

                break;
            } catch (OdooPermissionException $e) {
                if (($e->context['category'] ?? null) !== 'not_found') {
                    return $this->store($model, true, false, [], $spec['required'], Redactor::string($e->getMessage()), $name);
                }
            } catch (OdooException $e) {
                if (! self::saysThereIsNone($name, $e)) {
                    throw $e;
                }
            }
        }

        if ($fields === null) {
            return $this->store($model, false, false, [], $spec['required'], 'This model is not installed on the Odoo database.');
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
            $this->provider->searchCount($name, [['id', '=', 0]]);
            $readable = true;
            $note = null;
        } catch (OdooPermissionException $e) {
            $readable = false;
            $note = Redactor::string($e->getMessage());
        }

        $missingRequired = ModelRegistry::missingFrom($model, $fields);
        $missingOptional = ModelRegistry::notOffered($model, $fields);

        if ($missingRequired !== []) {
            $note = trim(($note ?? '').' Missing required fields: '.implode(', ', $missingRequired).'.');
        }

        return $this->store($model, true, $readable, $fields, [...$missingRequired, ...$missingOptional], $note, $name);
    }

    /**
     * Whether an ordinary error says what a 404 says over JSON-2: this Odoo has no such model.
     *
     * XML-RPC and JSON-RPC have nothing but the sentence. Odoo 18 and 19 write it in English, and 16 and
     * 17 may write it in the language of the integration user.
     */
    private static function saysThereIsNone(string $model, OdooException $e): bool
    {
        $name = preg_quote($model, '/');

        // @redaction-exempt — asked what it says and let go: nothing of it is kept.
        return preg_match("/\bObject {$name} doesn.t exist|الكائن {$name} غير موجود/u", $e->getMessage()) === 1;
    }

    /**
     * Remember that Odoo turned down a reading of a model it had offered.
     *
     * Rights are asked about once a day and can be taken away in between. Only for a model the account
     * may do without: any other has to go on failing where people can see it.
     */
    public static function turnedDown(OdooCapability $capability, string $why): void
    {
        $capability->forceFill([
            'readable' => false,
            'notes' => Redactor::string($why),
            'probed_at' => CarbonImmutable::now(),
        ])->save();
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
     * Without those that are only an older name for something it has under the present one, and mean
     * something else there.
     *
     * @return list<string>
     */
    public static function fieldsFor(string $model, OdooCapability $capability): array
    {
        $present = $capability->presentFields(ModelRegistry::allFields($model));
        $needless = array_keys(array_filter(
            ModelRegistry::get($model)['only_without'] ?? [],
            static fn (string $now): bool => in_array($now, $present, true),
        ));

        return array_values(array_unique(['id', ...array_diff($present, $needless)]));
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
        $fields = $capability->fields ?? [];
        $missing = ModelRegistry::missingFrom($model, $fields);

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
     * @param  string|null  $name  what this Odoo calls the model, where it has it
     */
    private function store(string $model, bool $available, bool $readable, array $fields, array $missing, ?string $notes, ?string $name = null): OdooCapability
    {
        $previous = $this->stored($model);
        $signature = self::signature($fields);
        $shape = self::shapeChange($previous, $fields, $signature);

        return OdooCapability::updateOrCreate(
            ['odoo_connection_id' => $this->connection->id, 'model' => $model],
            [
                'available' => $available,
                'readable' => $readable,
                'odoo_name' => $name === $model ? null : $name,
                'fields' => $fields,
                'missing_fields' => array_values($missing),
                'notes' => $notes,
                'probed_at' => CarbonImmutable::now(),
                'fields_signature' => $signature,
                // Only on an actual change: a probe that found the same shape must not move the
                // date, or every connection would look as though Odoo changed under it hourly.
                ...($shape === null ? [] : [
                    'shape_changed_at' => CarbonImmutable::now(),
                    'shape_change' => $shape,
                ]),
            ],
        );
    }

    /**
     * A digest of the field NAMES, deliberately not of their definitions.
     *
     * §30 asks about source schema changes, and what breaks a mirror is a field appearing or
     * disappearing. A help string or a label translation changing would move a digest over the
     * whole definition every time Odoo is upgraded, and a signal that fires on every upgrade
     * tells an owner nothing about the one upgrade that cost them a figure.
     *
     * @param  array<string, mixed>  $fields
     */
    private static function signature(array $fields): ?string
    {
        if ($fields === []) {
            return null;
        }

        $names = array_keys($fields);
        sort($names);

        return hash('sha256', implode(',', $names));
    }

    /**
     * What moved between the stored shape and this one, or null when nothing did.
     *
     * Null is also the answer when there is nothing to compare against — a model probed for the
     * first time, or one probed before this platform recorded signatures at all. A shape that has
     * never been compared has not been seen to change, and reporting otherwise would announce an
     * Odoo upgrade on every connection the moment this shipped.
     *
     * @param  array<string, mixed>  $fields
     * @return array{appeared: list<string>, disappeared: list<string>, fields_before: int, fields_now: int}|null
     */
    private static function shapeChange(?OdooCapability $previous, array $fields, ?string $signature): ?array
    {
        if ($previous === null || $previous->fields_signature === null || $signature === null) {
            return null;
        }

        if ($previous->fields_signature === $signature) {
            return null;
        }

        $before = array_keys($previous->fields ?? []);
        $now = array_keys($fields);

        return [
            'appeared' => array_values(array_diff($now, $before)),
            'disappeared' => array_values(array_diff($before, $now)),
            'fields_before' => count($before),
            'fields_now' => count($now),
        ];
    }
}
