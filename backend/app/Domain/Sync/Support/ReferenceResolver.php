<?php

declare(strict_types=1);

namespace App\Domain\Sync\Support;

use Illuminate\Support\Facades\DB;

/**
 * Translates Odoo ids into local primary keys.
 *
 * Mirrored rows reference each other by local FK, so every mapper needs "the local id of
 * the partner whose odoo_id is 1042". Doing that one row at a time is an N+1 disaster on a
 * 200-row page, so lookups are batched per table and memoised for the life of the sync run.
 *
 * A reference that cannot be resolved returns null rather than 0 or a guess: the row is
 * written with a null FK and the denormalised odoo id is kept, so the link can be repaired
 * on the next pass once the referenced record has synced.
 */
final class ReferenceResolver
{
    /** @var array<string, array<int, int>> table => [odoo_id => local_id] */
    private array $cache = [];

    public function __construct(
        private readonly int $connectionId,
    ) {}

    /**
     * The connection every lookup here is scoped to.
     *
     * Exposed because a mapper that cannot use `resolve()` — it needs several columns of the
     * parent row, not only its local id — still has to scope its own statement to the same
     * account, and taking the id from the resolver it was handed is the one way to be sure it
     * is the same one. `tests/Architecture/MapperScopeTest.php` holds every such statement to
     * it.
     */
    public function connectionId(): int
    {
        return $this->connectionId;
    }

    /**
     * Warm the cache for a set of Odoo ids in one query.
     *
     * @param  list<int|null>  $odooIds
     */
    public function preload(string $table, array $odooIds): void
    {
        $wanted = array_values(array_unique(array_filter(
            array_map(fn ($id) => $id === null ? null : (int) $id, $odooIds),
            fn (?int $id) => $id !== null && $id > 0 && ! isset($this->cache[$table][$id]),
        )));

        if ($wanted === []) {
            return;
        }

        $this->cache[$table] ??= [];

        foreach (array_chunk($wanted, 1000) as $chunk) {
            $rows = DB::table($table)
                ->where('odoo_connection_id', $this->connectionId)
                ->whereIn('odoo_id', $chunk)
                ->pluck('id', 'odoo_id');

            foreach ($rows as $odooId => $localId) {
                $this->cache[$table][(int) $odooId] = (int) $localId;
            }
        }
    }

    public function resolve(string $table, ?int $odooId): ?int
    {
        if ($odooId === null || $odooId <= 0) {
            return null;
        }

        if (isset($this->cache[$table][$odooId])) {
            return $this->cache[$table][$odooId];
        }

        $localId = DB::table($table)
            ->where('odoo_connection_id', $this->connectionId)
            ->where('odoo_id', $odooId)
            ->value('id');

        if ($localId === null) {
            return null;
        }

        return $this->cache[$table][$odooId] = (int) $localId;
    }

    /**
     * Resolve many ids at once, preloading first.
     *
     * @param  list<int|null>  $odooIds
     * @return array<int, int|null>
     */
    public function resolveMany(string $table, array $odooIds): array
    {
        $this->preload($table, $odooIds);

        $out = [];

        foreach ($odooIds as $odooId) {
            $out[(int) $odooId] = $this->resolve($table, $odooId === null ? null : (int) $odooId);
        }

        return $out;
    }

    public function forget(string $table): void
    {
        unset($this->cache[$table]);
    }

    public function flush(): void
    {
        $this->cache = [];
    }
}
